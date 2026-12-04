<?php
// CHIP (chip-in.asia, Malaysia): the buyer pays on CHIP's own checkout page with FPX online
// banking, a card or an e-wallet. Venturi creates a Purchase and sends the buyer to its
// checkout_url. It trusts only what CHIP itself says: the purchase read back with the secret key
// (a buyer coming back), or a callback whose X-Signature checks out with CHIP's public key.
// A card saved with the first payment pays one-click upsells; refunds go through the API.
//
// API: https://gate.chip-in.asia/api/v1 (test and live keys use the same address).

declare(strict_types=1);

namespace Pkg\Chip;

final class Gateway extends \Venturi\PaymentGateway
{
    private const API = 'https://gate.chip-in.asia/api/v1';

    public function fields(): array
    {
        return [
            ['key' => 'secret_key', 'label' => 'Secret key', 'type' => 'secret', 'required' => true,
                'help' => 'CHIP merchant portal › Developers › Keys (portal.chip-in.asia/collect/developers/api-keys). Use the test key while Test mode is on, the live key after.'],
            ['key' => 'brand_id', 'label' => 'Brand ID', 'type' => 'secret', 'required' => true,
                'help' => 'CHIP merchant portal › Developers › Brands (portal.chip-in.asia/collect/developers/brands).'],
            ['key' => 'webhook_public_key', 'label' => 'Webhook public key (optional)', 'type' => 'textarea',
                'placeholder' => '-----BEGIN PUBLIC KEY-----',
                'help' => 'Not needed: Venturi gives CHIP the notification address with every payment. Only if you also add a webhook in CHIP › Developers › Webhooks with that address, paste the webhook\'s public key here.'],
        ];
    }

    public function start(array $payment): array
    {
        if ($payment['currency'] !== 'MYR') {
            throw new \RuntimeException('CHIP takes MYR only; this payment is in ' . $payment['currency'] . '.');
        }
        $body = $this->purchase($payment);
        if (!empty($payment['save_method'])) {
            // Save the card (when the method used can be saved) for one-click upsells.
            $body['force_recurring'] = true;
        }
        $r = $this->http('POST', self::API . '/purchases/', $this->auth(), $body);
        if ($r['status'] !== 201 || empty($r['json']['id']) || empty($r['json']['checkout_url'])) {
            throw new \RuntimeException('CHIP said ' . $r['status'] . ': ' . $this->error($r));
        }
        $test = !empty($r['json']['is_test']);
        if ($test !== $this->testMode()) {
            throw new \RuntimeException($test
                ? 'the secret key is a test key but Test mode is off: turn Test mode on, or paste the live key.'
                : 'Test mode is on but the secret key is a live key: paste the test key, or turn Test mode off.');
        }
        return ['url' => (string) $r['json']['checkout_url'], 'reference' => (string) $r['json']['id']];
    }

    public function confirm(array $request): ?array
    {
        if ($request['kind'] === 'notify') {
            // A success callback (or a webhook): trust it only with a valid RSA signature over the raw body.
            $body = (string) $request['body'];
            if ($body === '' || !$this->signed($body, (string) ($request['headers']['x-signature'] ?? ''))) {
                $this->log('a notification without a valid X-Signature was ignored.');
                return null;
            }
            return $this->read(json_decode($body, true));
        }
        // The buyer came back: ask CHIP about the purchase start() created.
        $id = (string) ($request['reference'] ?? '');
        if (!self::isId($id)) {
            return null;
        }
        $r = $this->http('GET', self::API . '/purchases/' . $id . '/', $this->auth());
        if ($r['status'] === 404) {
            return null;
        }
        if ($r['status'] !== 200) {
            throw new \RuntimeException('CHIP said ' . $r['status'] . ' when asked about purchase ' . $id . ': ' . $this->error($r));
        }
        return $this->read($r['json']);
    }

