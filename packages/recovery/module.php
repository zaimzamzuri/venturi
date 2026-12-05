<?php
// Unfinished order reminders. A buyer fills in the order form, goes to pay, and doesn't. After a
// while (an hour, by default) they get an email with a link to their order, ready to pay: one tap
// and it's theirs. A second email can follow a day later, with a discount code if the store wants.
// Buyers who left a phone number are listed in the panel too, each with a WhatsApp button and a
// message that carries the same link: the way to reach those who gave no email.
//
// Every word of the emails is in Settings › Wording, in the store's language. Nothing is sent once
// the order is paid, or when the buyer placed another order since.

declare(strict_types=1);

namespace Pkg\Recovery;

use Venturi\Checkout;
use Venturi\Countries;
use Venturi\Db;
use Venturi\Mailer;
use Venturi\Orders;
use Venturi\Packages;
use Venturi\Publisher;
use Venturi\Theme;
use Venturi\Words;

final class Module extends \Venturi\Module
{
    public function fields(): array
    {
        return [
            ['key' => 'email', 'label' => 'Send reminder emails', 'type' => 'toggle', 'default' => '1',
                'help' => 'To buyers who gave an email. Their words are in Settings › Wording › Emails, in the store\'s language.'],
            ['key' => 'first', 'label' => 'First email', 'type' => 'select', 'required' => true, 'default' => '60',
                'options' => ['20' => '20 minutes after they left', '60' => '1 hour after they left', '180' => '3 hours after they left', '720' => '12 hours after they left', '1440' => '1 day after they left']],
            ['key' => 'second', 'label' => 'Second email', 'type' => 'select', 'required' => true, 'default' => '1440',
                'options' => ['0' => 'None', '1440' => '1 day after the first', '2880' => '2 days after the first', '4320' => '3 days after the first']],
            ['key' => 'code', 'label' => 'Discount code to offer', 'type' => 'text', 'placeholder' => 'COMEBACK10',
                'help' => 'Optional: a code from Discount codes. The link in the email applies it, even on order forms that don\'t ask for codes. Leave it empty to offer none.'],
            ['key' => 'code_in', 'label' => 'Offer the code in', 'type' => 'select', 'required' => true, 'default' => 'last',
                'options' => ['last' => 'The last email only', 'all' => 'Every email']],
        ];
    }

    public function ready(): ?string
    {
        $store = PHP_SAPI === 'cli' ? null : current_store();
        $code = $store ? strtoupper(trim($this->setting('code', '', $store))) : '';
        if ($code === '') {
            return null;
        }
        if (!Packages::on('coupons')) {
            return 'Turn on Discount codes to offer ' . $code . ', or empty the code box.';
        }
        $c = Db::one('SELECT * FROM coupons WHERE store_id = ? AND code = ?', [$store['id'], $code]);
        if (!$c || !(int) $c['active'] || ($c['ends_at'] && $c['ends_at'] < now()) || ($c['max_uses'] !== null && (int) $c['used'] >= (int) $c['max_uses'])) {
            return 'The code ' . $code . ' isn\'t working in this store (missing, switched off, ended or used up): the emails go out without it.';
        }
        return null;
    }

    public function boot(): void
    {
        $this->on('checkout.started', function (array $order, array $store) {
            if ($order['status'] !== 'pending' || $order['email'] === '' || $this->setting('email', '1', $store) !== '1') {
                return;
            }
            $this->queue('remind', ['order_id' => (int) $order['id'], 'n' => 1], 60 * max(5, (int) $this->setting('first', '60', $store)), 3);
        });
        $this->handle('remind', fn(array $p) => $this->remind((int) ($p['order_id'] ?? 0), (int) ($p['n'] ?? 1)));
        $this->post('/studio/modules/recovery/whatsapp/{id}', fn(string $id) => $this->whatsapp((int) $id), ['auth']);
        $this->on('daily', fn() => Db::run('DELETE FROM recovery_sends WHERE sent_at < ?', [gmdate('Y-m-d H:i:s', time() - 400 * 86400)]));
    }

    // ---- The emails ------------------------------------------------------------------------------

