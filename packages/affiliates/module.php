<?php
// Affiliates, one level. Each affiliate gets a code; a link to any of the store's pages with
// ?ref=<code> (the name of "ref" can be changed) marks the visitor as theirs for 30 days (or the
// days the store picks). When that visitor's order is paid, the affiliate earns a commission:
// a percent of the products (or of the whole order), or a fixed amount per order. It waits until
// the order is paid and its return time is over (cash on delivery: until the courier has paid),
// then it is approved, and the owner records the payout. A cancelled, refunded or returned order
// earns nothing. Affiliates see their link, clicks, sales and money on their own page (a private
// link, no password), in the store's language. Buyers using their own affiliate link earn nothing.
//
// The pages Venturi serves from files (public/index.php) set the visitor's cookie without the
// database: this module writes the active codes to storage/cache/affiliates.php, and index.php
// logs each click to storage/visits/<hour>.aff (next to the page views, a folder the web server can
// write to), counted here into affiliate_clicks.

declare(strict_types=1);

namespace Pkg\Affiliates;

use Venturi\Auth;
use Venturi\Core;
use Venturi\Db;
use Venturi\Lang;
use Venturi\Mailer;
use Venturi\Money;
use Venturi\Orders;
use Venturi\Publisher;
use Venturi\Theme;
use Venturi\Throttle;
use Venturi\Words;

final class Module extends \Venturi\Module
{
    /** An affiliate's code, as it appears in links: small letters, digits, - and _. */
    private const CODE_RULE = '/^[a-z0-9][a-z0-9_-]{1,39}$/';
    /** The name of the link field (?ref=). */
    private const PARAM_RULE = '/^[a-z][a-z0-9_]{0,19}$/';
    /** Order statuses that take a commission back. */
    private const UNDO = ['cancelled', 'refunded', 'returned'];
    private const STATUS = ['pending' => ['Waiting', 'plain'], 'approved' => ['Approved', 'ok'], 'paid' => ['Paid', 'info'], 'void' => ['Cancelled', 'bad']];

    public function fields(): array
    {
        return [
            ['key' => 'rate', 'label' => 'Commission', 'type' => 'text', 'required' => true, 'default' => '10', 'placeholder' => '10',
                'help' => 'A percent of each sale, like 10 or 7.5. Any affiliate can have their own percent, or a fixed amount per order, set on them below.'],
            ['key' => 'base', 'label' => 'Commission on', 'type' => 'select', 'default' => 'items',
                'options' => ['items' => 'The products, after discounts (not delivery or tax)', 'total' => 'The whole order, delivery included']],
            ['key' => 'days', 'label' => 'A link counts for', 'type' => 'select', 'default' => '30',
                'options' => ['1' => '1 day', '7' => '7 days', '30' => '30 days', '60' => '60 days', '90' => '90 days'],
                'help' => 'How long after opening an affiliate\'s link a buyer\'s order still earns them a commission.'],
            ['key' => 'credit', 'label' => 'When two affiliates sent the buyer', 'type' => 'select', 'default' => 'last',
                'options' => ['last' => 'The last link opened earns it', 'first' => 'The first link opened earns it']],
            ['key' => 'hold', 'label' => 'Approve commissions', 'type' => 'select', 'default' => '14',
                'options' => ['0' => 'As soon as the order is paid', '7' => '7 days after the order is paid', '14' => '14 days after the order is paid', '30' => '30 days after the order is paid'],
                'help' => 'Time for refunds. Cash-on-delivery orders count as paid when you mark them paid (the courier paid you).'],
            ['key' => 'signup', 'label' => 'People can join', 'type' => 'select', 'default' => 'approve',
                'options' => ['approve' => 'From the join page; I approve each one', 'open' => 'From the join page, straight away', 'off' => 'Only when I add them'],
                'help' => 'The join page\'s address is below, under Affiliates. Its words are in Settings › Wording › Affiliate pages.'],
            ['key' => 'sale_email', 'label' => 'Email affiliates about each sale', 'type' => 'toggle', 'default' => '1',
                'help' => 'With the commission it earned. The words are in Settings › Wording › Emails.'],
            ['key' => 'param', 'label' => 'Name in the link', 'type' => 'text', 'default' => 'ref', 'placeholder' => 'ref',
                'help' => 'Links look like yourpage?ref=aina. Change "ref" only if your pages already use it for something else.'],
        ];
    }

    public function ready(): ?string
    {
        $store = PHP_SAPI === 'cli' ? null : current_store();
        if (!$store) {
            return null;
        }
        if (self::bp($this->setting('rate', '10', $store)) === null) {
            return 'Set the commission as a percent from 0 to 100, like 10 or 7.5.';
        }
        if (!preg_match(self::PARAM_RULE, $this->setting('param', 'ref', $store))) {
            return 'The name in the link takes small letters, digits and _ only, starting with a letter (like ref).';
        }
        return null;
    }

    public function enabled(): void
    {
        $this->writeMap();
    }

    public function disabled(): void
    {
        @unlink(STORAGE . '/cache/affiliates.php');
    }

    public function boot(): void
    {
        $admin = ['auth', 'role:admin'];
        $this->post('/studio/modules/affiliates/add', fn() => $this->add(), $admin);
        $this->get('/studio/modules/affiliates/export', fn() => $this->export(), $admin);
        $this->post('/studio/modules/affiliates/{id}', fn(string $id) => $this->change((int) $id), $admin);
        $this->post('/studio/modules/affiliates/{id}/status', fn(string $id) => $this->setStatus((int) $id), $admin);
        $this->post('/studio/modules/affiliates/{id}/pay', fn(string $id) => $this->pay((int) $id), $admin);
        $this->post('/studio/modules/affiliates/{id}/delete', fn(string $id) => $this->delete((int) $id), $admin);
        $this->get('/_v/aff/join/{store}', fn(string $s) => $this->joinPage((int) $s));
        $this->post('/_v/aff/join/{store}', fn(string $s) => $this->join((int) $s));
        $this->get('/_v/aff/me/{token}', fn(string $t) => $this->myPage($t));
        $this->on('order.paid', fn(array $order, array $store) => $this->credit($order, $store));
        $this->on('order.upsell', fn(array $order, $item = null, $store = null) => $this->recount((int) $order['id']));
        $this->on('order.status', function (array $order, $from = '', $to = '') {
            if (in_array((string) $to, self::UNDO, true)) {
                $this->undo((int) $order['id'], (string) $to);
            }
        });
        $this->handle('sale', fn(array $p) => $this->saleEmail((int) ($p['id'] ?? 0)));
        $this->on('daily', function () {
            $this->countClicks();
            $this->approve();
            $this->writeMap();
        });
    }

    // ---- Commissions -------------------------------------------------------------------------------

