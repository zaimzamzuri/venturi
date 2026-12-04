<?php
// Bayarcash (Malaysia): the buyer pays on Bayarcash's own page with FPX online banking, or the
// channel the owner picks (DuitNow, cards, e-wallets, ...). Venturi creates a payment intent
// (API v3) signed with the API secret key and sends the buyer to its url. It trusts only what
// Bayarcash itself says: a callback or return whose checksum (HMAC-SHA256 with the API secret
// key) is right, or the payment intent read back with the Personal Access Token.
//
// API: https://api.console.bayar.cash/v3 (sandbox: https://api.console.bayarcash-sandbox.com/v3).

declare(strict_types=1);

namespace Pkg\Bayarcash;

final class Gateway extends \Venturi\PaymentGateway
{
    /** Payment channels a payment intent accepts, from Bayarcash's API v3 reference. */
    private const CHANNELS = [
        '1' => 'FPX online banking (personal accounts)',
        '23' => 'FPX business banking (B2B)',
        '4' => 'FPX Line of Credit',
        '5' => 'DuitNow Online Banking/Wallets',
        '6' => 'DuitNow QR',
        '12' => 'Cards (Visa, Mastercard, MyDebit)',
        '16' => 'Touch \'n Go eWallet',
        '17' => 'Boost Wallet',
        '18' => 'GrabPay',
        '21' => 'ShopeePay',
        '7' => 'SPayLater',
        '8' => 'Boost PayFlex',
        '19' => 'PayLater by Grab',
        '9' => 'QRIS Indonesia (online banking)',
        '10' => 'QRIS Indonesia (e-wallet)',
        '11' => 'NETS (Singapore)',
        '13' => 'Alipay',
        '14' => 'WeChat Pay',
        '15' => 'PromptPay (Thailand)',
    ];

    /** The fields each checksum signs (ksort, joined with |, HMAC-SHA256). */
    private const CALLBACK_FIELDS = ['record_type', 'transaction_id', 'exchange_reference_number', 'exchange_transaction_id', 'order_number',
        'currency', 'amount', 'payer_name', 'payer_email', 'payer_bank_name', 'status', 'status_description', 'datetime'];
    private const RETURN_FIELDS = ['transaction_id', 'exchange_reference_number', 'exchange_transaction_id', 'order_number', 'currency',
        'amount', 'payer_bank_name', 'status', 'status_description'];

    public function fields(): array
    {
        return [
            ['key' => 'token', 'label' => 'Personal Access Token', 'type' => 'secret', 'required' => true,
                'help' => 'Bayarcash console › your account settings › Personal Access Token. The sandbox (console.bayarcash-sandbox.com) has its own: use it while Test mode is on.'],
            ['key' => 'portal_key', 'label' => 'Portal key', 'type' => 'secret', 'required' => true,
                'help' => 'Bayarcash console › Portals: the portal (shop) that collects these payments.'],
            ['key' => 'secret_key', 'label' => 'API secret key', 'type' => 'secret', 'required' => true,
                'help' => 'Bayarcash console › your profile › API secret key. It signs each payment and checks Bayarcash\'s notifications.'],
            ['key' => 'channel', 'label' => 'Payment channel', 'type' => 'select', 'required' => true, 'default' => '1', 'options' => self::CHANNELS,
                'help' => 'How buyers pay on Bayarcash\'s page. Only channels switched on for your portal work: FPX is on by default, ask Bayarcash for the others.'],
        ];
    }

    private function api(): string
    {
        return $this->testMode() ? 'https://api.console.bayarcash-sandbox.com/v3' : 'https://api.console.bayar.cash/v3';
    }

