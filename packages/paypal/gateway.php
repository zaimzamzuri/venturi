<?php
// PayPal: the buyer approves the payment on PayPal's page (Orders API v2, intent CAPTURE), comes
// back, and this site captures the order with PayPal's API. Webhooks (optional, recommended) catch
// buyers who close the tab after approving, and captures that complete later. Refunds go through
// the Payments API against the capture.

declare(strict_types=1);

namespace Pkg\Paypal;

final class Gateway extends \Venturi\PaymentGateway
{
    /** Currencies PayPal takes without decimals ("If you pass a decimal amount, an error occurs."). */
    private const WHOLE = ['HUF', 'JPY', 'TWD'];

    /** Webhook events this method acts on. */
    private const ORDER_EVENTS = ['CHECKOUT.ORDER.APPROVED'];
    private const CAPTURE_EVENTS = ['PAYMENT.CAPTURE.COMPLETED', 'PAYMENT.CAPTURE.PENDING', 'PAYMENT.CAPTURE.DECLINED'];

    /** The purchase unit's reference_id on orders Venturi made: a webhook never captures anyone else's order. */
    private const MARK = 'venturi';

    private ?string $token = null;

    public function fields(): array
    {
        return [
            ['key' => 'client_id', 'label' => 'Client ID', 'type' => 'text', 'required' => true,
                'help' => 'developer.paypal.com › Apps & Credentials › your REST API app. Use the sandbox app while Test mode is on, the live app when it is off.'],
            ['key' => 'client_secret', 'label' => 'Secret', 'type' => 'secret', 'required' => true,
                'help' => 'On the same app page, under the client ID: copy the secret key.'],
            ['key' => 'webhook_id', 'label' => 'Webhook ID', 'type' => 'text', 'placeholder' => '8PT597110X687430LKGECATA',
                'help' => 'Recommended. On the same app page, add a webhook with the notification address shown here and the events Checkout order approved, Payment capture completed, Payment capture pending and Payment capture declined, then copy its Webhook ID. Without it, payments are still confirmed when the buyer comes back from PayPal.'],
        ];
    }

    public function start(array $payment): array
    {
        $currency = $payment['currency'];
        $unit = [
            'reference_id' => self::MARK,
            'custom_id' => $payment['payment_id'],
            'description' => mb_substr((string) $payment['description'], 0, 127) ?: 'Order ' . $payment['order'],
            'amount' => ['currency_code' => $currency, 'value' => $this->value((string) $payment['amount'], $currency)],
        ];
        $experience = [
            'shipping_preference' => 'NO_SHIPPING',
            'user_action' => 'PAY_NOW',
            'payment_method_preference' => 'IMMEDIATE_PAYMENT_REQUIRED',
            'return_url' => $payment['return_url'],
            'cancel_url' => $payment['cancel_url'],
        ];
        $brand = mb_substr(trim((string) ($payment['store']['name'] ?? '')), 0, 127);
        if ($brand !== '') {
            $experience['brand_name'] = $brand;
        }
        $r = $this->api('POST', '/v2/checkout/orders', [
            'intent' => 'CAPTURE',
            'purchase_units' => [$unit],
            'payment_source' => ['paypal' => ['experience_context' => $experience]],
        ]);
        if (!in_array($r['status'], [200, 201], true) || empty($r['json']['id'])) {
            throw new \RuntimeException('PayPal did not create the order: ' . $this->error($r));
        }
        $url = '';
        foreach ((array) ($r['json']['links'] ?? []) as $link) {
            if (in_array($link['rel'] ?? '', ['payer-action', 'approve'], true) && str_starts_with((string) ($link['href'] ?? ''), 'https://')) {
                $url = (string) $link['href'];
                break;
            }
        }
        if ($url === '') {
            throw new \RuntimeException('PayPal created order ' . $r['json']['id'] . ' without a page for the buyer.');
        }
        return ['url' => $url, 'reference' => (string) $r['json']['id']];
    }

    public function confirm(array $request): ?array
    {
        if ($request['kind'] === 'notify') {
            return $this->notification($request);
        }
        // The buyer came back from PayPal: look the order up (and capture it) with our own keys.
        $orderId = (string) ($request['reference'] ?: ($request['query']['token'] ?? ''));
        if (!$this->isId($orderId) || $request['payment_id'] === '') {
            return null;
        }
        return $this->fromOrder($orderId, (string) $request['payment_id']);
    }

    public function refund(array $payment, int $amountMinor): array
    {
        $capture = (string) ($payment['reference'] ?? '');
        if (!$this->isId($capture)) {
            return ['status' => 'failed', 'reference' => null, 'error' => 'No PayPal capture to refund.'];
        }
        $currency = (string) $payment['currency'];
        $r = $this->api('POST', '/v2/payments/captures/' . rawurlencode($capture) . '/refund',
            ['amount' => ['currency_code' => $currency, 'value' => $this->value($this->major($amountMinor, $currency), $currency)]],
            ['PayPal-Request-Id: venturi-refund-' . bin2hex(random_bytes(12)), 'Prefer: return=representation']);
        if (!in_array($r['status'], [200, 201], true)) {
            throw new \RuntimeException('PayPal did not refund capture ' . $capture . ': ' . $this->error($r));
        }
        return [
            'status' => match ($r['json']['status'] ?? '') {
                'COMPLETED' => 'refunded',
                'PENDING' => 'pending',
                default => 'failed',
            },
            'reference' => isset($r['json']['id']) ? (string) $r['json']['id'] : null,
        ];
    }