    public function chargeSaved(array $payment, string $savedMethod): array
    {
        if (!self::isId($savedMethod) || $payment['currency'] !== 'MYR') {
            return ['status' => 'failed', 'reference' => null];
        }
        // A new purchase for the upsell, then paid with the card token of the first purchase.
        $r = $this->http('POST', self::API . '/purchases/', $this->auth(), $this->purchase($payment));
        if ($r['status'] !== 201 || empty($r['json']['id'])) {
            throw new \RuntimeException('CHIP could not create the upsell purchase (' . $r['status'] . '): ' . $this->error($r));
        }
        $id = (string) $r['json']['id'];
        $c = $this->http('POST', self::API . '/purchases/' . $id . '/charge/', $this->auth(), ['recurring_token' => $savedMethod]);
        if ($c['status'] !== 200 || !is_array($c['json'])) {
            $this->log('one-click charge for ' . $payment['payment_id'] . ' was declined (' . $c['status'] . '): ' . $this->error($c));
            return ['status' => 'failed', 'reference' => $id];
        }
        $status = (string) ($c['json']['status'] ?? '');
        if ($status === 'paid') {
            return ['status' => 'paid', 'reference' => $id];
        }
        if ($status === 'error') {
            return ['status' => 'failed', 'reference' => $id];
        }
        // Still being processed (pending_charge): the return address waits for CHIP's callback, so
        // the buyer is never asked to pay twice.
        return ['status' => 'action', 'reference' => $id, 'url' => $payment['return_url']];
    }

    public function refund(array $payment, int $amountMinor): array
    {
        $id = (string) ($payment['reference'] ?? '');
        if (!self::isId($id)) {
            return ['status' => 'failed', 'reference' => null, 'error' => 'This payment has no CHIP purchase id.'];
        }
        $r = $this->http('POST', self::API . '/purchases/' . $id . '/refund/', $this->auth(), ['amount' => $amountMinor]);
        if ($r['status'] !== 200 || !is_array($r['json'])) {
            return ['status' => 'failed', 'reference' => null, 'error' => $this->error($r)];
        }
        $j = $r['json'];
        if (($j['payment']['payment_type'] ?? '') === 'refund') {
            // Done: CHIP answers with the refund's Payment.
            return ['status' => 'refunded', 'reference' => (string) ($j['id'] ?? $id)];
        }
        // CHIP answers with the Purchase in "pending_refund" when the bank takes longer.
        return ['status' => 'pending', 'reference' => $id];
    }

    // ---- Helpers -----------------------------------------------------------------------------

    private function auth(): array
    {
        return ['Authorization: Bearer ' . trim($this->setting('secret_key'))];
    }

    /** The body of POST /purchases/ for a payment: one line for the whole amount, so it always matches. */
    private function purchase(array $payment): array
    {
        $c = $payment['customer'];
        $client = ['email' => (string) $c['email']];
        $name = trim((string) ($c['name'] ?? ''));
        if ($name !== '') {
            $client['full_name'] = mb_substr($name, 0, 1000);
        }
        $title = trim((string) $payment['description']) !== '' ? (string) $payment['description'] : 'Order ' . $payment['order'];
        $body = [
            'brand_id' => trim($this->setting('brand_id')),
            'client' => $client,
            'purchase' => [
                'currency' => $payment['currency'],
                'products' => [['name' => mb_substr($title, 0, 256), 'price' => (int) $payment['amount_minor']]],
            ],
            'reference' => $payment['payment_id'],
            'success_redirect' => $payment['return_url'],
            'failure_redirect' => $payment['return_url'],
            'creator_agent' => 'Venturi',
            'platform' => 'api',
        ];
        // CHIP refuses a cancel_redirect with < > ' or ".
        if (!preg_match('/[<>\'"]/', (string) $payment['cancel_url'])) {
            $body['cancel_redirect'] = $payment['cancel_url'];
        }
        // CHIP refuses a success_callback that names a port; without it the buyer's return still confirms.
        if (parse_url((string) $payment['notify_url'], PHP_URL_PORT) === null) {
            $body['success_callback'] = $payment['notify_url'];
        }
        return $body;
    }