    /** Send reminder $n (1 or 2) about an order, unless it was paid or the buyer ordered again since. */
    public function remind(int $orderId, int $n): void
    {
        $o = Orders::find($orderId);
        if (!$o || !in_array($o['status'], Orders::UNFINISHED, true) || $o['email'] === '') {
            return;
        }
        $store = Publisher::loadStore((int) $o['store_id']);
        if (!$store || $this->setting('email', '1', $store) !== '1') {
            return;
        }
        if (Db::value("SELECT id FROM recovery_sends WHERE order_id = ? AND n = ? AND channel = 'email'", [$orderId, $n])) {
            return;
        }
        if (Db::value("SELECT id FROM orders WHERE store_id = ? AND id <> ? AND email = ? AND created_at >= ? AND status IN ('awaiting', 'paid', 'fulfilled') LIMIT 1",
            [$store['id'], $orderId, $o['email'], $o['created_at']])) {
            $this->remember('email', 'skipped', 'Order #' . $o['number'] . ': not sent, they bought in another order.', (string) $o['number'], (int) $store['id']);
            return;
        }
        $second = (int) $this->setting('second', '1440', $store);
        $last = $n >= 2 || $second === 0;
        $code = strtoupper(trim($this->setting('code', '', $store)));
        $offer = $code !== '' && ($last || $this->setting('code_in', 'last', $store) === 'all') ? self::offer($store, $o, $code) : null;
        $vars = ['name' => strtok((string) $o['name'], ' ') ?: (string) $o['name'], 'order' => $o['number'], 'store' => $store['name'],
            'total' => money($o['total_minor'], $o['currency'])];
        $link = Orders::finishUrl($o, $store, $offer['code'] ?? '');
        $html = Mailer::layout($store, Words::get($store, 'email.reminder.title', $vars), self::body($store, $o, $vars, $offer, $link));
        Mailer::queue($o['email'], Words::get($store, $n >= 2 ? 'email.reminder.subject2' : 'email.reminder.subject', $vars), $html,
            ['name' => $store['name'], 'reply_to' => $store['email']]);
        Db::insert('recovery_sends', ['order_id' => $orderId, 'store_id' => $store['id'], 'n' => $n, 'channel' => 'email', 'code' => $offer['code'] ?? '', 'sent_at' => now()]);
        if ($o['customer_id']) {
            Orders::event((int) $o['customer_id'], 'reminder.sent', ['order' => (int) $o['number'], 'n' => $n]);
        }
        $this->remember('email', 'ok', 'Order #' . $o['number'] . ': reminder ' . $n . ' sent to ' . $o['email'] . ($offer ? ', with the code ' . $offer['code'] : '') . '.',
            (string) $o['number'], (int) $store['id']);
        if ($n === 1 && $second > 0) {
            $this->queue('remind', ['order_id' => $orderId, 'n' => 2], 60 * $second, 3);
        }
    }

    /** The code with what it takes off this order, or null when it doesn't work (ended, used up, off). */
    private static function offer(array $store, array $o, string $code): ?array
    {
        if (!Packages::on('coupons')) {
            return null;
        }
        $c = Checkout::coupon($store, $code, (int) $o['subtotal_minor'], (int) $o['shipping_minor']);
        return is_array($c) && $c['discount'] > (int) $o['discount_minor'] ? ['code' => $c['code'], 'discount' => money($c['discount'], $o['currency'])] : null;
    }

