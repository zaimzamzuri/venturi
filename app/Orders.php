<?php
// Orders: placing one, the buyer behind it, its payments, and what happens once it's paid.
//
// The one rule that matters most: a payment is marked paid only once, only for exactly its amount
// and currency, inside a database transaction that locks it. A gateway's notification arriving
// twice, or at the same moment as the buyer's return, can't count a sale twice.

declare(strict_types=1);

namespace Venturi;

final class Orders
{
    /** Status => [label, pill tone]. */
    public const STATUSES = [
        'pending'   => ['Waiting for payment', 'plain'],
        'awaiting'  => ['To be paid', 'warn'],
        'paid'      => ['Paid', 'ok'],
        'fulfilled' => ['Sent', 'info'],
        'cancelled' => ['Cancelled', 'plain'],
        'refunded'  => ['Refunded', 'plain'],
        'abandoned' => ['Left at payment', 'plain'],
        'failed'    => ['Payment failed', 'bad'],
        'returned'  => ['Returned', 'bad'],
    ];

    /** Statuses of an order that was never paid for: the buyer can still finish it (finishUrl). */
    public const UNFINISHED = ['pending', 'failed', 'abandoned'];

    /** Statuses that count as a sale. */
    public const SOLD = ['awaiting', 'paid', 'fulfilled'];

    // ---- Placing an order ------------------------------------------------------------------------

    /**
     * Place an order from a checkout: its number, the buyer, the items, the first payment.
     * $buyer: name, email, phone, address (line1, line2, city, state, postcode, country).
     * Returns ['order' => row, 'payment' => row].
     */
    public static function create(array $store, array $step, array $quote, array $buyer, string $method, bool $offline, array $touch): array
    {
        $now = now();
        return Db::tx(function () use ($store, $step, $quote, $buyer, $method, $offline, $touch, $now) {
            Db::run('UPDATE stores SET next_order = LAST_INSERT_ID(next_order + 1) WHERE id = ?', [$store['id']]);
            $number = (int) Db::value('SELECT LAST_INSERT_ID()') - 1;
            $customerId = self::customer((int) $store['id'], $buyer, $touch);
            $orderId = Db::insert('orders', [
                'store_id' => $store['id'], 'flow_id' => $step['flow_id'], 'number' => $number, 'token' => self::token(),
                'status' => $offline ? 'awaiting' : 'pending', 'currency' => $store['currency'],
                'subtotal_minor' => $quote['subtotal'], 'discount_minor' => $quote['discount'], 'shipping_minor' => $quote['shipping'],
                'tax_minor' => (int) ($quote['tax'] ?? 0), 'tax' => $quote['tax_detail'] ?? null, 'total_minor' => $quote['total'], 'paid_minor' => 0, 'customer_id' => $customerId,
                'email' => (string) ($buyer['email'] ?? ''), 'name' => (string) $buyer['name'], 'phone' => (string) ($buyer['phone'] ?? ''),
                'phone_key' => self::phoneKey((string) ($buyer['phone'] ?? '')),
                'address' => !empty($buyer['address']) ? $buyer['address'] : null, 'payment_method' => $method,
                'coupon' => (string) ($quote['coupon']['code'] ?? ''), 'attribution' => $touch ?: null,
                'ip' => client_ip(), 'user_agent' => mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
                'checkout_step_id' => $step['id'], 'created_at' => $now, 'updated_at' => $now,
            ]);
            foreach ($quote['items'] as $i) {
                Db::insert('order_items', ['order_id' => $orderId, 'product_id' => $i['product_id'], 'step_id' => $step['id'], 'kind' => $i['kind'],
                    'name' => $i['name'], 'qty' => $i['qty'], 'unit_minor' => $i['unit_minor'], 'total_minor' => $i['total_minor'], 'tax_bp' => (int) ($i['tax_bp'] ?? 0), 'created_at' => $now]);
            }
            $paymentId = Db::insert('payments', ['order_id' => $orderId, 'gateway' => $method, 'kind' => 'initial', 'amount_minor' => $quote['total'],
                'currency' => $store['currency'], 'status' => 'pending', 'detail' => ['step' => (int) $step['id'], 'how' => 'next'], 'created_at' => $now, 'updated_at' => $now]);
            if ($offline) {
                self::countSale($orderId);
            }
            return ['order' => Db::one('SELECT * FROM orders WHERE id = ?', [$orderId]), 'payment' => Db::one('SELECT * FROM payments WHERE id = ?', [$paymentId])];
        });
    }

    /**
     * The button pressed again on an order form that takes the card right there, after a payment that
     * didn't go through: the same order and payment, with the buyer's details as they are now. Null
     * when it has to be a new order: something else is bought or owed, or that one is settled.
     */
    public static function tryAgain(array $order, array $payment, array $step, array $quote, array $buyer, string $method): ?array
    {
        return Db::tx(function () use ($order, $payment, $step, $quote, $buyer, $method) {
            $o = Db::one('SELECT * FROM orders WHERE id = ? FOR UPDATE', [$order['id']]);
            $p = Db::one('SELECT * FROM payments WHERE id = ? AND order_id = ? FOR UPDATE', [$payment['id'], $order['id']]);
            if (!$o || !$p || $o['status'] !== 'pending' || $p['kind'] !== 'initial' || $p['gateway'] !== $method || !in_array($p['status'], ['pending', 'failed'], true)
                || (int) $o['checkout_step_id'] !== (int) $step['id'] || (int) $p['amount_minor'] !== $quote['total']
                || (int) $o['tax_minor'] !== (int) ($quote['tax'] ?? 0) || !self::sameContents($o, $quote)) {
                return null;
            }
            Db::update('orders', ['customer_id' => self::customer((int) $o['store_id'], $buyer, json_col($o['attribution'])), 'email' => (string) ($buyer['email'] ?? ''),
                'name' => (string) $buyer['name'], 'phone' => (string) ($buyer['phone'] ?? ''), 'phone_key' => self::phoneKey((string) ($buyer['phone'] ?? '')),
                'address' => !empty($buyer['address']) ? $buyer['address'] : null, 'updated_at' => now()], 'id = ?', [$o['id']]);
            Db::update('payments', ['status' => 'pending', 'updated_at' => now()], 'id = ?', [$p['id']]);
            return ['order' => Db::one('SELECT * FROM orders WHERE id = ?', [$o['id']]), 'payment' => Db::one('SELECT * FROM payments WHERE id = ?', [$p['id']])];
        });
    }

