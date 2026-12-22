<?php
// What buyers send: the order form, a discount code, an upsell answer, a lead form, and what
// payment services send back. Every price is worked out here from the database, never taken
// from the page; every payment goes through Orders::markPaid.

declare(strict_types=1);

namespace Venturi\Controllers;

use Venturi\Checkout as Co;
use Venturi\Db;
use Venturi\Flow;
use Venturi\Hooks;
use Venturi\Jobs;
use Venturi\Lang;
use Venturi\Log;
use Venturi\Orders;
use Venturi\Packages;
use Venturi\PaymentGateway;
use Venturi\Publisher;
use Venturi\Subscriptions;
use Venturi\Throttle;
use Venturi\Visits;
use Venturi\Words;

final class Checkout
{
    // ---- The order form --------------------------------------------------------------------------

    /** The order form's own script is asking (it takes the card right there): answers are JSON, nobody is sent anywhere. */
    private static bool $script = false;

    public function submit(string $stepId): void
    {
        self::sameSite();
        self::$script = ($_POST['on_page'] ?? '') === '1';
        [$step, $store] = self::step((int) $stepId, ['checkout']);
        $here = Publisher::path($store, $step['slug']);
        if (trim((string) ($_POST['website'] ?? '')) !== '') {
            self::go($here); // a bot filled the hidden field: send it back, place nothing
        }
        if (Throttle::check('checkout:' . client_ip(), 40, 600)) {
            abort(429);
        }
        $s = Co::settings($step);
        $in = $_POST;
        $quote = Co::quote($step, $store, $in);
        if ($quote['error'] !== null) {
            self::go($here, str_contains($quote['error'], 'code') ? 'code' : 'gone');
        }
        // Paid right here, the buyer sees no other page with the total on it: they must have seen this one.
        if (self::$script && (int) ($in['shown'] ?? -1) !== $quote['total']) {
            json_out(['error' => 'total', 'total' => $quote['total'], 'discount' => $quote['discount'], 'kind' => (string) ($quote['coupon']['kind'] ?? '')], 409);
        }

        // The buyer.
        $str = fn(string $k, int $max) => mb_substr(trim((string) ($in[$k] ?? '')), 0, $max);
        $buyer = ['name' => $str('name', 160), 'email' => strtolower($str('email', 190)), 'phone' => Orders::phone($str('phone', 40)), 'address' => null];
        if ($quote['repeats']) {
            $s['email'] = 'required'; // renewals and the members area are emailed
        }
        $bad = $buyer['name'] === ''
            || ($s['email'] === 'required' && !filter_var($buyer['email'], FILTER_VALIDATE_EMAIL))
            || ($buyer['email'] !== '' && !filter_var($buyer['email'], FILTER_VALIDATE_EMAIL))
            || ($s['phone'] === 'required' && strlen(ltrim($buyer['phone'], '+')) < 6);
        if ($s['email'] === 'off') {
            $buyer['email'] = '';
        }
        if ($s['address'] === 'required' || ($s['address'] === 'auto' && $quote['physical'])) {
            $country = strtoupper($str('country', 2));
            $buyer['address'] = ['line1' => $str('line1', 190), 'line2' => $str('line2', 190), 'city' => $str('city', 120), 'state' => $str('state', 120),
                'postcode' => $str('postcode', 20), 'country' => $country !== '' && \Venturi\Countries::name($country) !== $country ? $country : $store['country']];
            $bad = $bad || $buyer['address']['line1'] === '' || $buyer['address']['city'] === '' || $buyer['address']['postcode'] === '';
        }
        if ($bad) {
            self::go($here, 'fields');
        }

        // How they pay.
        $methods = Packages::gatewaysFor($store['currency']);
        if ($s['methods']) {
            $methods = array_intersect_key($methods, array_flip((array) $s['methods']));
        }
        $method = (string) ($in['method'] ?? '');
        if ($quote['total'] === 0) {
            $method = 'free';
        } elseif (!isset($methods[$method])) {
            self::go($here, 'method');
        }
        $g = $method === 'free' ? null : $methods[$method]['gateway'];
        $offline = $g?->isOffline() ?? false;
        if ($g && $g->turnsAway($buyer)) {
            self::go($here, 'cod'); // cash on delivery isn't offered to this number: pick another way
        }

        // The card is kept with the payment service for one-click upsells and renewals (never here). A form on
        // the page was drawn for one or the other, so it says which; the service refuses a payment that differs.
        $keep = $g && $g->can('one_click') && (self::$script ? ($in['keep'] ?? '') === '1' : (self::upsellsFollow($step) || $quote['repeats']));

        // The button pressed again, after a payment on this page that didn't go through as far as the page knows.
        $before = Orders::paymentByCode((string) ($in['again'] ?? ''));
        $had = $before ? self::buyerOrder((int) $store['id'], (int) $step['flow_id']) : null;
        if ($had && (int) $before['order_id'] === (int) $had['id']) {
            // It did go through, but the line dropped before the page heard: that order stands, and nothing is
            // charged again. Only a buyer who came back to this page for something else gets a new order.
            if (self::paidAfterAll($before, $had) && (($in['back'] ?? '') !== '1' || Orders::sameContents($had, $quote))) {
                self::go(self::after($store, $step, 'next', $had));
            }
            // It didn't (a card declined, or the form there gave up and the service's page takes over): the same order, not one more.
            if ($method !== 'free' && !$offline && ($same = Orders::tryAgain($had, $before, $step, $quote, $buyer, $method))) {
                if (self::$script) {
                    json_out(['code' => Orders::paymentCode($same['payment'], $same['order']), 'same' => true]);
                }
                self::startPayment($store, $same['order'], $same['payment'], $g, $here, $keep);
            }
        }

        $touch = self::touch($step, (int) ($in['v'] ?? 0));
        ['order' => $order, 'payment' => $payment] = Orders::create($store, $step, $quote, $buyer, $method, $offline, $touch);
        self::rememberOrder($order['token']);
        Hooks::fire('checkout.started', Orders::view($order), $store);

        if ($method === 'free') {
            Orders::markPaid((int) $payment['id'], ['amount_minor' => 0, 'currency' => $store['currency'], 'reference' => 'free']);
            self::go(self::after($store, $step, 'next', $order));
        }
        if ($offline) {
            Jobs::push('order.placed', ['order_id' => (int) $order['id']], self::receiptDelay($step));
            self::go(self::after($store, $step, 'next', $order));
        }
        self::startPayment($store, $order, $payment, $g, $here, $keep, self::$script && Publisher::onPage($methods[$method], $store) !== null);
    }

