<?php
// Xendit (Indonesia, the Philippines, Thailand, Vietnam, Malaysia): the buyer pays on Xendit's
// hosted checkout page (an Invoice) with a card, bank transfer, e-wallet, QR or whatever the owner
// switched on there. Venturi creates the invoice and sends the buyer to its invoice_url. It trusts
// only what Xendit's API says when asked with the secret key: a buyer coming back, and a webhook
// whose x-callback-token matches the verification token, are both checked by reading the invoice.
//
// API: https://api.xendit.co (test and live are told apart by the key: test keys start with xnd_development_).

declare(strict_types=1);

namespace Pkg\Xendit;

final class Gateway extends \Venturi\PaymentGateway
{
    private const API = 'https://api.xendit.co';
    private const CURRENCIES = ['IDR', 'PHP', 'THB', 'VND', 'MYR'];

    public function fields(): array
    {
        return [
            ['key' => 'secret_key', 'label' => 'Secret API key', 'type' => 'secret', 'required' => true, 'placeholder' => 'xnd_development_...',
                'help' => 'Xendit dashboard › Settings › API keys › Generate secret key, with Money-in "Write" permission. While Test mode is on use a test key (it starts with xnd_development_).'],
            ['key' => 'callback_token', 'label' => 'Webhook verification token', 'type' => 'secret', 'required' => true,
                'help' => 'Xendit dashboard › Settings › Webhooks: copy the verification token, and paste the notification address below as the URL for paid invoices.'],
        ];
    }

    public function ready(): ?string
    {
        $missing = parent::ready();
        if ($missing !== null) {
            return $missing;
        }
        $test = str_starts_with(trim($this->setting('secret_key')), 'xnd_development_');
        if ($this->testMode() && !$test) {
            return 'Test mode is on: paste a test secret key (it starts with xnd_development_).';
        }
        if (!$this->testMode() && $test) {
            return 'This is a test key: paste your live secret key, or turn on Test mode.';
        }
        return null;
    }

    public function start(array $payment): array
    {
        $currency = $payment['currency'];
        if (!in_array($currency, self::CURRENCIES, true)) {
            throw new \RuntimeException('Xendit invoices take ' . implode(', ', self::CURRENCIES) . '; this payment is in ' . $currency . '.');
        }
        if (($why = $this->ready()) !== null) {
            throw new \RuntimeException($why);
        }
        $c = $payment['customer'];
        $customer = ['email' => (string) $c['email']];
        $name = trim((string) ($c['name'] ?? ''));
        if ($name !== '') {
            $customer['given_names'] = mb_substr($name, 0, 255);
        }
        // E.164 only, as Xendit asks.
        if (preg_match('/^\+[1-9]\d{6,14}$/', (string) ($c['phone'] ?? ''))) {
            $customer['mobile_number'] = (string) $c['phone'];
        }
        $title = trim((string) $payment['description']) !== '' ? (string) $payment['description'] : 'Order';
        $body = [
            'external_id' => $payment['payment_id'],
            'amount' => $this->amount((int) $payment['amount_minor'], $currency),
            'currency' => $currency,
            'description' => mb_substr($title . ' (order ' . $payment['order'] . ')', 0, 255),
            'customer' => $customer,
            // Paid or expired, the buyer comes back to Venturi, which then asks Xendit.
            'success_redirect_url' => $payment['return_url'],
            'failure_redirect_url' => $payment['return_url'],
        ];
        if (in_array($payment['locale'] ?? '', ['en', 'id'], true)) {
            $body['locale'] = $payment['locale'];
        }
        $items = $this->items((array) ($payment['items'] ?? []), $currency);
        if ($items) {
            $body['items'] = $items;
        }
        $r = $this->http('POST', self::API . '/v2/invoices', $this->auth(), $body);
        if (!in_array($r['status'], [200, 201], true) || empty($r['json']['id']) || empty($r['json']['invoice_url'])) {
            throw new \RuntimeException('Xendit said ' . $r['status'] . ': ' . $this->error($r));
        }
        return ['url' => (string) $r['json']['invoice_url'], 'reference' => (string) $r['json']['id']];
    }