    /** Is what's on the order form ($quote) what this order was made for: the same items, delivery and discount? */
    public static function sameContents(array $order, array $quote): bool
    {
        $items = Db::all("SELECT product_id, kind, total_minor FROM order_items WHERE order_id = ? AND kind IN ('main', 'bump') ORDER BY id", [$order['id']]);
        return array_map(fn($i) => [(int) $i['product_id'], $i['kind'], (int) $i['total_minor']], $items) === array_map(fn($i) => [$i['product_id'], $i['kind'], $i['total_minor']], $quote['items'])
            && [(int) $order['shipping_minor'], (int) $order['discount_minor'], $order['coupon']] === [$quote['shipping'], $quote['discount'], (string) ($quote['coupon']['code'] ?? '')];
    }

    /** A new payment for an order (an upsell paid on its own). $item is added to the order once it's paid. */
    public static function addPayment(array $order, string $gateway, int $amountMinor, string $kind, array $detail): array
    {
        $id = Db::insert('payments', ['order_id' => $order['id'], 'gateway' => $gateway, 'kind' => $kind, 'amount_minor' => $amountMinor,
            'currency' => $order['currency'], 'status' => 'pending', 'detail' => $detail, 'created_at' => now(), 'updated_at' => now()]);
        return Db::one('SELECT * FROM payments WHERE id = ?', [$id]);
    }

    /** The code a gateway carries for a payment: "VT-1042-7" (order number, payment id). */
    public static function paymentCode(array $payment, array $order): string
    {
        return 'VT-' . $order['number'] . '-' . $payment['id'];
    }

    /** The payment a code points at (or null). */
    public static function paymentByCode(string $code): ?array
    {
        if (!preg_match('/^VT-(\d+)-(\d+)$/', trim($code), $m)) {
            return null;
        }
        $p = Db::one('SELECT p.* FROM payments p JOIN orders o ON o.id = p.order_id WHERE p.id = ? AND o.number = ?', [(int) $m[2], (int) $m[1]]);
        return $p ?: null;
    }

    /** The code of the payment a service knows by $reference (the id start() returned), or null. */
    public static function paymentCodeByReference(string $gateway, string $reference): ?string
    {
        $p = Db::one('SELECT p.id, o.number FROM payments p JOIN orders o ON o.id = p.order_id WHERE p.gateway = ? AND p.reference = ? ORDER BY p.id DESC LIMIT 1',
            [$gateway, mb_substr($reference, 0, 120)]);
        return $p ? 'VT-' . $p['number'] . '-' . $p['id'] : null;
    }

    /**
     * The addresses a payment service needs: where the buyer comes back, where it sends its notice,
     * and where "cancel" goes ($backPath: the page they paid from).
     */
    public static function payUrls(array $store, string $gatewayId, array $payment, array $order, string $backPath): array
    {
        $origin = Publisher::origin($store);
        $code = self::paymentCode($payment, $order);
        // The code is in the path (a service that adds "?its=fields" to the address can't lose it)
        // and in ?p= (a service that adds "&its=fields" keeps a valid address). After it comes a key
        // only this address has: codes count up, so a code alone must never open an order.
        return ['return' => $origin . site_path('_v/pay/' . $gatewayId . '/return/' . $code . '.' . self::returnKey($code)) . '?p=' . $code,
            'notify' => $origin . site_path('_v/pay/' . $gatewayId . '/notify'),
            'cancel' => $origin . $backPath . (str_contains($backPath, '?') ? '&' : '?') . 'vt_e=pay'];
    }

    /** The part of a return address nobody can guess: made with this site's own secret, one per payment. */
    public static function returnKey(string $code): string
    {
        return substr(Crypto::hash($code, 'pay-return'), 0, 24);
    }

    /**
     * Is this the buyer of $order coming back? Their return address has its key, or this device placed
     * the order ($cookie: the token it keeps). Anyone else is told nothing about the order.
     */
    public static function ownReturn(array $order, string $code, string $key, string $cookie): bool
    {
        return ($key !== '' && hash_equals(self::returnKey($code), $key)) || ($cookie !== '' && hash_equals((string) $order['token'], $cookie));
    }

    /** What start() and chargeSaved() get to describe a payment. */
    public static function paymentData(array $payment, array $order, array $store, array $urls, bool $saveMethod, bool $test): array
    {
        $items = (int) $payment['amount_minor'] === (int) $order['total_minor'] && $payment['kind'] === 'initial'
            ? Db::all('SELECT name, qty, unit_minor, total_minor FROM order_items WHERE order_id = ? ORDER BY id', [$order['id']])
            : [json_col($payment['detail'])['item'] ?? ['name' => 'Order ' . $order['number'], 'qty' => 1, 'unit_minor' => (int) $payment['amount_minor'], 'total_minor' => (int) $payment['amount_minor']]];
        $items = array_map(fn($i) => ['name' => (string) $i['name'], 'qty' => (int) $i['qty'], 'unit_minor' => (int) $i['unit_minor'], 'total_minor' => (int) $i['total_minor']], $items);
        $desc = $items[0]['name'] . (count($items) > 1 ? ' + ' . (count($items) - 1) . ' more' : '');
        $a = json_col($order['address']);
        return [
            'payment_id' => self::paymentCode($payment, $order), 'order' => (string) $order['number'],
            'amount' => Money::major((int) $payment['amount_minor'], $payment['currency']), 'amount_minor' => (int) $payment['amount_minor'],
            'currency' => $payment['currency'], 'description' => mb_substr($desc, 0, 120), 'items' => $items,
            'customer' => ['name' => $order['name'], 'email' => $order['email'], 'phone' => $order['phone'],
                'address' => ['line1' => (string) ($a['line1'] ?? ''), 'line2' => (string) ($a['line2'] ?? ''), 'city' => (string) ($a['city'] ?? ''),
                    'state' => (string) ($a['state'] ?? ''), 'postcode' => (string) ($a['postcode'] ?? ''), 'country' => (string) ($a['country'] ?? $store['country'])]],
            'return_url' => $urls['return'], 'cancel_url' => $urls['cancel'], 'notify_url' => $urls['notify'],
            'save_method' => $saveMethod, 'test' => $test,
            'store' => ['name' => $store['name'], 'country' => $store['country']], 'locale' => $store['locale'] ?: 'en',
        ];
    }

