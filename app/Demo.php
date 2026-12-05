<?php
// Demo mode: a public demo of Studio that is safe to put online. Turn it on with define('DEMO_MODE', true)
// in config.php, then run `php venturi demo setup` (docs/DEMO.md).
//
// Each visitor who presses "Open my demo store" gets a store of their own, built fresh from the demo kit
// (demo/kit.php) with a month of believable sales in it, and removed again after DEMO_MINUTES (60).
// Nobody sees what another visitor changes. What could harm the server, other people or the install is
// off: uploading code, payment and module settings (they're shared by the whole install), the team, email
// settings, custom code on pages, files for sale, and every call out (emails, webhooks, payment services,
// couriers, ad platforms). Pages made in the demo carry a "demo" ribbon and are never indexed.

declare(strict_types=1);

namespace Venturi;

final class Demo
{
    /** The account everyone trying the demo signs in as (.invalid never receives mail). */
    public const EMAIL = 'demo@venturi.invalid';

    /** Tests switch demo mode on and off without config.php. */
    public static ?bool $force = null;

    /** Where pictures go (tests point it at a folder of their own). */
    public static ?string $media = null;

    public static function on(): bool
    {
        return self::$force ?? (defined('DEMO_MODE') && DEMO_MODE);
    }

    /** How long a demo store lives. */
    public static function minutes(): int
    {
        return max(10, min(1440, defined('DEMO_MINUTES') ? (int) DEMO_MINUTES : 60));
    }

    /** How many demo stores may run at once. */
    public static function limit(): int
    {
        return max(1, min(5000, defined('DEMO_MAX') ? (int) DEMO_MAX : 200));
    }

    // ---- What the demo doesn't take --------------------------------------------------------

    /** Studio forms the demo refuses, and why (the first match wins). */
    private const REFUSE = [
        '#^/studio/(packages|backups)(/|$)#' => 'Payment methods and modules can\'t be uploaded, removed, or switched on and off in the public demo: they\'re shared by everyone trying it. On your own copy, it takes a click.',
        '#^/studio/payments/#' => 'Payment settings aren\'t saved in the public demo: they\'re shared by everyone trying it, and the demo takes test payments only. On your own copy, your keys go here.',
        '#^/studio/modules/[a-z0-9_-]+/?$#' => 'Module settings aren\'t saved in the public demo: they\'re shared by everyone trying it. On your own copy, this saves.',
        '#^/studio/modules/(api|backups)/#' => 'API keys and backups are off in the public demo. On your own copy, they\'re a click away.',
        '#^/studio/modules/[a-z0-9_-]+/(tiktok|disconnect)#' => 'Ad and courier accounts can\'t be connected in the public demo: it calls no outside services. On your own copy, connect yours here.',
        '#^/studio/(store/switch|settings/stores)#' => 'The demo has one store, yours. On your own copy, add as many stores as you like.',
        '#^/studio/settings/team#' => 'The team can\'t be changed in the public demo. On your own copy, add owners, admins and staff here.',
        '#^/studio/settings/email#' => 'The public demo sends no emails, so email settings are off. On your own copy, set your mail server here.',
        '#^/studio/settings/code#' => 'Custom code is off in the public demo, so nobody\'s code runs on a page someone else opens. On your own copy, add any HTML, CSS or script here.',
        '#^/studio/settings/system#' => 'System settings can\'t be changed in the public demo.',
        '#^/studio/account#' => 'The demo account can\'t be changed: everyone trying the demo uses it.',
    ];

    /** Why the demo refuses a Studio form, or null when it takes it. */
    public static function refusal(string $path): ?string
    {
        foreach (self::REFUSE as $re => $why) {
            if (preg_match($re, $path)) {
                return $why;
            }
        }
        return null;
    }

    /** Called for every Studio form in demo mode: refuse what the demo doesn't take, and slow down floods. */
    public static function check(string $path): void
    {
        $key = 'demo:post:' . client_ip();
        if (Throttle::tooMany($key, 1500, 3600)) {
            abort(429);
        }
        Throttle::hit($key, 3600);
        $why = self::refusal($path);
        if ($why === null) {
            return;
        }
        if (wants_json()) {
            json_out(['error' => 'demo', 'message' => $why], 403);
        }
        flash('error', $why);
        back();
    }

    // ---- Demo stores -----------------------------------------------------------------------

    /** The demo account: true for the account everyone trying the demo uses. */
    public static function isDemoUser(?array $u): bool
    {
        return $u !== null && strtolower((string) ($u['email'] ?? '')) === self::EMAIL;
    }

    /** The visitor's demo store (from their session), or 0. */
    public static function storeId(): int
    {
        session_start_once();
        return (int) ($_SESSION['demo_store'] ?? 0);
    }

    /** When a demo store is removed (a timestamp), or 0 for a store that isn't a demo store. */
    public static function until(array $store): int
    {
        $s = is_array($store['settings'] ?? null) ? $store['settings'] : (json_decode((string) ($store['settings'] ?? ''), true) ?: []);
        return (int) ($s['demo_until'] ?? 0);
    }

    /** True while a demo store exists and its time isn't over. */
    public static function alive(int $id): bool
    {
        if ($id <= 0) {
            return false;
        }
        $s = Db::one('SELECT id, settings FROM stores WHERE id = ? AND deleted_at IS NULL', [$id]);
        return $s && self::until($s) > time();
    }

    /** Every demo store: [id => removal time]. */
    public static function stores(): array
    {
        $out = [];
        foreach (Db::all("SELECT id, settings FROM stores WHERE settings LIKE '%\"demo\\_until\"%'") as $s) {
            if ($u = self::until($s)) {
                $out[(int) $s['id']] = $u;
            }
        }
        return $out;
    }

