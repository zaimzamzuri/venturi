<?php
// Square: the buyer pays on a Square-hosted checkout page made with the Checkout API
// (CreatePaymentLink, with an order that carries Venturi's payment_id). A return or a webhook
// counts only after the order and its payments are read back from Square's API with the access
// token. Refunds go through the Refunds API. A hosted link doesn't give the seller a saved card to
// charge later, so there are no one-click upsells: each upsell gets its own short checkout.
// README.md lists the Square docs this follows.

declare(strict_types=1);

namespace Pkg\Square;

final class Gateway extends \Venturi\PaymentGateway
{
    /** The Square API version this code was written against (sent as Square-Version). */
    private const VERSION = '2026-11-18';

    /** Square's base units: cents for USD, CAD, GBP, EUR and AUD, whole yen for JPY. */
    private const DECIMALS = ['JPY' => 0];

    /** Errors Square gives for pre-filled buyer details it doesn't accept: then try without them. */
    private const PREFILL_ERRORS = ['INVALID_PHONE_NUMBER', 'INVALID_EMAIL_ADDRESS'];

    public function fields(): array
    {
        return [
            ['key' => 'access_token', 'label' => 'Access token', 'type' => 'secret', 'required' => true,
                'help' => 'Square Developer Console › your application › Credentials: the Production access token. With Test mode on, the Sandbox access token instead.'],
            ['key' => 'location_id', 'label' => 'Location ID', 'type' => 'text', 'required' => true, 'placeholder' => 'L88917AVBK2S5',
                'help' => 'Developer Console › your application › Locations (Sandbox or Production, to match the token). Payments go to this location, in its currency.'],
            ['key' => 'signature_key', 'label' => 'Webhook signature key', 'type' => 'secret',
                'help' => 'Recommended. Developer Console › your application › Webhooks › Subscriptions › Add subscription: the notification address shown here, '
                    . 'with the events payment.created and payment.updated. Then open it and copy its Signature key. Without it, payments are still '
                    . 'confirmed when the buyer comes back from Square.'],
            ['key' => 'notification_url', 'label' => 'Notification URL saved in Square', 'type' => 'text', 'placeholder' => 'https://...',
                'help' => 'Leave empty when Square has the notification address shown here. Square signs each notification together with the exact '
                    . 'address in its subscription: if Square reaches this site at another address, paste that one.'],
        ];
    }