    // ---- Being paid ------------------------------------------------------------------------------

    /**
     * A payment the gateway proved paid. Returns true when this call marked it; false when it was
     * already paid, or what was paid doesn't match (then it's left for a person to check).
     */
    public static function markPaid(int $paymentId, array $r): bool
    {
        $done = Db::tx(function () use ($paymentId, $r) {
            $p = Db::one('SELECT * FROM payments WHERE id = ? FOR UPDATE', [$paymentId]);
            if (!$p || $p['status'] === 'paid' || $p['status'] === 'refunded') {
                return null;
            }
            $amount = (int) ($r['amount_minor'] ?? -1);
            $currency = strtoupper((string) ($r['currency'] ?? ''));
            if ($amount !== (int) $p['amount_minor'] || $currency !== $p['currency']) {
                Log::warning("Payment {$p['id']} ({$p['gateway']}): the service confirmed $amount $currency but it was for {$p['amount_minor']} {$p['currency']}. Not marked paid: check it by hand.");
                Db::update('payments', ['status' => 'review', 'reference' => $r['reference'] ?? $p['reference'], 'updated_at' => now()], 'id = ?', [$p['id']]);
                return null;
            }
            Db::update('payments', ['status' => 'paid', 'reference' => (string) ($r['reference'] ?? $p['reference'] ?? ''),
                'saved_method' => !empty($r['saved_method']) ? Crypto::seal((string) $r['saved_method']) : null,
                'paid_at' => now(), 'updated_at' => now()], 'id = ?', [$p['id']]);
            $o = Db::one('SELECT * FROM orders WHERE id = ? FOR UPDATE', [$p['order_id']]);
            if ($p['kind'] === 'initial') {
                // Cash on delivery is often sent before it's paid: a sent order stays "Sent".
                $to = in_array($o['status'], ['pending', 'awaiting', 'abandoned', 'failed'], true)
                    ? ($o['fulfillment'] === 'fulfilled' ? 'fulfilled' : 'paid') : $o['status'];
                Db::update('orders', ['status' => $to, 'paid_minor' => (int) $o['paid_minor'] + (int) $p['amount_minor'],
                    'paid_at' => $o['paid_at'] ?? now(), 'updated_at' => now()], 'id = ?', [$o['id']]);
                Db::run('UPDATE order_items SET payment_id = ? WHERE order_id = ? AND payment_id IS NULL', [$p['id'], $o['id']]);
                $first = $o['status'] !== 'awaiting'; // an offline order was already counted when it was placed
                if ($first) {
                    self::countSale((int) $o['id']);
                }
                return ['order' => (int) $o['id'], 'kind' => 'initial', 'from' => $o['status'], 'to' => $to, 'first' => $first];
            }
            // An upsell paid on its own: its item joins the order now.
            $item = json_col($p['detail'])['item'] ?? null;
            if ($item) {
                self::addItem($o, $item, (int) $p['id'], true);
            }
            return ['order' => (int) $o['id'], 'kind' => 'upsell', 'item' => $item];
        });
        if (!$done) {
            return false;
        }
        if ($done['kind'] === 'initial') {
            self::statusChanged($done['order'], $done['from'], $done['to']);
            Subscriptions::paid($done['order']); // a renewal moves on; repeating items start their subscriptions
            Jobs::push('order.paid', ['order_id' => $done['order'], 'first' => $done['first']], self::receiptDelay($done['order']));
        } else {
            Subscriptions::paid($done['order']);
            self::upsellAdded($done['order'], (array) $done['item']);
        }
        return true;
    }

    /** A payment the service says failed or was cancelled (nothing changes if it's already paid). */
    public static function markFailed(int $paymentId, string $status): void
    {
        Db::run("UPDATE payments SET status = ?, updated_at = ? WHERE id = ? AND status IN ('pending', 'review')", [$status === 'cancelled' ? 'cancelled' : 'failed', now(), $paymentId]);
    }

    /** A person marks an order paid (cash on delivery collected, bank transfer seen). */
    public static function markPaidByHand(array $order): bool
    {
        $p = Db::one("SELECT * FROM payments WHERE order_id = ? AND kind = 'initial' ORDER BY id DESC LIMIT 1", [$order['id']]);
        $owed = max(0, (int) $order['total_minor'] - (int) $order['paid_minor']);
        if ($p && $p['status'] !== 'paid') {
            if ((int) $p['amount_minor'] !== $owed && $owed > 0) {
                Db::update('payments', ['amount_minor' => $owed, 'updated_at' => now()], 'id = ?', [$p['id']]);
            }
            return self::markPaid((int) $p['id'], ['amount_minor' => $owed ?: (int) $p['amount_minor'], 'currency' => $order['currency'], 'reference' => 'manual']);
        }
        return false;
    }