    public function start(array $payment): array
    {
        if ($payment['currency'] !== 'MYR') {
            throw new \RuntimeException('Bayarcash takes MYR only; this payment is in ' . $payment['currency'] . '.');
        }
        $channel = $this->setting('channel', '1');
        if (!array_key_exists($channel, self::CHANNELS)) {
            throw new \RuntimeException('Pick a payment channel in the Bayarcash settings.');
        }
        $email = trim((string) $payment['customer']['email']);
        // FPX accepts plain names: letters, digits, spaces and hyphens (as Bayarcash's own plugin sends).
        $name = trim((string) preg_replace('/\s+/', ' ', (string) preg_replace('/[^a-zA-Z0-9\s-]/', '', (string) $payment['customer']['name'])));
        if ($name === '') {
            $name = 'Customer';
        }
        $name = mb_substr($name, 0, 150);
        $data = [
            'payment_channel' => (int) $channel,
            'portal_key' => trim($this->setting('portal_key')),
            'order_number' => $payment['payment_id'],
            'amount' => $payment['amount'],
            'payer_name' => $name,
            'payer_email' => $email,
            'return_url' => $payment['return_url'],
            'callback_url' => $payment['notify_url'],
        ];
        $phone = self::malaysianPhone((string) ($payment['customer']['phone'] ?? ''));
        if ($phone !== '') {
            $data['payer_telephone_number'] = $phone;
        }
        $data['checksum'] = $this->checksum([
            'payment_channel' => $channel,
            'order_number' => $data['order_number'],
            'amount' => $data['amount'],
            'payer_name' => $name,
            'payer_email' => $email,
        ]);
        $r = $this->http('POST', $this->api() . '/payment-intents', $this->auth(), $data);
        if (!in_array($r['status'], [200, 201], true) || empty($r['json']['url'])) {
            throw new \RuntimeException('Bayarcash said ' . $r['status'] . ': ' . $this->error($r));
        }
        $id = (string) ($r['json']['id'] ?? '');
        return ['url' => (string) $r['json']['url'], 'reference' => $id !== '' ? $id : null];
    }

    public function confirm(array $request): ?array
    {
        if ($request['kind'] === 'notify') {
            // The transaction callback (form-encoded POST). Pre-transaction callbacks carry no result.
            $f = $request['post'];
            if (!in_array((string) ($f['record_type'] ?? ''), ['transaction', 'transaction_receipt'], true)
                || !$this->signedBy($f, self::CALLBACK_FIELDS)) {
                return null;
            }
            return $this->result((string) ($f['order_number'] ?? ''), (string) ($f['status'] ?? ''), $f['amount'] ?? null,
                (string) ($f['currency'] ?? ''), (string) ($f['transaction_id'] ?? ''));
        }
        // The buyer came back. Its query is signed with the same key: use it when the checksum is right.
        $q = $request['query'];
        if (isset($q['checksum'], $q['order_number']) && $this->signedBy($q, self::RETURN_FIELDS)) {
            if ((string) $q['order_number'] !== $request['payment_id']) {
                return null;
            }
            return $this->result((string) $q['order_number'], (string) ($q['status'] ?? ''), $q['amount'] ?? null,
                (string) ($q['currency'] ?? ''), (string) ($q['transaction_id'] ?? ''));
        }
        // Otherwise ask the API about the payment intent start() created.
        $id = (string) ($request['reference'] ?? '');
        return preg_match('/^[A-Za-z0-9_-]{1,64}$/', $id) ? $this->lookup($id) : null;
    }

    // ---- Helpers -----------------------------------------------------------------------------

    private function auth(): array
    {
        return ['Authorization: Bearer ' . trim($this->setting('token'))];
    }

    private function checksum(array $fields): string
    {
        ksort($fields);
        return hash_hmac('sha256', implode('|', $fields), trim($this->setting('secret_key')));
    }

    /** Whether $data's checksum is right over the fixed list of fields ('' for a field that isn't there). */
    private function signedBy(array $data, array $keys): bool
    {
        $fields = [];
        foreach ($keys as $k) {
            $v = $data[$k] ?? '';
            $fields[$k] = is_scalar($v) ? (string) $v : '';
        }
        $given = $data['checksum'] ?? '';
        return is_string($given) && $given !== '' && $this->same($this->checksum($fields), $given);
    }

