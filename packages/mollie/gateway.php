<?php
// Mollie: the buyer pays on Mollie's hosted checkout with any method the store switched on in its
// Mollie dashboard (cards, iDEAL, Bancontact, PayPal, ...). Mollie's webhook only says "payment
// tr_... changed", so every return and every notification is checked by fetching the payment from
// Mollie's API with the API key. Test or live is decided by the key itself (test_... or live_...).

declare(strict_types=1);

namespace Pkg\Mollie;

final class Gateway extends \Venturi\PaymentGateway
{
    private const API = 'https://api.mollie.com/v2';

    /** Currencies Mollie takes without decimals; the rest take two. */
    private const WHOLE = ['ISK', 'JPY'];

    /** Venturi's language => a locale Mollie's hosted pages support. */
    private const LOCALES = [
        'ca' => 'ca_ES', 'cs' => 'cs_CZ', 'da' => 'da_DK', 'de' => 'de_DE', 'el' => 'el_GR', 'en' => 'en_US', 'es' => 'es_ES',
        'fi' => 'fi_FI', 'fr' => 'fr_FR', 'hu' => 'hu_HU', 'is' => 'is_IS', 'it' => 'it_IT', 'lt' => 'lt_LT', 'lv' => 'lv_LV',
        'nb' => 'nb_NO', 'no' => 'nb_NO', 'nl' => 'nl_NL', 'pl' => 'pl_PL', 'pt' => 'pt_PT', 'sk' => 'sk_SK', 'sl' => 'sl_SI',
        'sv' => 'sv_SE', 'tr' => 'tr_TR',
    ];

    public function fields(): array
    {
        return [
            ['key' => 'api_key', 'label' => 'API key', 'type' => 'secret', 'required' => true, 'placeholder' => 'test_... or live_...',
                'help' => 'Mollie dashboard › Developers › API keys. Paste the test key (test_...) while Test mode is on, the live key (live_...) when it is off: the key decides whether payments are real.'],
        ];
    }

    public function ready(): ?string
    {
        $missing = parent::ready();
        if ($missing !== null) {
            return $missing;
        }
        $key = trim($this->setting('api_key'));
        if (!preg_match('/^(test|live)_\w+$/', $key)) {
            return 'Paste a Mollie API key: it starts with test_ or live_.';
        }
        if ($this->testMode() && str_starts_with($key, 'live_')) {
            return 'Test mode is on but the API key is a live key: paste the test key (test_...), or turn Test mode off.';
        }
        if (!$this->testMode() && str_starts_with($key, 'test_')) {
            return 'Test mode is off but the API key is a test key: paste the live key (live_...), or turn Test mode on.';
        }
        return null;
    }

    public function start(array $payment): array
    {
        $currency = $payment['currency'];
        $body = [
            'amount' => ['currency' => $currency, 'value' => $this->value((string) $payment['amount'], $currency)],
            'description' => mb_substr(trim($payment['description'] . ' (#' . $payment['order'] . ')'), 0, 255),
            'redirectUrl' => $payment['return_url'],
            'cancelUrl' => $payment['cancel_url'],
            'metadata' => ['payment_id' => $payment['payment_id']],
        ];
        // Mollie can't call localhost: there the return alone confirms the payment.
        if (!$this->local($payment['notify_url'])) {
            $body['webhookUrl'] = $payment['notify_url'];
        }
        $locale = self::LOCALES[strtolower(substr((string) ($payment['locale'] ?? ''), 0, 2))] ?? null;
        if ($locale !== null) {
            $body['locale'] = $locale;
        }
        $r = $this->api('POST', '/payments', $body);
        $url = (string) ($r['json']['_links']['checkout']['href'] ?? '');
        if ($r['status'] !== 201 || empty($r['json']['id']) || !str_starts_with($url, 'https://')) {
            throw new \RuntimeException('Mollie did not create the payment: ' . $this->error($r));
        }
        return ['url' => $url, 'reference' => (string) $r['json']['id']];
    }