    /**
     * An upsell taken without a new online payment: an offline order (it's paid on delivery with
     * the rest), or a saved card charged at once ($paymentId set).
     */
    public static function addItem(array $order, array $item, ?int $paymentId = null, bool $inTx = false): void
    {
        $fn = function () use ($order, $item, $paymentId) {
            $o = Db::one('SELECT * FROM orders WHERE id = ? FOR UPDATE', [$order['id']]);
            Db::insert('order_items', ['order_id' => $o['id'], 'product_id' => $item['product_id'] ?? null, 'step_id' => $item['step_id'] ?? null,
                'kind' => $item['kind'] ?? 'upsell', 'name' => (string) $item['name'], 'qty' => (int) ($item['qty'] ?? 1),
                'unit_minor' => (int) $item['unit_minor'], 'total_minor' => (int) $item['total_minor'], 'tax_bp' => (int) ($item['tax_bp'] ?? 0), 'payment_id' => $paymentId, 'created_at' => now()]);
            // Its tax joins the order's: added to what's owed when prices don't include it.
            $tax = self::itemTax($o, $item);
            $owed = (int) $item['total_minor'] + $tax['added'];
            $paid = $paymentId ? $owed : 0;
            Db::run('UPDATE orders SET subtotal_minor = subtotal_minor + ?, tax_minor = tax_minor + ?, tax = ?, total_minor = total_minor + ?, paid_minor = paid_minor + ?, updated_at = ? WHERE id = ?',
                [(int) $item['total_minor'], $tax['tax'], ($d = Tax::merge(json_col($o['tax']) ?: null, $tax['detail'])) ? json_encode($d) : null, $owed, $paid, now(), $o['id']]);
            if (!empty($item['product_id'])) {
                Db::run('UPDATE products SET stock = GREATEST(stock - ?, 0) WHERE id = ? AND stock IS NOT NULL', [(int) ($item['qty'] ?? 1), (int) $item['product_id']]);
            }
            Db::run('UPDATE customers SET total_minor = total_minor + ? WHERE id = ?', [(int) $item['total_minor'], (int) $o['customer_id']]);
            if (!empty($item['step_id']) && !empty($item['variant_id'])) {
                Visits::conversion((int) $item['variant_id'], (int) $item['step_id'], self::tz((int) $o['store_id']), (int) $item['total_minor']);
            }
        };
        $inTx ? $fn() : Db::tx($fn);
        if (!$inTx && !$paymentId) {
            self::upsellAdded((int) $order['id'], $item);
        }
    }

    /**
     * The tax on an order's items as they are, with a new discount code ($coupon) or its own discount.
     * Each item keeps the rate it was ordered at; whether prices include tax is the store's setting now.
     */
    public static function taxFor(array $order, array $store, ?array $coupon): array
    {
        $items = Db::all('SELECT total_minor, tax_bp FROM order_items WHERE order_id = ? ORDER BY id', [$order['id']]);
        $was = json_col($order['tax'] ?? null);
        $discount = $coupon !== null ? (int) $coupon['discount'] : (int) $order['discount_minor'];
        $onShip = $coupon !== null ? ($coupon['kind'] ?? '') === 'shipping' : (int) ($was['ship_off'] ?? 0) > 0;
        return Tax::work($store, $items, $onShip ? 0 : $discount, (int) $order['shipping_minor'], $onShip ? $discount : 0);
    }

    /** The tax on one item added to an order later (an upsell), the way the order was taxed. */
    public static function itemTax(array $order, array $item): array
    {
        $store = Publisher::loadStore((int) $order['store_id']);
        $was = json_col($order['tax'] ?? null);
        if ($was) {
            // The order's own rule (prices with tax or without), even if the store's setting changed since.
            $store['settings']['tax'] = ['on' => 1, 'rate' => $store['settings']['tax']['rate'] ?? 0, 'name' => $was['name'] ?? 'Tax',
                'included' => !empty($was['included']) ? '1' : '0', 'number' => $was['number'] ?? ''];
        }
        return Tax::work($store, [['total_minor' => (int) $item['total_minor'], 'tax_bp' => (int) ($item['tax_bp'] ?? 0)]], 0, 0, 0);
    }

    /** Count the sale once: stock, the discount code's uses, the buyer's totals, the page's conversion. */
    private static function countSale(int $orderId): void
    {
        $o = Db::one('SELECT * FROM orders WHERE id = ?', [$orderId]);
        foreach (Db::all('SELECT product_id, qty FROM order_items WHERE order_id = ? AND product_id IS NOT NULL', [$orderId]) as $i) {
            Db::run('UPDATE products SET stock = GREATEST(stock - ?, 0) WHERE id = ? AND stock IS NOT NULL', [(int) $i['qty'], (int) $i['product_id']]);
        }
        if ($o['coupon'] !== '') {
            Db::run('UPDATE coupons SET used = used + 1 WHERE store_id = ? AND code = ?', [$o['store_id'], $o['coupon']]);
        }
        Db::run('UPDATE customers SET total_minor = total_minor + ?, orders_count = orders_count + 1, last_order_at = ? WHERE id = ?',
            [(int) $o['total_minor'], now(), (int) $o['customer_id']]);
        // A sale for every page version the buyer saw on the way (split tests compare these).
        $att = json_col($o['attribution']);
        $seen = (array) ($att['seen'] ?? []);
        if (!empty($att['variant']) && $o['checkout_step_id']) {
            $seen[(int) $o['checkout_step_id']] = (int) $att['variant'];
        }
        foreach ($seen as $stepId => $variantId) {
            Visits::conversion((int) $variantId, (int) $stepId, self::tz((int) $o['store_id']), (int) $o['total_minor']);
        }
    }

    /** Wait a few minutes before the receipt when upsells follow the checkout, so it lists them too. */
    private static function receiptDelay(int $orderId): int
    {
        $o = Db::one('SELECT checkout_step_id FROM orders WHERE id = ?', [$orderId]);
        $step = $o && $o['checkout_step_id'] ? Db::one('SELECT * FROM steps WHERE id = ?', [$o['checkout_step_id']]) : null;
        $next = $step ? Flow::nextStep($step) : null;
        return $next && in_array($next['kind'], ['upsell', 'downsell'], true) ? 240 : 0;
    }

    /** The job after a sale: emails, then every module listening (ad events, webhooks, CRM ...). */
    public static function afterPaid(int $orderId, bool $first = true): void
    {
        $o = self::find($orderId);
        if (!$o) {
            return;
        }
        $store = Publisher::loadStore((int) $o['store_id']);
        self::emailReceipt($o, $store);
        // An order paid on delivery was announced when it was placed (afterPlaced): ad platforms
        // and webhooks hear about each sale once. Its payment shows up as an order.status change.
        if ($first) {
            self::emailOwner($o, $store);
            Hooks::fire('order.paid', $o, $store);
        }
    }

    /** An offline order was placed (cash on delivery, bank transfer): tell the buyer and the seller. */
    public static function afterPlaced(int $orderId): void
    {
        $o = self::find($orderId);
        if (!$o) {
            return;
        }
        $store = Publisher::loadStore((int) $o['store_id']);
        self::emailReceipt($o, $store);
        self::emailOwner($o, $store);
        Hooks::fire('order.paid', $o, $store);
    }