    public function confirm(array $request): ?array
    {
        if ($request['kind'] === 'notify') {
            // The invoice webhook: only with the verification token from Webhook settings.
            $token = trim($this->setting('callback_token'));
            if ($token === '' || !$this->same($token, (string) ($request['headers']['x-callback-token'] ?? ''))) {
                $this->log('a notification without the right x-callback-token was ignored.');
                return null;
            }
            $post = $request['post'] ?: (array) json_decode((string) $request['body'], true);
            $id = is_scalar($post['id'] ?? null) ? (string) $post['id'] : '';
        } else {
            $id = (string) ($request['reference'] ?? '');
        }
        if (!preg_match('/^[A-Za-z0-9_-]{1,64}$/', $id)) {
            return null;
        }
        // Either way, the invoice as Xendit's API has it is what counts.
        $r = $this->http('GET', self::API . '/v2/invoices/' . $id, $this->auth());
        if ($r['status'] === 404) {
            return null;
        }
        if ($r['status'] !== 200 || !is_array($r['json'])) {
            throw new \RuntimeException('Xendit said ' . $r['status'] . ' when asked about invoice ' . $id . ': ' . $this->error($r));
        }
        $inv = $r['json'];
        $currency = strtoupper((string) ($inv['currency'] ?? ''));
        if ((string) ($inv['id'] ?? '') !== $id || (string) ($inv['external_id'] ?? '') === '' || $currency === '' || !is_numeric($inv['amount'] ?? null)) {
            return null;
        }
        return [
            'payment_id' => (string) $inv['external_id'],
            'status' => match (strtoupper((string) ($inv['status'] ?? ''))) {
                'PAID', 'SETTLED' => 'paid',
                'EXPIRED' => 'cancelled',
                default => 'pending',
            },
            // Xendit amounts are in major units (whole rupiah and dong).
            'amount_minor' => $this->minor((string) $inv['amount'], $currency),
            'currency' => $currency,
            'reference' => $id,
        ];
    }

    // ---- Helpers -----------------------------------------------------------------------------

    /** Basic auth: the secret key as the user name, no password. */
    private function auth(): array
    {
        return ['Authorization: Basic ' . base64_encode(trim($this->setting('secret_key')) . ':')];
    }

    /**
     * Minor units to the amount Xendit takes. IDR and VND are whole numbers there (Xendit cuts off
     * IDR decimals), so an amount with cents in those currencies is refused rather than changed.
     */
    private function amount(int $minor, string $currency): int|float
    {
        $major = $this->major($minor, $currency);
        if ($currency === 'IDR' || $currency === 'VND') {
            if (preg_match('/\.\d*[1-9]/', $major)) {
                throw new \RuntimeException("Xendit takes whole amounts in $currency; $major has a fraction.");
            }
            return (int) $major;
        }
        return (float) $major;
    }

    /** The order lines (PayLater needs them); none when a price can't be sent exactly. Xendit charges 'amount' either way. */
    private function items(array $items, string $currency): array
    {
        $out = [];
        foreach (array_slice($items, 0, 75) as $i) {
            if ((int) ($i['unit_minor'] ?? 0) <= 0) {
                return [];
            }
            try {
                $price = $this->amount((int) $i['unit_minor'], $currency);
            } catch (\RuntimeException) {
                return [];
            }
            $out[] = ['name' => mb_substr((string) ($i['name'] ?? 'Item'), 0, 256), 'quantity' => max(1, (int) ($i['qty'] ?? 1)), 'price' => $price];
        }
        return $out;
    }

    /** Xendit's error code and message (never the whole body). */
    private function error(array $r): string
    {
        $j = $r['json'] ?? null;
        $msg = is_array($j) ? trim((string) ($j['error_code'] ?? '') . ' ' . (string) ($j['message'] ?? '')) : '';
        return mb_substr($msg !== '' ? $msg : 'HTTP ' . $r['status'], 0, 200);
    }
}