    private static function body(array $store, array $o, array $vars, ?array $offer, string $link): string
    {
        $theme = Theme::merge(is_array($store['theme'] ?? null) ? $store['theme'] : json_col($store['theme'] ?? null));
        $font = "-apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif";
        $cell = "padding:9px 0;border-bottom:1px solid #eeebe4;font:15px/1.45 $font;color:#33353b;";
        $h = '<p style="margin:0 0 20px;">' . e(Words::get($store, 'email.reminder.text', $vars)) . '</p>'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 22px;">';
        foreach ($o['items'] as $i) {
            $h .= '<tr><td style="' . $cell . '">' . e($i['name']) . ((int) $i['qty'] > 1 ? ' × ' . (int) $i['qty'] : '') . '</td>'
                . '<td align="right" style="' . $cell . 'white-space:nowrap;">' . e(money($i['total_minor'], $o['currency'])) . '</td></tr>';
        }
        $h .= '</table>';
        if ($offer) {
            $h .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 22px;"><tr>'
                . '<td style="padding:14px 18px;border-radius:12px;border:1.5px dashed ' . e($theme['accent']) . ';font:15px/1.55 ' . $font . ';color:#15161a;">'
                . str_replace(e($offer['code']), '<b style="letter-spacing:.04em;">' . e($offer['code']) . '</b>',
                    e(Words::get($store, 'email.reminder.code', ['code' => $offer['code'], 'discount' => $offer['discount']])))
                . '</td></tr></table>';
        }
        $h .= '<table role="presentation" cellpadding="0" cellspacing="0" style="margin:0 0 26px;"><tr><td class="vt-btn" style="border-radius:10px;background:' . e($theme['accent']) . ';">'
            . '<a href="' . e($link) . '" style="display:inline-block;padding:14px 24px;font:700 16px/1.2 ' . $font . ';color:' . e(Theme::readableOn($theme['accent'])) . ';text-decoration:none;border-radius:10px;">'
            . e(Words::get($store, 'email.reminder.button', $vars)) . '</a></td></tr></table>'
            . '<p style="margin:0;color:#55585f;">' . e(Words::get($store, 'email.receipt.outro', $vars)) . '</p>';
        return $h;
    }

    // ---- WhatsApp, from Studio ----------------------------------------------------------------------

    /** Open a WhatsApp chat with the buyer, the message and link typed in, and note it was sent. */
    private function whatsapp(int $orderId): never
    {
        $store = current_store();
        $o = Db::one('SELECT * FROM orders WHERE id = ? AND store_id = ?', [$orderId, $store['id']]);
        $o = $o ? Orders::view($o) : null;
        $wa = $o ? Countries::intl((string) $o['phone'], (string) ($o['address']['country'] ?? $store['country'])) : '';
        if (!$o || !in_array($o['status'], Orders::UNFINISHED, true) || $wa === '') {
            flash('error', $o && $wa === '' ? 'This order has no phone number WhatsApp can use.' : 'This order is paid or closed now.');
            redirect(studio_url('modules/recovery'));
        }
        $code = strtoupper(trim($this->setting('code', '', $store)));
        $offer = $code !== '' ? self::offer($store, $o, $code) : null;
        $text = Words::get($store, 'whatsapp.unfinished', ['name' => strtok((string) $o['name'], ' ') ?: $o['name'], 'order' => $o['number'], 'store' => $store['name'],
            'total' => money($o['total_minor'], $o['currency']), 'link' => Orders::finishUrl($o, $store, $offer['code'] ?? '')]);
        if (!Db::value("SELECT id FROM recovery_sends WHERE order_id = ? AND channel = 'whatsapp' AND sent_at > ?", [$orderId, gmdate('Y-m-d H:i:s', time() - 3600)])) {
            Db::insert('recovery_sends', ['order_id' => $orderId, 'store_id' => $store['id'], 'n' => 0, 'channel' => 'whatsapp', 'code' => $offer['code'] ?? '', 'sent_at' => now()]);
        }
        header('Location: https://wa.me/' . $wa . '?text=' . rawurlencode($text), true, 303);
        exit;
    }

    // ---- The panel in Studio ---------------------------------------------------------------------