    private static function upsellAdded(int $orderId, array $item): void
    {
        $o = self::find($orderId);
        if ($o) {
            Hooks::fire('order.upsell', $o, $item, Publisher::loadStore((int) $o['store_id']));
        }
    }

    // ---- Changing an order -----------------------------------------------------------------------

    /**
     * Mark an order sent (or not sent after all), with an optional tracking number: Studio's button
     * and the Developer API both use this. $log adds to the activity line ("by" => "API key Shop").
     * Returns null, or why it can't be done.
     */
    public static function markSent(array $order, bool $sent = true, string $tracking = '', array $log = []): ?string
    {
        if (in_array($order['status'], ['cancelled', 'refunded', 'pending', 'failed', 'abandoned', 'returned'], true)) {
            return 'Only orders that are paid, or to be paid on delivery, can be marked sent.';
        }
        $tracking = $sent ? mb_substr(trim($tracking), 0, 120) : '';
        Db::update('orders', ['fulfillment' => $sent ? 'fulfilled' : 'unfulfilled', 'tracking' => $tracking, 'updated_at' => now()], 'id = ?', [$order['id']]);
        if ($sent && $order['status'] === 'paid') {
            self::setStatus(['fulfillment' => 'fulfilled'] + $order, 'fulfilled');
        } elseif (!$sent && $order['status'] === 'fulfilled') {
            self::setStatus($order, 'paid');
        }
        Core::activity($sent ? 'order.sent' : 'order.unsent', 'order:' . $order['id'], array_filter(['tracking' => $tracking] + $log));
        if ($sent && ($o = self::find((int) $order['id']))) {
            Hooks::fire('order.sent', $o, $tracking, Publisher::loadStore((int) $o['store_id']));
        }
        return null;
    }

    /**
     * The parcel came back: the buyer didn't take it or pay. Its items go back in stock and the
     * contact's totals drop. Only for orders to be paid on delivery with nothing paid yet ($by notes
     * who saw it, like the courier's update). Returns null, or why it can't be done.
     */
    public static function markReturned(array $order, array $log = []): ?string
    {
        if ($order['status'] !== 'awaiting' || (int) $order['paid_minor'] > 0) {
            return 'Only orders to be paid on delivery, with nothing paid yet, can be marked returned. For a paid order, refund it.';
        }
        self::setStatus($order, 'returned');
        if ($order['customer_id']) {
            Db::run('UPDATE customers SET total_minor = GREATEST(total_minor - ?, 0), orders_count = GREATEST(orders_count - 1, 0) WHERE id = ?', [(int) $order['total_minor'], $order['customer_id']]);
        }
        Core::activity('order.returned', 'order:' . $order['id'], $log);
        return null;
    }

    /** Move an order to another status (from Studio), with the hook modules listen to. */
    public static function setStatus(array $order, string $to, array $extra = []): void
    {
        if (!isset(self::STATUSES[$to]) || $order['status'] === $to) {
            return;
        }
        Db::update('orders', ['status' => $to, 'updated_at' => now()] + $extra, 'id = ?', [$order['id']]);
        // Stock goes back only when it was taken: once the sale counted (paid, or placed to pay on delivery).
        if (in_array($to, ['cancelled', 'refunded', 'returned'], true) && in_array($order['status'], self::SOLD, true)) {
            foreach (Db::all('SELECT product_id, qty FROM order_items WHERE order_id = ? AND product_id IS NOT NULL', [$order['id']]) as $i) {
                Db::run('UPDATE products SET stock = stock + ? WHERE id = ? AND stock IS NOT NULL', [(int) $i['qty'], (int) $i['product_id']]);
            }
        }
        self::statusChanged((int) $order['id'], $order['status'], $to);
    }

    /** Cancel an order with nothing paid on it: stock back when the sale had counted, the contact's totals too. */
    public static function cancel(array $order): void
    {
        self::setStatus($order, 'cancelled');
        if (in_array($order['status'], self::SOLD, true) && $order['customer_id']) {
            Db::run('UPDATE customers SET total_minor = GREATEST(total_minor - ?, 0), orders_count = GREATEST(orders_count - 1, 0) WHERE id = ?',
                [(int) $order['total_minor'], $order['customer_id']]);
        }
    }

    /**
     * Refund every paid payment of an order: through its payment service when the method can, else
     * recorded as refunded by hand (cash, bank transfer). Returns null, or what went wrong.
     */
    public static function refund(array $order): ?string
    {
        $store = Publisher::loadStore((int) $order['store_id']);
        $total = 0;
        foreach (Db::all("SELECT * FROM payments WHERE order_id = ? AND status = 'paid' ORDER BY id", [$order['id']]) as $p) {
            $g = Packages::gateway($p['gateway']);
            $ref = 'manual';
            if ($g && !$g->isOffline() && $g->can('refund') && ($p['reference'] ?? '') !== 'manual') {
                try {
                    $r = $g->refund(['payment_id' => self::paymentCode($p, $order), 'reference' => $p['reference'], 'amount_minor' => (int) $p['amount_minor'],
                        'currency' => $p['currency']], (int) $p['amount_minor']);
                } catch (\Throwable $e) {
                    Log::warning($g->name() . ' refund of payment ' . $p['id'] . ' failed: ' . $e->getMessage());
                    $r = ['status' => 'failed', 'error' => $e->getMessage()];
                }
                if (!in_array($r['status'] ?? '', ['refunded', 'pending'], true)) {
                    return $g->name() . ' did not refund ' . money($p['amount_minor'], $p['currency']) . ($total ? ' (the payments before it were refunded)' : '')
                        . '. ' . (isset($r['error']) ? 'It said: ' . $r['error'] : 'Check its dashboard.');
                }
                $ref = (string) ($r['reference'] ?? '');
            }
            $d = json_col($p['detail']);
            $d['refund'] = ['reference' => $ref, 'at' => now()];
            Db::update('payments', ['status' => 'refunded', 'detail' => $d, 'updated_at' => now()], 'id = ?', [$p['id']]);
            $total += (int) $p['amount_minor'];
        }
        if ($order['customer_id']) {
            Db::run('UPDATE customers SET total_minor = GREATEST(total_minor - ?, 0) WHERE id = ?', [$total, $order['customer_id']]);
        }
        self::setStatus($order, 'refunded');
        Subscriptions::refunded($order); // a refunded first payment or renewal ends its subscription
        $o = self::find((int) $order['id']);
        if ($o) {
            Hooks::fire('order.refunded', $o, $total, $store);
        }
        return null;
    }