    /** A paid order (or one placed to pay on delivery) from an affiliate's visitor earns them a commission. */
    public function credit(array $o, array $store): void
    {
        $att = is_array($o['attribution'] ?? null) ? $o['attribution'] : json_col($o['attribution'] ?? null);
        if (!preg_match('/^(\d{1,10})\.(\d{9,11})$/', (string) ($att['aff'] ?? ''), $m) || Db::value('SELECT id FROM affiliate_commissions WHERE order_id = ?', [$o['id']])) {
            return;
        }
        $a = Db::one('SELECT * FROM affiliates WHERE id = ? AND store_id = ?', [(int) $m[1], $store['id']]);
        if (!$a) {
            return;
        }
        $ref = 'order:' . $o['number'];
        if ($a['status'] !== 'active') {
            $this->remember('commission', 'skipped', 'Order #' . $o['number'] . ': ' . $a['name'] . ' is ' . ($a['status'] === 'pending' ? 'not approved yet' : 'paused') . ', no commission.', $ref, (int) $store['id']);
            return;
        }
        $days = max(1, (int) $this->setting('days', '30', $store));
        if ((int) $m[2] < strtotime($o['created_at'] . ' UTC') - $days * 86400) {
            $this->remember('commission', 'skipped', 'Order #' . $o['number'] . ': ' . $a['name'] . '\'s link was opened more than ' . $days . ' days before.', $ref, (int) $store['id']);
            return;
        }
        if (self::own($a, $o)) {
            $this->remember('commission', 'skipped', 'Order #' . $o['number'] . ': ' . $a['name'] . ' bought with their own link, no commission.', $ref, (int) $store['id']);
            return;
        }
        [$base, $amount] = $this->amount($a, $o, $store);
        $now = now();
        Db::run('INSERT IGNORE INTO affiliate_commissions (affiliate_id, store_id, order_id, base_minor, amount_minor, currency, status, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$a['id'], $store['id'], $o['id'], $base, $amount, $o['currency'], 'pending', $now, $now]);
        $id = (int) Db::value('SELECT id FROM affiliate_commissions WHERE order_id = ?', [$o['id']]);
        $this->remember('commission', 'ok', 'Order #' . $o['number'] . ': ' . money($amount, $o['currency']) . ' for ' . $a['name'] . '.', $ref, (int) $store['id']);
        if ($id && $a['email'] !== '' && $this->setting('sale_email', '1', $store) === '1') {
            // After the upsells have had their say: the email shows the final commission.
            $this->queue('sale', ['id' => $id], 300, 3);
        }
    }

    /** An upsell joined the order: a waiting commission grows with it. */
    public function recount(int $orderId): void
    {
        $c = Db::one("SELECT * FROM affiliate_commissions WHERE order_id = ? AND status = 'pending'", [$orderId]);
        $o = $c ? Db::one('SELECT * FROM orders WHERE id = ?', [$orderId]) : null;
        $a = $o ? Db::one('SELECT * FROM affiliates WHERE id = ?', [$c['affiliate_id']]) : null;
        $store = $a ? Publisher::loadStore((int) $o['store_id']) : null;
        if ($store) {
            [$base, $amount] = $this->amount($a, $o, $store);
            Db::update('affiliate_commissions', ['base_minor' => $base, 'amount_minor' => $amount, 'updated_at' => now()], 'id = ?', [$c['id']]);
        }
    }

    /** The order was cancelled, refunded or returned: its commission is cancelled (unless already paid out). */
    public function undo(int $orderId, string $to): void
    {
        $c = Db::one('SELECT * FROM affiliate_commissions WHERE order_id = ?', [$orderId]);
        if (!$c || $c['status'] === 'void') {
            return;
        }
        if ($c['status'] === 'paid') {
            Db::update('affiliate_commissions', ['reason' => 'Order ' . $to . ' after the commission was paid out', 'updated_at' => now()], 'id = ?', [$c['id']]);
            return;
        }
        Db::update('affiliate_commissions', ['status' => 'void', 'reason' => 'Order ' . $to, 'updated_at' => now()], 'id = ?', [$c['id']]);
    }

    /** Waiting commissions whose order is paid and past the store's hold become approved. */
    public function approve(): void
    {
        foreach (Db::all('SELECT id FROM stores WHERE deleted_at IS NULL') as $s) {
            $sid = (int) $s['id'];
            $hold = max(0, (int) $this->setting('hold', '14', $sid));
            Db::run("UPDATE affiliate_commissions c JOIN orders o ON o.id = c.order_id SET c.status = 'approved', c.updated_at = ?
                     WHERE c.store_id = ? AND c.status = 'pending' AND o.status IN ('paid', 'fulfilled') AND o.paid_at IS NOT NULL AND o.paid_at <= ?",
                [now(), $sid, gmdate('Y-m-d H:i:s', time() - $hold * 86400)]);
        }
        // Orders closed some other way still take their commission back.
        Db::run("UPDATE affiliate_commissions c JOIN orders o ON o.id = c.order_id SET c.status = 'void', c.reason = CONCAT('Order ', o.status), c.updated_at = ?
                 WHERE c.status IN ('pending', 'approved') AND o.status IN ('cancelled', 'refunded', 'returned')", [now()]);
    }

    /** [what the commission is counted on, the commission], in minor units. */
    private function amount(array $a, array $o, array $store): array
    {
        // The products after discounts, without delivery or tax; or the whole order as the buyer paid it.
        $base = $this->setting('base', 'items', $store) === 'total' ? (int) $o['total_minor'] : max(0, (int) $o['total_minor'] - (int) $o['shipping_minor'] - (int) ($o['tax_minor'] ?? 0));
        if ($a['rate_kind'] === 'fixed') {
            return [$base, min((int) $a['rate'], $base)];
        }
        $bp = $a['rate_kind'] === 'percent' ? (int) $a['rate'] : (self::bp($this->setting('rate', '10', $store)) ?? 0);
        return [$base, intdiv($base * $bp + 5000, 10000)];
    }

    /** "7.5" or "10%" as hundredths of a percent (750, 1000); null for anything else. */
    public static function bp(string $text): ?int
    {
        $t = str_replace([',', '%', ' '], ['.', '', ''], trim($text));
        if (!preg_match('/^\d{1,3}(\.\d{1,2})?$/', $t) || (float) $t > 100) {
            return null;
        }
        return (int) round((float) $t * 100);
    }

    /** Whether the buyer is the affiliate (same email or phone number). */
    private static function own(array $a, array $o): bool
    {
        $email = strtolower(trim((string) $o['email']));
        $key = Orders::phoneKey((string) $o['phone']);
        return ($email !== '' && $email === strtolower($a['email'])) || ($key !== '' && $key === $a['phone_key']);
    }

    /** What an affiliate earns, in words: "10%", "RM 5.00 per order", or the store's percent. */
    private function rateText(array $a, array $store, bool $buyerWords = false): string
    {
        if ($a['rate_kind'] === 'fixed') {
            $m = money((int) $a['rate'], $store['currency']);
            return $buyerWords ? sprintf(Lang::t('%s per order', $store), $m) : $m . ' per order';
        }
        $bp = $a['rate_kind'] === 'percent' ? (int) $a['rate'] : (self::bp($this->setting('rate', '10', $store)) ?? 0);
        return rtrim(rtrim(number_format($bp / 100, 2, '.', ''), '0'), '.') . '%';
    }

    // ---- Clicks and the codes index.php reads -------------------------------------------------------

    /** Count the click logs index.php wrote (the current hour's too: it's moved aside first). */
    public function countClicks(): void
    {
        $dir = STORAGE . '/visits';
        // .affw, not .work: page views' own leftovers are *.work.
        $files = array_merge(glob($dir . '/*.aff') ?: [], array_filter(glob($dir . '/*.affw') ?: [], fn($f) => filemtime($f) < time() - 600));
        foreach ($files as $file) {
            $work = str_ends_with($file, '.affw') ? $file : $file . '.' . getmypid() . '.affw';
            if ($work !== $file && !@rename($file, $work)) {
                continue;
            }
            $fh = fopen($work, 'r');
            if (!$fh) {
                continue;
            }
            flock($fh, LOCK_EX); // a click written at the moment of the move finishes first
            $lines = (string) stream_get_contents($fh);
            flock($fh, LOCK_UN);
            fclose($fh);
            $days = [];
            foreach (explode("\n", $lines) as $line) {
                $f = explode("\t", trim($line));
                if (count($f) === 4 && ctype_digit($f[0]) && ctype_digit($f[1])) {
                    $k = $f[1] . '|' . gmdate('Y-m-d', (int) $f[0]);
                    $days[$k][0] = ($days[$k][0] ?? 0) + 1;
                    $days[$k][1] = ($days[$k][1] ?? 0) + ($f[3] === '1' ? 1 : 0);
                }
            }
            try {
                Db::tx(function () use ($days) {
                    foreach ($days as $k => [$clicks, $visitors]) {
                        [$aff, $day] = explode('|', $k);
                        Db::run('INSERT INTO affiliate_clicks (affiliate_id, day, clicks, visitors) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE clicks = clicks + VALUES(clicks), visitors = visitors + VALUES(visitors)',
                            [(int) $aff, $day, $clicks, $visitors]);
                    }
                });
                @unlink($work);
            } catch (\Throwable $e) {
                $this->log('Clicks not counted yet: ' . $e->getMessage());
            }
        }
    }

    /** Write the active codes and each store's link rules for public/index.php. */
    public function writeMap(): void
    {
        $stores = [];
        foreach (Db::all('SELECT id FROM stores WHERE deleted_at IS NULL') as $s) {
            $sid = (int) $s['id'];
            $param = strtolower(trim($this->setting('param', 'ref', $sid)));
            $stores[$sid] = ['param' => preg_match(self::PARAM_RULE, $param) ? $param : 'ref', 'days' => max(1, (int) $this->setting('days', '30', $sid)),
                'first' => $this->setting('credit', 'last', $sid) === 'first'];
        }
        $codes = [];
        foreach (Db::all("SELECT id, store_id, code FROM affiliates WHERE status = 'active'") as $a) {
            $codes[$a['store_id'] . '/' . $a['code']] = (int) $a['id'];
        }
        $file = STORAGE . '/cache/affiliates.php';
        $php = "<?php\n// Written by the Affiliates module: each store's link rules and the active affiliate codes, for public/index.php.\nreturn "
            . var_export(['stores' => $stores, 'codes' => $codes], true) . ";\n";
        if (is_file($file) && file_get_contents($file) === $php) {
            return;
        }
        $tmp = $file . '.' . getmypid() . '.tmp';
        if (@file_put_contents($tmp, $php) !== false && @rename($tmp, $file) && function_exists('opcache_invalidate')) {
            opcache_invalidate($file, true);
        }
    }

    // ---- Emails ---------------------------------------------------------------------------------------

    public function saleEmail(int $id): void
    {
        $c = Db::one('SELECT * FROM affiliate_commissions WHERE id = ?', [$id]);
        $a = $c ? Db::one('SELECT * FROM affiliates WHERE id = ?', [$c['affiliate_id']]) : null;
        $store = $a ? Publisher::loadStore((int) $a['store_id']) : null;
        if (!$store || $c['status'] === 'void' || $a['email'] === '') {
            return;
        }
        $vars = ['name' => strtok($a['name'], ' ') ?: $a['name'], 'store' => $store['name'], 'commission' => money((int) $c['amount_minor'], $c['currency']),
            'total' => money((int) $c['base_minor'], $c['currency'])];
        $title = Words::get($store, 'email.aff.sale.subject', $vars);
        Mailer::queue($a['email'], $title, Mailer::layout($store, $title, self::emailBody($store, Words::get($store, 'email.aff.sale.text', $vars), self::myUrl($store, $a), $vars)),
            ['name' => $store['name'], 'reply_to' => $store['email']]);
    }

    private function welcome(array $a, array $store): void
    {
        if ($a['email'] === '') {
            return;
        }
        $vars = ['name' => strtok($a['name'], ' ') ?: $a['name'], 'store' => $store['name']];
        Mailer::queue($a['email'], Words::get($store, 'email.aff.welcome.subject', $vars),
            Mailer::layout($store, Words::get($store, 'email.aff.welcome.title', $vars), self::emailBody($store, Words::get($store, 'email.aff.welcome.text', $vars), self::myUrl($store, $a), $vars)),
            ['name' => $store['name'], 'reply_to' => $store['email']]);
    }

    private static function emailBody(array $store, string $text, string $link, array $vars): string
    {
        $theme = Theme::merge(is_array($store['theme'] ?? null) ? $store['theme'] : json_col($store['theme'] ?? null));
        $font = "-apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif";
        return '<p style="margin:0 0 22px;">' . e($text) . '</p>'
            . '<table role="presentation" cellpadding="0" cellspacing="0" style="margin:0 0 8px;"><tr><td class="vt-btn" style="border-radius:10px;background:' . e($theme['accent']) . ';">'
            . '<a href="' . e($link) . '" style="display:inline-block;padding:14px 24px;font:700 16px/1.2 ' . $font . ';color:' . e(Theme::readableOn($theme['accent'])) . ';text-decoration:none;border-radius:10px;">'
            . e(Words::get($store, 'email.aff.welcome.button', $vars)) . '</a></td></tr></table>';
    }

    private static function myUrl(array $store, array $a): string
    {
        return Publisher::origin($store, true) . site_path('_v/aff/me/' . $a['token']);
    }

    private static function joinUrl(array $store): string
    {
        return Publisher::origin($store, true) . site_path('_v/aff/join/' . $store['id']);
    }

    // ---- The pages affiliates see ------------------------------------------------------------------------

    /** The join form. */
    private function joinPage(int $storeId, array $in = [], string $error = ''): never
    {
        $store = Publisher::loadStore($storeId);
        if (!$store || $this->setting('signup', 'approve', $store) === 'off') {
            abort(404);
        }
        $t = fn(string $k) => e(Lang::t($k, $store));
        $v = fn(string $k) => e((string) ($in[$k] ?? ''));
        $rate = $this->rateText(['rate_kind' => 'store', 'rate' => 0], $store, true);
        $h = '<p class="store">' . e($store['name']) . '</p><h1>' . $t('Become an affiliate') . '</h1>'
            . '<p class="lead">' . e(sprintf(Lang::t('Earn %s on every sale you send us. Fill in the form and we\'ll send you your own link.', $store), $rate)) . '</p>'
            . ($error !== '' ? '<p class="alert" role="alert">' . e($error) . '</p>' : '')
            . '<form method="post" action="' . e(site_path('_v/aff/join/' . $store['id'])) . '" class="aff-form">'
            . '<label>' . $t('Full name') . '<input name="name" required maxlength="120" autocomplete="name" value="' . $v('name') . '"></label>'
            . '<label>' . $t('Email') . '<input name="email" type="email" required maxlength="190" autocomplete="email" value="' . $v('email') . '"></label>'
            . '<label>' . $t('Phone') . ' <span class="muted">(' . $t('optional') . ')</span><input name="phone" type="tel" maxlength="40" autocomplete="tel" value="' . $v('phone') . '"></label>'
            . '<label>' . $t('Where will you share your link?') . ' <span class="muted">(' . $t('optional') . ')</span><input name="promote" maxlength="255" placeholder="' . $t('Your website, page or group, for example') . '" value="' . $v('promote') . '"></label>'
            . '<label>' . $t('How should we pay you?') . ' <span class="muted">(' . $t('optional') . ')</span><input name="payout" maxlength="255" placeholder="' . $t('Bank name and account number, for example') . '" value="' . $v('payout') . '"></label>'
            . '<input class="hp" name="website" tabindex="-1" autocomplete="off" aria-hidden="true">'
            . '<button class="btn" type="submit">' . $t('Send my application') . '</button></form>';
        self::page($store, Lang::t('Become an affiliate', $store), $h);
    }

    /** The join form, sent. */
    private function join(int $storeId): never
    {
        $store = Publisher::loadStore($storeId);
        if (!$store || ($mode = $this->setting('signup', 'approve', $store)) === 'off') {
            abort(404);
        }
        self::sameSite();
        $in = array_map(fn($v) => is_string($v) ? trim($v) : '', array_intersect_key($_POST, array_flip(['name', 'email', 'phone', 'promote', 'payout', 'website'])));
        if (($in['website'] ?? '') !== '') {
            self::page($store, Lang::t('Become an affiliate', $store), '<p class="store">' . e($store['name']) . '</p><h1>' . e(Lang::t('Thank you! Check your email for your link.', $store)) . '</h1>');
        }
        if (Throttle::check('affjoin:' . client_ip(), 6, 3600)) {
            $this->joinPage($storeId, $in, Lang::t('Too many tries. Wait a minute, then try again.', $store));
        }
        $name = mb_substr((string) ($in['name'] ?? ''), 0, 120);
        $email = strtolower(mb_substr((string) ($in['email'] ?? ''), 0, 190));
        if ($name === '') {
            $this->joinPage($storeId, $in, Lang::t('Enter your name.', $store));
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->joinPage($storeId, $in, Lang::t('Enter a valid email.', $store));
        }
        $had = Db::one('SELECT * FROM affiliates WHERE store_id = ? AND email = ?', [$store['id'], $email]);
        if ($had) {
            // Already in: send their link again (to that email only), and say the same as for a new one.
            if ($had['status'] === 'active') {
                $this->welcome($had, $store);
            }
            $done = $had['status'] === 'active' ? 'Thank you! Check your email for your link.' : 'Thank you! We\'ll email you as soon as you\'re approved.';
            self::page($store, Lang::t('Become an affiliate', $store), '<p class="store">' . e($store['name']) . '</p><h1>' . e(Lang::t($done, $store)) . '</h1>');
        }
        $a = $this->create($store, ['name' => $name, 'email' => $email, 'phone' => mb_substr((string) ($in['phone'] ?? ''), 0, 40),
            'promote' => mb_substr((string) ($in['promote'] ?? ''), 0, 255), 'payout' => mb_substr((string) ($in['payout'] ?? ''), 0, 255),
            'status' => $mode === 'open' ? 'active' : 'pending'], self::codeFrom($name, (int) $store['id']));
        if ($store['email']) {
            Mailer::queue((string) $store['email'], ($a['status'] === 'active' ? 'New affiliate: ' : 'New affiliate to approve: ') . $name,
                Mailer::layout($store, $a['status'] === 'active' ? 'A new affiliate joined' : 'Someone wants to be an affiliate',
                    '<p style="margin:0 0 14px;">' . e($name) . ' (' . e($email) . ')' . ($a['promote'] !== '' ? ': ' . e($a['promote']) : '') . '</p>'
                    . '<p style="margin:0;">' . ($a['status'] === 'active' ? 'Their link is ready.' : 'Approve them in Studio › Modules › Affiliates.') . '</p>'));
        }
        if ($a['status'] === 'active') {
            $this->welcome($a, $store);
            header('Location: ' . site_path('_v/aff/me/' . $a['token']), true, 303);
            exit;
        }
        self::page($store, Lang::t('Become an affiliate', $store), '<p class="store">' . e($store['name']) . '</p><h1>' . e(Lang::t('Thank you! We\'ll email you as soon as you\'re approved.', $store)) . '</h1>');
    }

    /** An affiliate's own page: their link, clicks, sales and money. */
    private function myPage(string $token): never
    {
        $a = preg_match('/^[A-Za-z0-9_-]{43}$/', $token) ? Db::one('SELECT * FROM affiliates WHERE token = ?', [$token]) : null;
        $store = $a ? Publisher::loadStore((int) $a['store_id']) : null;
        if (!$store) {
            abort(404);
        }
        $this->countClicks();
        $this->approve();
        $t = fn(string $k) => e(Lang::t($k, $store));
        $cur = (string) $store['currency'];
        $h = '<p class="store">' . e($store['name']) . '</p><h1>' . $t('Your affiliate page') . '</h1>';
        if ($a['status'] === 'pending') {
            self::page($store, Lang::t('Your affiliate page', $store), $h . '<p class="lead">' . $t('Your application is being reviewed. We\'ll email you once it\'s approved.') . '</p>');
        }
        if ($a['status'] === 'paused') {
            $h .= '<p class="alert" role="status">' . $t('Your link is paused. Contact us if you have questions.') . '</p>';
        }
        $links = self::links($store, $a, $this->setting('param', 'ref', $store));
        if ($links) {
            $first = reset($links);
            $h .= '<label class="aff-link"><b>' . $t('Your link') . '</b><input readonly value="' . e($first['url']) . '"></label>'
                . '<p class="muted small">' . e(sprintf(Lang::t('Sales from this link within %s days are yours.', $store), (int) $this->setting('days', '30', $store)))
                . ' ' . $t('Commission') . ': ' . e($this->rateText($a, $store, true)) . '</p>';
            if (count($links) > 1) {
                $h .= '<details class="aff-more"><summary>' . $t('Links to each offer') . '</summary>';
                foreach ($links as $l) {
                    $h .= '<label class="aff-link"><span>' . e($l['name']) . '</span><input readonly value="' . e($l['url']) . '"></label>';
                }
                $h .= '</details>';
            }
        }
        $clicks = (int) Db::value('SELECT COALESCE(SUM(clicks), 0) FROM affiliate_clicks WHERE affiliate_id = ? AND day >= ?', [$a['id'], gmdate('Y-m-d', time() - 29 * 86400)]);
        $sum = self::sums((int) $a['id']);
        $h .= '<div class="box">'
            . '<div class="r"><span>' . $t('Clicks, last 30 days') . '</span><span>' . number_format($clicks) . '</span></div>'
            . '<div class="r"><span>' . $t('Sales') . '</span><span>' . number_format($sum['n']) . '</span></div>'
            . '<div class="r"><span>' . $t('Waiting') . '</span><span>' . e(money($sum['pending'], $cur)) . '</span></div>'
            . '<div class="r"><span>' . $t('Approved, to be paid') . '</span><span>' . e(money($sum['approved'], $cur)) . '</span></div>'
            . '<div class="r tot"><span>' . $t('Paid to you') . '</span><span>' . e(money($sum['paid'], $cur)) . '</span></div></div>'
            . '<p class="muted small">' . $t('Waiting: the order isn\'t paid yet, or it can still be returned. Approved: it\'s yours, to be paid.') . '</p>';
        $rows = Db::all('SELECT c.*, o.number FROM affiliate_commissions c JOIN orders o ON o.id = c.order_id WHERE c.affiliate_id = ? ORDER BY c.id DESC LIMIT 30', [$a['id']]);
        $tz = self::tz($store);
        $h .= '<h2>' . $t('Your sales') . '</h2>';
        if (!$rows) {
            $h .= '<p class="muted">' . $t('No sales yet. Share your link to start earning.') . '</p>';
        } else {
            $h .= '<div class="box"><div class="r head"><span>' . $t('Date') . ' · ' . $t('Order') . '</span><span>' . $t('Commission') . '</span></div>';
            foreach ($rows as $r) {
                $h .= '<div class="r"><span>' . e(self::day((string) $r['created_at'], $tz)) . ' · #' . (int) $r['number'] . ' <span class="muted">(' . e(money((int) $r['base_minor'], $r['currency'])) . ')</span></span>'
                    . '<span>' . e(money((int) $r['amount_minor'], $r['currency'])) . ' <span class="tag">' . $t(self::STATUS[$r['status']][0] ?? 'Waiting') . '</span></span></div>';
            }
            $h .= '</div>';
        }
        $pays = Db::all('SELECT * FROM affiliate_payouts WHERE affiliate_id = ? ORDER BY id DESC LIMIT 20', [$a['id']]);
        if ($pays) {
            $h .= '<h2>' . $t('Payments to you') . '</h2><div class="box">';
            foreach ($pays as $p) {
                $h .= '<div class="r"><span>' . e(self::day((string) $p['created_at'], $tz)) . ($p['note'] !== '' ? ' · ' . e($p['note']) : '') . '</span><span>' . e(money((int) $p['amount_minor'], $p['currency'])) . '</span></div>';
            }
            $h .= '</div>';
        }
        self::page($store, Lang::t('Your affiliate page', $store), $h);
    }

    /** A page in the store's look (the small buyer pages' style), no script. */
    private static function page(array $store, string $title, string $body): never
    {
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-store');
        header('X-Robots-Tag: noindex');
        header('Referrer-Policy: no-referrer');
        header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; img-src 'self' data:; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
        echo '<!doctype html><html lang="' . e($store['locale'] ?: 'en') . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<meta name="robots" content="noindex"><title>' . e($title) . ' · ' . e($store['name']) . '</title>' . render('page/_small', ['store' => $store])
            . '<style>h2{font-size:19px;margin:26px 0 10px}.small{font-size:14px}.aff-form label,.aff-link{display:grid;gap:6px;margin:0 0 14px;font-size:15px;font-weight:600}'
            . '.aff-form input,.aff-link input{font:16px/1.4 var(--font);padding:12px 14px;border:1.5px solid var(--line);border-radius:var(--radius);background:var(--bg);color:var(--text);width:100%}'
            . '.aff-link input{font-size:15px}.aff-more{margin:0 0 16px}.aff-more summary{cursor:pointer;font-weight:600;margin:0 0 12px}.aff-link span{font-weight:500;color:var(--muted)}'
            . '.hp{position:absolute;left:-9999px;width:1px;height:1px;opacity:0}</style></head><body><main>' . $body . '</main></body></html>';
        exit;
    }

    /** Links to the store's live offers (each live flow's first page), with the affiliate's code. */
    private static function links(array $store, array $a, string $param): array
    {
        $param = preg_match(self::PARAM_RULE, $param) ? $param : 'ref';
        $out = [];
        foreach (Db::all("SELECT f.id, f.name, s.slug FROM flows f JOIN steps s ON s.flow_id = f.id AND s.deleted_at IS NULL
                          WHERE f.store_id = ? AND f.status = 'live' AND f.deleted_at IS NULL
                            AND s.position = (SELECT MIN(s2.position) FROM steps s2 WHERE s2.flow_id = f.id AND s2.deleted_at IS NULL)
                          ORDER BY f.id", [$store['id']]) as $f) {
            $out[(int) $f['id']] = ['name' => (string) $f['name'], 'url' => Publisher::origin($store, true) . Publisher::path($store, (string) $f['slug']) . '?' . $param . '=' . rawurlencode($a['code'])];
        }
        return $out;
    }

    private static function sums(int $affId): array
    {
        $out = ['n' => 0, 'pending' => 0, 'approved' => 0, 'paid' => 0, 'void' => 0];
        foreach (Db::all('SELECT status, COUNT(*) n, COALESCE(SUM(amount_minor), 0) s FROM affiliate_commissions WHERE affiliate_id = ? GROUP BY status', [$affId]) as $r) {
            $out[$r['status']] = (int) $r['s'];
            $out['n'] += $r['status'] === 'void' ? 0 : (int) $r['n'];
        }
        return $out;
    }

    /** Buyer forms must come from a page on this site. */
    private static function sameSite(): void
    {
        $from = (string) ($_SERVER['HTTP_ORIGIN'] ?? '') ?: (string) ($_SERVER['HTTP_REFERER'] ?? '');
        if ($from !== '' && $from !== 'null' && strtolower((string) parse_url($from, PHP_URL_HOST)) !== (string) preg_replace('/:\d+$/', '', host())) {
            abort(403);
        }
    }

    // ---- Studio ---------------------------------------------------------------------------------------

    public function panel(): string
    {
        $store = current_store();
        $sid = (int) $store['id'];
        $cur = (string) $store['currency'];
        $this->countClicks();
        $this->approve();
        $this->writeMap();
        $since = gmdate('Y-m-d H:i:s', time() - 30 * 86400);
        $affs = Db::all("SELECT * FROM affiliates WHERE store_id = ? ORDER BY FIELD(status, 'pending', 'active', 'paused'), name", [$sid]);
        $clicks = [];
        foreach (Db::all('SELECT c.affiliate_id, SUM(c.clicks) n FROM affiliate_clicks c JOIN affiliates a ON a.id = c.affiliate_id WHERE a.store_id = ? AND c.day >= ? GROUP BY c.affiliate_id',
            [$sid, gmdate('Y-m-d', time() - 29 * 86400)]) as $r) {
            $clicks[(int) $r['affiliate_id']] = (int) $r['n'];
        }
        $month = Db::one("SELECT COUNT(*) n, COALESCE(SUM(base_minor), 0) sales, COALESCE(SUM(amount_minor), 0) earned FROM affiliate_commissions WHERE store_id = ? AND status <> 'void' AND created_at >= ?", [$sid, $since]);
        $owed = (int) Db::value("SELECT COALESCE(SUM(amount_minor), 0) FROM affiliate_commissions WHERE store_id = ? AND status = 'approved'", [$sid]);

        $h = '<section class="kpis" aria-label="Affiliates, the last 30 days">'
            . '<div class="kpi"><span class="label">Clicks</span><span class="v">' . number_format(array_sum($clicks)) . '</span><span class="d">on affiliate links, 30 days</span></div>'
            . '<div class="kpi"><span class="label">Sales</span><span class="v">' . number_format((int) $month['n']) . '</span><span class="d">' . e(money((int) $month['sales'], $cur)) . ' from affiliates</span></div>'
            . '<div class="kpi"><span class="label">Commission</span><span class="v">' . e(money((int) $month['earned'], $cur)) . '</span><span class="d">earned in 30 days</span></div>'
            . '<div class="kpi"><span class="label">To pay now</span><span class="v">' . e(money($owed, $cur)) . '</span><span class="d">approved, not paid yet</span></div></section>';

        // The join page.
        if ($this->setting('signup', 'approve', $store) !== 'off') {
            $h .= '<section class="card"><div class="card-head"><div><h2 class="h3">Join page</h2><div class="sub">Share it where people who could sell for you will see it. '
                . ($this->setting('signup', 'approve', $store) === 'open' ? 'Anyone who fills it in gets their link straight away.' : 'You approve each one here, and they get their link by email.') . '</div></div></div>'
                . '<div class="card-body"><div class="copy"><code id="aff-join">' . e(self::joinUrl($store)) . '</code><button class="btn sm ghost icon" type="button" data-copy="#aff-join" data-copied="Address copied" aria-label="Copy">' . icon('copy', 'sm') . '</button>'
                . '<a class="btn sm ghost" href="' . e(self::joinUrl($store)) . '" target="_blank" rel="noopener">Open</a></div></div></section>';
        }

        // The affiliates.
        $h .= '<section class="card"><div class="card-head"><div><h2 class="h3">Affiliates of ' . e($store['name']) . '</h2><div class="sub">'
            . ($affs ? count($affs) . ' in all. Each has a private page with their link, clicks and money: copy it to send it to them.' : 'Nobody yet. Add someone below, or share the join page.') . '</div></div>'
            . ($affs ? '<a class="btn sm" href="' . e(studio_url('modules/affiliates/export')) . '">' . icon('download', 'sm') . 'Commissions (CSV)</a>' : '') . '</div>';
        if ($affs) {
            $h .= '<div class="rows">';
            foreach ($affs as $a) {
                $h .= $this->row($a, $store, $clicks[(int) $a['id']] ?? 0);
            }
            $h .= '</div>';
        }
        $h .= '</section>';
        foreach ($affs as $a) {
            $h .= $this->editDialog($a, $store);
        }

        // Add one.
        $h .= '<form class="card" method="post" action="' . e(studio_url('modules/affiliates/add')) . '" autocomplete="off">' . csrf_field()
            . '<div class="card-head"><div><h2 class="h3">Add an affiliate</h2><div class="sub">Their link works as soon as they\'re added. With an email, they get it by email too.</div></div></div>'
            . '<div class="card-body form-grid">' . self::personFields('aff-new', ['name' => old('name'), 'email' => old('email'), 'phone' => old('phone'), 'code' => old('code'), 'payout' => old('payout')])
            . self::rateFields('aff-new', ['rate_kind' => old('rate_kind', 'store'), 'rate' => 0], $store, (string) old('rate')) . '</div>'
            . '<div class="card-foot"><button class="btn primary" type="submit">' . icon('plus') . 'Add</button></div></form>';

        // Lately.
        $rows = Db::all('SELECT c.*, o.number, a.name FROM affiliate_commissions c JOIN orders o ON o.id = c.order_id JOIN affiliates a ON a.id = c.affiliate_id WHERE c.store_id = ? ORDER BY c.id DESC LIMIT 15', [$sid]);
        if ($rows) {
            $h .= '<section class="card"><div class="card-head"><div><h2 class="h3">Commissions lately</h2><div class="sub">Waiting ones are approved once the order is paid and '
                . ((int) $this->setting('hold', '14', $store) > 0 ? (int) $this->setting('hold', '14', $store) . ' days have passed' : 'right away') . '. A cancelled, refunded or returned order earns nothing.</div></div></div><div class="rows">';
            foreach ($rows as $r) {
                [$label, $tone] = self::STATUS[$r['status']] ?? ['Waiting', 'plain'];
                $h .= '<div class="r"><span class="grow"><a class="title linkish" href="' . e(studio_url('orders/' . $r['order_id'])) . '">#' . (int) $r['number'] . '</a> · ' . e($r['name'])
                    . '<span class="sub">' . e(money((int) $r['base_minor'], $r['currency'])) . ' · ' . time_ago($r['created_at']) . ($r['reason'] !== '' ? ' · ' . e($r['reason']) : '') . '</span></span>'
                    . '<span class="num strong">' . e(money((int) $r['amount_minor'], $r['currency'])) . '</span><span class="pill ' . $tone . '">' . $label . '</span></div>';
            }
            $h .= '</div></section>';
        }
        return $h;
    }

    private function row(array $a, array $store, int $clicks): string
    {
        $id = (int) $a['id'];
        $cur = (string) $store['currency'];
        $sum = self::sums($id);
        $pill = match ($a['status']) { 'pending' => '<span class="pill warn">To approve</span>', 'paused' => '<span class="pill plain">Paused</span>', default => '' };
        $meta = array_filter([$a['email'], $a['phone'], $this->rateText($a, $store) . ($a['rate_kind'] === 'store' ? ' (store\'s)' : '')]);
        $h = '<div class="r" style="align-items:flex-start"><span class="grow"><button type="button" class="title linkish" data-open="aff-e-' . $id . '">' . e($a['name']) . '</button> '
            . '<span class="mono small">' . e($a['code']) . '</span> ' . $pill
            . '<span class="sub">' . e(implode(' · ', $meta)) . '</span>'
            . '<span class="sub">' . number_format($clicks) . ' clicks in 30 days · ' . $sum['n'] . ' sale' . ($sum['n'] === 1 ? '' : 's') . ' · earned ' . e(money($sum['pending'] + $sum['approved'] + $sum['paid'], $cur))
            . ($sum['approved'] > 0 ? ' · <b>to pay ' . e(money($sum['approved'], $cur)) . '</b>' : '') . '</span>'
            . ($a['status'] === 'pending' && $a['promote'] !== '' ? '<span class="sub">Shares on: ' . e($a['promote']) . '</span>' : '')
            . '<span class="sub"><span class="copy" style="display:inline-flex"><code id="aff-me-' . $id . '" class="small">' . e(self::myUrl($store, $a)) . '</code><button class="btn sm ghost icon" type="button" data-copy="#aff-me-' . $id . '" data-copied="Their page\'s address copied" aria-label="Copy their page\'s address">' . icon('copy', 'sm') . '</button></span></span></span>'
            . '<span class="row" style="gap:6px;flex-wrap:wrap;justify-content:flex-end">';
        if ($sum['approved'] > 0) {
            $h .= '<form method="post" action="' . e(studio_url('modules/affiliates/' . $id . '/pay')) . '" data-confirm="Record that you paid ' . e($a['name']) . ' ' . e(money($sum['approved'], $cur)) . '? Send the money yourself (bank transfer, DuitNow...); this marks their approved commissions paid." data-confirm-ok="Mark paid">' . csrf_field()
                . '<button class="btn sm primary" type="submit">' . icon('check', 'sm') . 'Paid ' . e(money($sum['approved'], $cur)) . '</button></form>';
        }
        $next = $a['status'] === 'active' ? ['paused', 'Pause'] : ['active', $a['status'] === 'pending' ? 'Approve' : 'Activate'];
        $h .= '<form method="post" action="' . e(studio_url('modules/affiliates/' . $id . '/status')) . '">' . csrf_field() . '<input type="hidden" name="status" value="' . $next[0] . '">'
            . '<button class="btn sm' . ($next[1] === 'Approve' ? ' primary' : '') . '" type="submit">' . $next[1] . '</button></form></span></div>';
        return $h;
    }

    private function editDialog(array $a, array $store): string
    {
        $id = (int) $a['id'];
        $p = 'aff' . $id;
        $rate = $a['rate_kind'] === 'fixed' ? Money::major((int) $a['rate'], (string) $store['currency']) : ($a['rate_kind'] === 'percent' ? rtrim(rtrim(number_format((int) $a['rate'] / 100, 2, '.', ''), '0'), '.') : '');
        $has = (int) Db::value('SELECT COUNT(*) FROM affiliate_commissions WHERE affiliate_id = ?', [$id]);
        return '<dialog id="aff-e-' . $id . '" aria-labelledby="' . $p . '-h"><form method="post" action="' . e(studio_url('modules/affiliates/' . $id)) . '" class="dlg" autocomplete="off">' . csrf_field()
            . '<div class="dlg-head"><div><h2 id="' . $p . '-h">' . e($a['name']) . '</h2><p>Joined ' . time_ago($a['created_at']) . '. A new code changes their links: old ones stop counting.</p></div>'
            . '<button type="button" class="btn ghost icon sm" data-close aria-label="Close">' . icon('x') . '</button></div>'
            . '<div class="dlg-body form-grid">' . self::personFields($p, $a) . self::rateFields($p, $a, $store, $rate)
            . '<div class="field full"><label for="' . $p . '-notes">Notes <span class="muted">(only you see them)</span></label><textarea class="input" id="' . $p . '-notes" name="notes" rows="2" maxlength="2000">' . e((string) $a['notes']) . '</textarea></div>'
            . '</div><div class="dlg-foot">'
            . ($has ? '' : '<button class="btn ghost danger" type="submit" formaction="' . e(studio_url('modules/affiliates/' . $id . '/delete')) . '" formnovalidate>' . icon('trash', 'sm') . 'Delete</button>')
            . '<span class="grow"></span><button type="button" class="btn ghost" data-close>Cancel</button><button class="btn primary" type="submit">' . icon('check') . 'Save</button></div></form></dialog>';
    }

    private static function personFields(string $p, array $v): string
    {
        $f = fn(string $k) => e((string) ($v[$k] ?? ''));
        return '<div class="field"><label for="' . $p . '-name">Name</label><input class="input" id="' . $p . '-name" name="name" required maxlength="120" value="' . $f('name') . '"></div>'
            . '<div class="field"><label for="' . $p . '-code">Code in their link <span class="muted">(optional)</span></label><input class="input mono" id="' . $p . '-code" name="code" maxlength="40" pattern="[A-Za-z0-9][A-Za-z0-9_\-]+" title="Letters, digits, - and _" placeholder="aina" value="' . $f('code') . '">'
            . '<span class="help">Small letters, digits, - and _. Empty: made from the name.</span></div>'
            . '<div class="field"><label for="' . $p . '-email">Email <span class="muted">(optional)</span></label><input class="input" id="' . $p . '-email" name="email" type="email" maxlength="190" value="' . $f('email') . '"></div>'
            . '<div class="field"><label for="' . $p . '-phone">Phone <span class="muted">(optional)</span></label><input class="input" id="' . $p . '-phone" name="phone" type="tel" maxlength="40" value="' . $f('phone') . '"></div>'
            . '<div class="field full"><label for="' . $p . '-payout">How to pay them <span class="muted">(optional)</span></label><input class="input" id="' . $p . '-payout" name="payout" maxlength="255" placeholder="Maybank 1234 5678 9012, Aina binti Ali" value="' . $f('payout') . '"></div>';
    }

    private function rateFields(string $p, array $a, array $store, string $rate): string
    {
        $kinds = ['store' => 'The store\'s (' . $this->rateText(['rate_kind' => 'store', 'rate' => 0], $store) . ')', 'percent' => 'Their own percent', 'fixed' => 'A fixed amount per order'];
        $h = '<div class="field full"><span class="flabel">Commission</span><div class="seg">';
        foreach ($kinds as $k => $label) {
            $h .= '<label class="segopt"><input type="radio" name="rate_kind" value="' . $k . '"' . (($a['rate_kind'] ?? 'store') === $k ? ' checked' : '') . '><span>' . e($label) . '</span></label>';
        }
        return $h . '</div></div><div class="field"><label for="' . $p . '-rate">Their percent, or amount per order</label><div class="affix"><input class="input num" id="' . $p . '-rate" name="rate" inputmode="decimal" maxlength="12" placeholder="15" value="' . e($rate) . '"></div>'
            . '<span class="help">A percent (like 15) or an amount in ' . e(Money::symbol((string) $store['currency'])) . ' (like 20.00), as picked above. Not used with the store\'s.</span></div>';
    }

    // ---- What Studio's forms send ---------------------------------------------------------------------

    private function add(): never
    {
        $store = current_store();
        $row = $this->read($store, null);
        if (is_string($row)) {
            keep_old();
            self::back('error', $row);
        }
        $a = $this->create($store, $row + ['status' => 'active'], $row['code']);
        $this->welcome($a, $store);
        Core::activity('affiliate.created', $a['code']);
        self::back('ok', $a['name'] . ' is in. Their link uses ' . $a['code'] . ($a['email'] !== '' ? '; it\'s on its way to ' . $a['email'] . '.' : ': copy their page\'s address below to send it.'));
    }

    private function change(int $id): never
    {
        $store = current_store();
        $a = self::find($id, $store);
        $row = $this->read($store, $a);
        if (is_string($row)) {
            self::back('error', $a['name'] . ' wasn\'t changed: ' . lcfirst($row));
        }
        Db::update('affiliates', $row + ['notes' => mb_substr(trim((string) ($_POST['notes'] ?? '')), 0, 2000), 'updated_at' => now()], 'id = ?', [$id]);
        $this->writeMap();
        Core::activity('affiliate.updated', $row['code']);
        self::back('ok', 'Saved ' . $row['name'] . '.');
    }

    private function setStatus(int $id): never
    {
        $store = current_store();
        $a = self::find($id, $store);
        $to = (string) ($_POST['status'] ?? '');
        if (!in_array($to, ['active', 'paused'], true)) {
            self::back('error', 'Pick active or paused.');
        }
        Db::update('affiliates', ['status' => $to, 'updated_at' => now()], 'id = ?', [$id]);
        $this->writeMap();
        if ($to === 'active' && $a['status'] === 'pending') {
            $this->welcome($a, $store);
        }
        Core::activity('affiliate.' . $to, $a['code']);
        self::back('ok', match (true) {
            $to === 'paused' => $a['name'] . ' is paused: their link stops counting new sales.',
            $a['status'] === 'pending' => $a['name'] . ' is approved' . ($a['email'] !== '' ? '; their link is on its way to ' . $a['email'] . '.' : '.'),
            default => $a['name'] . '\'s link counts again.',
        });
    }

    private function pay(int $id): never
    {
        $store = current_store();
        $a = self::find($id, $store);
        $paid = Db::tx(function () use ($a, $store) {
            $rows = Db::all("SELECT id, amount_minor FROM affiliate_commissions WHERE affiliate_id = ? AND status = 'approved' FOR UPDATE", [$a['id']]);
            $total = array_sum(array_map(fn($r) => (int) $r['amount_minor'], $rows));
            if (!$rows || $total <= 0) {
                return 0;
            }
            $user = Auth::user();
            $pid = Db::insert('affiliate_payouts', ['affiliate_id' => $a['id'], 'store_id' => $store['id'], 'amount_minor' => $total, 'currency' => $store['currency'],
                'note' => mb_substr(trim((string) ($_POST['note'] ?? '')), 0, 255), 'created_by' => (string) ($user['name'] ?? ''), 'created_at' => now()]);
            Db::run('UPDATE affiliate_commissions SET status = ?, payout_id = ?, updated_at = ? WHERE id IN (' . implode(',', array_map(fn($r) => (int) $r['id'], $rows)) . ')', ['paid', $pid, now()]);
            return $total;
        });
        if ($paid > 0) {
            Core::activity('affiliate.paid', $a['code'], ['amount' => $paid]);
        }
        self::back($paid > 0 ? 'ok' : 'error', $paid > 0 ? 'Recorded ' . money($paid, (string) $store['currency']) . ' paid to ' . $a['name'] . '. It shows on their page.' : 'Nothing approved to pay ' . $a['name'] . ' right now.');
    }

    private function delete(int $id): never
    {
        $store = current_store();
        $a = self::find($id, $store);
        if (Db::value('SELECT id FROM affiliate_commissions WHERE affiliate_id = ? LIMIT 1', [$id])) {
            self::back('error', $a['name'] . ' has commissions, so they stay on the list: pause them instead.');
        }
        Db::run('DELETE FROM affiliates WHERE id = ?', [$id]);
        Db::run('DELETE FROM affiliate_clicks WHERE affiliate_id = ?', [$id]);
        $this->writeMap();
        Core::activity('affiliate.deleted', $a['code']);
        self::back('ok', 'Deleted ' . $a['name'] . '.');
    }

    private function export(): never
    {
        $store = current_store();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="affiliate-commissions-' . gmdate('Y-m-d') . '.csv"');
        header('Cache-Control: no-store');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['Date', 'Affiliate', 'Code', 'Order', 'Counted on', 'Commission', 'Currency', 'Status', 'Note', 'Paid on'], ',', '"', '');
        $tz = self::tz($store);
        foreach (Db::all('SELECT c.*, o.number, a.name, a.code, p.created_at paid_on FROM affiliate_commissions c JOIN orders o ON o.id = c.order_id JOIN affiliates a ON a.id = c.affiliate_id
                          LEFT JOIN affiliate_payouts p ON p.id = c.payout_id WHERE c.store_id = ? ORDER BY c.id', [$store['id']]) as $r) {
            fputcsv($out, [self::day((string) $r['created_at'], $tz), self::cell($r['name']), $r['code'], $r['number'], Money::major((int) $r['base_minor'], $r['currency']),
                Money::major((int) $r['amount_minor'], $r['currency']), $r['currency'], self::STATUS[$r['status']][0] ?? $r['status'], self::cell($r['reason']),
                $r['paid_on'] ? self::day((string) $r['paid_on'], $tz) : ''], ',', '"', '');
        }
        exit;
    }

    /** A spreadsheet cell that can't run as a formula. */
    private static function cell(string $v): string
    {
        return preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v;
    }

    /** The form's fields as a row, or the first problem. */
    private function read(array $store, ?array $was): array|string
    {
        $name = mb_substr(trim((string) ($_POST['name'] ?? '')), 0, 120);
        if ($name === '') {
            return 'Give them a name.';
        }
        $email = strtolower(mb_substr(trim((string) ($_POST['email'] ?? '')), 0, 190));
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return 'That email doesn\'t look right.';
        }
        if ($email !== '' && Db::value('SELECT id FROM affiliates WHERE store_id = ? AND email = ? AND id <> ?', [$store['id'], $email, (int) ($was['id'] ?? 0)])) {
            return 'Another affiliate of this store has that email.';
        }
        $code = strtolower(trim((string) ($_POST['code'] ?? '')));
        if ($code === '') {
            $code = $was['code'] ?? self::codeFrom($name, (int) $store['id']);
        }
        if (!preg_match(self::CODE_RULE, $code)) {
            return 'The code takes 2 to 40 small letters, digits, - and _.';
        }
        if (Db::value('SELECT id FROM affiliates WHERE store_id = ? AND code = ? AND id <> ?', [$store['id'], $code, (int) ($was['id'] ?? 0)])) {
            return 'Another affiliate of this store uses the code ' . $code . '.';
        }
        $kind = (string) ($_POST['rate_kind'] ?? 'store');
        $rate = 0;
        if ($kind === 'percent') {
            $rate = self::bp((string) ($_POST['rate'] ?? ''));
            if ($rate === null) {
                return 'Their percent should be from 0 to 100, like 15 or 7.5.';
            }
        } elseif ($kind === 'fixed') {
            $rate = Money::parse((string) ($_POST['rate'] ?? ''), (string) $store['currency']);
            if ($rate === null || $rate < 0) {
                return 'The amount per order should be like 20.00.';
            }
        } else {
            $kind = 'store';
        }
        $phone = mb_substr(trim((string) ($_POST['phone'] ?? '')), 0, 40);
        return ['name' => $name, 'email' => $email, 'phone' => $phone, 'phone_key' => Orders::phoneKey($phone), 'code' => $code, 'rate_kind' => $kind, 'rate' => $rate,
            'payout' => mb_substr(trim((string) ($_POST['payout'] ?? '')), 0, 255)];
    }

    /** A new affiliate (its code made unique if taken). */
    private function create(array $store, array $row, string $code): array
    {
        $base = $code;
        for ($i = 2; Db::value('SELECT id FROM affiliates WHERE store_id = ? AND code = ?', [$store['id'], $code]); $i++) {
            $code = substr($base, 0, 36) . $i;
        }
        $now = now();
        $id = Db::insert('affiliates', [
            'store_id' => $store['id'], 'code' => $code, 'name' => $row['name'], 'email' => $row['email'] ?? '', 'phone' => $row['phone'] ?? '',
            'phone_key' => Orders::phoneKey((string) ($row['phone'] ?? '')), 'status' => $row['status'] ?? 'active', 'rate_kind' => $row['rate_kind'] ?? 'store',
            'rate' => (int) ($row['rate'] ?? 0), 'token' => rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '='), 'promote' => $row['promote'] ?? '',
            'payout' => $row['payout'] ?? '', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->writeMap();
        return Db::one('SELECT * FROM affiliates WHERE id = ?', [$id]);
    }

    /** A code from a name: "Aina Ali" => "aina", then "ainaali", "aina2"... */
    private static function codeFrom(string $name, int $storeId): string
    {
        $ascii = strtolower((string) preg_replace('/[^A-Za-z0-9]+/', ' ', (string) (function_exists('iconv') ? @iconv('UTF-8', 'ASCII//TRANSLIT', $name) : $name)));
        $words = array_values(array_filter(explode(' ', $ascii)));
        foreach ([$words[0] ?? '', implode('', array_slice($words, 0, 2))] as $try) {
            $try = substr($try, 0, 40);
            if (preg_match(self::CODE_RULE, $try) && !Db::value('SELECT id FROM affiliates WHERE store_id = ? AND code = ?', [$storeId, $try])) {
                return $try;
            }
        }
        return preg_match(self::CODE_RULE, $words[0] ?? '') ? $words[0] : 'aff' . random_int(1000, 9999);
    }

    private static function find(int $id, array $store): array
    {
        $a = Db::one('SELECT * FROM affiliates WHERE id = ? AND store_id = ?', [$id, (int) $store['id']]);
        if (!$a) {
            abort(404, 'No such affiliate', 'They were deleted, or belong to another store: switch stores at the top left.');
        }
        return $a;
    }

    private static function tz(array $store): \DateTimeZone
    {
        try {
            return new \DateTimeZone((string) ($store['timezone'] ?: 'UTC'));
        } catch (\Throwable) {
            return new \DateTimeZone('UTC');
        }
    }

    /** A UTC time from the database as a day in the store's timezone (2026-12-05). */
    private static function day(string $utc, \DateTimeZone $tz): string
    {
        return (new \DateTimeImmutable($utc, new \DateTimeZone('UTC')))->setTimezone($tz)->format('Y-m-d');
    }

    private static function back(string $type, string $message): never
    {
        flash($type, $message);
        redirect(studio_url('modules/affiliates'));
    }
}