    public function panel(): string
    {
        $store = current_store();
        $sid = (int) $store['id'];
        $cur = (string) $store['currency'];
        $since = gmdate('Y-m-d H:i:s', time() - 30 * 86400);
        $left = (int) Db::value("SELECT COUNT(*) FROM orders WHERE store_id = ? AND created_at >= ? AND status IN ('pending', 'failed', 'abandoned')", [$sid, $since]);
        $reminded = (int) Db::value('SELECT COUNT(DISTINCT order_id) FROM recovery_sends WHERE store_id = ? AND sent_at >= ?', [$sid, $since]);
        $won = Db::one("SELECT COUNT(*) n, COALESCE(SUM(o.total_minor), 0) total FROM orders o WHERE o.store_id = ? AND o.status IN ('awaiting', 'paid', 'fulfilled')
            AND EXISTS (SELECT 1 FROM recovery_sends r WHERE r.order_id = o.id AND r.sent_at >= ?)", [$sid, $since]);

        $h = '<section class="card"><div class="card-head"><div><h2 class="h3">The last 30 days in ' . e($store['name']) . '</h2>'
            . '<div class="sub">Won back: orders paid (or placed to pay on delivery) after a reminder.</div></div></div><div class="rows">'
            . '<div class="r"><span class="grow">Still unfinished</span><span class="num strong">' . number_format($left) . '</span></div>'
            . '<div class="r"><span class="grow">Sent a reminder</span><span class="num strong">' . number_format($reminded) . '</span></div>'
            . '<div class="r"><span class="grow">Won back</span><span class="num strong">' . number_format((int) $won['n'])
            . ((int) $won['n'] > 0 ? ' · ' . e(money((int) $won['total'], $cur)) : '') . '</span></div></div></section>';

        // Buyers to message: unfinished in the last 7 days, with a phone number.
        $rows = Db::all("SELECT o.*, (SELECT MAX(sent_at) FROM recovery_sends r WHERE r.order_id = o.id AND r.channel = 'email') emailed,
                (SELECT MAX(sent_at) FROM recovery_sends r WHERE r.order_id = o.id AND r.channel = 'whatsapp') messaged
            FROM orders o WHERE o.store_id = ? AND o.status IN ('pending', 'failed', 'abandoned') AND o.phone <> '' AND o.created_at >= ? ORDER BY o.id DESC LIMIT 40",
            [$sid, gmdate('Y-m-d H:i:s', time() - 7 * 86400)]);
        $h .= '<section class="card"><div class="card-head"><div><h2 class="h3">Message them on WhatsApp</h2><div class="sub">'
            . 'Unfinished orders from the last 7 days with a phone number. The message has a link to their order, ready to pay'
            . (trim($this->setting('code', '', $store)) !== '' ? ', with your code applied' : '') . '. Change its words in Settings › Wording › WhatsApp messages.</div></div></div>';
        if (!$rows) {
            $h .= '<div class="card-body"><p class="small muted">Nobody to message right now.</p></div>';
        } else {
            $h .= '<div class="rows">';
            foreach ($rows as $r) {
                $done = array_filter([$r['emailed'] ? 'emailed ' . time_ago($r['emailed']) : '', $r['messaged'] ? 'messaged ' . time_ago($r['messaged']) : '']); // HTML from time_ago()
                $h .= '<div class="r"><span class="grow"><a class="title linkish" href="' . e(studio_url('orders/' . $r['id'])) . '">#' . (int) $r['number'] . ' · ' . e($r['name'] ?: 'No name') . '</a>'
                    . '<span class="sub">' . e(money($r['total_minor'], $r['currency'])) . ' · left ' . time_ago($r['created_at']) . ($done ? ' · ' . implode(', ', $done) : '') . '</span></span>'
                    . '<form method="post" target="_blank" action="' . e(studio_url('modules/recovery/whatsapp/' . $r['id'])) . '">' . csrf_field()
                    . '<button class="btn sm' . ($r['messaged'] ? '' : ' wa') . '" type="submit">' . icon('chat', 'sm') . ($r['messaged'] ? 'Again' : 'WhatsApp') . '</button></form></div>';
            }
            $h .= '</div>';
        }
        $h .= '</section>';

        $log = $this->recent(12, $sid);
        if ($log) {
            $h .= '<section class="card"><div class="card-head"><h2 class="h3">Emails lately</h2></div><div class="rows">';
            foreach ($log as $l) {
                $h .= '<div class="r"><span class="grow small">' . e($l['detail']) . '</span><span class="small muted nowrap">' . time_ago($l['created_at']) . '</span></div>';
            }
            $h .= '</div></section>';
        }
        return $h;
    }
}