    private static function statusChanged(int $orderId, string $from, string $to): void
    {
        if ($from === $to) {
            return;
        }
        $o = self::find($orderId);
        if ($o) {
            Hooks::fire('order.status', $o, $from, $to);
        }
    }

    // ---- Finishing an unfinished order ------------------------------------------------------------

    /**
     * The link that brings a buyer back to an order they didn't finish paying for: it opens a page
     * with the order and the ways to pay. With $code, a discount code is applied on that page; the
     * link is signed, so only links Venturi made carry codes the order form doesn't take.
     */
    public static function finishUrl(array $order, array $store, string $code = ''): string
    {
        $url = Publisher::origin($store, true) . site_path('_v/finish/' . $order['token']);
        $code = strtoupper(trim($code));
        return $code === '' ? $url : $url . '?c=' . rawurlencode($code) . '&s=' . self::codeSig($order, $code);
    }

    /** True when $sig is the signature finishUrl() gave this order and code. */
    public static function codeSigned(array $order, string $code, string $sig): bool
    {
        return $code !== '' && hash_equals(self::codeSig($order, strtoupper($code)), $sig);
    }

    private static function codeSig(array $order, string $code): string
    {
        return substr(Crypto::hash($order['token'] . '|' . $code, 'finish-code'), 0, 20);
    }

    /**
     * The buyer finishes an order they left: the chosen way to pay, the discount (a code, or none to
     * keep the one it has), then a new payment for what's owed. Offline (cash on delivery) it's
     * placed and counted at once, as at the order form. Returns ['order' => row, 'payment' => row], or
     * null when the order can no longer be finished (paid meanwhile, cancelled).
     */
    public static function finish(array $order, string $method, bool $offline, ?array $coupon): ?array
    {
        return Db::tx(function () use ($order, $method, $offline, $coupon) {
            $o = Db::one('SELECT * FROM orders WHERE id = ? FOR UPDATE', [$order['id']]);
            if (!$o || !in_array($o['status'], self::UNFINISHED, true)) {
                return null;
            }
            $discount = $coupon !== null ? (int) $coupon['discount'] : (int) $o['discount_minor'];
            $tax = self::taxFor($o, Publisher::loadStore((int) $o['store_id']), $coupon);
            $total = max(0, (int) $o['subtotal_minor'] + (int) $o['shipping_minor'] - $discount) + $tax['added'];
            Db::update('orders', ['discount_minor' => $discount, 'tax_minor' => $tax['tax'], 'tax' => $tax['detail'], 'total_minor' => $total, 'coupon' => $coupon !== null ? (string) $coupon['code'] : $o['coupon'],
                'payment_method' => $method, 'status' => $offline ? 'awaiting' : 'pending', 'updated_at' => now()], 'id = ?', [$o['id']]);
            // Earlier tries that never went through are closed, so only this one can be paid.
            Db::run("UPDATE payments SET status = 'cancelled', updated_at = ? WHERE order_id = ? AND kind = 'initial' AND status IN ('pending', 'failed')", [now(), $o['id']]);
            $paymentId = Db::insert('payments', ['order_id' => $o['id'], 'gateway' => $method, 'kind' => 'initial', 'amount_minor' => $total,
                'currency' => $o['currency'], 'status' => 'pending', 'detail' => ['step' => (int) $o['checkout_step_id'], 'how' => 'next', 'finish' => 1],
                'created_at' => now(), 'updated_at' => now()]);
            if ($offline) {
                self::countSale((int) $o['id']);
            }
            return ['order' => Db::one('SELECT * FROM orders WHERE id = ?', [$o['id']]), 'payment' => Db::one('SELECT * FROM payments WHERE id = ?', [$paymentId])];
        });
    }

    // ---- Cash on delivery: confirming, and numbers with returned parcels ----------------------------

    /** The link a buyer taps to confirm (or cancel) a cash-on-delivery order before it's sent. */
    public static function confirmUrl(array $order, array $store): string
    {
        return Publisher::origin($store, true) . site_path('_v/confirm/' . $order['token']);
    }

    /** True for an order paid on delivery, placed, not yet confirmed and not yet sent. */
    public static function needsConfirming(array $order): bool
    {
        return $order['status'] === 'awaiting' && $order['payment_method'] === 'cod' && empty($order['confirmed_at']) && $order['fulfillment'] !== 'fulfilled';
    }

    /** Mark a cash-on-delivery order confirmed: 'buyer' (they tapped the link) or the team member's name. */
    public static function confirm(array $order, string $by): bool
    {
        $done = Db::run("UPDATE orders SET confirmed_at = ?, confirmed_by = ?, updated_at = ? WHERE id = ? AND confirmed_at IS NULL AND status = 'awaiting'",
            [now(), mb_substr($by, 0, 40), now(), $order['id']])->rowCount() === 1;
        if ($done) {
            $o = self::find((int) $order['id']);
            if ($o) {
                Hooks::fire('order.confirmed', $o, $by);
            }
        }
        return $done;
    }

    /**
     * What happened to earlier orders from the same phone number (in every store), for the warning on
     * an order: ['returned' => n, 'refused' => n (cash-on-delivery orders cancelled before they were
     * paid), 'orders' => [[id, number, status, store_id], ...]].
     */
    public static function history(string $phone, int $exceptOrderId = 0): array
    {
        $out = ['returned' => 0, 'refused' => 0, 'orders' => []];
        $key = self::phoneKey($phone);
        if ($key === '') {
            return $out;
        }
        foreach (Db::all("SELECT id, number, status, store_id, payment_method, paid_minor FROM orders WHERE phone_key = ? AND id <> ? AND status IN ('returned', 'cancelled') ORDER BY id DESC LIMIT 50",
            [$key, $exceptOrderId]) as $r) {
            if ($r['status'] === 'returned') {
                $out['returned']++;
            } elseif ($r['payment_method'] === 'cod' && (int) $r['paid_minor'] === 0) {
                $out['refused']++;
            } else {
                continue;
            }
            $out['orders'][] = $r;
        }
        return $out;
    }