    /** Check a discount code (the "Apply" button): JSON with the discount. */
    public function coupon(string $stepId): void
    {
        self::sameSite();
        [$step, $store] = self::step((int) $stepId, ['checkout']);
        if (Throttle::check('coupon:' . client_ip(), 30, 600)) {
            json_out(['message' => Lang::t('Too many tries. Wait a minute, then try again.', $store)], 429);
        }
        $q = Co::quote($step, $store, $_POST);
        if ($q['error'] !== null) {
            json_out(['discount' => 0, 'message' => Lang::t($q['error'], $store)], 422);
        }
        $d = (int) $q['discount'];
        json_out(['discount' => $d, 'kind' => (string) ($q['coupon']['kind'] ?? ''), 'message' => $d > 0 ? '−' . money($d, $store['currency']) : Lang::t('That code isn\'t valid.', $store)], $d > 0 ? 200 : 422);
    }

    // ---- Payments coming back ----------------------------------------------------------------------

    /**
     * The buyer comes back from the payment service. The payment is checked whoever asks, but the order
     * (its page, downloads, one-click offers on the saved card) opens only for the buyer: see Orders::ownReturn.
     */
    public function paymentReturn(string $gateway, string $code = ''): void
    {
        [$code, $key] = array_pad(explode('.', $code, 2), 2, '');
        if ($code === '') {
            $code = (string) ($_GET['p'] ?? $_POST['p'] ?? '');
        }
        $named = false;
        if ($code === '' && ($g = Packages::gateway($gateway)) && $g->can('fixed_return')) {
            // A service that sends every buyer back to one address set in its dashboard says which payment it was.
            $named = true;
            try {
                $code = (string) $g->returnedPayment(self::request('return', '', null));
            } catch (\Throwable $e) {
                Log::warning($g->name() . ' could not read a return: ' . $e->getMessage());
            }
        }
        $payment = Orders::paymentByCode($code);
        if (!$payment || $payment['gateway'] !== $gateway) {
            abort(404);
        }
        $order = Db::one('SELECT * FROM orders WHERE id = ?', [$payment['order_id']]);
        $store = Publisher::loadStore((int) $order['store_id']);
        $mine = Orders::ownReturn($order, $code, $key, (string) ($_COOKIE['_vo'] ?? ''));
        if (!$mine && Throttle::check('return:' . client_ip(), 20, 600)) {
            abort(429);
        }
        $g = Packages::gateway($gateway);
        if ($g && ($payment['status'] !== 'paid' || ($named && !$mine))) {
            $r = self::confirm($g, 'return', $code, $payment['reference']);
            if ($r) {
                // One address for every buyer has no key: there, the service's signature on what it sent proves it.
                $mine = $mine || $named;
                self::apply($g, $r);
            }
        }
        $payment = Db::one('SELECT * FROM payments WHERE id = ?', [$payment['id']]);
        if (!$mine) {
            // A guessed address, or a buyer on another device whose address lost its key: nothing of the order.
            $step = Db::one('SELECT * FROM steps WHERE id = ?', [(int) $order['checkout_step_id']]) ?: [];
            self::go($payment['status'] === 'paid' ? self::after($store, $step, 'end', null) : ($step ? Publisher::path($store, $step['slug']) : '/'));
        }
        self::rememberOrder($order['token']);
        self::land($store, $order, $payment);
    }

    /** A payment service tells us about a payment, server to server. */
    public function paymentNotify(string $gateway): void
    {
        $g = Packages::gateway($gateway);
        if (!$g || !Packages::get($gateway)['enabled']) {
            http_response_code(404);
            exit;
        }
        $r = self::confirm($g, 'notify', '', null);
        if ($r) {
            self::apply($g, $r);
        }
        http_response_code(200);
        header('Content-Type: text/plain; charset=utf-8');
        echo $g->acknowledge($r);
        exit;
    }

    /** A page a payment method shows on this site (the test method's Pay / Fail page). */
    public function paymentPage(string $gateway): void
    {
        $g = Packages::gateway($gateway);
        if (!$g || !Packages::get($gateway)['enabled']) {
            abort(404);
        }
        $html = $g->page(self::request('page', (string) ($_GET['p'] ?? $_POST['p'] ?? ''), null));
        if ($html === null) {
            abort(404);
        }
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-store');
        header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
        echo $html;
        exit;
    }

