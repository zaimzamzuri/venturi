<?php
// Subscriptions and payment plans: a product paid again and again (every month, every year ...),
// until it's cancelled, or for a set number of payments that pay it off.
//
// Venturi charges each renewal itself, so it works with every way to pay:
//  - a card saved with the first payment (Stripe, CHIP, Paystack, Flutterwave) is charged on the day;
//  - otherwise the buyer is emailed a few days before with a link to pay it any way they like (FPX,
//    e-wallets, bank transfer), and reminded while it's late.
// Each renewal is an order of its own (orders.subscription_id), paid on the same page as an
// unfinished order, so receipts, invoices, webhooks and reports treat it like any other sale.
// Still unpaid after the grace days, it ends, and with it the members-only pages it opened.

declare(strict_types=1);

namespace Venturi;

final class Subscriptions
{
    /** Status => [label, pill tone]. */
    public const STATUSES = [
        'trial'     => ['Free days', 'info'],
        'active'    => ['Active', 'ok'],
        'past_due'  => ['Payment late', 'warn'],
        'completed' => ['Paid off', 'info'],
        'cancelled' => ['Cancelled', 'plain'],
        'ended'     => ['Ended', 'plain'],
    ];

    /** Still running: more payments come. */
    public const LIVE = ['trial', 'active', 'past_due'];

    /** The buyer has what they paid for (a paid-off plan keeps it for good). */
    public const ACCESS = ['trial', 'active', 'past_due', 'completed'];

    public const UNITS = ['day', 'week', 'month', 'year'];

    /** Days after the due date when a late renewal is tried again (a saved card) or the buyer reminded. */
    public const RETRY = [0, 1, 3, 5];

    // ---- Products ----------------------------------------------------------------------------------

    public static function repeats(?array $p): bool
    {
        return $p !== null && ($p['billing'] ?? 'once') === 'repeat';
    }

    /** What a product costs at the order form today: nothing during free days, else its first price, else its price. */
    public static function todayPrice(array $p): int
    {
        if (!self::repeats($p)) {
            return (int) $p['price_minor'];
        }
        if ((int) ($p['trial_days'] ?? 0) > 0) {
            return 0;
        }
        return isset($p['first_minor']) && $p['first_minor'] !== '' ? (int) $p['first_minor'] : (int) $p['price_minor'];
    }

    /** "every month", "every 3 months", in the store's language. $r: a product or a subscription. */
    public static function cadence(array $r, array|string|null $ctx = null): string
    {
        $n = max(1, (int) ($r['every_n'] ?? 1));
        return match (in_array($r['every_unit'] ?? '', self::UNITS, true) ? $r['every_unit'] : 'month') {
            'day' => $n === 1 ? Lang::t('every day', $ctx) : sprintf(Lang::t('every %s days', $ctx), $n),
            'week' => $n === 1 ? Lang::t('every week', $ctx) : sprintf(Lang::t('every %s weeks', $ctx), $n),
            'year' => $n === 1 ? Lang::t('every year', $ctx) : sprintf(Lang::t('every %s years', $ctx), $n),
            default => $n === 1 ? Lang::t('every month', $ctx) : sprintf(Lang::t('every %s months', $ctx), $n),
        };
    }

    /**
     * A repeating product's price as buyers read it: "RM49 every month", "RM49 every month · 6 payments",
     * "7 free days, then RM49 every month", "RM1 today, then RM49 every month".
     */
    public static function priceLine(array $p, string $currency, array|string|null $ctx = null): string
    {
        $line = money((int) $p['price_minor'], $currency) . ' ' . self::cadence($p, $ctx);
        if ((int) ($p['payments'] ?? 0) > 0) {
            $line .= ' · ' . sprintf(Lang::t('%s payments', $ctx), (int) $p['payments']);
        }
        if ((int) ($p['trial_days'] ?? 0) > 0) {
            return sprintf(Lang::t('%s free days, then %s', $ctx), (int) $p['trial_days'], $line);
        }
        if (isset($p['first_minor']) && $p['first_minor'] !== '' && (int) $p['first_minor'] !== (int) $p['price_minor']) {
            return sprintf(Lang::t('%s today, then %s', $ctx), money((int) $p['first_minor'], $currency), $line);
        }
        return $line;
    }

    /** A cadence for Studio, in English: "Monthly", "Every 3 months", "Yearly · 6 payments". */
    public static function label(array $r): string
    {
        $n = max(1, (int) ($r['every_n'] ?? 1));
        $unit = in_array($r['every_unit'] ?? '', self::UNITS, true) ? $r['every_unit'] : 'month';
        $s = $n === 1 ? ['day' => 'Daily', 'week' => 'Weekly', 'month' => 'Monthly', 'year' => 'Yearly'][$unit] : 'Every ' . $n . ' ' . $unit . 's';
        $total = (int) ($r['payments'] ?? $r['payments_total'] ?? 0);
        return $s . ($total > 0 ? ' · ' . $total . ' payments' : '');
    }