    /** A payment intent (pi_...) or, once paid, a transaction (trx_...) read from the API. */
    private function lookup(string $id): ?array
    {
        $trx = str_starts_with($id, 'trx_');
        $r = $this->http('GET', $this->api() . ($trx ? '/transactions/' : '/payment-intents/') . rawurlencode($id), $this->auth());
        if ($r['status'] === 404) {
            return null;
        }
        if ($r['status'] !== 200 || !is_array($r['json'])) {
            throw new \RuntimeException('Bayarcash said ' . $r['status'] . ' when asked about ' . $id . ': ' . $this->error($r));
        }
        $j = $r['json'];
        if ($trx) {
            return $this->result((string) ($j['order_number'] ?? ''), (string) ($j['status'] ?? ''), $j['amount'] ?? null, (string) ($j['currency'] ?? ''), $id);
        }
        $order = (string) ($j['order_number'] ?? '');
        $attempts = array_values(array_filter((array) ($j['attempts'] ?? []), 'is_array'));
        // A successful attempt (status 3) is the payment.
        foreach ($attempts as $a) {
            if ((string) ($a['status'] ?? '') === '3') {
                return $this->result($order, '3', $a['amount'] ?? null, (string) ($a['currency'] ?? $j['currency'] ?? ''), (string) ($a['transaction_id'] ?? $id));
            }
        }
        if (($j['status'] ?? '') === 'paid') {
            return $this->result($order, '3', $j['amount'] ?? null, (string) ($j['currency'] ?? ''), $id);
        }
        // Not paid: the newest attempt says how it went; none yet means the buyer hasn't paid.
        usort($attempts, fn($a, $b) => strcmp((string) ($b['created_at'] ?? ''), (string) ($a['created_at'] ?? '')));
        return $this->result($order, (string) ($attempts[0]['status'] ?? '1'), $j['amount'] ?? null, (string) ($j['currency'] ?? ''), $id);
    }

    /** Venturi's answer from Bayarcash's transaction status code (0 new, 1 pending, 2 failed, 3 successful, 4 cancelled, 5 abandoned, 6 authorized, 7 void, 8 refund). */
    private function result(string $orderNumber, string $status, mixed $amount, string $currency, string $reference): ?array
    {
        if ($orderNumber === '' || !is_numeric($amount)) {
            return null;
        }
        // Bayarcash collects ringgit only; a record without a currency is in MYR.
        $currency = strtoupper(trim($currency)) ?: 'MYR';
        return [
            'payment_id' => $orderNumber,
            'status' => match (trim($status)) {
                '3' => 'paid',
                '2', '7', '8' => 'failed',
                '4', '5' => 'cancelled',
                default => 'pending',
            },
            'amount_minor' => $this->minor((string) $amount, $currency),
            'currency' => $currency,
            'reference' => $reference,
        ];
    }

    /** A Malaysian number as digits (60123456789 or 0123456789); '' for anything else (Bayarcash takes Malaysian numbers only). */
    private static function malaysianPhone(string $phone): string
    {
        $digits = (string) preg_replace('/\D+/', '', $phone);
        return preg_match('/^(60|0)1\d{7,9}$/', $digits) ? $digits : '';
    }

    /** The first error message in Bayarcash's answer (never the whole body). */
    private function error(array $r): string
    {
        $find = function (mixed $v) use (&$find): ?string {
            if (is_string($v) && $v !== '') {
                return $v;
            }
            if (!is_array($v)) {
                return null;
            }
            foreach (['errors', 'error', 'message'] as $k) {
                if (isset($v[$k]) && ($hit = $find($v[$k])) !== null) {
                    return $hit;
                }
            }
            foreach ($v as $child) {
                if (($hit = $find($child)) !== null) {
                    return $hit;
                }
            }
            return null;
        };
        return mb_substr($find($r['json'] ?? null) ?? 'HTTP ' . $r['status'], 0, 200);
    }
}