    public function confirm(array $request): ?array
    {
        // A notification carries only id=tr_...; a return has the id start() gave back. Either way,
        // the status comes from Mollie's API, never from the request.
        $id = $request['kind'] === 'notify' ? (string) ($request['post']['id'] ?? '') : (string) ($request['reference'] ?? '');
        if (!preg_match('/^tr_\w+$/', $id)) {
            return null;
        }
        $r = $this->api('GET', '/payments/' . rawurlencode($id));
        if ($r['status'] === 404) {
            return null;
        }
        if ($r['status'] !== 200 || !is_array($r['json'])) {
            throw new \RuntimeException('Mollie did not show payment ' . $id . ': ' . $this->error($r));
        }
        $p = $r['json'];
        $paymentId = (string) ($p['metadata']['payment_id'] ?? '');
        if ($paymentId === '' || !isset($p['amount']['value'], $p['amount']['currency'])) {
            return null;
        }
        if ($request['kind'] === 'return' && !$this->same((string) $request['payment_id'], $paymentId)) {
            return null;
        }
        if (!$this->testMode() && ($p['mode'] ?? '') === 'test') {
            $this->log('payment ' . $id . ' is a test payment but Test mode is off; ignored.');
            return null;
        }
        return [
            'payment_id' => $paymentId,
            'status' => match ($p['status'] ?? '') {
                'paid' => 'paid',
                'failed' => 'failed',
                'canceled', 'expired' => 'cancelled',
                default => 'pending', // open, pending, authorized
            },
            'amount_minor' => $this->minor((string) $p['amount']['value'], (string) $p['amount']['currency']),
            'currency' => strtoupper((string) $p['amount']['currency']),
            'reference' => (string) $p['id'],
        ];
    }

    public function refund(array $payment, int $amountMinor): array
    {
        $id = (string) ($payment['reference'] ?? '');
        if (!preg_match('/^tr_\w+$/', $id)) {
            return ['status' => 'failed', 'reference' => null, 'error' => 'No Mollie payment to refund.'];
        }
        $currency = (string) $payment['currency'];
        $r = $this->api('POST', '/payments/' . rawurlencode($id) . '/refunds', [
            'amount' => ['currency' => $currency, 'value' => $this->value($this->major($amountMinor, $currency), $currency)],
            'description' => 'Refund ' . $payment['payment_id'],
        ]);
        if ($r['status'] !== 201) {
            throw new \RuntimeException('Mollie did not refund payment ' . $id . ': ' . $this->error($r));
        }
        return [
            'status' => match ($r['json']['status'] ?? '') {
                'refunded' => 'refunded',
                'queued', 'pending', 'processing' => 'pending',
                default => 'failed',
            },
            'reference' => isset($r['json']['id']) ? (string) $r['json']['id'] : null,
        ];
    }

    // ---- Talking to Mollie ----------------------------------------------------------------------

    private function api(string $method, string $path, ?array $body = null): array
    {
        return $this->http($method, self::API . $path, ['Authorization: Bearer ' . trim($this->setting('api_key'))], $body);
    }

    /** Venturi's amount text in Mollie's decimals: none for ISK and JPY, two for the rest. */
    private function value(string $amount, string $currency): string
    {
        $want = in_array($currency, self::WHOLE, true) ? 0 : 2;
        [$int, $frac] = array_pad(explode('.', $amount, 2), 2, '');
        if (strlen($frac) > $want) {
            if (trim(substr($frac, $want), '0') !== '') {
                throw new \RuntimeException("Mollie takes $currency amounts with $want decimals only; $amount $currency can't be sent.");
            }
            $frac = substr($frac, 0, $want);
        }
        return $want > 0 ? $int . '.' . str_pad($frac, $want, '0') : $int;
    }

    private function local(string $url): bool
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        return in_array($host, ['localhost', '127.0.0.1', '[::1]', '::1'], true) || str_ends_with($host, '.localhost');
    }

    private function error(array $r): string
    {
        $j = $r['json'] ?? [];
        $text = (string) ($j['detail'] ?? $j['title'] ?? '');
        return $r['status'] . ($text !== '' ? ': ' . mb_substr($text, 0, 200) : '') . (isset($j['field']) ? ' (' . $j['field'] . ')' : '');
    }
}