    /**
     * $date plus $n days, weeks, months or years. Months land on the anchor day, or the month's last
     * day when it's shorter: from 31 January, 28 February (29 in a leap year), then 31 March.
     */
    public static function add(string $date, int $n, string $unit, int $anchorDay): string
    {
        $d = new \DateTimeImmutable($date, new \DateTimeZone('UTC'));
        $n = max(1, $n);
        if ($unit === 'day' || $unit === 'week') {
            return $d->modify('+' . ($unit === 'week' ? 7 * $n : $n) . ' days')->format('Y-m-d H:i:s');
        }
        $m = (int) $d->format('n') - 1 + ($unit === 'year' ? 12 * $n : $n);
        $y = (int) $d->format('Y') + intdiv($m, 12);
        $m = $m % 12 + 1;
        $last = (int) (new \DateTimeImmutable(sprintf('%04d-%02d-01', $y, $m), new \DateTimeZone('UTC')))->format('t');
        return sprintf('%04d-%02d-%02d %s', $y, $m, min(max(1, $anchorDay), $last), $d->format('H:i:s'));
    }

    /** What a subscription brings in a month, on average (monthly recurring revenue). */
    public static function perMonth(int $amountMinor, int $n, string $unit): float
    {
        $months = match ($unit) { 'day' => $n / 30.4375, 'week' => $n * 7 / 30.4375, 'year' => 12.0 * $n, default => (float) $n };
        return $amountMinor / max($months, 0.0001);
    }

    /** The store's rules: grace days before an unpaid one ends, reminder days before it's due, whether buyers may cancel. */
    public static function settings(array $store): array
    {
        $s = (array) ($store['settings']['subscriptions'] ?? []);
        return ['grace' => max(1, min(60, (int) ($s['grace'] ?? 7))), 'remind' => max(0, min(14, (int) ($s['remind'] ?? 3))),
            'buyer_cancel' => (string) ($s['buyer_cancel'] ?? '1') === '1'];
    }

    // ---- Starting --------------------------------------------------------------------------------

    /**
     * A payment was marked paid (Orders::markPaid): a renewal moves its subscription on; a first order
     * (or an upsell, or an offline order marked paid) starts one for each repeating item in it.
     */
    public static function paid(int $orderId): void
    {
        try {
            $o = self::order($orderId);
            if (!$o) {
                return;
            }
            $o['subscription_id'] ? self::renewalPaid($o) : self::fromOrder($orderId);
        } catch (\Throwable $e) {
            Log::error($e);
        }
    }

