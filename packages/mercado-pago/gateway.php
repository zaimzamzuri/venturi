<?php
// Mercado Pago: Checkout Pro. Venturi creates a payment preference and sends the buyer to Mercado
// Pago's page (cards, account balance and each country's local methods). Whether a payment is
// paid always comes from Mercado Pago's API (/v1/payments/{id}) asked with the access token; a
// notification's x-signature is also checked when the webhook secret is filled in.

declare(strict_types=1);

namespace Pkg\MercadoPago;

final class Gateway extends \Venturi\PaymentGateway
{
    private const API = 'https://api.mercadopago.com';

    /** Mercado Pago in Chile takes whole amounts only ("It must be a whole number, with no decimals."). */
    private const WHOLE = ['CLP'];

    public function fields(): array
    {
        return [
            ['key' => 'access_token', 'label' => 'Access Token', 'type' => 'secret', 'required' => true,
                'help' => 'Mercado Pago Developers › Your integrations › your application › Production › Production credentials › Access Token. While Test mode is on, use the Access Token from Tests › Test credentials instead.'],
            ['key' => 'webhook_secret', 'label' => 'Webhook secret signature', 'type' => 'secret',
                'help' => 'Optional. In the same application, Webhooks › Configure notifications: add the notification address shown here, pick the Payments event, save, then reveal and copy the secret signature. Notifications with a wrong signature are then ignored.'],
        ];
    }

    public function start(array $payment): array
    {
        $currency = $payment['currency'];
        $return = $payment['return_url'];
        $body = [
            'items' => [[
                'id' => $payment['payment_id'],
                'title' => mb_substr((string) $payment['description'], 0, 250) ?: 'Order ' . $payment['order'],
                'quantity' => 1,
                'unit_price' => $this->number((string) $payment['amount'], $currency),
                'currency_id' => $currency,
            ]],
            'external_reference' => $payment['payment_id'],
            'back_urls' => ['success' => $return, 'pending' => $return, 'failure' => $return],
        ];
        // Mercado Pago discards back URLs that aren't https, and auto_return needs one.
        if (str_starts_with($return, 'https://')) {
            $body['auto_return'] = 'approved';
        }
        // Payments made with test credentials send no notifications to a preference's
        // notification_url (only to the one set under Your integrations › Webhooks), so it is sent
        // for live payments only. It must be https and at most 248 characters.
        $notify = (string) $payment['notify_url'];
        if (!$this->testMode() && str_starts_with($notify, 'https://') && strlen($notify) <= 248) {
            $body['notification_url'] = $notify;
        }
        $email = (string) ($payment['customer']['email'] ?? '');
        if (!$this->testMode() && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $body['payer'] = ['email' => $email];
        }
        $r = $this->api('POST', '/checkout/preferences', $body);
        $url = (string) ($r['json']['init_point'] ?? '');
        if (!in_array($r['status'], [200, 201], true) || empty($r['json']['id']) || !str_starts_with($url, 'https://')) {
            throw new \RuntimeException('Mercado Pago did not create the preference: ' . $this->error($r));
        }
        // Checkout Pro uses init_point in tests too: the docs say not to use sandbox_init_point.
        return ['url' => $url, 'reference' => (string) $r['json']['id']];
    }

    public function confirm(array $request): ?array
    {
        $q = $request['query'];
        if ($request['kind'] === 'notify') {
            $type = (string) ($q['type'] ?? $request['post']['type'] ?? '');
            // PHP turns the query field "data.id" into "data_id".
            $id = (string) ($q['data_id'] ?? '');
            if ($id === '') {
                $id = (string) ($request['post']['data']['id'] ?? '');
            }
            if ($type !== 'payment' || !$this->isId($id) || !$this->signed($request)) {
                return null;
            }
        } else {
            // Mercado Pago adds payment_id (and collection_id, the same value) to the back URL.
            $id = (string) ($q['payment_id'] ?? $q['collection_id'] ?? '');
            if (!$this->isId($id) || $request['payment_id'] === '') {
                return null;
            }
        }
        $r = $this->api('GET', '/v1/payments/' . $id);
        if ($r['status'] === 404) {
            return null;
        }
        if ($r['status'] !== 200 || !is_array($r['json'])) {
            throw new \RuntimeException('Mercado Pago did not show payment ' . $id . ': ' . $this->error($r));
        }
        $p = $r['json'];
        $paymentId = (string) ($p['external_reference'] ?? '');
        if ($paymentId === '' || !isset($p['transaction_amount'], $p['currency_id'])) {
            return null;
        }
        if ($request['kind'] === 'return' && !$this->same((string) $request['payment_id'], $paymentId)) {
            return null;
        }
        if (!$this->testMode() && ($p['live_mode'] ?? null) === false) {
            $this->log('payment ' . $id . ' is a test payment but Test mode is off; ignored.');
            return null;
        }
        return [
            'payment_id' => $paymentId,
            'status' => match ($p['status'] ?? '') {
                'approved' => 'paid',
                'rejected' => 'failed',
                'cancelled', 'refunded', 'charged_back' => 'cancelled',
                default => 'pending', // pending, authorized, in_process, in_mediation
            },
            'amount_minor' => $this->minor((string) $p['transaction_amount'], (string) $p['currency_id']),
            'currency' => strtoupper((string) $p['currency_id']),
            // Mercado Pago's payment id: refund() needs it.
            'reference' => (string) ($p['id'] ?? $id),
        ];
    }