    // ---- Reading ---------------------------------------------------------------------------------

    public static function find(int $id): ?array
    {
        $o = Db::one('SELECT * FROM orders WHERE id = ?', [$id]);
        return $o ? self::view($o) : null;
    }

    /** Campaign tags as the browser keeps them (short) and their usual names. */
    public const SOURCE_KEYS = ['src' => 'utm_source', 'med' => 'utm_medium', 'cmp' => 'utm_campaign', 'cid' => 'utm_id', 'cnt' => 'utm_content', 'trm' => 'utm_term', 'ref' => 'referrer', 'lp' => 'landing_page'];

    /**
     * Where a buyer came from, with the campaign tags also under their usual names (utm_source and
     * so on). Ad click ids and every other key stay as they are.
     */
    public static function sourceNames(array $att): array
    {
        foreach (self::SOURCE_KEYS as $k => $name) {
            if (($att[$k] ?? '') !== '' && ($att[$name] ?? '') === '') {
                $att[$name] = (string) $att[$k];
            }
        }
        return $att;
    }

    /**
     * An order as webhooks and the developer API share it. Amounts are integers in the currency's
     * minor unit (cents: 4990 is 49.90), times are UTC in ISO 8601.
     */
    public static function export(array $o): array
    {
        if (!isset($o['items'])) {
            $o = self::view($o);
        }
        $att = (array) $o['attribution'];
        $src = [];
        foreach (self::SOURCE_KEYS as $k => $name) {
            if (($att[$k] ?? '') !== '') {
                $src[$name] = (string) $att[$k];
            }
        }
        return [
            'id' => (int) $o['id'], 'number' => (int) $o['number'], 'store_id' => (int) $o['store_id'], 'flow_id' => $o['flow_id'] ? (int) $o['flow_id'] : null,
            'subscription_id' => !empty($o['subscription_id']) ? (int) $o['subscription_id'] : null,
            'status' => $o['status'], 'currency' => $o['currency'],
            'subtotal' => (int) $o['subtotal_minor'], 'discount' => (int) $o['discount_minor'], 'shipping' => (int) $o['shipping_minor'],
            'tax' => (int) $o['tax_minor'], 'tax_detail' => json_col($o['tax']) ?: null, 'total' => (int) $o['total_minor'], 'paid' => (int) $o['paid_minor'], 'total_text' => money((int) $o['total_minor'], $o['currency']),
            'customer' => ['id' => $o['customer_id'] ? (int) $o['customer_id'] : null, 'name' => $o['name'], 'email' => $o['email'], 'phone' => $o['phone']],
            'address' => $o['address'] ?: null,
            'items' => array_map(fn($i) => ['product_id' => $i['product_id'] ? (int) $i['product_id'] : null, 'kind' => $i['kind'], 'name' => $i['name'],
                'qty' => (int) $i['qty'], 'unit' => (int) $i['unit_minor'], 'total' => (int) $i['total_minor'], 'tax_rate' => (int) ($i['tax_bp'] ?? 0)], $o['items']),
            'payment_method' => $o['payment_method'], 'coupon' => $o['coupon'] !== '' ? $o['coupon'] : null,
            'fulfillment' => $o['fulfillment'], 'tracking' => $o['tracking'] !== '' ? $o['tracking'] : null,
            'source' => $src ?: null,
            'created_at' => self::iso($o['created_at']), 'paid_at' => self::iso($o['paid_at']), 'updated_at' => self::iso($o['updated_at']),
        ];
    }

    /** A contact in the same shape. */
    public static function exportContact(array $c): array
    {
        $t = json_col($c['first_touch'] ?? null);
        return [
            'id' => (int) $c['id'], 'store_id' => (int) $c['store_id'], 'name' => $c['name'], 'email' => $c['email'], 'phone' => $c['phone'],
            'country' => $c['country'] !== '' ? $c['country'] : null, 'tags' => array_values(array_filter(array_map('trim', explode(',', (string) $c['tags'])))),
            'orders' => (int) $c['orders_count'], 'spent' => (int) $c['total_minor'],
            'source' => array_filter(['utm_source' => $t['src'] ?? null, 'utm_medium' => $t['med'] ?? null, 'utm_campaign' => $t['cmp'] ?? null, 'landing_page' => $t['lp'] ?? null]) ?: null,
            'created_at' => self::iso($c['created_at']), 'last_order_at' => self::iso($c['last_order_at'] ?? null),
        ];
    }

    private static function iso(?string $t): ?string
    {
        return $t ? str_replace(' ', 'T', $t) . 'Z' : null;
    }

    /** An order with what pages and emails show: items, address, payment instructions, downloads. */
    public static function view(array $o): array
    {
        $o['items'] = Db::all('SELECT * FROM order_items WHERE order_id = ? ORDER BY id', [$o['id']]);
        $o['address'] = json_col($o['address']);
        $o['attribution'] = json_col($o['attribution']);
        $o['instructions'] = '';
        $g = $o['payment_method'] !== '' ? Packages::gateway($o['payment_method']) : null;
        $o['method_name'] = $g ? $g->name() : ($o['payment_method'] === 'free' ? 'Free' : $o['payment_method']);
        if ($g && $g->isOffline() && $o['status'] === 'awaiting') {
            try {
                $o['instructions'] = $g->instructions($o);
            } catch (\Throwable $e) {
                Log::error($e);
            }
        }
        $o['downloads'] = in_array($o['status'], ['paid', 'fulfilled'], true) ? self::downloads($o) : [];
        return $o;
    }

    /** Download links for the digital products in a paid order (each good for 30 days from now). */
    public static function downloads(array $o): array
    {
        $out = [];
        foreach ($o['items'] as $i) {
            if (!$i['product_id']) {
                continue;
            }
            $p = Db::one("SELECT name, file FROM products WHERE id = ? AND kind = 'digital' AND file <> ''", [$i['product_id']]);
            if ($p) {
                $out[] = ['name' => $p['name'], 'url' => site_path('_v/download/' . self::downloadToken((int) $o['id'], (int) $i['id'], time() + 30 * 86400))];
            }
        }
        return $out;
    }