    /** A paid order's repeating items become subscriptions, once each (the order item is the key). Returns their ids. */
    public static function fromOrder(int $orderId): array
    {
        $o = self::order($orderId);
        if (!$o || $o['subscription_id'] || !in_array($o['status'], ['paid', 'fulfilled'], true) || !$o['customer_id']) {
            return [];
        }
        $store = Publisher::loadStore((int) $o['store_id']);
        $ids = [];
        $items = Db::all("SELECT i.*, p.every_n, p.every_unit, p.payments, p.trial_days, p.price_minor price_now FROM order_items i
            JOIN products p ON p.id = i.product_id WHERE i.order_id = ? AND p.billing = 'repeat'
            AND NOT EXISTS (SELECT 1 FROM subscriptions s WHERE s.order_item_id = i.id) ORDER BY i.id", [$orderId]);
        foreach ($items as $i) {
            // The card saved with this order (the first payment, or the upsell's own), to charge renewals.
            $pay = $i['payment_id'] ? Db::one('SELECT gateway FROM payments WHERE id = ?', [$i['payment_id']]) : null;
            $gateway = (string) ($pay['gateway'] ?? $o['payment_method']);
            $saved = Db::value("SELECT saved_method FROM payments WHERE order_id = ? AND gateway = ? AND status = 'paid' AND saved_method IS NOT NULL ORDER BY id LIMIT 1", [$orderId, $gateway]);
            $now = now();
            // Free days only when it was sold for nothing today (an upsell charges its full price: paid now).
            $trial = (int) $i['unit_minor'] === 0 ? (int) $i['trial_days'] : 0;
            $unit = in_array($i['every_unit'], self::UNITS, true) ? $i['every_unit'] : 'month';
            $anchor = (int) gmdate('j');
            if ($trial > 0) {
                $end = gmdate('Y-m-d H:i:s', time() + $trial * 86400);
                $anchor = (int) gmdate('j', time() + $trial * 86400);
            } else {
                $end = self::add($now, (int) $i['every_n'], $unit, $anchor);
            }
            $made = $trial > 0 ? 0 : 1;
            $total = (int) $i['payments'];
            try {
                $id = Db::insert('subscriptions', [
                    'store_id' => $o['store_id'], 'customer_id' => $o['customer_id'], 'product_id' => $i['product_id'], 'order_id' => $o['id'], 'order_item_id' => $i['id'],
                    'token' => Orders::token(), 'status' => $trial > 0 ? 'trial' : ($total > 0 && $made >= $total ? 'completed' : 'active'),
                    'name' => $i['name'], 'qty' => max(1, (int) $i['qty']), 'amount_minor' => (int) $i['price_now'], 'tax_bp' => (int) ($i['tax_bp'] ?? 0), 'currency' => $o['currency'],
                    'every_n' => max(1, (int) $i['every_n']), 'every_unit' => $unit, 'payments_total' => $total, 'payments_made' => $made,
                    'gateway' => $gateway === 'free' ? '' : $gateway, 'saved_method' => $saved ?: null,
                    'started_at' => $now, 'anchor_day' => $anchor, 'period_end' => $end, 'created_at' => $now, 'updated_at' => $now,
                ]);
            } catch (\PDOException $e) {
                if (($e->errorInfo[1] ?? 0) === 1062) {
                    continue; // started meanwhile by another request
                }
                throw $e;
            }
            self::reschedule($id, $store);
            $s = self::find($id);
            Orders::event((int) $o['customer_id'], 'subscription.started', ['name' => $s['name'], 'order' => (int) $o['number']]);
            Hooks::fire('subscription.started', $s, $store);
            $ids[] = $id;
        }
        return $ids;
    }

    // ---- Renewing --------------------------------------------------------------------------------

    /**
     * The hourly job: everything due is renewed, reminded, tried again or ended. One run at a time;
     * returns how many it acted on.
     */
    public static function run(int $max = 300): int
    {
        if ((int) Db::value("SELECT GET_LOCK('venturi_subscriptions', 0)") !== 1) {
            return 0;
        }
        $n = 0;
        try {
            $due = Db::all("SELECT id FROM subscriptions WHERE status IN ('trial', 'active', 'past_due') AND next_at IS NOT NULL AND next_at <= ? ORDER BY next_at LIMIT " . max(1, $max), [now()]);
            foreach ($due as $r) {
                try {
                    self::step((int) $r['id']);
                } catch (\Throwable $e) {
                    Log::error($e);
                    // Not again every hour on the same error: tomorrow, with the error shown in Studio.
                    Db::update('subscriptions', ['last_error' => mb_substr($e->getMessage(), 0, 255), 'next_at' => gmdate('Y-m-d H:i:s', time() + 86400), 'updated_at' => now()], 'id = ?', [$r['id']]);
                }
                $n++;
            }
        } finally {
            Db::value("SELECT RELEASE_LOCK('venturi_subscriptions')");
        }
        return $n;
    }

    /** One subscription that's due: what happens next depends on the date, the card and the tries so far. */
    public static function step(int $id): void
    {
        $s = self::find($id);
        if (!$s || !in_array($s['status'], self::LIVE, true)) {
            return;
        }
        $store = Publisher::loadStore((int) $s['store_id']);
        if (!$store) {
            Db::update('subscriptions', ['next_at' => null, 'updated_at' => now()], 'id = ?', [$id]);
            return;
        }
        $now = time();
        if ($s['cancel_at'] && strtotime($s['cancel_at'] . ' UTC') <= $now) {
            self::close($s, 'cancelled', $store); // cancelled for the end of what was paid for: that's now
            return;
        }
        $end = strtotime($s['period_end'] . ' UTC');
        $set = self::settings($store);
        $card = self::card($s);
        if ($now < $end) {
            // Not due yet: the reminder with a link to pay, when there's no card to charge.
            if (!$card && $set['remind'] > 0 && $s['reminded_for'] !== $s['period_end']) {
                $o = self::renewalOrder($s, $store);
                if ($o) {
                    self::email($s, $store, 'soon', $o);
                }
                Db::update('subscriptions', ['reminded_for' => $s['period_end'], 'updated_at' => now()], 'id = ?', [$id]);
            }
            self::reschedule($id, $store);
            return;
        }
        if ($now >= $end + $set['grace'] * 86400) {
            self::close($s, 'ended', $store); // still unpaid after the grace days
            return;
        }
        $o = self::renewalOrder($s, $store);
        if (!$o) {
            self::reschedule($id, $store);
            return;
        }
        $error = 'Not paid yet.';
        if ($card && in_array($o['status'], Orders::UNFINISHED, true)) {
            $r = self::charge($s, $o, $store, $card);
            if ($r === 'paid') {
                return; // renewalPaid() moved it on
            }
            if ($r === 'wait') {
                Db::update('subscriptions', ['next_at' => gmdate('Y-m-d H:i:s', $now + 3600), 'updated_at' => now()], 'id = ?', [$id]);
                return;
            }
            $error = $r;
        }
        $attempt = (int) $s['attempts'] + 1;
        Db::update('subscriptions', ['status' => 'past_due', 'attempts' => min(255, $attempt), 'last_error' => mb_substr($error, 0, 255), 'updated_at' => now()], 'id = ?', [$id]);
        $s = self::find($id);
        if ($o['status'] !== 'awaiting') { // a bank transfer on its way: no need to ask again
            self::email($s, $store, $card ? 'failed' : 'late', $o);
        }
        Hooks::fire('subscription.failed', $s, $error, $store);
        self::reschedule($id, $store);
    }

    /**
     * Charge the saved card for a renewal. Returns 'paid', 'wait' (the service confirms it later), or
     * why it didn't go through.
     */
    private static function charge(array $s, array $o, array $store, PaymentGateway $g): string
    {
        // A charge the service is still working on (CHIP confirms some a little later): wait for it, up to a day.
        $p = Db::one("SELECT * FROM payments WHERE order_id = ? AND kind = 'initial' AND status = 'pending' AND reference IS NOT NULL ORDER BY id DESC LIMIT 1", [$o['id']]);
        if ($p && !empty(json_col($p['detail'])['auto']) && strtotime($p['created_at'] . ' UTC') > time() - 86400) {
            return 'wait';
        }
        $r = Orders::finish($o, $g->id(), false, null);
        if (!$r) {
            return 'The renewal order can no longer be paid.';
        }
        ['order' => $o, 'payment' => $pay] = $r;
        Db::update('payments', ['detail' => json_col($pay['detail']) + ['auto' => 1, 'renewal' => (int) $s['id']], 'updated_at' => now()], 'id = ?', [$pay['id']]);
        $data = Orders::paymentData($pay, $o, $store, Orders::payUrls($store, $g->id(), $pay, $o, site_path('_v/finish/' . $o['token'])), false, $g->isTest());
        try {
            $res = $g->chargeSaved($data, Crypto::open((string) $s['saved_method']));
        } catch (\Throwable $e) {
            Log::warning($g->name() . ' renewal charge ' . $data['payment_id'] . ' failed: ' . $e->getMessage());
            $res = ['status' => 'failed', 'error' => $e->getMessage()];
        }
        $status = (string) ($res['status'] ?? 'failed');
        if ($status === 'paid') {
            Orders::markPaid((int) $pay['id'], ['amount_minor' => (int) $pay['amount_minor'], 'currency' => $pay['currency'], 'reference' => (string) ($res['reference'] ?? '')]);
            return 'paid';
        }
        if ($status === 'action') {
            Db::update('payments', ['reference' => mb_substr((string) ($res['reference'] ?? ''), 0, 120) ?: null, 'updated_at' => now()], 'id = ?', [$pay['id']]);
            if ((string) ($res['url'] ?? '') === $data['return_url']) {
                return 'wait'; // still being processed: its notification settles it
            }
            Orders::markFailed((int) $pay['id'], 'failed');
            return 'The bank asked the buyer to approve the payment, so they were sent the link to pay.';
        }
        Orders::markFailed((int) $pay['id'], 'failed');
        return 'The card was declined' . (isset($res['error']) && $res['error'] !== '' ? ': ' . mb_substr((string) $res['error'], 0, 180) : '.');
    }

    /** The renewal waiting to be paid: the open one, or a new order for it. Null when it was paid meanwhile. */
    public static function renewalOrder(array $s, array $store): ?array
    {
        if ($s['renewal_order_id']) {
            $o = self::order((int) $s['renewal_order_id']);
            if ($o && (in_array($o['status'], Orders::UNFINISHED, true) || $o['status'] === 'awaiting')) {
                return $o;
            }
            if ($o && in_array($o['status'], ['paid', 'fulfilled'], true)) {
                return null;
            }
        }
        $c = Db::one('SELECT * FROM customers WHERE id = ?', [$s['customer_id']]);
        $first = self::order((int) $s['order_id']);
        $sub = (int) $s['amount_minor'] * max(1, (int) $s['qty']);
        $tax = Tax::work($store, [['total_minor' => $sub, 'tax_bp' => (int) $s['tax_bp']]], 0, 0, 0);
        $id = Db::tx(function () use ($s, $store, $c, $first, $sub, $tax) {
            $now = Db::one('SELECT renewal_order_id FROM subscriptions WHERE id = ? FOR UPDATE', [$s['id']]);
            if ($now && $now['renewal_order_id'] && (int) $now['renewal_order_id'] !== (int) $s['renewal_order_id']) {
                return (int) $now['renewal_order_id']; // made meanwhile by another request
            }
            Db::run('UPDATE stores SET next_order = LAST_INSERT_ID(next_order + 1) WHERE id = ?', [$store['id']]);
            $number = (int) Db::value('SELECT LAST_INSERT_ID()') - 1;
            $phone = (string) (($c['phone'] ?? '') ?: ($first['phone'] ?? ''));
            $stamp = now();
            $orderId = Db::insert('orders', [
                'store_id' => $store['id'], 'flow_id' => $first['flow_id'] ?? null, 'number' => $number, 'token' => Orders::token(), 'status' => 'pending', 'currency' => $s['currency'],
                'subtotal_minor' => $sub, 'discount_minor' => 0, 'shipping_minor' => 0, 'tax_minor' => $tax['tax'], 'tax' => $tax['detail'], 'total_minor' => $sub + $tax['added'], 'paid_minor' => 0,
                'customer_id' => $s['customer_id'], 'subscription_id' => $s['id'],
                'email' => (string) (($c['email'] ?? '') ?: ($first['email'] ?? '')), 'name' => (string) (($c['name'] ?? '') ?: ($first['name'] ?? '')),
                'phone' => $phone, 'phone_key' => Orders::phoneKey($phone), 'address' => json_col($first['address'] ?? null) ?: null,
                'payment_method' => (string) $s['gateway'], 'coupon' => '', 'attribution' => null, 'ip' => '', 'user_agent' => 'Renewal',
                'checkout_step_id' => $first['checkout_step_id'] ?? null, 'created_at' => $stamp, 'updated_at' => $stamp,
            ]);
            Db::insert('order_items', ['order_id' => $orderId, 'product_id' => $s['product_id'], 'step_id' => null, 'kind' => 'main', 'name' => $s['name'], 'qty' => max(1, (int) $s['qty']),
                'unit_minor' => (int) $s['amount_minor'], 'total_minor' => $sub, 'tax_bp' => (int) $s['tax_bp'], 'created_at' => $stamp]);
            Db::insert('payments', ['order_id' => $orderId, 'gateway' => (string) $s['gateway'], 'kind' => 'initial', 'amount_minor' => $sub + $tax['added'], 'currency' => $s['currency'],
                'status' => 'pending', 'detail' => ['step' => (int) ($first['checkout_step_id'] ?? 0), 'how' => 'next', 'renewal' => (int) $s['id']], 'created_at' => $stamp, 'updated_at' => $stamp]);
            Db::update('subscriptions', ['renewal_order_id' => $orderId, 'updated_at' => $stamp], 'id = ?', [$s['id']]);
            return $orderId;
        });
        return self::order($id);
    }

    /** A renewal was paid: the next period, the saved card kept up to date, a paid-off plan completed. */
    public static function renewalPaid(array $o): void
    {
        $id = (int) $o['subscription_id'];
        $done = Db::tx(function () use ($o, $id) {
            $s = Db::one('SELECT * FROM subscriptions WHERE id = ? FOR UPDATE', [$id]);
            if (!$s || (int) $s['renewal_order_id'] !== (int) $o['id']) {
                return false;
            }
            $made = (int) $s['payments_made'] + 1;
            $set = ['payments_made' => $made, 'period_end' => self::add($s['period_end'], (int) $s['every_n'], $s['every_unit'], (int) $s['anchor_day']),
                'status' => (int) $s['payments_total'] > 0 && $made >= (int) $s['payments_total'] ? 'completed' : 'active',
                'attempts' => 0, 'renewal_order_id' => null, 'reminded_for' => null, 'last_error' => '', 'updated_at' => now()];
            // Paid with a card saved this time: that's the one to charge next. Another way to pay, with
            // nothing saved: next time, the buyer gets the link again.
            $pay = Db::one("SELECT gateway, saved_method FROM payments WHERE order_id = ? AND status = 'paid' ORDER BY id DESC LIMIT 1", [$o['id']]);
            if ($pay && !empty($pay['saved_method'])) {
                $set['saved_method'] = $pay['saved_method'];
                $set['gateway'] = $pay['gateway'];
            } elseif ($pay && $pay['gateway'] !== $s['gateway'] && $pay['gateway'] !== 'free') {
                $set['saved_method'] = null;
                $set['gateway'] = $pay['gateway'];
            }
            Db::update('subscriptions', $set, 'id = ?', [$id]);
            return true;
        });
        if (!$done) {
            return;
        }
        $store = Publisher::loadStore((int) $o['store_id']);
        self::reschedule($id, $store);
        Hooks::fire('subscription.renewed', self::find($id), $o, $store);
    }

    // ---- Changing one ----------------------------------------------------------------------------

    /**
     * Cancel it: at the end of what's paid for ($atEnd: no more payments, it stays until then), or now.
     * $by: 'buyer', or the team member's name. False when it isn't running any more.
     */
    public static function cancel(array $s, bool $atEnd, string $by): bool
    {
        if (!in_array($s['status'], self::LIVE, true)) {
            return false;
        }
        $store = Publisher::loadStore((int) $s['store_id']);
        $by = mb_substr($by, 0, 60);
        if ($atEnd && strtotime($s['period_end'] . ' UTC') > time() && $s['status'] !== 'past_due') {
            self::dropRenewal($s);
            Db::update('subscriptions', ['cancel_at' => $s['period_end'], 'cancelled_at' => now(), 'cancelled_by' => $by, 'renewal_order_id' => null, 'updated_at' => now()], 'id = ?', [$s['id']]);
            self::reschedule((int) $s['id'], $store);
            $s = self::find((int) $s['id']);
            self::email($s, $store, 'cancelled');
            Hooks::fire('subscription.cancelled', $s, $store);
            return true;
        }
        Db::update('subscriptions', ['cancelled_at' => now(), 'cancelled_by' => $by, 'updated_at' => now()], 'id = ?', [$s['id']]);
        self::email(['cancel_at' => null] + $s, $store, 'cancelled');
        Hooks::fire('subscription.cancelled', self::find((int) $s['id']), $store);
        self::close(self::find((int) $s['id']), 'cancelled', $store);
        return true;
    }

    /** Undo a cancel that hasn't happened yet (it was set for the end of what's paid for). */
    public static function resume(array $s): bool
    {
        if (!in_array($s['status'], self::LIVE, true) || !$s['cancel_at'] || strtotime($s['cancel_at'] . ' UTC') <= time()) {
            return false;
        }
        Db::update('subscriptions', ['cancel_at' => null, 'cancelled_at' => null, 'cancelled_by' => '', 'updated_at' => now()], 'id = ?', [$s['id']]);
        $store = Publisher::loadStore((int) $s['store_id']);
        self::reschedule((int) $s['id'], $store);
        Hooks::fire('subscription.resumed', self::find((int) $s['id']), $store);
        return true;
    }

    /** Free days: what's paid for lasts $days longer, and the next payment moves with it. */
    public static function extend(array $s, int $days): bool
    {
        if (!in_array($s['status'], self::LIVE, true) || $days < 1 || $days > 3650) {
            return false;
        }
        $end = gmdate('Y-m-d H:i:s', strtotime($s['period_end'] . ' UTC') + $days * 86400);
        $status = $s['status'];
        if ($status === 'past_due' && strtotime($end . ' UTC') > time()) {
            $status = (int) $s['payments_made'] === 0 ? 'trial' : 'active';
        }
        self::dropRenewal($s);
        Db::update('subscriptions', ['period_end' => $end, 'anchor_day' => (int) substr($end, 8, 2), 'status' => $status, 'attempts' => 0, 'reminded_for' => null, 'last_error' => '',
            'renewal_order_id' => null, 'cancel_at' => $s['cancel_at'] ? $end : null, 'updated_at' => now()], 'id = ?', [$s['id']]);
        self::reschedule((int) $s['id'], Publisher::loadStore((int) $s['store_id']));
        return true;
    }

    /** Ask for the next payment now: a saved card is charged when it's due or late, else the buyer gets the link. Returns what happened. */
    public static function collect(array $s): string
    {
        if (!in_array($s['status'], self::LIVE, true)) {
            return 'It isn\'t running any more.';
        }
        $store = Publisher::loadStore((int) $s['store_id']);
        if (strtotime($s['period_end'] . ' UTC') <= time()) {
            Db::update('subscriptions', ['next_at' => now(), 'updated_at' => now()], 'id = ?', [$s['id']]);
            self::step((int) $s['id']);
            $after = self::find((int) $s['id']);
            return (int) $after['payments_made'] > (int) $s['payments_made'] ? 'Paid.' : ($after['last_error'] !== '' ? $after['last_error'] . ' ' : '') . 'The buyer was emailed the link to pay.';
        }
        $o = self::renewalOrder($s, $store);
        if (!$o) {
            return 'Paid already.';
        }
        self::email($s, $store, 'soon', $o);
        return 'The buyer was emailed the link to pay.';
    }

    /** A full refund of the order that started it, or of a renewal, ends it at once. */
    public static function refunded(array $order): void
    {
        $ids = $order['subscription_id'] ? [(int) $order['subscription_id']]
            : array_map('intval', array_column(Db::all('SELECT id FROM subscriptions WHERE order_id = ?', [$order['id']]), 'id'));
        foreach ($ids as $id) {
            $s = self::find($id);
            if ($s && in_array($s['status'], self::LIVE, true)) {
                self::cancel($s, false, 'Refund');
            }
        }
    }

    /** It ends now: 'cancelled' (by the buyer, the team, a refund, or a cancel set for today) or 'ended' (unpaid). */
    private static function close(array $s, string $status, array $store): void
    {
        $n = Db::run("UPDATE subscriptions SET status = ?, ended_at = ?, next_at = NULL, cancel_at = NULL, updated_at = ? WHERE id = ? AND status IN ('trial', 'active', 'past_due')",
            [$status, now(), now(), $s['id']])->rowCount();
        if ($n !== 1) {
            return;
        }
        self::dropRenewal($s);
        Db::update('subscriptions', ['renewal_order_id' => null], 'id = ?', [$s['id']]);
        $s = self::find((int) $s['id']);
        if ($status === 'ended') {
            self::email($s, $store, 'ended');
        }
        Orders::event((int) $s['customer_id'], 'subscription.' . $status, ['name' => $s['name']]);
        Hooks::fire('subscription.ended', $s, $store);
    }

    /** The open renewal order is cancelled (nothing was paid on it). */
    private static function dropRenewal(array $s): void
    {
        $o = $s['renewal_order_id'] ? self::order((int) $s['renewal_order_id']) : null;
        if ($o && in_array($o['status'], Orders::UNFINISHED, true)) {
            Orders::cancel($o);
        }
    }

    /** Work out when Venturi next acts on it, and keep that. */
    public static function reschedule(int $id, ?array $store): void
    {
        $s = self::find($id);
        if ($s) {
            Db::update('subscriptions', ['next_at' => $store ? self::nextAt($s, $store) : null, 'updated_at' => now()], 'id = ?', [$id]);
        }
    }

    /** When it's next acted on: the cancel date, the reminder, the due date, the next try while late. */
    public static function nextAt(array $s, array $store): ?string
    {
        if (!in_array($s['status'], self::LIVE, true)) {
            return null;
        }
        if ($s['cancel_at']) {
            return $s['cancel_at'];
        }
        $set = self::settings($store);
        $end = strtotime($s['period_end'] . ' UTC');
        if ($s['status'] === 'past_due' || (int) $s['attempts'] > 0) {
            $days = min(self::RETRY[(int) $s['attempts']] ?? $set['grace'], $set['grace']);
            return gmdate('Y-m-d H:i:s', max($end + $days * 86400, time() + 3600));
        }
        if (!self::card($s) && $set['remind'] > 0 && $s['reminded_for'] !== $s['period_end']) {
            return gmdate('Y-m-d H:i:s', max(time(), $end - $set['remind'] * 86400));
        }
        return $s['period_end'];
    }

    /** The payment method that can charge it without the buyer (a card saved with the service), or null. */
    public static function card(array $s): ?PaymentGateway
    {
        if (empty($s['saved_method']) || (string) $s['gateway'] === '' || !Packages::on((string) $s['gateway'])) {
            return null;
        }
        $g = Packages::gateway((string) $s['gateway']);
        return $g && $g->can('one_click') ? $g : null;
    }

    // ---- Reading ---------------------------------------------------------------------------------

    public static function find(int $id): ?array
    {
        return Db::one('SELECT * FROM subscriptions WHERE id = ?', [$id]) ?: null;
    }

    /** An order as it is stored (Orders::find gives the view, with its address decoded). */
    private static function order(int $id): ?array
    {
        return Db::one('SELECT * FROM orders WHERE id = ?', [$id]) ?: null;
    }

    public static function byToken(string $token): ?array
    {
        return preg_match('/^[A-Za-z0-9_-]{43}$/', $token) ? (Db::one('SELECT * FROM subscriptions WHERE token = ?', [$token]) ?: null) : null;
    }

    /** The buyer's private page for it: what it is, the next payment, pay now, cancel. */
    public static function manageUrl(array $s, array $store): string
    {
        return Publisher::origin($store, true) . site_path('_v/subscription/' . $s['token']);
    }

    /** What the next payment comes to, tax added when prices don't include it. */
    public static function nextAmount(array $s, array $store): int
    {
        $sub = (int) $s['amount_minor'] * max(1, (int) $s['qty']);
        return $sub + Tax::work($store, [['total_minor' => $sub, 'tax_bp' => (int) $s['tax_bp']]], 0, 0, 0)['added'];
    }

    /** A date in the store's time zone and language's usual order. */
    public static function date(?string $utc, array $store): string
    {
        if (!$utc) {
            return '';
        }
        $d = (new \DateTimeImmutable($utc, new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone((string) (($store['timezone'] ?? '') ?: 'UTC')));
        return match ((string) (($store['locale'] ?? '') ?: 'en')) {
            'en' => $d->format('j M Y'),
            'de' => $d->format('d.m.Y'),
            default => $d->format('d/m/Y'),
        };
    }

    /**
     * Monthly recurring revenue per currency, the number running, late and the cancellations of the
     * last 30 days, for Studio: ['mrr' => [currency => minor], 'live', 'late', 'trial', 'churned', 'started'].
     */
    public static function stats(int $storeId): array
    {
        $out = ['mrr' => [], 'live' => 0, 'late' => 0, 'trial' => 0, 'churned' => 0, 'started' => 0];
        foreach (Db::all("SELECT status, amount_minor, qty, currency, every_n, every_unit FROM subscriptions WHERE store_id = ? AND status IN ('trial', 'active', 'past_due')", [$storeId]) as $s) {
            $out['live']++;
            $out['late'] += $s['status'] === 'past_due' ? 1 : 0;
            $out['trial'] += $s['status'] === 'trial' ? 1 : 0;
            if ($s['status'] !== 'trial') {
                $out['mrr'][$s['currency']] = ($out['mrr'][$s['currency']] ?? 0) + self::perMonth((int) $s['amount_minor'] * max(1, (int) $s['qty']), (int) $s['every_n'], $s['every_unit']);
            }
        }
        $since = gmdate('Y-m-d H:i:s', time() - 30 * 86400);
        $out['churned'] = (int) Db::value("SELECT COUNT(*) FROM subscriptions WHERE store_id = ? AND status IN ('cancelled', 'ended') AND ended_at >= ?", [$storeId, $since]);
        $out['started'] = (int) Db::value('SELECT COUNT(*) FROM subscriptions WHERE store_id = ? AND started_at >= ?', [$storeId, $since]);
        $out['mrr'] = array_map(fn($v) => (int) round($v), $out['mrr']);
        return $out;
    }

    /** A subscription for webhooks and the API: money in minor units, times in ISO 8601 (UTC). Never the saved card. */
    public static function export(array $s, mixed $store = null): array
    {
        $iso = fn(?string $t) => $t ? str_replace(' ', 'T', $t) . 'Z' : null;
        $store = is_array($store) && isset($store['id']) ? $store : Publisher::loadStore((int) ($s['store_id'] ?? 0));
        return [
            'id' => (int) ($s['id'] ?? 0), 'store_id' => (int) ($s['store_id'] ?? 0), 'customer_id' => (int) ($s['customer_id'] ?? 0),
            'product_id' => !empty($s['product_id']) ? (int) $s['product_id'] : null, 'order_id' => (int) ($s['order_id'] ?? 0),
            'name' => (string) ($s['name'] ?? ''), 'qty' => (int) ($s['qty'] ?? 1), 'amount' => (int) ($s['amount_minor'] ?? 0), 'currency' => (string) ($s['currency'] ?? ''),
            'every' => ['n' => (int) ($s['every_n'] ?? 1), 'unit' => (string) ($s['every_unit'] ?? 'month')],
            'payments_total' => (int) ($s['payments_total'] ?? 0), 'payments_made' => (int) ($s['payments_made'] ?? 0),
            'status' => (string) ($s['status'] ?? ''), 'attempts' => (int) ($s['attempts'] ?? 0), 'gateway' => (string) ($s['gateway'] ?? ''),
            'started_at' => $iso($s['started_at'] ?? null), 'period_end' => $iso($s['period_end'] ?? null), 'cancel_at' => $iso($s['cancel_at'] ?? null),
            'ended_at' => $iso($s['ended_at'] ?? null), 'buyer_page' => $store && !empty($s['token']) ? self::manageUrl($s, $store) : null,
        ];
    }

    /** The receipt.links filter: a paid order that started or renewed a subscription links to its page; one that opens members-only pages, to the account. */
    public static function receiptLinks(array $links, array $o, array $store): array
    {
        if (!$o || !$store || !in_array($o['status'] ?? '', ['paid', 'fulfilled'], true)) {
            return $links;
        }
        $subs = !empty($o['subscription_id']) ? array_filter([self::find((int) $o['subscription_id'])])
            : Db::all('SELECT * FROM subscriptions WHERE order_id = ? ORDER BY id', [$o['id']]);
        foreach ($subs as $s) {
            $links[] = ['label' => Lang::t('Manage my subscription', $store) . (count($subs) > 1 ? ': ' . $s['name'] : ''), 'url' => self::manageUrl($s, $store)];
        }
        $ids = array_filter(array_map('intval', array_column(Db::all('SELECT product_id FROM order_items WHERE order_id = ?', [$o['id']]), 'product_id')));
        if ($ids && Db::value("SELECT id FROM steps WHERE store_id = ? AND deleted_at IS NULL AND kind IN ('page', 'sales', 'landing') AND settings LIKE '%\"members\"%' LIMIT 1", [$store['id']])) {
            foreach (Db::all("SELECT s.settings, s.kind FROM steps s JOIN flows f ON f.id = s.flow_id WHERE s.store_id = ? AND s.deleted_at IS NULL AND f.deleted_at IS NULL AND f.status = 'live'
                AND s.kind IN ('page', 'sales', 'landing') AND s.settings LIKE '%\"members\"%'", [$store['id']]) as $st) {
                if (array_intersect(Members::rule($st)['products'], $ids)) {
                    $links[] = ['label' => Lang::t('Open the members area', $store), 'url' => Publisher::origin($store, true) . Members::accountUrl($store)];
                    break;
                }
            }
        }
        return $links;
    }

    // ---- Emails ----------------------------------------------------------------------------------

    /** soon (before it's due), late (due, no card), failed (the card was declined), cancelled, ended. */
    private static function email(array $s, array $store, string $kind, ?array $o = null): void
    {
        $c = Db::one('SELECT email, name FROM customers WHERE id = ?', [$s['customer_id']]);
        $to = (string) (($o['email'] ?? '') ?: ($c['email'] ?? ''));
        if ($to === '') {
            return;
        }
        $set = self::settings($store);
        $vars = ['name' => (string) ($c['name'] ?? ''), 'product' => $s['name'], 'store' => $store['name'],
            'amount' => money($o ? (int) $o['total_minor'] : self::nextAmount($s, $store), $s['currency']),
            'date' => self::date($s['cancel_at'] ?: $s['period_end'], $store),
            'end' => self::date(gmdate('Y-m-d H:i:s', strtotime($s['period_end'] . ' UTC') + $set['grace'] * 86400), $store)];
        [$subject, $text, $button, $url] = match ($kind) {
            'soon' => ['email.sub.due.subject', 'email.sub.due.text', 'email.sub.pay.button', $o ? Orders::finishUrl($o, $store) : ''],
            'late' => ['email.sub.late.subject', 'email.sub.late.text', 'email.sub.pay.button', $o ? Orders::finishUrl($o, $store) : ''],
            'failed' => ['email.sub.failed.subject', 'email.sub.failed.text', 'email.sub.pay.button', $o ? Orders::finishUrl($o, $store) : ''],
            'cancelled' => ['email.sub.cancelled.subject', $s['cancel_at'] ? 'email.sub.cancelled.text' : 'email.sub.cancelled.now', 'email.sub.manage.button', self::manageUrl($s, $store)],
            default => ['email.sub.ended.subject', 'email.sub.ended.text', '', ''],
        };
        $title = Words::get($store, $subject, $vars);
        $body = '<p style="margin:0 0 22px;">' . e(Words::get($store, $text, $vars)) . '</p>'
            . ($url !== '' ? Mailer::button($store, Words::get($store, $button, $vars), $url) : '')
            . ($kind !== 'cancelled' && $kind !== 'ended' ? '<p style="margin:0 0 6px;"><a href="' . e(self::manageUrl($s, $store)) . '" style="color:#55585f;">' . e(Words::get($store, 'email.sub.manage.button', $vars)) . '</a></p>' : '')
            . '<p style="margin:16px 0 0;color:#55585f;">' . e(Words::get($store, 'email.receipt.outro', $vars)) . '</p>';
        Mailer::queue($to, $title, Mailer::layout($store, $title, $body), ['name' => $store['name'], 'reply_to' => $store['email']]);
    }
}