    /**
     * "Open my demo store": the visitor's own store (a new one, or theirs if it's still running), signed in.
     * Throws with a message for people when there are too many.
     */
    public static function start(): int
    {
        $have = self::storeId();
        if ($have && self::alive($have) && Auth::user()) {
            return $have;
        }
        $key = 'demo:new:' . client_ip();
        if (Throttle::tooMany($key, 6, 3600)) {
            throw new \RuntimeException('You\'ve opened a few demo stores in the last hour. Try again a little later.');
        }
        self::sweep(5);
        if (count(self::stores()) >= self::limit()) {
            throw new \RuntimeException('The demo is busy right now. Try again in a few minutes.');
        }
        Throttle::hit($key, 3600);
        $id = self::build(time() + self::minutes() * 60);
        Auth::login(self::user());
        $_SESSION['demo_store'] = $id;
        $_SESSION['store_id'] = $id;
        unset($_SESSION['demo_over']);
        return $id;
    }

    /** The demo account (made the first time). Its password is random and never used: the demo button signs in. */
    public static function user(): array
    {
        $u = Db::one('SELECT * FROM users WHERE email = ?', [self::EMAIL]);
        if (!$u) {
            Db::insert('users', ['name' => 'Demo owner', 'email' => self::EMAIL, 'password' => password_hash(token(24), PASSWORD_DEFAULT), 'role' => 'owner', 'created_at' => now()]);
            $u = Db::one('SELECT * FROM users WHERE email = ?', [self::EMAIL]);
        }
        return $u;
    }