    /** The script that draws a payment method's own form on the order form (its package's form.js). */
    public function paymentForm(string $gateway): void
    {
        $p = Packages::get($gateway);
        $g = $p && $p['enabled'] ? Packages::gateway($gateway) : null;
        if (!$g || !$g->can('on_page') || !is_file($p['dir'] . '/form.js')) {
            abort(404);
        }
        header('Content-Type: text/javascript; charset=utf-8');
        header('Cache-Control: public, max-age=31536000, immutable'); // its address carries ?v= and changes with it
        header('X-Content-Type-Options: nosniff');
        readfile($p['dir'] . '/form.js');
        exit;
    }

    /** "Confirming your payment": checks again every few seconds until the service has told us. */
    public function wait(string $token): void
    {
        $order = Db::one('SELECT * FROM orders WHERE token = ?', [$token]);
        if (!$order) {
            abort(404);
        }
        $store = Publisher::loadStore((int) $order['store_id']);
        $payment = Db::one('SELECT * FROM payments WHERE order_id = ? ORDER BY id DESC LIMIT 1', [$order['id']]);
        if ($payment && $payment['status'] !== 'pending') {
            self::land($store, $order, $payment);
        }
        $age = $payment ? time() - strtotime($payment['created_at'] . ' UTC') : 999;
        $slow = $age > 90;
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-store');
        if (!$slow) {
            header('Refresh: 3');
        }
        echo render('page/wait', ['store' => $store, 'order' => $order, 'slow' => $slow,
            'thanks' => self::after($store, Db::one('SELECT * FROM steps WHERE id = ?', [$order['checkout_step_id']]) ?? [], 'end', $order)]);
        exit;
    }

    // ---- Coming back to an unfinished order -------------------------------------------------------

    /**
     * "Finish your order": a buyer who filled in the order form but didn't pay comes back from a
     * reminder email or a WhatsApp message. The order, the ways to pay, one button. A discount code
     * comes only from a signed link (Orders::finishUrl). Paid meanwhile: on to the thank-you page.
     */
    public function finish(string $token): void
    {
        [$order, $store, $step] = self::forBuyer($token);
        if (!in_array($order['status'], Orders::UNFINISHED, true)) {
            self::settled($store, $step, $order);
        }
        [$code, $sig] = [strtoupper(trim((string) ($_GET['c'] ?? ''))), (string) ($_GET['s'] ?? '')];
        $q = self::finishQuote($order, $store, $code, $sig);
        header('Cache-Control: no-store');
        header('Referrer-Policy: no-referrer');
        echo render('page/finish', ['store' => $store, 'order' => $order, 'q' => $q, 'methods' => self::methodsOn($store, $step, $order),
            'items' => Db::all('SELECT name, qty, total_minor FROM order_items WHERE order_id = ? ORDER BY id', [$order['id']]),
            'action' => site_path('_v/finish/' . $order['token']), 'code' => $q['coupon'] ? $code : '', 'sig' => $q['coupon'] ? $sig : '',
            'error' => (string) ($_GET['vt_e'] ?? '')]);
        exit;
    }

    public function finishPay(string $token): void
    {
        self::sameSite();
        if (Throttle::check('finish:' . client_ip(), 30, 600)) {
            abort(429);
        }
        [$order, $store, $step] = self::forBuyer($token);
        if (!in_array($order['status'], Orders::UNFINISHED, true)) {
            self::settled($store, $step, $order);
        }
        [$code, $sig] = [strtoupper(trim((string) ($_POST['c'] ?? ''))), (string) ($_POST['s'] ?? '')];
        $here = site_path('_v/finish/' . $order['token']) . ($code !== '' ? '?c=' . rawurlencode($code) . '&s=' . rawurlencode($sig) : '');
        $q = self::finishQuote($order, $store, $code, $sig);
        if ($q['error'] !== null) {
            self::go($here, $q['error']);
        }
        $methods = [];
        foreach (self::methodsOn($store, $step, $order) as $m) {
            $methods[$m['id']] = $m;
        }
        $method = (string) ($_POST['method'] ?? '');
        if ($q['total'] === 0) {
            $method = 'free';
        } elseif (!isset($methods[$method])) {
            self::go($here, 'method');
        }
        $g = $method === 'free' ? null : Packages::gateway($method);
        if ($method !== 'free' && !$g) {
            self::go($here, 'method');
        }
        $offline = $g?->isOffline() ?? false;
        if ($g && $g->turnsAway(['name' => $order['name'], 'email' => $order['email'], 'phone' => $order['phone']])) {
            self::go($here, 'cod');
        }
        $r = Orders::finish($order, $method, $offline, $q['coupon']);
        if ($r === null) {
            self::go($here);
        }
        ['order' => $order, 'payment' => $payment] = $r;
        self::rememberOrder($order['token']);
        if ($method === 'free') {
            Orders::markPaid((int) $payment['id'], ['amount_minor' => 0, 'currency' => $store['currency'], 'reference' => 'free']);
            self::go(self::after($store, $step, 'next', $order));
        }
        if ($offline) {
            Jobs::push('order.placed', ['order_id' => (int) $order['id']], self::receiptDelay($step));
            self::go(self::after($store, $step, 'next', $order));
        }
        self::startPayment($store, $order, $payment, $g, $here, ($order['subscription_id'] || self::upsellsFollow($step)) && $g->can('one_click'));
    }