    public function start(array $payment): array
    {
        $currency = strtoupper((string) $payment['currency']);
        $name = trim((string) $payment['description']) !== '' ? (string) $payment['description'] : 'Order ' . $payment['order'];
        $body = [
            'description' => 'Venturi payment ' . $payment['payment_id'],
            'order' => [
                'location_id' => trim($this->setting('location_id')),
                'reference_id' => (string) $payment['payment_id'],
                'line_items' => [[
                    'name' => mb_substr($name, 0, 500),
                    'quantity' => '1',
                    'base_price_money' => ['amount' => $this->toSquare((int) $payment['amount_minor'], $currency), 'currency' => $currency],
                ]],
                'metadata' => ['venturi_payment_id' => (string) $payment['payment_id'], 'venturi_site' => $this->marker()],
            ],
            'checkout_options' => [
                'redirect_url' => $payment['return_url'],
                // Nothing on Square's page may change the amount Venturi expects.
                'allow_tipping' => false,
                'enable_coupon' => false,
                'enable_loyalty' => false,
                'ask_for_shipping_address' => false,
            ],
            'payment_note' => mb_substr('Order ' . $payment['order'], 0, 500),
        ];
        $prefill = [];
        $email = trim((string) ($payment['customer']['email'] ?? ''));
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) && strlen($email) <= 256) {
            $prefill['buyer_email'] = $email;
        }
        $phone = (string) ($payment['customer']['phone'] ?? '');
        if (preg_match('/^\+[1-9]\d{6,14}$/', $phone)) {
            $prefill['buyer_phone_number'] = $phone;
        }
        if ($prefill) {
            $body['pre_populated_data'] = $prefill;
        }
        for ($try = 0; $try < 3; $try++) {
            $r = $this->call('POST', '/v2/online-checkout/payment-links', $body + ['idempotency_key' => bin2hex(random_bytes(16))]);
            if ($r['status'] !== 400) {
                break;
            }
            if (isset($body['pre_populated_data']) && array_intersect($this->errorCodes($r), self::PREFILL_ERRORS)) {
                // Square refused the buyer's email or phone: the buyer can type them on Square's page.
                unset($body['pre_populated_data']);
            } elseif (isset($body['order']['metadata']) && $this->errorOn($r, 'metadata')) {
                // Order metadata is a Beta field: if Square refuses it, the order's reference_id still carries the payment_id.
                unset($body['order']['metadata']);
            } else {
                break;
            }
        }
        $link = $r['json']['payment_link'] ?? null;
        if ($r['status'] !== 200 || !is_array($link) || !str_starts_with((string) ($link['url'] ?? ''), 'https://') || empty($link['order_id'])) {
            throw new \RuntimeException('Square did not create a payment link: ' . $this->error($r));
        }
        return ['url' => (string) $link['url'], 'reference' => (string) $link['order_id']];
    }

    public function confirm(array $request): ?array
    {
        if ($request['kind'] === 'notify') {
            $event = $this->verifiedEvent($request);
            if ($event === null || !in_array($event['type'] ?? '', ['payment.created', 'payment.updated'], true)) {
                return null;
            }
            $p = $event['data']['object']['payment'] ?? null;
            $orderId = is_array($p) ? (string) ($p['order_id'] ?? '') : '';
            $paymentId = is_array($p) ? (string) ($p['id'] ?? '') : '';
            if (!$this->isId($orderId)) {
                return null; // not a payment for an order: not from a payment link
            }
            // The notification is signed, but read the order and payment as Square has them now.
            return $this->fromOrder($orderId, $this->isId($paymentId) ? $paymentId : '');
        }
        // The buyer came back: ask Square about the order start() created. Never the query fields.
        $ref = (string) ($request['reference'] ?? '');
        return $this->isId($ref) ? $this->fromOrder($ref, '') : null;
    }

    public function refund(array $payment, int $amountMinor): array
    {
        $orderId = (string) ($payment['reference'] ?? '');
        $order = $this->isId($orderId) ? $this->order($orderId) : null;
        if ($order === null) {
            return ['status' => 'failed', 'reference' => null, 'error' => 'No Square order was found for it.'];
        }
        $currency = strtoupper((string) $payment['currency']);
        $left = $this->toSquare($amountMinor, $currency);
        $ids = [];
        $statuses = [];
        foreach ($this->payments($order, '') as $p) {
            if ($left <= 0) {
                break;
            }
            if (($p['status'] ?? '') !== 'COMPLETED' || strtoupper((string) ($p['total_money']['currency'] ?? '')) !== $currency) {
                continue;
            }
            // Square refunds up to the payment's total minus what was already refunded.
            $room = (int) ($p['total_money']['amount'] ?? 0) - (int) ($p['refunded_money']['amount'] ?? 0);
            $take = min($left, $room);
            if ($take <= 0) {
                continue;
            }
            $r = $this->call('POST', '/v2/refunds', [
                // At most 45 characters; the same refund sent again is not refunded twice.
                'idempotency_key' => 'vt' . substr(hash('sha256', $this->marker() . '|' . $payment['payment_id'] . '|' . $p['id'] . '|' . $take), 0, 40),
                'amount_money' => ['amount' => $take, 'currency' => $currency],
                'payment_id' => (string) $p['id'],
                'reason' => mb_substr('Refund of ' . $payment['payment_id'], 0, 192),
            ]);
            $refund = $r['json']['refund'] ?? null;
            if ($r['status'] !== 200 || !is_array($refund)) {
                return ['status' => 'failed', 'reference' => $ids ? implode(',', $ids) : null, 'error' => $this->error($r)];
            }
            $ids[] = (string) ($refund['id'] ?? '');
            $statuses[] = (string) ($refund['status'] ?? '');
            $left -= $take;
        }
        if ($left > 0) {
            return ['status' => 'failed', 'reference' => $ids ? implode(',', $ids) : null,
                'error' => 'Square has less left to refund on this order than asked.'];
        }
        $status = match (true) {
            (bool) array_intersect($statuses, ['REJECTED', 'FAILED']) => 'failed',
            $statuses !== [] && !array_diff($statuses, ['COMPLETED']) => 'refunded',
            default => 'pending',
        };
        return ['status' => $status, 'reference' => implode(',', $ids)];
    }

    // ---- Pieces ----------------------------------------------------------------------------------

    private function base(): string
    {
        return $this->testMode() ? 'https://connect.squareupsandbox.com' : 'https://connect.squareup.com';
    }

    /** A call to Square's API: JSON, with the access token and the pinned API version. */
    private function call(string $method, string $path, ?array $json = null): array
    {
        return $this->http($method, $this->base() . $path,
            ['Authorization: Bearer ' . trim($this->setting('access_token')), 'Square-Version: ' . self::VERSION], $json);
    }

    /** An order as Square has it now, when it belongs to this method's location (else null). */
    private function order(string $orderId): ?array
    {
        $r = $this->call('GET', '/v2/orders/' . rawurlencode($orderId));
        if ($r['status'] === 404) {
            return null;
        }
        $order = $r['json']['order'] ?? null;
        if ($r['status'] !== 200 || !is_array($order)) {
            throw new \RuntimeException('Square did not return order ' . $orderId . ': ' . $this->error($r));
        }
        return ($order['location_id'] ?? '') === trim($this->setting('location_id')) ? $order : null;
    }

    /** The payments made for an order (its tenders, plus the one a notification named), fetched one by one. */
    private function payments(array $order, string $extraId): array
    {
        $ids = [];
        foreach ((array) ($order['tenders'] ?? []) as $t) {
            // A tender's id is its payment's id; payment_id is filled in only for some payments.
            $id = is_array($t) ? (string) ($t['payment_id'] ?? $t['id'] ?? '') : '';
            if ($this->isId($id)) {
                $ids[] = $id;
            }
        }
        if ($extraId !== '') {
            $ids[] = $extraId;
        }
        $out = [];
        foreach (array_slice(array_values(array_unique($ids)), 0, 8) as $id) {
            $r = $this->call('GET', '/v2/payments/' . rawurlencode($id));
            $p = $r['json']['payment'] ?? null;
            if ($r['status'] === 200 && is_array($p) && ($p['order_id'] ?? '') === ($order['id'] ?? null)) {
                $out[] = $p;
            } elseif ($r['status'] !== 200 && $r['status'] !== 404) {
                throw new \RuntimeException('Square did not return payment ' . $id . ': ' . $this->error($r));
            }
        }
        return $out;
    }

    /** What an order proves about its Venturi payment, or null when it isn't one of this site's. */
    private function fromOrder(string $orderId, string $extraPaymentId): ?array
    {
        $order = $this->order($orderId);
        if ($order === null) {
            return null;
        }
        $meta = is_array($order['metadata'] ?? null) ? $order['metadata'] : [];
        // Another site on the same Square account marks its orders with its own code: skip those.
        if (isset($meta['venturi_site']) && !$this->same($this->marker(), (string) $meta['venturi_site'])) {
            return null;
        }
        $paymentId = (string) ($meta['venturi_payment_id'] ?? $order['reference_id'] ?? '');
        $currency = strtoupper((string) ($order['total_money']['currency'] ?? ''));
        if ($paymentId === '' || $currency === '') {
            return null;
        }
        $paid = 0;
        $states = [];
        foreach ($this->payments($order, $extraPaymentId) as $p) {
            $state = (string) ($p['status'] ?? '');
            $states[] = $state;
            // amount_money is the payment without a tip (tipping is off on these links).
            if ($state === 'COMPLETED' && strtoupper((string) ($p['amount_money']['currency'] ?? '')) === $currency) {
                $paid += (int) ($p['amount_money']['amount'] ?? 0);
            }
        }
        $total = (int) ($order['total_money']['amount'] ?? 0);
        $status = match (true) {
            // COMPLETED is Square's "paid"; with a split payment, only once it covers the order.
            $paid > 0 && $paid >= $total => 'paid',
            $paid > 0, in_array('APPROVED', $states, true), in_array('PENDING', $states, true) => 'pending',
            ($order['state'] ?? '') === 'CANCELED' => 'cancelled',
            // Every attempt failed or was canceled (a later successful one still counts).
            $states !== [] => 'failed',
            default => 'pending',
        };
        return [
            'payment_id' => $paymentId,
            'status' => $status,
            // -1 (an amount no payment has) when it can't be written in this currency's units: Venturi then holds it for review.
            'amount_minor' => $this->fromSquare($paid, $currency) ?? -1,
            'currency' => $currency,
            'reference' => (string) ($order['id'] ?? $orderId),
        ];
    }

    /**
     * The event in a notification, only when its x-square-hmacsha256-signature header is valid: the
     * Base64 HMAC-SHA256, keyed with the subscription's signature key, of the notification URL
     * followed by the raw body.
     */
    private function verifiedEvent(array $request): ?array
    {
        $key = trim($this->setting('signature_key'));
        $sig = trim((string) ($request['headers']['x-square-hmacsha256-signature'] ?? ''));
        if ($key === '' || $sig === '') {
            return null;
        }
        $env = strtolower(trim((string) ($request['headers']['square-environment'] ?? '')));
        if ($env !== '' && $env !== ($this->testMode() ? 'sandbox' : 'production')) {
            return null; // a Sandbox notification while live, or the other way round
        }
        $body = (string) $request['body'];
        $ok = false;
        foreach ($this->notificationUrls($request) as $url) {
            $ok = $this->same(base64_encode(hash_hmac('sha256', $url . $body, $key, true)), $sig) || $ok;
        }
        if (!$ok) {
            return null;
        }
        $event = json_decode($body, true);
        return is_array($event) ? $event : null;
    }

    /** The address Square signed with: the one pasted in the settings, else the one this request came to. */
    private function notificationUrls(array $request): array
    {
        $urls = [];
        $saved = trim($this->setting('notification_url'));
        if ($saved !== '') {
            $urls[] = $saved;
        }
        $host = (string) ($request['headers']['host'] ?? '');
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '');
        if ($host !== '' && str_starts_with($uri, '/')) {
            $urls[] = 'https://' . $host . $uri;
        }
        return array_values(array_unique($urls));
    }

    /** A short code only this site makes (from its own secret), to tell its orders from other sites'. */
    private function marker(): string
    {
        return substr($this->sign('site-marker'), 0, 24);
    }

    private function isId(string $id): bool
    {
        return preg_match('/^[A-Za-z0-9_-]{1,192}$/', $id) === 1;
    }

    /** Square's error codes in an answer ("INVALID_PHONE_NUMBER", ...). */
    private function errorCodes(array $r): array
    {
        $codes = [];
        foreach ((array) ($r['json']['errors'] ?? []) as $e) {
            if (is_array($e) && isset($e['code'])) {
                $codes[] = (string) $e['code'];
            }
        }
        return $codes;
    }

    /** Whether one of Square's errors in an answer is about a field whose name contains $part. */
    private function errorOn(array $r, string $part): bool
    {
        foreach ((array) ($r['json']['errors'] ?? []) as $e) {
            if (is_array($e) && str_contains(strtolower((string) ($e['field'] ?? '')), $part)) {
                return true;
            }
        }
        return false;
    }

    private function error(array $r): string
    {
        $e = $r['json']['errors'][0] ?? null;
        $msg = is_array($e) ? trim(($e['code'] ?? '') . ' ' . ($e['detail'] ?? '')) : '';
        return 'HTTP ' . $r['status'] . ($msg !== '' ? ', ' . mb_substr($msg, 0, 300) : '');
    }

    // ---- Amounts ---------------------------------------------------------------------------------

    /** Decimals of Venturi's minor units for a currency ('0.00' => 2, '0' => 0). */
    private function venturiDecimals(string $currency): int
    {
        $zero = $this->major(0, $currency);
        $dot = strpos($zero, '.');
        return $dot === false ? 0 : strlen($zero) - $dot - 1;
    }

    /** Venturi minor units to Square's base units. Throws when Square can't take the amount exactly. */
    private function toSquare(int $minor, string $currency): int
    {
        $currency = strtoupper($currency);
        $shift = (self::DECIMALS[$currency] ?? 2) - $this->venturiDecimals($currency);
        if ($shift >= 0) {
            return $minor * 10 ** $shift;
        }
        $f = 10 ** -$shift;
        if ($minor % $f !== 0) {
            throw new \RuntimeException("Square takes $currency in whole units only, and this amount has a fraction.");
        }
        return intdiv($minor, $f);
    }

    /** Square's base units to Venturi minor units; null when it can't be written exactly. */
    private function fromSquare(int $amount, string $currency): ?int
    {
        $currency = strtoupper($currency);
        $shift = (self::DECIMALS[$currency] ?? 2) - $this->venturiDecimals($currency);
        if ($shift <= 0) {
            return $amount * 10 ** -$shift;
        }
        $f = 10 ** $shift;
        return $amount % $f === 0 ? intdiv($amount, $f) : null;
    }
}
