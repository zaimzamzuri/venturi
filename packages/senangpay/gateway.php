<?php
// senangPay (Malaysia): the buyer pays on senangPay's own page with FPX online banking, a card or
// an e-wallet. Venturi sends the buyer to the payment form with the order's detail, amount and
// payment id, signed with the secret key, so the amount can't be changed on the way. senangPay
// sends buyers back to one return address and its notices to one callback address, both set in
// the senangPay dashboard; Venturi trusts them only when their hash (made with the secret key) is
// right.
//
// Payment form: https://app.senangpay.my/payment/<merchant id> (sandbox: https://sandbox.senangpay.my/payment/<merchant id>).

declare(strict_types=1);

namespace Pkg\Senangpay;

final class Gateway extends \Venturi\PaymentGateway
{
    public function fields(): array
    {
        return [
            ['key' => 'merchant_id', 'label' => 'Merchant ID', 'type' => 'text', 'required' => true,
                'help' => 'senangPay dashboard › Settings › Profile › Shopping Cart Integration Link. The sandbox (sandbox.senangpay.my) is a separate account with its own: use it while Test mode is on.'],
            ['key' => 'secret_key', 'label' => 'Secret key', 'type' => 'secret', 'required' => true,
                'help' => 'The same section, next to the Merchant ID. It signs each payment and checks senangPay\'s answers.'],
            ['key' => 'hash', 'label' => 'Hash type', 'type' => 'select', 'default' => 'sha256',
                'options' => ['sha256' => 'SHA256 (HMAC)', 'md5' => 'MD5 (older accounts)'],
                'help' => 'Pick the one chosen in the same section of the senangPay dashboard.'],
        ];
    }

    public function start(array $payment): array
    {
        if ($payment['currency'] !== 'MYR') {
            throw new \RuntimeException('senangPay takes MYR only; this payment is in ' . $payment['currency'] . '.');
        }
        $merchant = trim($this->setting('merchant_id'));
        if (!preg_match('/^[A-Za-z0-9]{1,40}$/', $merchant)) {
            throw new \RuntimeException('The senangPay Merchant ID looks wrong: letters and digits only.');
        }
        // detail takes letters, digits and . , - _ only.
        $detail = trim((string) preg_replace('/_+/', '_', (string) preg_replace('/[^A-Za-z0-9.,_-]+/', '_', 'Order ' . $payment['order'] . ' ' . $payment['description'])), '_');
        $detail = substr($detail, 0, 200);
        $amount = number_format((int) $payment['amount_minor'] / 100, 2, '.', '');
        $orderId = $payment['payment_id'];
        $c = $payment['customer'];
        $data = ['detail' => $detail, 'amount' => $amount, 'order_id' => $orderId, 'name' => mb_substr(trim((string) $c['name']), 0, 100),
            'email' => trim((string) $c['email']), 'phone' => (string) preg_replace('/[^\d+]/', '', (string) ($c['phone'] ?? '')),
            'hash' => $this->hash($detail . $amount . $orderId)];
        $base = $this->testMode() ? 'https://sandbox.senangpay.my/payment/' : 'https://app.senangpay.my/payment/';
        return ['url' => $base . rawurlencode($merchant) . '?' . http_build_query(array_filter($data, fn($v) => $v !== '')), 'reference' => null];
    }

    /** senangPay sends buyers back to the one return address with ?status_id=&order_id=&...: order_id is the payment id. */
    public function returnedPayment(array $request): string
    {
        $id = $request['query']['order_id'] ?? $request['post']['order_id'] ?? '';
        return is_string($id) ? $id : '';
    }

    public function confirm(array $request): ?array
    {
        $f = $request['kind'] === 'notify' ? ($request['post'] ?: $request['query']) : ($request['query'] ?: $request['post']);
        foreach (['status_id', 'order_id', 'transaction_id', 'msg', 'hash'] as $k) {
            if (!isset($f[$k]) || !is_string($f[$k])) {
                return null;
            }
        }
        if (!$this->signed($f)) {
            return null;
        }
        // senangPay's answer carries no amount. The payment form's hash covered the amount with the
        // payment id, and senangPay refuses a form whose hash is wrong: a payment id it says is paid
        // was paid at the amount Venturi signed for it, the payment's own.
        $payment = \Venturi\Orders::paymentByCode($f['order_id']);
        if (!$payment || $payment['gateway'] !== $this->id()) {
            return null;
        }
        return [
            'payment_id' => $f['order_id'],
            'status' => match ($f['status_id']) { '1' => 'paid', '0' => 'failed', default => 'pending' },
            'amount_minor' => (int) $payment['amount_minor'],
            'currency' => (string) $payment['currency'],
            'reference' => $f['transaction_id'],
        ];
    }

    /** Whether an answer's hash is right: over status_id, order_id, transaction_id and msg, in that order. */
    public function signed(array $f): bool
    {
        $given = strtolower(trim((string) $f['hash']));
        if ($given === '' || trim($this->setting('secret_key')) === '') {
            return false;
        }
        $text = $f['status_id'] . $f['order_id'] . $f['transaction_id'];
        // The message as it came; senangPay's own plugins also decode it once more.
        foreach (array_unique([$f['msg'], urldecode($f['msg'])]) as $msg) {
            if ($this->same($this->hash($text . $msg), $given)) {
                return true;
            }
        }
        return false;
    }

    /** senangPay's hash: the secret key, then the fields, as HMAC-SHA256 (keyed with the secret key) or MD5. */
    private function hash(string $fields): string
    {
        $key = trim($this->setting('secret_key'));
        return $this->setting('hash', 'sha256') === 'md5' ? md5($key . $fields) : hash_hmac('sha256', $key . $fields, $key);
    }
}