    /**
     * What the order costs now: its own prices, its discount, or a code from a signed link when that
     * gives more. ['discount', 'total', 'coupon' (null: keep the order's own), 'error' (null, 'gone')].
     */
    private static function finishQuote(array $order, array $store, string $code, string $sig): array
    {
        // A renewal is paid whatever the product is now (paused, sold out, deleted): it's what the buyer has.
        foreach ($order['subscription_id'] ? [] : Db::all('SELECT p.stock, p.active, p.deleted_at FROM order_items i JOIN products p ON p.id = i.product_id WHERE i.order_id = ?', [$order['id']]) as $p) {
            if ($p['deleted_at'] !== null || !(int) $p['active'] || ($p['stock'] !== null && (int) $p['stock'] <= 0)) {
                return ['discount' => (int) $order['discount_minor'], 'total' => (int) $order['total_minor'], 'coupon' => null, 'error' => 'gone', 'bad_code' => false];
            }
        }
        $coupon = null;
        $bad = false;
        if ($code !== '' && Packages::on('coupons') && Orders::codeSigned($order, $code, $sig)) {
            $c = Co::coupon($store, $code, (int) $order['subtotal_minor'], (int) $order['shipping_minor']);
            if (is_array($c) && $c['discount'] > (int) $order['discount_minor']) {
                $coupon = $c;
            }
            $bad = is_string($c);
        }
        $discount = $coupon['discount'] ?? (int) $order['discount_minor'];
        $tax = Orders::taxFor($order, $store, $coupon);
        return ['discount' => $discount, 'total' => max(0, (int) $order['subtotal_minor'] + (int) $order['shipping_minor'] - $discount) + $tax['added'],
            'tax' => $tax['tax'], 'tax_detail' => $tax['detail'], 'coupon' => $coupon, 'error' => null, 'bad_code' => $bad];
    }

    /**
     * The ways to pay the order form offers (its own choice of them, else every one that's on). A
     * renewal is offered every way but cash on delivery: nothing is delivered to pay for.
     */
    private static function methodsOn(array $store, array $step, ?array $order = null): array
    {
        $all = Publisher::gateways($store);
        if ($order && $order['subscription_id']) {
            return array_values(array_filter($all, fn($g) => $g['id'] !== 'cod'));
        }
        $only = (array) Co::settings($step)['methods'];
        return $only ? array_values(array_filter($all, fn($g) => in_array($g['id'], $only, true))) : $all;
    }

    // ---- Confirming a cash-on-delivery order -------------------------------------------------------

    /**
     * The buyer of a cash-on-delivery order confirms it before it's sent (from a WhatsApp message or
     * the order email), or cancels it. Opening the page changes nothing: link previews open it too.
     */
    public function confirmPage(string $token): void
    {
        [$order, $store] = self::forBuyer($token);
        if ($order['payment_method'] !== 'cod' && !in_array($order['status'], ['cancelled'], true)) {
            abort(404);
        }
        header('Cache-Control: no-store');
        header('Referrer-Policy: no-referrer');
        $a = json_col($order['address']);
        echo render('page/confirm', ['store' => $store, 'order' => $order, 'action' => site_path('_v/confirm/' . $order['token']),
            'items' => Db::all('SELECT name, qty, total_minor FROM order_items WHERE order_id = ? ORDER BY id', [$order['id']]),
            'address' => array_values(array_filter([trim((string) ($a['line1'] ?? '')), trim((string) ($a['line2'] ?? '')),
                trim(trim((string) ($a['postcode'] ?? '')) . ' ' . trim((string) ($a['city'] ?? ''))), trim((string) ($a['state'] ?? ''))]))]);
        exit;
    }

    public function confirmOrder(string $token): void
    {
        self::sameSite();
        if (Throttle::check('confirm:' . client_ip(), 20, 600)) {
            abort(429);
        }
        [$order] = self::forBuyer($token);
        if (Orders::needsConfirming($order)) {
            if (($_POST['answer'] ?? '') === 'cancel') {
                Orders::cancel($order);
                if ($order['customer_id']) {
                    Orders::event((int) $order['customer_id'], 'order.cancelled_by_buyer', ['order' => (int) $order['number']]);
                }
            } else {
                Orders::confirm($order, 'buyer');
            }
        }
        self::go(site_path('_v/confirm/' . $order['token']));
    }

    /** An order named by its secret token, its store and its order form step. */
    private static function forBuyer(string $token): array
    {
        $order = preg_match('/^[A-Za-z0-9_-]{43}$/', $token) ? Db::one('SELECT * FROM orders WHERE token = ?', [$token]) : null;
        $store = $order ? Publisher::loadStore((int) $order['store_id']) : null;
        $step = $order && $order['checkout_step_id'] ? Db::one('SELECT * FROM steps WHERE id = ?', [$order['checkout_step_id']]) : null;
        if ($order && !$step && $order['subscription_id']) {
            $step = ['id' => 0, 'flow_id' => (int) $order['flow_id'], 'settings' => null, 'kind' => 'checkout', 'slug' => '']; // its order form is gone: every way to pay
        }
        if (!$order || !$store || !$step) {
            abort(404);
        }
        return [$order, $store, $step];
    }

    /** An order that can't be finished any more: paid (on to its thank-you page), or closed. */
    private static function settled(array $store, array $step, array $order): never
    {
        if (in_array($order['status'], Orders::SOLD, true)) {
            self::go(self::after($store, $step, 'end', $order));
        }
        header('Cache-Control: no-store');
        echo render('page/finish', ['store' => $store, 'order' => $order, 'closed' => true]);
        exit;
    }