    /** What a Purchase (from the API or a signed callback) proves. */
    private function read(mixed $p): ?array
    {
        if (!is_array($p) || !self::isId((string) ($p['id'] ?? '')) || !is_array($p['purchase'] ?? null)) {
            return null;
        }
        $paymentId = (string) ($p['reference'] ?? '');
        if ($paymentId === '' || !$this->same(strtolower(trim($this->setting('brand_id'))), strtolower((string) ($p['brand_id'] ?? '')))) {
            return null;
        }
        if (!empty($p['is_test']) && !$this->testMode()) {
            $this->log('purchase ' . $p['id'] . ' is a test payment but Test mode is off: not counted.');
            return null;
        }
        $paid = is_array($p['payment'] ?? null) ? $p['payment'] : null;
        $amount = $paid !== null && isset($paid['amount']) ? $paid['amount'] : ($p['purchase']['total'] ?? null);
        $currency = $paid !== null && !empty($paid['currency']) ? $paid['currency'] : ($p['purchase']['currency'] ?? '');
        if (!is_numeric($amount)) {
            return null;
        }
        $status = match ((string) ($p['status'] ?? '')) {
            'paid', 'cleared', 'settled' => 'paid',
            'error', 'blocked', 'refunded', 'pending_refund', 'chargeback' => 'failed',
            'cancelled', 'expired', 'released' => 'cancelled',
            default => 'pending',
        };
        $out = [
            'payment_id' => $paymentId,
            'status' => $status,
            'amount_minor' => (int) $amount,
            'currency' => strtoupper((string) $currency),
            'reference' => (string) $p['id'],
        ];
        // The purchase's id is the card token when CHIP saved the card (force_recurring).
        if ($status === 'paid' && !empty($p['is_recurring_token'])) {
            $out['saved_method'] = (string) $p['id'];
        }
        return $out;
    }

    /**
     * X-Signature: base64 RSA PKCS#1 v1.5 signature of the SHA-256 digest of the raw body. Checked
     * with the webhook public key pasted in the settings (webhooks), then with the company public
     * key from GET /public_key/ (success callbacks).
     */
    private function signed(string $body, string $header): bool
    {
        $sig = base64_decode(trim($header), true);
        if ($sig === false || $sig === '') {
            return false;
        }
        $pasted = trim($this->setting('webhook_public_key'));
        if ($pasted !== '' && $this->verifies($body, $sig, self::pem($pasted))) {
            return true;
        }
        $r = $this->http('GET', self::API . '/public_key/', $this->auth());
        // The answer is a JSON-encoded PEM string.
        $pem = $r['status'] === 200 ? json_decode($r['body'], true) : null;
        return is_string($pem) && $this->verifies($body, $sig, $pem);
    }

    private function verifies(string $body, string $sig, string $pem): bool
    {
        $key = openssl_pkey_get_public($pem);
        return $key !== false && openssl_verify($body, $sig, $key, OPENSSL_ALGO_SHA256) === 1;
    }

    /** A pasted key, with or without its BEGIN/END lines, as PEM. */
    private static function pem(string $key): string
    {
        $key = str_replace("\r\n", "\n", $key);
        if (str_contains($key, 'BEGIN PUBLIC KEY')) {
            return $key;
        }
        return "-----BEGIN PUBLIC KEY-----\n" . chunk_split((string) preg_replace('/\s+/', '', $key), 64, "\n") . "-----END PUBLIC KEY-----\n";
    }

    /** CHIP's ids are UUIDs. */
    private static function isId(string $id): bool
    {
        return (bool) preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $id);
    }

    /** The first error message in CHIP's answer (never the whole body). */
    private function error(array $r): string
    {
        $find = function (mixed $v, string $path) use (&$find): ?string {
            if (!is_array($v)) {
                return null;
            }
            if (isset($v['message']) && is_string($v['message'])) {
                return ($path !== '' ? $path . ': ' : '') . $v['message'];
            }
            foreach ($v as $k => $child) {
                $next = is_int($k) || $k === '__all__' ? $path : ($path === '' ? (string) $k : $path . '.' . $k);
                $hit = $find($child, $next);
                if ($hit !== null) {
                    return $hit;
                }
            }
            return null;
        };
        $msg = $find($r['json'] ?? null, '') ?? (is_string($r['json']['detail'] ?? null) ? $r['json']['detail'] : 'HTTP ' . $r['status']);
        return mb_substr($msg, 0, 200);
    }
}