    // ---- Notifications --------------------------------------------------------------------------

    /** A webhook: believed only after PayPal's verify-webhook-signature API says SUCCESS, then re-read from the API. */
    private function notification(array $request): ?array
    {
        $webhookId = trim($this->setting('webhook_id'));
        $h = $request['headers'];
        $body = (string) $request['body'];
        $event = json_decode($body, true);
        if ($webhookId === '' || !is_array($event) || !is_string($event['event_type'] ?? null)) {
            return null;
        }
        $type = $event['event_type'];
        if (!in_array($type, array_merge(self::ORDER_EVENTS, self::CAPTURE_EVENTS), true)) {
            return null;
        }
        $names = ['auth_algo' => 'paypal-auth-algo', 'cert_url' => 'paypal-cert-url', 'transmission_id' => 'paypal-transmission-id',
            'transmission_sig' => 'paypal-transmission-sig', 'transmission_time' => 'paypal-transmission-time'];
        $parts = [];
        foreach ($names as $field => $header) {
            $v = trim((string) ($h[$header] ?? ''));
            if ($v === '') {
                return null;
            }
            $parts[] = '"' . $field . '":' . json_encode($v, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }
        $parts[] = '"webhook_id":' . json_encode($webhookId, JSON_UNESCAPED_SLASHES);
        // PayPal wants the event exactly as it was received: the raw body, not a re-encoded copy.
        $verify = '{' . implode(',', $parts) . ',"webhook_event":' . $body . '}';
        $v = $this->api('POST', '/v1/notifications/verify-webhook-signature', $verify);
        if ($v['status'] !== 200) {
            throw new \RuntimeException('PayPal could not check a webhook (' . $type . '): ' . $this->error($v));
        }
        if (($v['json']['verification_status'] ?? '') !== 'SUCCESS') {
            $this->log('a webhook (' . $type . ') did not pass PayPal\'s signature check; ignored.');
            return null;
        }
        $id = (string) ($event['resource']['id'] ?? '');
        if (!$this->isId($id)) {
            return null;
        }
        return in_array($type, self::ORDER_EVENTS, true) ? $this->fromOrder($id, '') : $this->fromCapture($id);
    }

    // ---- Reading PayPal's answer ----------------------------------------------------------------

    /**
     * What an order proves. An approved order is captured first (PayPal takes the money only then);
     * the same PayPal-Request-Id makes a second capture of it (return and webhook at once) harmless.
     */
    private function fromOrder(string $orderId, string $expect): ?array
    {
        $order = $this->order($orderId);
        if ($order === null) {
            return null;
        }
        $paymentId = (string) ($order['purchase_units'][0]['custom_id'] ?? '');
        if ($paymentId === '' || ($expect !== '' && !$this->same($expect, $paymentId))) {
            return null;
        }
        if ($expect === '' && ($order['purchase_units'][0]['reference_id'] ?? '') !== self::MARK) {
            return null; // a webhook about an order another app or shop made with the same PayPal app
        }
        $refused = false;
        if (($order['status'] ?? '') === 'APPROVED') {
            $c = $this->api('POST', '/v2/checkout/orders/' . rawurlencode($orderId) . '/capture', '{}',
                ['PayPal-Request-Id: venturi-capture-' . $orderId, 'Prefer: return=representation']);
            if (in_array($c['status'], [200, 201], true) && is_array($c['json'])) {
                $order = $c['json'];
            } elseif ($c['status'] >= 400 && $c['status'] < 500) {
                // Declined card, already captured, payer action needed...: see where the order stands now.
                $this->log('capture of order ' . $orderId . ' was refused: ' . $this->error($c), 'info');
                $order = $this->order($orderId) ?? $order;
                $refused = ($order['status'] ?? '') === 'APPROVED';
            } else {
                throw new \RuntimeException('PayPal could not capture order ' . $orderId . ': ' . $this->error($c));
            }
        }
        $unit = $order['purchase_units'][0] ?? [];
        $captures = (array) ($unit['payments']['captures'] ?? []);
        $capture = $captures ? end($captures) : null;
        if (is_array($capture) && isset($capture['id'], $capture['amount']['value'], $capture['amount']['currency_code'])) {
            return $this->result($paymentId, $capture);
        }
        $amount = $unit['amount'] ?? [];
        if (!isset($amount['value'], $amount['currency_code'])) {
            return null;
        }
        return [
            'payment_id' => $paymentId,
            'status' => $refused ? 'failed' : match ($order['status'] ?? '') {
                'VOIDED' => 'cancelled',
                default => 'pending',
            },
            'amount_minor' => $this->minor((string) $amount['value'], (string) $amount['currency_code']),
            'currency' => strtoupper((string) $amount['currency_code']),
            'reference' => $orderId,
        ];
    }

    /** What a capture proves, read from the Payments API. */
    private function fromCapture(string $captureId): ?array
    {
        $r = $this->api('GET', '/v2/payments/captures/' . rawurlencode($captureId));
        if ($r['status'] === 404) {
            return null;
        }
        if ($r['status'] !== 200 || !is_array($r['json'])) {
            throw new \RuntimeException('PayPal did not show capture ' . $captureId . ': ' . $this->error($r));
        }
        $paymentId = (string) ($r['json']['custom_id'] ?? '');
        if ($paymentId === '' || !isset($r['json']['id'], $r['json']['amount']['value'], $r['json']['amount']['currency_code'])) {
            return null;
        }
        return $this->result($paymentId, $r['json']);
    }

    private function result(string $paymentId, array $capture): array
    {
        return [
            'payment_id' => $paymentId,
            'status' => match ($capture['status'] ?? '') {
                'COMPLETED', 'PARTIALLY_REFUNDED' => 'paid',
                'DECLINED', 'FAILED' => 'failed',
                'REFUNDED' => 'cancelled',
                default => 'pending',
            },
            'amount_minor' => $this->minor((string) $capture['amount']['value'], (string) $capture['amount']['currency_code']),
            'currency' => strtoupper((string) $capture['amount']['currency_code']),
            // The capture id: refund() needs it.
            'reference' => (string) $capture['id'],
        ];
    }

    private function order(string $orderId): ?array
    {
        $r = $this->api('GET', '/v2/checkout/orders/' . rawurlencode($orderId));
        if ($r['status'] === 404) {
            return null;
        }
        if ($r['status'] !== 200 || !is_array($r['json'])) {
            throw new \RuntimeException('PayPal did not show order ' . $orderId . ': ' . $this->error($r));
        }
        return $r['json'];
    }

    // ---- Talking to PayPal ----------------------------------------------------------------------

    private function base(): string
    {
        return $this->testMode() ? 'https://api-m.sandbox.paypal.com' : 'https://api-m.paypal.com';
    }

    /** A call with an OAuth access token. $body: an array is sent as JSON; a string is sent as it is, as JSON. */
    private function api(string $method, string $path, array|string|null $body = null, array $headers = []): array
    {
        $headers[] = 'Authorization: Bearer ' . $this->accessToken();
        if (is_string($body)) {
            $headers[] = 'Content-Type: application/json';
        }
        return $this->http($method, $this->base() . $path, $headers, $body);
    }

    /** OAuth 2.0 client credentials: the client ID and secret buy a token for the calls that follow. */
    private function accessToken(): string
    {
        if ($this->token !== null) {
            return $this->token;
        }
        $r = $this->http('POST', $this->base() . '/v1/oauth2/token', [
            'Authorization: Basic ' . base64_encode(trim($this->setting('client_id')) . ':' . trim($this->setting('client_secret'))),
            'Content-Type: application/x-www-form-urlencoded',
        ], ['grant_type' => 'client_credentials']);
        $token = (string) ($r['json']['access_token'] ?? '');
        if ($r['status'] !== 200 || $token === '') {
            throw new \RuntimeException('PayPal refused the client ID and secret (' . $r['status'] . ': '
                . ($r['json']['error_description'] ?? $r['json']['error'] ?? 'no token') . '). Check them, and that they belong to the '
                . ($this->testMode() ? 'sandbox' : 'live') . ' app.');
        }
        return $this->token = $token;
    }

    /** Venturi's amount text in PayPal's decimals: none for HUF, JPY and TWD, two for the rest. */
    private function value(string $amount, string $currency): string
    {
        $want = in_array($currency, self::WHOLE, true) ? 0 : 2;
        [$int, $frac] = array_pad(explode('.', $amount, 2), 2, '');
        if (strlen($frac) > $want) {
            if (trim(substr($frac, $want), '0') !== '') {
                throw new \RuntimeException("PayPal takes $currency amounts with $want decimals only; $amount $currency can't be sent.");
            }
            $frac = substr($frac, 0, $want);
        }
        return $want > 0 ? $int . '.' . str_pad($frac, $want, '0') : $int;
    }

    /** PayPal's ids (orders, captures) are upper-case letters and digits. */
    private function isId(string $id): bool
    {
        return (bool) preg_match('/^[A-Z0-9]{1,36}$/', $id);
    }

    private function error(array $r): string
    {
        $j = $r['json'] ?? [];
        $issue = $j['details'][0]['issue'] ?? null;
        $text = (string) ($j['message'] ?? $j['error_description'] ?? $j['name'] ?? '');
        return $r['status'] . ($issue ? ' ' . $issue : '') . ($text !== '' ? ': ' . mb_substr($text, 0, 200) : '');
    }
}