    // ---- Upsells and downsells ------------------------------------------------------------------

    public function offer(string $stepId): void
    {
        self::sameSite();
        [$step, $store] = self::step((int) $stepId, ['upsell', 'downsell']);
        $order = self::buyerOrder((int) $store['id'], (int) $step['flow_id']);
        $yes = ($_POST['answer'] ?? '') === 'yes';
        if (!$order) {
            // No order on this device (opened the page directly): nothing to add to.
            self::go(self::after($store, $step, $yes ? 'accept' : 'decline', null));
        }
        if (!$yes) {
            self::go(self::after($store, $step, 'decline', $order));
        }
        $s = json_col($step['settings']);
        $p = Db::one('SELECT * FROM products WHERE id = ? AND store_id = ? AND deleted_at IS NULL AND active = 1', [(int) ($s['product'] ?? 0), $store['id']]);
        $taken = Db::value('SELECT id FROM order_items WHERE order_id = ? AND step_id = ?', [$order['id'], $step['id']])
            || Db::value("SELECT id FROM payments WHERE order_id = ? AND kind = 'upsell' AND status = 'paid' AND detail LIKE ?", [$order['id'], '%"step":' . (int) $step['id'] . ',%']);
        if (!$p || ($p['stock'] !== null && (int) $p['stock'] <= 0) || $taken) {
            self::go(self::after($store, $step, 'accept', $order));
        }
        $variant = (int) ($_POST['v'] ?? 0);
        $item = ['product_id' => (int) $p['id'], 'step_id' => (int) $step['id'], 'kind' => $step['kind'], 'name' => $p['name'], 'qty' => 1,
            'unit_minor' => (int) $p['price_minor'], 'total_minor' => (int) $p['price_minor'], 'tax_bp' => \Venturi\Tax::rate($store, $p),
            'variant_id' => $variant > 0 && Db::value('SELECT id FROM variants WHERE id = ? AND step_id = ?', [$variant, $step['id']]) ? $variant : 0];

        $g = Packages::gateway($order['payment_method']);
        // Paid on delivery or by transfer: the item joins the order, paid with the rest.
        if ($order['status'] === 'awaiting' || ($g && $g->isOffline())) {
            Orders::addItem($order, $item);
            self::go(self::after($store, $step, 'accept', $order));
        }
        if (!in_array($order['status'], ['paid', 'fulfilled'], true) || !$g) {
            self::go(self::after($store, $step, 'decline', $order));
        }
        // What it costs: the price, plus tax when the order's prices don't include it.
        $owe = (int) $p['price_minor'] + Orders::itemTax($order, $item)['added'];
        $payment = Orders::addPayment($order, $g->id(), $owe, 'upsell', ['step' => (int) $step['id'], 'how' => 'accept', 'item' => $item]);
        // One click: charge the card saved with the first payment.
        $saved = Db::value("SELECT saved_method FROM payments WHERE order_id = ? AND status = 'paid' AND saved_method IS NOT NULL ORDER BY id LIMIT 1", [$order['id']]);
        if ($saved && $g->can('one_click')) {
            $data = Orders::paymentData($payment, $order, $store, Orders::payUrls($store, $g->id(), $payment, $order, Publisher::path($store, $step['slug'])), false, $g->isTest());
            try {
                $r = $g->chargeSaved($data, \Venturi\Crypto::open((string) $saved));
            } catch (\Throwable $e) {
                Log::warning($g->name() . ' one-click charge ' . $data['payment_id'] . ' failed: ' . $e->getMessage());
                $r = ['status' => 'failed'];
            }
            if (($r['status'] ?? '') === 'paid') {
                Orders::markPaid((int) $payment['id'], ['amount_minor' => $owe, 'currency' => $order['currency'], 'reference' => (string) ($r['reference'] ?? '')]);
                self::go(self::after($store, $step, 'accept', $order));
            }
            if (($r['status'] ?? '') === 'action' && preg_match('#^https://#', (string) ($r['url'] ?? ''))) {
                Db::update('payments', ['reference' => mb_substr((string) ($r['reference'] ?? ''), 0, 120) ?: null, 'updated_at' => now()], 'id = ?', [$payment['id']]);
                header('Location: ' . $r['url'], true, 303);
                exit;
            }
            // The saved card was declined: fall through to paying on the service's page.
        }
        // No saved card (FPX, e-wallets, PayPal): a second, short payment for the upsell alone.
        self::startPayment($store, $order, $payment, $g, Publisher::path($store, $step['slug']), false);
    }

    // ---- Lead forms --------------------------------------------------------------------------------