    public static function downloadToken(int $orderId, int $itemId, int $expires): string
    {
        $payload = $orderId . '.' . $itemId . '.' . $expires;
        return $payload . '.' . substr(Crypto::hash($payload, 'download'), 0, 32);
    }

    /** [order id, item id] from a download token, or null when it's forged or expired. */
    public static function readDownloadToken(string $token): ?array
    {
        if (!preg_match('/^(\d+)\.(\d+)\.(\d+)\.([a-f0-9]{32})$/', $token, $m)) {
            return null;
        }
        $payload = $m[1] . '.' . $m[2] . '.' . $m[3];
        if (!hash_equals(substr(Crypto::hash($payload, 'download'), 0, 32), $m[4]) || (int) $m[3] < time()) {
            return null;
        }
        return [(int) $m[1], (int) $m[2]];
    }

    // ---- Buyers ----------------------------------------------------------------------------------

    /** Find or add the buyer (by email, else by phone). Returns the customer id. */
    public static function customer(int $storeId, array $b, array $touch = []): int
    {
        $email = strtolower(trim((string) ($b['email'] ?? '')));
        $email = filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
        $phone = self::phone((string) ($b['phone'] ?? ''));
        $country = strtoupper((string) ($b['address']['country'] ?? $b['country'] ?? ''));
        $row = $email ? Db::one('SELECT * FROM customers WHERE store_id = ? AND email = ?', [$storeId, $email]) : null;
        if (!$row && $phone !== '') {
            $row = Db::one('SELECT * FROM customers WHERE store_id = ? AND phone = ? ORDER BY email IS NULL DESC, id LIMIT 1', [$storeId, $phone]);
        }
        if ($row) {
            $set = ['updated_at' => now()];
            if (trim((string) ($b['name'] ?? '')) !== '') {
                $set['name'] = mb_substr(trim((string) $b['name']), 0, 160);
            }
            if ($phone !== '' && $row['phone'] !== $phone) {
                $set['phone'] = $phone;
            }
            if ($email && !$row['email'] && !Db::value('SELECT id FROM customers WHERE store_id = ? AND email = ?', [$storeId, $email])) {
                $set['email'] = $email;
            }
            if ($country !== '' && strlen($country) === 2) {
                $set['country'] = $country;
            }
            Db::update('customers', $set, 'id = ?', [$row['id']]);
            return (int) $row['id'];
        }
        $id = Db::insert('customers', ['store_id' => $storeId, 'email' => $email, 'name' => mb_substr(trim((string) ($b['name'] ?? '')), 0, 160),
            'phone' => $phone, 'country' => strlen($country) === 2 ? $country : '', 'tags' => null, 'first_touch' => $touch ?: null,
            'created_at' => now(), 'updated_at' => now()]);
        $c = Db::one('SELECT * FROM customers WHERE id = ?', [$id]);
        Hooks::fire('contact.created', $c, Publisher::loadStore($storeId));
        return $id;
    }

    /** A phone number as digits with an optional leading +. */
    /** The last 9 digits of a phone number ('' under 7): the same number written locally or with its country code. */
    public static function phoneKey(string $p): string
    {
        $digits = (string) preg_replace('/\D+/', '', $p);
        return strlen($digits) >= 7 ? substr($digits, -9) : '';
    }

    public static function phone(string $p): string
    {
        $p = trim($p);
        $plus = str_starts_with($p, '+');
        $digits = preg_replace('/\D+/', '', $p);
        return $digits === '' ? '' : ($plus ? '+' : '') . substr($digits, 0, 20);
    }

    /** Add tags to a buyer ("lead", "webinar-may"). */
    public static function tag(int $customerId, array $tags): void
    {
        $c = Db::one('SELECT tags FROM customers WHERE id = ?', [$customerId]);
        if (!$c) {
            return;
        }
        $now = array_filter(array_map('trim', explode(',', (string) $c['tags'])));
        foreach ($tags as $t) {
            $t = mb_substr(trim((string) preg_replace('/[,\s]+/', '-', mb_strtolower((string) $t))), 0, 40);
            if ($t !== '' && !in_array($t, $now, true)) {
                $now[] = $t;
            }
        }
        Db::update('customers', ['tags' => implode(',', $now) ?: null, 'updated_at' => now()], 'id = ?', [$customerId]);
    }

    public static function event(int $customerId, string $kind, array $data = []): void
    {
        Db::insert('contact_events', ['customer_id' => $customerId, 'kind' => $kind, 'data' => $data ?: null, 'created_at' => now()]);
    }

    // ---- Emails ----------------------------------------------------------------------------------

    public static function emailReceipt(array $o, array $store): void
    {
        if ($o['email'] === '') {
            return;
        }
        $subject = Words::get($store, 'email.receipt.subject', ['order' => $o['number'], 'store' => $store['name']]);
        $html = Mailer::layout($store, Words::get($store, 'email.receipt.title', ['name' => $o['name'], 'order' => $o['number']]),
            render('emails/receipt', ['o' => $o, 'store' => $store]));
        Mailer::queue($o['email'], $subject, $html, ['name' => $store['name'], 'reply_to' => $store['email']]);
    }

    public static function emailOwner(array $o, array $store): void
    {
        $to = (string) ($store['settings']['notify_to'] ?? '') ?: $store['email'] ?: (string) Db::value("SELECT email FROM users WHERE role = 'owner' ORDER BY id LIMIT 1");
        if ($to === '' || !empty($store['settings']['notify_off'])) {
            return;
        }
        $html = Mailer::layout($store, 'New order #' . $o['number'] . ' · ' . money($o['total_minor'], $o['currency']),
            render('emails/new-order', ['o' => $o, 'store' => $store]));
        Mailer::queue($to, 'New order #' . $o['number'] . ' · ' . money($o['total_minor'], $o['currency']) . ' · ' . $o['name'], $html);
    }

    // ---- Small things ----------------------------------------------------------------------------

    /** A 43-character secret that names an order on the buyer's device and in links. */
    public static function token(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }

    private static function tz(int $storeId): string
    {
        return (string) (Db::value('SELECT timezone FROM stores WHERE id = ?', [$storeId]) ?: 'UTC');
    }
}