    /**
     * Build a demo store from the kit: products, pictures, discount codes, four flows (published) and a month of
     * sales, sign-ups and ad spend. $until: when it's removed (0: never, for the showcase store). $into: fill an
     * existing store instead of making one. Returns the store id.
     */
    public static function build(int $until, ?int $into = null): int
    {
        $kit = require ROOT . '/demo/kit.php';
        $k = $kit['store'];
        if ($into) {
            $sid = $into;
            Db::update('stores', ['theme' => json_encode(Theme::merge($k['theme'])), 'updated_at' => now()], 'id = ?', [$sid]);
        } else {
            do {
                $code = substr(strtolower((string) preg_replace('/[^a-z0-9]/i', '', token(9))), 0, 6);
            } while (strlen($code) < 6 || Db::value('SELECT id FROM stores WHERE slug = ? OR prefix = ?', ['demo-' . $code, 'try-' . $code]));
            $sid = Db::insert('stores', ['name' => $k['name'], 'slug' => 'demo-' . $code, 'prefix' => 'try-' . $code, 'currency' => $k['currency'], 'locale' => $k['locale'],
                'country' => $k['country'], 'timezone' => $k['timezone'], 'email' => $k['email'], 'phone' => $k['phone'], 'theme' => json_encode(Theme::merge($k['theme'])),
                'settings' => json_encode($k['settings'] + ['demo_until' => $until]), 'next_order' => 1001, 'created_at' => now(), 'updated_at' => now()]);
        }
        $store = Db::one('SELECT * FROM stores WHERE id = ?', [$sid]);
        $store['settings'] = json_decode((string) $store['settings'], true) ?: [];
        $pics = self::pictures($sid, $kit['pictures']);
        $fill = function (mixed $v) use (&$fill, $pics, &$products): mixed {
            if (is_array($v)) {
                return array_map($fill, $v);
            }
            if (is_string($v) && preg_match('/^pic:(\w+)$/', $v, $m)) {
                return $pics[$m[1]] ?? '';
            }
            if (is_string($v) && preg_match('/^@(\w+)$/', $v, $m)) {
                return $products[$m[1]] ?? null;
            }
            return $v;
        };
        $products = [];
        $ids = Db::tx(function () use ($kit, $sid, $store, $fill, &$products) {
            foreach ($kit['products'] as $key => $p) {
                $products[$key] = Db::insert('products', $fill($p) + ['store_id' => $sid, 'active' => 1, 'created_at' => now(), 'updated_at' => now()]);
            }
            foreach ($kit['coupons'] as $c) {
                Db::insert('coupons', $c + ['store_id' => $sid, 'used' => 0, 'active' => 1, 'created_at' => now()]);
            }
            $ids = ['products' => $products, 'flows' => [], 'steps' => []];
            foreach ($kit['flows'] as $fk => $f) {
                $prod = $f['product'] ? Db::one('SELECT * FROM products WHERE id = ?', [$products[$f['product']]]) : null;
                $fid = Flow::create($store, $f['name'], $f['template'], $prod);
                $ids['flows'][$fk] = $fid;
                foreach (Db::all('SELECT * FROM steps WHERE flow_id = ? ORDER BY position', [$fid]) as $s) {
                    $def = $f['steps'][$s['kind']] ?? null;
                    if (!$def) {
                        continue;
                    }
                    $settings = array_replace(json_decode((string) $s['settings'], true) ?: [], $fill($def['settings'] ?? []));
                    Db::update('steps', ['slug' => $def['slug'], 'settings' => $settings], 'id = ?', [$s['id']]);
                    $doc = json_encode($fill($def['doc']), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                    Db::run('UPDATE variants SET doc = ?, published_doc = ?, published_at = ? WHERE step_id = ?', [$doc, $doc, now(), $s['id']]);
                    $ids['steps'][$fk][$s['kind']] = (int) $s['id'];
                    if (isset($def['b'])) {
                        // The split test: version B gets half the visitors.
                        Db::run('UPDATE variants SET weight = 50 WHERE step_id = ?', [$s['id']]);
                        $docB = json_encode($fill($def['b']), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                        Db::insert('variants', ['step_id' => $s['id'], 'name' => 'B', 'weight' => 50, 'active' => 1, 'doc' => $docB, 'published_doc' => $docB, 'published_at' => now(),
                            'created_at' => now(), 'updated_at' => now()]);
                    }
                }
                foreach ($f['add'] ?? [] as $i => $a) {
                    $flow = Db::one('SELECT * FROM flows WHERE id = ?', [$fid]);
                    $pos = (int) Db::value('SELECT COUNT(*) FROM steps WHERE flow_id = ? AND deleted_at IS NULL', [$fid]);
                    $stepId = Flow::addStep($flow, $a['kind'], $pos, $store);
                    Db::update('steps', ['name' => $a['name'], 'slug' => $a['slug'], 'settings' => $fill($a['settings'] ?? [])], 'id = ?', [$stepId]);
                    $doc = json_encode($fill($a['doc']), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                    Db::run('UPDATE variants SET doc = ?, published_doc = ?, published_at = ? WHERE step_id = ?', [$doc, $doc, now(), $stepId]);
                    $ids['steps'][$fk]['add' . $i] = $stepId;
                }
                Db::update('flows', ['status' => 'live', 'updated_at' => now()], 'id = ?', [$fid]);
            }
            return $ids;
        });
        Db::tx(fn() => self::history($sid, $ids));
        Publisher::store($sid);
        return $sid;
    }

    /** Copy the kit's pictures into the store's media folder. Returns [key => path]. */
    private static function pictures(int $sid, array $names): array
    {
        $out = [];
        $dir = (self::$media ?? ROOT . '/public/media') . '/' . $sid;
        foreach ($names as $key => $name) {
            $src = ROOT . '/demo/pictures/' . $name;
            if (!is_file($src . '-960.webp')) {
                continue;
            }
            if (!is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }
            $sizes = [];
            foreach ([480, 960] as $w) {
                if (is_file("$src-$w.webp") && @copy("$src-$w.webp", "$dir/$name-$w.webp")) {
                    $sizes[] = $w;
                }
            }
            if (!in_array(960, $sizes, true)) {
                continue;
            }
            $path = "$sid/$name-960.webp";
            Db::insert('uploads', ['store_id' => $sid, 'path' => $path, 'mime' => 'image/webp', 'width' => 960, 'height' => 960, 'bytes' => (int) filesize("$dir/$name-960.webp"),
                'sizes' => implode(',', $sizes), 'alt' => '', 'created_at' => now()]);
            $out[$key] = $path;
        }
        return $out;
    }

    /**
     * A month of believable activity: visits to every page, orders with upsells and downsells, cash-on-delivery
     * orders being confirmed and shipped, members on free days and paying, sign-ups for the guide, ad spend per
     * campaign, affiliates and discount codes. Invented names and example.com emails.
     */
    private static function history(int $sid, array $ids, int $days = 30): void
    {
        mt_srand(20261205);
        $rnd = fn(float $a, float $b) => $a + (mt_rand() / mt_getrandmax()) * ($b - $a);
        $pick = fn(array $xs) => $xs[mt_rand(0, count($xs) - 1)];
        $chance = fn(float $pct) => mt_rand(1, 10000) <= $pct * 100;
        $weighted = function (array $w) {
            $r = mt_rand() / mt_getrandmax() * array_sum($w);
            foreach ($w as $k => $v) {
                if (($r -= $v) <= 0) {
                    return $k;
                }
            }
            return array_key_last($w);
        };
        $P = $ids['products'];
        $price = [];
        foreach (Db::all('SELECT id, name, price_minor FROM products WHERE store_id = ?', [$sid]) as $p) {
            $price[(int) $p['id']] = $p;
        }
        $S = $ids['steps'];
        $variants = [];
        foreach (Db::all('SELECT v.id, v.step_id FROM variants v JOIN steps s ON s.id = v.step_id WHERE s.store_id = ? ORDER BY v.id', [$sid]) as $v) {
            $variants[(int) $v['step_id']][] = (int) $v['id'];
        }
        $tz = new \DateTimeZone('Asia/Kuala_Lumpur');
        $utc = new \DateTimeZone('UTC');
        $now = new \DateTimeImmutable('now', $utc);
        $fmt = fn(\DateTimeImmutable $d) => $d->setTimezone($utc)->format('Y-m-d H:i:s');

        $first = ['Nur Aisyah', 'Siti Aminah', 'Farah', 'Nurul Izzah', 'Aina', 'Hana', 'Amira', 'Syafiqah', 'Liyana', 'Balqis', 'Zulaikha', 'Sofea', 'Alya', 'Yasmin', 'Iman', 'Nadia',
            'Mei Ling', 'Jia Hui', 'Wei Ting', 'Xin Yi', 'Rachel', 'Michelle', 'Joanne', 'Priya', 'Kavitha', 'Divya', 'Shalini', 'Revathi', 'Hafiz', 'Arif', 'Daniel', 'Jason'];
        $last = ['Rahman', 'Ismail', 'Abdullah', 'Hassan', 'Yusof', 'Zainal', 'Ibrahim', 'Aziz', 'Tan', 'Lim', 'Wong', 'Lee', 'Chong', 'Ng', 'Nair', 'Raj', 'Pillai', 'Menon'];
        $places = [['Shah Alam', 'Selangor', '40150'], ['Petaling Jaya', 'Selangor', '47301'], ['Kuala Lumpur', 'W.P. Kuala Lumpur', '50450'], ['Johor Bahru', 'Johor', '80100'],
            ['George Town', 'Pulau Pinang', '10200'], ['Ipoh', 'Perak', '30450'], ['Kota Bharu', 'Kelantan', '15000'], ['Kuching', 'Sarawak', '93100'], ['Kota Kinabalu', 'Sabah', '88000'],
            ['Seremban', 'Negeri Sembilan', '70200'], ['Melaka', 'Melaka', '75000'], ['Kuantan', 'Pahang', '25000'], ['Bangi', 'Selangor', '43650']];
        $streets = ['Jalan Mawar', 'Jalan Kenanga', 'Jalan Melati', 'Lorong Cempaka', 'Jalan Bunga Raya', 'Jalan Seri Putra', 'Jalan Damai', 'Persiaran Indah'];
        // Campaigns: utm_campaign tags that match the ad spend below, so Ads shows ROAS per campaign.
        $camps = ['facebook' => ['glow-serum-launch' => 62, 'retarget-7d' => 38], 'tiktok' => ['spark-creator-aina' => 100], 'google' => ['brand-search' => 100]];
        $creative = ['glow-serum-launch' => ['ugc-video-3', 'before-after-1', 'carousel-reviews'], 'retarget-7d' => ['offer-ends', 'reviews-video'],
            'spark-creator-aina' => ['creator-unbox', 'routine-30s'], 'brand-search' => ['glow-serum']];
        // Each campaign's id (utm_id={{campaign.id}} in the ad's link) and its name in the ad platform.
        $campaign = ['glow-serum-launch' => ['120214837100101', 'Glow Serum launch · Video'], 'retarget-7d' => ['120214837100102', 'Retarget 7 days'],
            'spark-creator-aina' => ['1783250000201', 'Spark · creator Aina'], 'brand-search' => ['21038000301', 'Brand search']];

        $customers = [];
        $customer = function (string $email, string $name, string $phone, array $touch, string $tags, \DateTimeImmutable $at) use (&$customers, $sid, $fmt): int {
            if (!isset($customers[$email])) {
                $customers[$email] = Db::insert('customers', ['store_id' => $sid, 'email' => $email, 'name' => $name, 'phone' => $phone, 'country' => 'MY', 'tags' => $tags,
                    'total_minor' => 0, 'orders_count' => 0, 'first_touch' => $touch ?: null, 'created_at' => $fmt($at), 'updated_at' => $fmt($at)]);
            }
            return $customers[$email];
        };
        $person = function () use ($pick, $first, $last) {
            $f = $pick($first);
            $l = $pick($last);
            $email = strtolower((string) preg_replace('/[^a-z]+/i', '.', $f)) . '.' . strtolower($l) . mt_rand(1, 99) . '@example.com';
            return [$f . ' ' . $l, $email, '+601' . mt_rand(1, 9) . mt_rand(1000000, 9999999)];
        };
        $touch = function () use ($weighted, $pick, $camps, $creative, $campaign) {
            $src = $weighted(['facebook' => 58, 'tiktok' => 26, 'google' => 9, '' => 7]);
            if ($src === '') {
                return [];
            }
            $cmp = $weighted($camps[$src]);
            $t = ['src' => $src, 'med' => $src === 'google' ? 'cpc' : 'paid_social', 'cmp' => $cmp, 'cid' => $campaign[$cmp][0], 'cnt' => $pick($creative[$cmp])];
            $t[$src === 'facebook' ? 'fbc' : ($src === 'tiktok' ? 'ttclid' : 'gclid')] = substr(bin2hex(random_bytes(12)), 0, 24);
            return $t;
        };
        $stats = [];
        $stat = function (int $stepId, int $variantIdx, string $day, int $uniques, int $conv = 0, int $rev = 0) use (&$stats, $variants, $rnd) {
            $v = $variants[$stepId][$variantIdx] ?? $variants[$stepId][0] ?? 0;
            if ($v && $uniques > 0) {
                $stats[] = [$v, $stepId, $day, (int) round($uniques * $rnd(1.08, 1.2)), $uniques, $conv, $rev];
            }
        };
        $affiliates = [];
        foreach ([['aina', 'Aina Beauty', 10], ['mira', 'Mira Skin Diary', 10], ['farah', 'Farah Reviews', 12]] as [$code, $name, $rate]) {
            $affiliates[] = ['id' => Db::insert('affiliates', ['store_id' => $sid, 'code' => $code, 'name' => $name, 'email' => $code . '@example.com', 'status' => 'active',
                'rate_kind' => 'percent', 'rate' => $rate, 'token' => token(32), 'promote' => 'Instagram and TikTok', 'payout' => 'Bank transfer', 'created_at' => $fmt($now->modify('-40 days')),
                'updated_at' => $fmt($now->modify('-40 days'))]), 'rate' => $rate];
        }
        $affClicks = [];
        $coupons = 0;
        $orders = [];
        $number = 900000; // in the order they're made; numbered by time at the end

        // One order, with its items and payment. $items: [[productId, kind, stepId, qty]].
        $order = function (int $flowId, ?int $checkoutStep, array $items, string $method, \DateTimeImmutable $at, array $opts = []) use (
            &$orders, &$number, $sid, $price, $person, $touch, $customer, $fmt, $now, $pick, $places, $streets, $chance
        ): array {
            [$name, $email, $phone] = $opts['who'] ?? $person();
            $att = $opts['att'] ?? $touch();
            $sub = 0;
            foreach ($items as $it) {
                $sub += ($it[4] ?? $price[$it[0]]['price_minor']) * $it[3];
            }
            $discount = !empty($opts['coupon']) ? (int) round($sub * 0.1) : 0;
            $ship = $opts['ship'] ?? ($sub - $discount >= 10000 ? 0 : 800);
            $total = $sub - $discount + $ship;
            $ageH = ($now->getTimestamp() - $at->getTimestamp()) / 3600;
            $paidAt = null;
            $fulfil = 'unfulfilled';
            $tracking = '';
            $confirmed = null;
            if ($method === 'cod') {
                $status = 'awaiting';
                if ($ageH > 3 && !$chance(8)) {
                    $confirmed = $at->modify('+' . mt_rand(20, 170) . ' minutes');
                }
                if ($ageH > 3 && !$confirmed && $ageH > 30) {
                    $status = 'cancelled';
                }
                if ($confirmed && $ageH > 26) {
                    $fulfil = 'fulfilled';
                    $tracking = $pick(['JNT', 'NLMY', 'ERC', 'SPX']) . mt_rand(100000000, 999999999);
                    $status = 'fulfilled';
                    if ($ageH > 96) {
                        if ($chance(6)) {
                            $status = 'returned';
                        } else {
                            $status = 'paid';
                            $paidAt = $at->modify('+' . mt_rand(60, 90) . ' hours');
                        }
                    }
                }
            } elseif ($method === 'bank-transfer') {
                $status = $ageH > 18 ? 'paid' : 'awaiting';
                if ($status === 'paid') {
                    $paidAt = $at->modify('+' . mt_rand(1, 14) . ' hours');
                }
            } elseif ($method === 'free') {
                $status = 'paid';
                $paidAt = $at;
            } else {
                $status = $chance(7) ? ($ageH > 24 ? 'abandoned' : 'pending') : 'paid';
                if ($status === 'paid') {
                    $paidAt = $at->modify('+' . mt_rand(40, 200) . ' seconds');
                }
            }
            if ($status === 'paid' && $method !== 'cod' && $method !== 'free' && empty($opts['digital']) && $ageH > 30) {
                $fulfil = 'fulfilled';
                $tracking = $pick(['JNT', 'NLMY', 'ERC', 'SPX']) . mt_rand(100000000, 999999999);
            }
            if (!empty($opts['digital']) && $status === 'paid') {
                $fulfil = 'fulfilled';
            }
            $paid = $paidAt ? $total : 0;
            [$city, $state, $pc] = $pick($places);
            $addr = empty($opts['digital']) ? ['line1' => 'No. ' . mt_rand(2, 88) . ', ' . $pick($streets) . ' ' . mt_rand(1, 12), 'line2' => '', 'postcode' => $pc, 'city' => $city, 'state' => $state, 'country' => 'MY'] : null;
            $cid = $customer($email, $name, $phone, array_intersect_key($att, array_flip(['src', 'med', 'cmp', 'cnt'])), 'buyer', $at);
            $ts = $fmt($at);
            $oid = Db::insert('orders', ['store_id' => $sid, 'flow_id' => $flowId, 'number' => ++$number, 'token' => token(32), 'status' => $status, 'currency' => 'MYR',
                'subtotal_minor' => $sub, 'discount_minor' => $discount, 'shipping_minor' => $ship, 'tax_minor' => 0, 'total_minor' => $total, 'paid_minor' => $paid,
                'customer_id' => $cid, 'subscription_id' => $opts['subscription'] ?? null, 'email' => $email, 'name' => $name, 'phone' => $phone, 'phone_key' => Orders::phoneKey($phone),
                'address' => $addr, 'payment_method' => $method, 'coupon' => !empty($opts['coupon']) ? 'GLOW10' : '', 'attribution' => $att + ['t' => $at->getTimestamp()],
                'ip' => '', 'user_agent' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X)', 'fulfillment' => $fulfil, 'tracking' => $tracking,
                'checkout_step_id' => $checkoutStep, 'created_at' => $ts, 'updated_at' => $ts, 'paid_at' => $paidAt ? $fmt($paidAt) : null,
                'confirmed_at' => $confirmed ? $fmt($confirmed) : null, 'confirmed_by' => $confirmed ? 'buyer' : '']);
            $pid = Db::insert('payments', ['order_id' => $oid, 'gateway' => $method, 'kind' => $opts['kind'] ?? 'initial', 'reference' => $method === 'chip' ? 'chip_' . bin2hex(random_bytes(6)) : null,
                'amount_minor' => $total, 'currency' => 'MYR', 'status' => $paid ? 'paid' : ($status === 'cancelled' || $status === 'abandoned' ? 'failed' : 'pending'),
                'created_at' => $ts, 'updated_at' => $ts, 'paid_at' => $paidAt ? $fmt($paidAt) : null]);
            $itemIds = [];
            foreach ($items as $it) {
                $unit = $it[4] ?? $price[$it[0]]['price_minor'];
                $itemIds[] = Db::insert('order_items', ['order_id' => $oid, 'product_id' => $it[0], 'step_id' => $it[2], 'kind' => $it[1], 'name' => $price[$it[0]]['name'], 'qty' => $it[3],
                    'unit_minor' => $unit, 'total_minor' => $unit * $it[3], 'payment_id' => $pid, 'created_at' => $ts]);
            }
            if (in_array($status, ['paid', 'awaiting', 'fulfilled'], true)) {
                Db::run('UPDATE customers SET total_minor = total_minor + ?, orders_count = orders_count + 1, last_order_at = ? WHERE id = ?', [$total, $ts, $cid]);
            }
            $orders[] = $oid;
            return ['id' => $oid, 'status' => $status, 'total' => $total, 'paid' => (bool) $paidAt, 'customer' => $cid, 'items' => $itemIds, 'at' => $at];
        };
        $times = function (\DateTimeImmutable $day, int $n) use ($weighted, $now, $utc) {
            $out = [];
            for ($k = 0; $k < $n; $k++) {
                $hour = $weighted([8 => 2, 9 => 3, 10 => 4, 11 => 4, 12 => 6, 13 => 6, 14 => 4, 15 => 4, 16 => 4, 17 => 4, 18 => 5, 19 => 6, 20 => 9, 21 => 11, 22 => 10, 23 => 6]);
                $at = $day->setTime($hour, mt_rand(0, 59), mt_rand(0, 59));
                if ($at < $now->modify('-4 minutes')) {
                    $out[] = $at->setTimezone($utc);
                }
            }
            sort($out);
            return $out;
        };

        $L = $S['launch'];
        $C = $S['cod'];
        $M = $S['club'];
        $G = $S['lead'];
        for ($i = $days - 1; $i >= 0; $i--) {
            $day = (new \DateTimeImmutable('today', $tz))->modify("-$i days");
            $d = $day->format('Y-m-d');
            $grow = ($days - 1 - $i) / $days;
            $wk = (int) $day->format('N') >= 5 ? 1.15 : 1.0;
            $share = 1.0;
            if ($i === 0) {
                $local = $now->setTimezone($tz);
                $share = max(0.05, min(1.0, ((int) $local->format('G') * 60 + (int) $local->format('i')) / 1440 * 1.12));
            }

            // The launch: two versions of the sales page, B sells a little better.
            $u = (int) round((230 + 120 * $grow) * $wk * $rnd(0.9, 1.1) * $share);
            $uA = intdiv($u, 2);
            $uB = $u - $uA;
            $n = (int) round($uA * $rnd(0.031, 0.04)) + (int) round($uB * $rnd(0.039, 0.05));
            $soldA = $soldB = $revA = $revB = 0;
            $up = $upRev = $downViews = $down = $downRev = $placed = $rev = 0;
            foreach ($times($day, $n) as $k => $at) {
                $isB = $k % 9 >= 4; // about 5 in 9 orders from B
                $items = [[$P['serum'], 'main', $L['checkout'], $weighted([1 => 72, 2 => 22, 3 => 6])]];
                if ($chance(17)) {
                    $items[] = [$P['gift'], 'bump', $L['checkout'], 1];
                }
                if ($chance(31)) {
                    $items[] = [$P['mask'], 'upsell', $L['upsell'], 1];
                    $up++;
                    $upRev += 2900;
                } else {
                    $downViews++;
                    if ($chance(21)) {
                        $items[] = [$P['travel'], 'downsell', $L['downsell'], 1];
                        $down++;
                        $downRev += 1900;
                    }
                }
                $method = $weighted(['chip' => 48, 'cod' => 37, 'bank-transfer' => 15]);
                $coupon = $chance(9);
                $o = $order($ids['flows']['launch'], $L['checkout'], $items, $method, $at, ['coupon' => $coupon]);
                if ($o['status'] === 'abandoned' || $o['status'] === 'pending') {
                    continue;
                }
                $coupons += (int) $coupon;
                $placed++;
                $rev += $o['total'];
                if ($isB) {
                    $soldB++;
                    $revB += $o['total'];
                } else {
                    $soldA++;
                    $revA += $o['total'];
                }
                // About 1 in 16 orders came through an affiliate's link.
                if ($chance(6.5) && $o['status'] !== 'cancelled') {
                    $a = $affiliates[mt_rand(0, count($affiliates) - 1)];
                    $ageD = ($now->getTimestamp() - $at->getTimestamp()) / 86400;
                    $st = $o['status'] === 'returned' ? 'void' : ($ageD > 21 ? 'paid' : ($ageD > 14 && $o['paid'] ? 'approved' : 'pending'));
                    Db::insert('affiliate_commissions', ['affiliate_id' => $a['id'], 'store_id' => $sid, 'order_id' => $o['id'], 'base_minor' => $o['total'],
                        'amount_minor' => (int) round($o['total'] * $a['rate'] / 100), 'currency' => 'MYR', 'status' => $st, 'reason' => $st === 'void' ? 'Parcel returned' : '',
                        'created_at' => $fmt($at), 'updated_at' => $fmt($at)]);
                }
            }
            $stat($L['sales'], 0, $d, $uA, $soldA, $revA);
            $stat($L['sales'], 1, $d, $uB, $soldB, $revB);
            $stat($L['checkout'], 0, $d, (int) round($placed / $rnd(0.4, 0.48)), $placed, $rev);
            $stat($L['upsell'], 0, $d, $placed, $up, $upRev);
            $stat($L['downsell'], 0, $d, $downViews, $down, $downRev);
            $stat($L['thankyou'], 0, $d, $placed);
            foreach ($affiliates as $j => $a) {
                $c = (int) round([34, 21, 15][$j] * $rnd(0.7, 1.3) * $share);
                $affClicks[] = [$a['id'], $d, $c, (int) round($c * 0.82)];
            }

            // The cash-on-delivery order form.
            $u = (int) round((70 + 40 * $grow) * $wk * $rnd(0.85, 1.15) * $share);
            $placed = $rev = 0;
            foreach ($times($day, (int) round($u * $rnd(0.05, 0.07))) as $at) {
                $items = [[$chance(80) ? $P['serum'] : $P['travel'], 'main', $C['checkout'], $weighted([1 => 80, 2 => 20])]];
                if ($chance(22)) {
                    $items[] = [$P['mask'], 'bump', $C['checkout'], 1];
                }
                $o = $order($ids['flows']['cod'], $C['checkout'], $items, $chance(84) ? 'cod' : 'bank-transfer', $at);
                $placed++;
                $rev += $o['total'];
            }
            $stat($C['checkout'], 0, $d, $u, $placed, $rev);
            $stat($C['thankyou'], 0, $d, $placed);

            // Glow Club: 7 free days, then RM 19 a month.
            $u = (int) round((40 + 25 * $grow) * $wk * $rnd(0.85, 1.15) * $share);
            $joins = 0;
            foreach ($times($day, (int) round($u * $rnd(0.025, 0.045))) as $at) {
                $joins++;
                $who = $person();
                $o = $order($ids['flows']['club'], $M['checkout'], [[$P['club'], 'main', $M['checkout'], 1, 0]], 'free', $at, ['who' => $who, 'digital' => true, 'ship' => 0]);
                $ageD = ($now->getTimestamp() - $at->getTimestamp()) / 86400;
                $trialEnd = $at->modify('+7 days');
                $row = ['store_id' => $sid, 'customer_id' => $o['customer'], 'product_id' => $P['club'], 'order_id' => $o['id'], 'order_item_id' => $o['items'][0], 'token' => token(32),
                    'status' => 'trial', 'name' => 'Glow Club', 'qty' => 1, 'amount_minor' => 1900, 'currency' => 'MYR', 'every_n' => 1, 'every_unit' => 'month',
                    'payments_total' => 0, 'payments_made' => 0, 'gateway' => 'chip', 'started_at' => $fmt($at), 'anchor_day' => (int) $trialEnd->setTimezone($utc)->format('j'),
                    'period_end' => $fmt($trialEnd), 'next_at' => $fmt($trialEnd->modify('-3 days')), 'created_at' => $fmt($at), 'updated_at' => $fmt($at)];
                $subId = Db::insert('subscriptions', $row);
                Db::update('orders', ['subscription_id' => $subId], 'id = ?', [$o['id']]);
                if ($ageD <= 7) {
                    if ($chance(12)) {
                        Db::update('subscriptions', ['cancel_at' => $fmt($trialEnd), 'cancelled_by' => 'buyer'], 'id = ?', [$subId]);
                    }
                    continue;
                }
                if ($chance(14)) {
                    // Cancelled during the free days: it ended when they were over.
                    Db::update('subscriptions', ['status' => 'cancelled', 'cancel_at' => $fmt($trialEnd), 'cancelled_at' => $fmt($at->modify('+3 days')), 'cancelled_by' => 'buyer',
                        'ended_at' => $fmt($trialEnd), 'next_at' => null], 'id = ?', [$subId]);
                    continue;
                }
                // The first payment, when the free days ended.
                $late = $chance(9);
                $r = $order($ids['flows']['club'], null, [[$P['club'], 'main', null, 1, 1900]], $late ? 'chip' : $weighted(['chip' => 70, 'bank-transfer' => 30]),
                    $trialEnd, ['who' => $who, 'att' => [], 'digital' => true, 'ship' => 0, 'subscription' => $subId]);
                if ($late || !$r['paid']) {
                    Db::update('orders', ['status' => 'awaiting', 'paid_minor' => 0, 'paid_at' => null], 'id = ?', [$r['id']]);
                    Db::update('subscriptions', ['status' => 'past_due', 'renewal_order_id' => $r['id'], 'attempts' => 1, 'last_error' => 'The card was declined.',
                        'next_at' => $fmt($now->modify('+1 day'))], 'id = ?', [$subId]);
                    continue;
                }
                $end = Subscriptions::add($fmt($trialEnd), 1, 'month', (int) $row['anchor_day']);
                Db::update('subscriptions', ['status' => 'active', 'payments_made' => 1, 'period_end' => $end, 'next_at' => $end,
                    'cancel_at' => $chance(10) ? $end : null], 'id = ?', [$subId]);
            }
            $stat($M['sales'], 0, $d, $u, $joins);
            $stat($M['checkout'], 0, $d, (int) round($joins / $rnd(0.5, 0.62)), $joins);
            $stat($M['thankyou'], 0, $d, $joins);

            // The free guide: sign-ups become contacts.
            $u = (int) round((60 + 30 * $grow) * $wk * $rnd(0.85, 1.15) * $share);
            $signed = 0;
            foreach ($times($day, (int) round($u * $rnd(0.2, 0.3))) as $at) {
                $signed++;
                [$name, $email, $phone] = $person();
                $cid = $customer($email, $name, $chance(50) ? $phone : '', array_intersect_key($touch(), array_flip(['src', 'med', 'cmp', 'cnt'])), 'guide,lead', $at);
                Db::insert('contact_events', ['customer_id' => $cid, 'kind' => 'optin', 'data' => ['step' => $G['optin'], 'flow' => $ids['flows']['lead']], 'created_at' => $fmt($at)]);
            }
            $stat($G['optin'], 0, $d, $u, $signed);
            $stat($G['thankyou'], 0, $d, $signed);

            // What each campaign cost that day.
            foreach ([['meta', 'glow-serum-launch', 21000, 26000], ['meta', 'retarget-7d', 4000, 6500], ['tiktok', 'spark-creator-aina', 9000, 13500], ['google', 'brand-search', 1800, 3200]] as [$plat, $tag, $lo, $hi]) {
                $spend = (int) round(mt_rand($lo, $hi) * $wk * $share);
                [$cid, $name] = $campaign[$tag];
                Db::insert('ad_spend', ['store_id' => $sid, 'platform' => $plat, 'account' => 'demo', 'campaign_key' => $cid, 'campaign_id' => $cid, 'campaign_name' => $name,
                    'day' => $d, 'spend_minor' => $spend, 'currency' => 'MYR', 'impressions' => (int) ($spend * $rnd(1.6, 2.4)), 'clicks' => (int) ($spend * $rnd(0.012, 0.02)),
                    'source' => 'import', 'imported_at' => now()]);
            }
        }
        foreach (array_chunk($stats, 200) as $chunk) {
            Db::run('INSERT INTO stats_daily (variant_id, step_id, day, views, uniques, conversions, revenue_minor) VALUES ' . implode(',', array_fill(0, count($chunk), '(?,?,?,?,?,?,?)'))
                . ' ON DUPLICATE KEY UPDATE views = views + VALUES(views), uniques = uniques + VALUES(uniques), conversions = conversions + VALUES(conversions), revenue_minor = revenue_minor + VALUES(revenue_minor)',
                array_merge(...$chunk));
        }
        foreach (array_chunk($affClicks, 200) as $chunk) {
            Db::run('INSERT IGNORE INTO affiliate_clicks (affiliate_id, day, clicks, visitors) VALUES ' . implode(',', array_fill(0, count($chunk), '(?,?,?,?)')), array_merge(...$chunk));
        }
        Db::run('UPDATE coupons SET used = ? WHERE store_id = ? AND code = ?', [$coupons, $sid, 'GLOW10']);
        // Order numbers in the order the orders came in.
        Db::run('SET @n := 1000');
        Db::run('UPDATE orders SET number = (@n := @n + 1) WHERE store_id = ? ORDER BY created_at, id', [$sid]);
        Db::run('UPDATE stores SET next_order = (SELECT COALESCE(MAX(number), 1000) + 1 FROM orders WHERE store_id = ?) WHERE id = ?', [$sid, $sid]);
    }

    // ---- Removing them -----------------------------------------------------------------------

    /** Which rows of a table without store_id belong to a store, by the id column that points to their parent. */
    private const PARENTS = [ // the owning parent first: an order item goes with its order, not its page
        'order_id' => 'SELECT id FROM orders WHERE store_id = ?',
        'customer_id' => 'SELECT id FROM customers WHERE store_id = ?',
        'affiliate_id' => 'SELECT id FROM affiliates WHERE store_id = ?',
        'webhook_id' => 'SELECT id FROM webhooks WHERE store_id = ?',
        'subscription_id' => 'SELECT id FROM subscriptions WHERE store_id = ?',
        'variant_id' => 'SELECT v.id FROM variants v JOIN steps s ON s.id = v.step_id WHERE s.store_id = ?',
        'step_id' => 'SELECT id FROM steps WHERE store_id = ?',
        'flow_id' => 'SELECT id FROM flows WHERE store_id = ?',
        'product_id' => 'SELECT id FROM products WHERE store_id = ?',
    ];

    /** Remove a demo store for good: every row of it in every table (modules' too), its pages and pictures. */
    public static function purge(int $sid): void
    {
        $store = Db::one('SELECT id, settings FROM stores WHERE id = ?', [$sid]);
        if (!$store || !self::until($store)) {
            return; // only demo stores are ever removed this way
        }
        $cols = [];
        foreach (Db::all('SELECT table_name t, column_name c FROM information_schema.columns WHERE table_schema = DATABASE()') as $r) {
            $cols[strtolower((string) ($r['t'] ?? $r['TABLE_NAME'] ?? ''))][] = strtolower((string) ($r['c'] ?? $r['COLUMN_NAME'] ?? ''));
        }
        $parents = array_map(fn($sql) => (string) preg_replace('/^SELECT (\w+\.)?id FROM (\w+).*/', '$2', $sql), self::PARENTS);
        Db::tx(function () use ($sid, $cols, $parents) {
            // First the rows that belong to the store through a parent (order items, variants, events...), children of
            // children before their parents (visits to a variant before the variant).
            $children = [];
            foreach ($cols as $t => $cs) {
                if ($t === 'stores' || in_array('store_id', $cs, true)) {
                    continue;
                }
                foreach (self::PARENTS as $col => $sql) {
                    if (in_array($col, $cs, true)) {
                        $children[$t] ??= [$col, $sql];
                    }
                }
            }
            uksort($children, fn($a, $b) => (int) in_array($a, $parents, true) <=> (int) in_array($b, $parents, true));
            foreach ($children as $t => [$col, $sql]) {
                Db::run("DELETE FROM `$t` WHERE `$col` IN (" . str_replace('?', (string) $sid, $sql) . ')');
            }
            foreach ($cols as $t => $cs) {
                if ($t !== 'stores' && in_array('store_id', $cs, true)) {
                    Db::run("DELETE FROM `$t` WHERE store_id = ?", [$sid]);
                }
            }
            Db::run('DELETE FROM stores WHERE id = ?', [$sid]);
        });
        foreach ([STORAGE . '/cache/pages/' . $sid, (self::$media ?? ROOT . '/public/media') . '/' . $sid] as $dir) {
            foreach (glob($dir . '/*') ?: [] as $f) {
                @unlink($f);
            }
            @rmdir($dir);
        }
        Publisher::map();
    }

    /** Remove the demo stores whose time is over (at most $max at a time). Returns how many. */
    public static function sweep(int $max = 100): int
    {
        $n = 0;
        foreach (self::stores() as $id => $until) {
            if ($until <= time() && $n < $max) {
                self::purge($id);
                $n++;
            }
        }
        if ($n) {
            // What the demo account did in removed stores is of no use to anyone.
            Db::run('DELETE FROM activity WHERE created_at < ? AND user_id IN (SELECT id FROM users WHERE email = ?)', [gmdate('Y-m-d H:i:s', time() - 86400), self::EMAIL]);
        }
        return $n;
    }

    /** Remove every demo store now. */
    public static function reset(): int
    {
        $n = 0;
        foreach (array_keys(self::stores()) as $id) {
            self::purge($id);
            $n++;
        }
        return $n;
    }

    /**
     * Ready the install for the public demo: the demo account; test payments, cash on delivery and bank transfer
     * on and every other payment method off; the modules worth trying on, and Backups, Webhooks and the API off.
     * The first store gets the demo kit too (when it has no flows yet), as pages anyone can open. Returns what it did.
     */
    public static function setup(): array
    {
        $did = [];
        self::user();
        $did[] = 'The demo account is ready (' . self::EMAIL . ').';
        Packages::forget();
        foreach (Packages::all() as $id => $p) {
            if ($p['type'] === 'payment') {
                $on = in_array($id, ['test-pay', 'cod', 'bank-transfer'], true);
                if ($on && $id === 'bank-transfer' && !Packages::settings($id)) {
                    Packages::saveSettings($id, ['bank' => 'Maybank', 'account_name' => 'Glow Lab Sdn Bhd', 'account_number' => '5123 4567 8901']);
                }
                Packages::setEnabled($id, $on);
            }
        }
        $did[] = 'Payments: test payments, cash on delivery and bank transfer on; every other method off.';
        Migrator::up();
        foreach (['coupons' => true, 'recovery' => true, 'affiliates' => true, 'adspend' => true, 'invoices' => true, 'backups' => false, 'webhooks' => false, 'api' => false] as $id => $on) {
            $p = Packages::get($id);
            if (!$p) {
                continue;
            }
            if ($on && !$p['enabled'] && ($m = Packages::module($id))) {
                Migrator::up();
                $m->enabled();
            }
            if (!$on && $p['enabled'] && ($m = Packages::module($id))) {
                $m->disabled();
            }
            Packages::setEnabled($id, $on);
        }
        Migrator::up();
        $did[] = 'Modules: discount codes, reminders, affiliates, ad spend and invoices on; backups, webhooks and the API off.';
        $first = Db::one('SELECT id FROM stores WHERE deleted_at IS NULL ORDER BY id LIMIT 1');
        if ($first && !self::until(Db::one('SELECT settings FROM stores WHERE id = ?', [$first['id']]) ?: []) && !Db::value('SELECT id FROM flows WHERE store_id = ? LIMIT 1', [$first['id']])) {
            self::build(0, (int) $first['id']);
            $did[] = 'The first store has the demo kit\'s pages now (open /glow-serum).';
        }
        PackageForm::republish();
        return $did;
    }
}