    public function refund(array $payment, int $amountMinor): array
    {
        $id = (string) ($payment['reference'] ?? '');
        if (!$this->isId($id)) {
            return ['status' => 'failed', 'reference' => null, 'error' => 'No Mercado Pago payment to refund.'];
        }
        // No amount refunds the whole payment; an amount makes a partial refund.
        $currency = (string) $payment['currency'];
        $body = $amountMinor === (int) $payment['amount_minor'] ? '{}'
            : ['amount' => $this->number($this->major($amountMinor, $currency), $currency)];
        $r = $this->api('POST', '/v1/payments/' . $id . '/refunds', $body, ['X-Idempotency-Key: ' . $this->uuid()]);
        if (!in_array($r['status'], [200, 201], true)) {
            throw new \RuntimeException('Mercado Pago did not refund payment ' . $id . ': ' . $this->error($r));
        }
        return [
            'status' => match ($r['json']['status'] ?? '') {
                'approved' => 'refunded',
                'in_process', 'authorized' => 'pending',
                default => 'failed',
            },
            'reference' => isset($r['json']['id']) ? (string) $r['json']['id'] : null,
        ];
    }

    // ---- Notifications --------------------------------------------------------------------------

    /**
     * The x-signature check, when the owner saved the secret and the notification carries the
     * header: HMAC-SHA256 over "id:{data.id};request-id:{x-request-id};ts:{ts};" (missing parts
     * left out). The payment is read from the API afterwards in every case.
     */
    private function signed(array $request): bool
    {
        $secret = trim($this->setting('webhook_secret'));
        $header = (string) ($request['headers']['x-signature'] ?? '');
        if ($secret === '' || $header === '') {
            return true;
        }
        $ts = '';
        $v1 = '';
        foreach (explode(',', $header) as $part) {
            [$k, $v] = array_pad(explode('=', $part, 2), 2, '');
            if (trim($k) === 'ts') {
                $ts = trim($v);
            } elseif (trim($k) === 'v1') {
                $v1 = trim($v);
            }
        }
        $parts = [];
        $dataId = strtolower((string) ($request['query']['data_id'] ?? ''));
        if ($dataId !== '') {
            $parts[] = 'id:' . $dataId;
        }
        $requestId = (string) ($request['headers']['x-request-id'] ?? '');
        if ($requestId !== '') {
            $parts[] = 'request-id:' . $requestId;
        }
        $parts[] = 'ts:' . $ts;
        if ($v1 === '' || !$this->same(hash_hmac('sha256', implode(';', $parts) . ';', $secret), strtolower($v1))) {
            $this->log('a notification had a wrong x-signature; ignored. Check the webhook secret signature.');
            return false;
        }
        return true;
    }

    // ---- Talking to Mercado Pago ----------------------------------------------------------------

    /** $body: an array is sent as JSON; a string is sent as it is, as JSON. */
    private function api(string $method, string $path, array|string|null $body = null, array $headers = []): array
    {
        $headers[] = 'Authorization: Bearer ' . trim($this->setting('access_token'));
        if (is_string($body)) {
            $headers[] = 'Content-Type: application/json';
        }
        return $this->http($method, self::API . $path, $headers, $body);
    }

    /** Venturi's amount text as the number Mercado Pago wants: a whole number when it is one, else up to two decimals. */
    private function number(string $amount, string $currency): int|float
    {
        [$int, $frac] = array_pad(explode('.', $amount, 2), 2, '');
        $frac = rtrim($frac, '0');
        if ($frac === '') {
            return (int) $int;
        }
        if (in_array($currency, self::WHOLE, true) || strlen($frac) > 2) {
            throw new \RuntimeException("Mercado Pago can't take $amount $currency: too many decimals for this currency.");
        }
        return (float) ($int . '.' . $frac);
    }

    /** Mercado Pago's payment ids are numbers. */
    private function isId(string $id): bool
    {
        return (bool) preg_match('/^\d{1,20}$/', $id);
    }

    private function uuid(): string
    {
        $b = random_bytes(16);
        $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
        $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
    }

    private function error(array $r): string
    {
        $j = $r['json'] ?? [];
        $text = (string) ($j['message'] ?? $j['error'] ?? '');
        $cause = $j['cause'][0]['description'] ?? null;
        return $r['status'] . ($text !== '' ? ': ' . mb_substr($text, 0, 200) : '') . (is_string($cause) ? ' (' . mb_substr($cause, 0, 200) . ')' : '');
    }
}