    public function optin(string $stepId): void
    {
        self::sameSite();
        [$step, $store] = self::step((int) $stepId, ['optin', 'landing', 'sales', 'page']);
        $next = self::after($store, $step, 'next', null);
        if (trim((string) ($_POST['website'] ?? '')) !== '' || Throttle::check('optin:' . client_ip(), 30, 600)) {
            self::go($next);
        }
        $name = mb_substr(trim((string) ($_POST['name'] ?? '')), 0, 120);
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $phone = Orders::phone((string) ($_POST['phone'] ?? ''));
        $s = json_col($step['settings']);
        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || (($s['phone'] ?? 'off') === 'required' && strlen(ltrim($phone, '+')) < 6)) {
            self::go(Publisher::path($store, $step['slug']), 'fields');
        }
        $touch = self::touch($step, (int) ($_POST['v'] ?? 0));
        $cid = Orders::customer((int) $store['id'], ['name' => $name, 'email' => $email, 'phone' => $phone], $touch);
        Orders::tag($cid, array_merge(['lead'], array_filter(array_map('trim', explode(',', (string) ($s['tags'] ?? ''))))));
        Orders::event($cid, 'optin', ['step' => (int) $step['id'], 'name' => $step['name']]);
        foreach ((array) ($touch['seen'] ?? []) as $sid => $vid) {
            Visits::conversion((int) $vid, (int) $sid, $store['timezone'] ?: 'UTC');
        }
        $customer = Db::one('SELECT * FROM customers WHERE id = ?', [$cid]);
        Hooks::fire('optin', $customer, $step, $store);
        if (trim((string) ($s['email_text'] ?? '')) !== '') {
            $html = \Venturi\Mailer::layout($store, Words::get($store, 'email.optin.subject', ['name' => $name, 'store' => $store['name']]),
                '<p>' . nl2br(e(Words::fill((string) $s['email_text'], ['name' => $name, 'store' => $store['name']]))) . '</p>');
            \Venturi\Mailer::queue($email, Words::get($store, 'email.optin.subject', ['name' => $name, 'store' => $store['name']]), $html, ['name' => $store['name']]);
        }
        self::go($next);
    }

    /** A question the chat on a page couldn't answer, or a buyer asking for a person (Studio › Chat questions). */
    public function chat(string $stepId): void
    {
        self::sameSite();
        [$step] = self::step((int) $stepId, array_keys(\Venturi\Flow::KINDS));
        $q = (string) ($_POST['q'] ?? '');
        if (trim($q) !== '' && !Throttle::check('chat:' . client_ip(), 30, 600)) {
            \Venturi\Chat::record($step, (int) ($_POST['v'] ?? 0), $q, (string) ($_POST['kind'] ?? 'miss'));
        }
        http_response_code(204);
        header('Cache-Control: no-store');
        exit;
    }

    /**
     * A question none of the chat's own answers fits, for the AI (the AI answers module, on the
     * owner's key). Only from a page of this site, only when the module is set up and that chat
     * has AI answers on, within the visitor's and the store's limits. Answers JSON:
     * {a, t, s} an answer (HTML, plain text, its seal for the chat so far); {a, t, reach} a reply held
     * back, with the way to a person;
     * {miss} no answer (already saved for Studio); {reach} a limit reached.
     */
    public function chatAi(string $stepId): void
    {
        // Each answer costs the owner money: the request must say it comes from this site.
        $from = (string) ($_SERVER['HTTP_ORIGIN'] ?? '') ?: (string) ($_SERVER['HTTP_REFERER'] ?? '');
        if ($from === '' || strtolower((string) parse_url($from, PHP_URL_HOST)) !== (string) preg_replace('/:\d+$/', '', host())) {
            json_out(['miss' => 1], 403);
        }
        // A question and the chat so far fit in a few KB: anything bigger isn't from the chat.
        $raw = (string) file_get_contents('php://input', false, null, 0, 32769);
        if (strlen($raw) > 32768 || (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 32768) {
            json_out(['miss' => 1], 413);
        }
        [$step, $store] = self::step((int) $stepId, array_keys(\Venturi\Flow::KINDS));
        $in = json_decode($raw, true);
        json_out(\Venturi\Ai::reply($step, $store, is_array($in) ? $in : $_POST, client_ip()));
    }

    // ---- Digital downloads -------------------------------------------------------------------------

    public function download(string $token): void
    {
        $ids = Orders::readDownloadToken($token);
        $item = $ids ? Db::one('SELECT i.*, o.status, o.store_id FROM order_items i JOIN orders o ON o.id = i.order_id WHERE i.id = ? AND i.order_id = ?', [$ids[1], $ids[0]]) : null;
        $p = $item && in_array($item['status'], ['paid', 'fulfilled'], true) ? Db::one("SELECT * FROM products WHERE id = ? AND file <> ''", [$item['product_id']]) : null;
        $file = $p ? STORAGE . '/private/' . $p['file'] : '';
        if (!$p || !is_file($file) || str_contains($p['file'], '..')) {
            $store = $item ? Publisher::loadStore((int) $item['store_id']) : null;
            abort(410, $store ? Lang::t('This link has expired.', $store) : 'This link has expired.');
        }
        if (Throttle::check('dl:' . $ids[1], 60, 3600)) {
            abort(429);
        }
        $name = slugify($p['name'], 80) . '.' . pathinfo($file, PATHINFO_EXTENSION);
        header('Content-Type: application/octet-stream');
        header('Content-Length: ' . filesize($file));
        header('Content-Disposition: attachment; filename="' . $name . '"');
        header('Cache-Control: private, no-store');
        header('X-Content-Type-Options: nosniff');
        while (ob_get_level()) {
            ob_end_clean();
        }
        readfile($file);
        exit;
    }

    // ---- Pieces ----------------------------------------------------------------------------------

    /** Send the buyer to the payment service, or ($onPage) tell the order form's script how to take the payment there. */
    private static function startPayment(array $store, array $order, array $payment, PaymentGateway $g, string $backPath, bool $saveMethod, bool $onPage = false): never
    {
        $data = Orders::paymentData($payment, $order, $store, Orders::payUrls($store, $g->id(), $payment, $order, $backPath), $saveMethod, $g->isTest()) + ['on_page' => $onPage];
        try {
            $r = $g->start($data);
            $url = (string) ($r['url'] ?? '');
            $browser = $onPage && $url === '' && is_array($r['browser'] ?? null) ? $r['browser'] : null;
            if ($browser === null && !preg_match('#^https?://#', $url) && !str_starts_with($url, '/')) {
                throw new \RuntimeException('start() gave no payment page address.');
            }
            Db::update('payments', ['reference' => isset($r['reference']) && $r['reference'] !== '' ? mb_substr((string) $r['reference'], 0, 120) : null, 'updated_at' => now()], 'id = ?', [$payment['id']]);
        } catch (\Throwable $e) {
            Log::warning($g->name() . ' could not start payment ' . $data['payment_id'] . ($onPage ? ' on the order form' : '') . ': ' . $e->getMessage());
            if ($onPage) {
                self::startPayment($store, $order, $payment, $g, $backPath, $saveMethod); // the service's own page may still take it
            }
            Orders::markFailed((int) $payment['id'], 'failed');
            self::go($backPath, 'start');
        }
        if ($browser !== null) {
            json_out(['code' => $data['payment_id'], 'browser' => (object) $browser]);
        }
        self::go($url);
    }

    private static function request(string $kind, string $paymentId, ?string $reference): array
    {
        $body = (string) file_get_contents('php://input');
        $post = $_POST;
        if (!$post && $body !== '' && str_contains(strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? '')), 'json')) {
            $post = json_decode($body, true) ?: [];
        }
        $headers = [];
        foreach ($_SERVER as $k => $v) {
            if (str_starts_with($k, 'HTTP_')) {
                $headers[strtolower(str_replace('_', '-', substr($k, 5)))] = (string) $v;
            }
        }
        if (isset($_SERVER['CONTENT_TYPE'])) {
            $headers['content-type'] = (string) $_SERVER['CONTENT_TYPE'];
        }
        return ['kind' => $kind, 'query' => $_GET, 'post' => is_array($post) ? $post : [], 'body' => $body, 'headers' => $headers,
            'payment_id' => $paymentId, 'reference' => $reference];
    }

    private static function confirm(PaymentGateway $g, string $kind, string $paymentId, ?string $reference): ?array
    {
        try {
            $r = $g->confirm(self::request($kind, $paymentId, $reference));
        } catch (\Throwable $e) {
            Log::warning($g->name() . " could not read a $kind: " . $e->getMessage());
            return null;
        }
        if (!is_array($r) || !isset($r['payment_id'], $r['status'])) {
            return null;
        }
        // Only the service's own id came back: the payment is the one start() got that id for.
        if ($r['payment_id'] === '' && (string) ($r['reference'] ?? '') !== '') {
            $r['payment_id'] = Orders::paymentCodeByReference($g->id(), (string) $r['reference']) ?? '';
        }
        if ($r['payment_id'] === '') {
            return null;
        }
        // A return proves only the payment it was for.
        if ($kind === 'return' && $r['payment_id'] !== $paymentId) {
            Log::warning($g->name() . ": a return for $paymentId confirmed another payment ({$r['payment_id']}); ignored.");
            return null;
        }
        return $r;
    }

    private static function apply(PaymentGateway $g, array $r): void
    {
        $payment = Orders::paymentByCode((string) $r['payment_id']);
        if (!$payment || $payment['gateway'] !== $g->id()) {
            return;
        }
        match ($r['status']) {
            'paid' => Orders::markPaid((int) $payment['id'], $r),
            'failed', 'cancelled' => Orders::markFailed((int) $payment['id'], $r['status']),
            default => null,
        };
    }

    /** Is this payment paid by now? The service is asked when nothing has told us yet. */
    private static function paidAfterAll(array $payment, array $order): bool
    {
        $g = in_array($payment['status'], ['pending', 'failed'], true) ? Packages::gateway($payment['gateway']) : null;
        if ($g && !$g->isOffline() && ($r = self::confirm($g, 'return', Orders::paymentCode($payment, $order), $payment['reference']))) {
            self::apply($g, $r);
        }
        return Db::value('SELECT status FROM payments WHERE id = ?', [$payment['id']]) === 'paid';
    }

    /** Where a buyer goes once a payment is settled (or still being checked). */
    private static function land(array $store, array $order, array $payment): never
    {
        $d = json_col($payment['detail']);
        $step = Db::one('SELECT * FROM steps WHERE id = ?', [(int) ($d['step'] ?? $order['checkout_step_id'])]);
        // Paid from the finish page (an order left unpaid, a renewal): a failed try goes back there.
        $back = !empty($d['finish']) || $order['subscription_id'] ? site_path('_v/finish/' . $order['token']) : ($step ? Publisher::path($store, $step['slug']) : '/');
        if ($payment['status'] === 'paid') {
            self::go(self::after($store, $step ?: [], $d['how'] ?? 'next', $order));
        }
        if ($payment['status'] === 'pending') {
            self::go(site_path('_v/pay/wait/' . $order['token']));
        }
        if ($payment['kind'] === 'upsell') {
            // An upsell that wasn't paid: carry on as if they said no.
            self::go($step ? self::after($store, $step, 'decline', $order) : '/');
        }
        self::go($back, 'pay');
    }

    /** The address of the step after $step ($how: next, accept, decline, end = the thank-you page). */
    private static function after(array $store, array $step, string $how, ?array $order): string
    {
        // A renewal: back to the buyer's subscription page, not through the flow again.
        if ($order && !empty($order['subscription_id']) && ($sub = Subscriptions::find((int) $order['subscription_id']))) {
            return site_path('_v/subscription/' . $sub['token']);
        }
        if (!$step) {
            return '/';
        }
        $next = $how === 'end' ? Flow::thankYou((int) $step['flow_id']) : Flow::nextStep($step, $how);
        if (!$next) {
            $next = Flow::thankYou((int) $step['flow_id']);
            if ($next && (int) $next['id'] === (int) $step['id']) {
                $next = null;
            }
        }
        $path = $next ? Publisher::path($store, $next['slug']) : Publisher::path($store, $step['slug']);
        // Gateways' return pages can lose cookies on some phones: the thank-you page also reads ?o=.
        return $order && $next && $next['kind'] === 'thankyou' ? $path . '?o=' . $order['token'] : $path;
    }

    private static function upsellsFollow(array $step): bool
    {
        return Co::offersFollow($step);
    }

    private static function receiptDelay(array $step): int
    {
        return self::upsellsFollow($step) ? 240 : 0;
    }

    /** A step that buyers may send to: live, of the right kind. Returns [step, store]. */
    private static function step(int $id, array $kinds): array
    {
        $step = Db::one("SELECT s.* FROM steps s JOIN flows f ON f.id = s.flow_id WHERE s.id = ? AND s.deleted_at IS NULL AND f.deleted_at IS NULL AND f.status = 'live'", [$id]);
        if (!$step || !in_array($step['kind'], $kinds, true)) {
            abort(404);
        }
        $store = Publisher::loadStore((int) $step['store_id']);
        if (!$store) {
            abort(404);
        }
        return [$step, $store];
    }

    /** The order of the buyer on this device, in this flow. */
    private static function buyerOrder(int $storeId, int $flowId): ?array
    {
        $token = (string) ($_COOKIE['_vo'] ?? '');
        if (!preg_match('/^[A-Za-z0-9_-]{43}$/', $token)) {
            return null;
        }
        return Db::one('SELECT * FROM orders WHERE token = ? AND store_id = ? AND flow_id = ?', [$token, $storeId, $flowId]) ?: null;
    }

    private static function rememberOrder(string $token): void
    {
        setcookie('_vo', $token, ['expires' => time() + 30 * 86400, 'path' => base_path() . '/', 'secure' => is_https(), 'httponly' => true, 'samesite' => 'Lax']);
    }

    /**
     * Where the buyer came from (first visit, ad click ids) and which version of each page they
     * saw, so split tests count sales per version.
     */
    private static function touch(array $step, int $variant): array
    {
        $t = [];
        $raw = (string) ($_COOKIE['_vta'] ?? '');
        if ($raw !== '' && strlen($raw) < 2000) {
            $j = json_decode((string) base64_decode(strtr($raw, '-_', '+/')), true);
            if (is_array($j)) {
                $t = array_map(fn($v) => is_scalar($v) ? mb_substr((string) $v, 0, 200) : '', array_intersect_key($j, array_flip(['src', 'med', 'cmp', 'cid', 'cnt', 'trm', 'ref', 'lp', 't'])));
            }
        }
        foreach (['_vfb' => 'fbc', '_fbp' => 'fbp', '_vtt' => 'ttclid', '_ttp' => 'ttp', '_vgc' => 'gclid', '_vt' => 'visitor', '_vaf' => 'aff'] as $c => $k) {
            $v = (string) ($_COOKIE[$c] ?? '');
            if ($v !== '' && strlen($v) < 300 && preg_match('/^[\w\-.]+$/', $v)) {
                $t[$k] = $v;
            }
        }
        $seen = [];
        foreach (Db::all('SELECT id, position FROM steps WHERE flow_id = ? AND position <= ? AND deleted_at IS NULL', [$step['flow_id'], $step['position']]) as $s) {
            $vid = (int) ($_COOKIE['_vv' . $s['id']] ?? 0);
            if ($vid > 0 && Db::value('SELECT id FROM variants WHERE id = ? AND step_id = ?', [$vid, $s['id']])) {
                $seen[(int) $s['id']] = $vid;
            }
        }
        if ($variant > 0 && Db::value('SELECT id FROM variants WHERE id = ? AND step_id = ?', [$variant, $step['id']])) {
            $t['variant'] = $variant;
            $seen[(int) $step['id']] = $variant;
        }
        if ($seen) {
            $t['seen'] = $seen;
        }
        return $t;
    }

    /**
     * Buyer forms must come from a page on this site (a form on another site can't place orders).
     * Host names are compared without ports, as browsers do for "same site": some servers don't
     * pass the port on to PHP.
     */
    private static function sameSite(): void
    {
        $from = (string) ($_SERVER['HTTP_ORIGIN'] ?? '') ?: (string) ($_SERVER['HTTP_REFERER'] ?? '');
        if ($from === '' || $from === 'null') {
            return;
        }
        $h = strtolower((string) parse_url($from, PHP_URL_HOST));
        if ($h !== (string) preg_replace('/:\d+$/', '', host())) {
            abort(403);
        }
    }

    /** Redirect to a path of this site (as it is: store paths already carry the base path), or to a payment page. */
    private static function go(string $path, string $error = ''): never
    {
        if (self::$script) {
            json_out($error !== '' ? ['error' => $error] : ['go' => $path], $error !== '' ? 422 : 200);
        }
        if ($error !== '') {
            $path .= (str_contains($path, '?') ? '&' : '?') . 'vt_e=' . $error;
        }
        header('Location: ' . $path, true, 303);
        header('Cache-Control: no-store');
        exit;
    }
}
