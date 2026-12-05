<?php
// ToyyibPay (Malaysia): the buyer pays a bill on ToyyibPay's own page with FPX online banking or a
// card. Venturi creates the bill (createBill, with the user secret key) and sends the buyer to it.
// Whether it was paid, and how much, Venturi only takes from ToyyibPay's API (getBillTransactions,
// asked with the user secret key), never from the fields of a callback or a return address.
//
// API: https://toyyibpay.com/index.php/api (sandbox: https://dev.toyyibpay.com/index.php/api).

declare(strict_types=1);

namespace Pkg\Toyyibpay;

final class Gateway extends \Venturi\PaymentGateway
{
    public function fields(): array
    {
        return [
            ['key' => 'secret_key', 'label' => 'User secret key', 'type' => 'secret', 'required' => true,
                'help' => 'ToyyibPay › your account › Settings: the User Secret Key. The sandbox (dev.toyyibpay.com) is a separate account with its own key: use it while Test mode is on.'],
            ['key' => 'category', 'label' => 'Category code', 'type' => 'text', 'required' => true, 'placeholder' => 'j0tzqhka',
                'help' => 'ToyyibPay › Category: make one (for example "Online orders") and copy its code. Every bill goes in it.'],
            ['key' => 'channel', 'label' => 'Ways to pay', 'type' => 'select', 'required' => true, 'default' => '2',
                'options' => ['2' => 'FPX online banking and cards', '0' => 'FPX online banking only', '1' => 'Cards only'],
                'help' => 'What buyers can pick on ToyyibPay\'s page.'],
            ['key' => 'fee', 'label' => 'FPX fee', 'type' => 'select', 'default' => 'owner',
                'options' => ['owner' => 'I pay it', 'buyer' => 'The buyer pays it'],
                'help' => 'Who pays ToyyibPay\'s fee for an FPX payment. Card fees are always yours.'],
        ];
    }

    private function base(): string
    {
        return $this->testMode() ? 'https://dev.toyyibpay.com' : 'https://toyyibpay.com';
    }

    public function start(array $payment): array
    {
        if ($payment['currency'] !== 'MYR') {
            throw new \RuntimeException('ToyyibPay takes MYR only; this payment is in ' . $payment['currency'] . '.');
        }
        if ((int) $payment['amount_minor'] < 100) {
            throw new \RuntimeException('ToyyibPay takes bills of RM 1.00 or more.');
        }
        $c = $payment['customer'];
        $email = filter_var(trim((string) $c['email']), FILTER_VALIDATE_EMAIL) ?: '';
        $phone = self::phone((string) ($c['phone'] ?? ''));
        // Bill names and descriptions take letters, digits, spaces and _ only (30 and 100 characters).
        $name = self::plain('Order ' . $payment['order'], 30);
        $data = [
            'userSecretKey' => trim($this->setting('secret_key')),
            'categoryCode' => trim($this->setting('category')),
            'billName' => $name,
            'billDescription' => self::plain((string) $payment['description'], 100) ?: $name,
            'billPriceSetting' => '1',
            'billPayorInfo' => $email !== '' && $phone !== '' ? '1' : '0',
            'billAmount' => (string) $payment['amount_minor'],
            'billReturnUrl' => $payment['return_url'],
            'billCallbackUrl' => $payment['notify_url'],
            'billExternalReferenceNo' => $payment['payment_id'],
            'billTo' => mb_substr(trim((string) $c['name']), 0, 100),
            'billEmail' => $email,
            'billPhone' => $phone,
            'billPaymentChannel' => in_array($this->setting('channel', '2'), ['0', '1', '2'], true) ? $this->setting('channel', '2') : '2',
            'billChargeToCustomer' => $this->setting('fee', 'owner') === 'buyer' ? '0' : '',
        ];
        $r = $this->http('POST', $this->base() . '/index.php/api/createBill', ['Content-Type: application/x-www-form-urlencoded'], $data);
        // ToyyibPay answers 200 even for errors: only a bill code means it worked.
        $code = is_array($r['json']) ? (string) ($r['json'][0]['BillCode'] ?? '') : '';
        if ($r['status'] !== 200 || !preg_match('/^[A-Za-z0-9]{4,40}$/', $code)) {
            throw new \RuntimeException('ToyyibPay did not make the bill: ' . $this->error($r));
        }
        return ['url' => $this->base() . '/' . $code, 'reference' => $code];
    }

    public function confirm(array $request): ?array
    {
        if ($request['kind'] === 'notify') {
            // The callback names the bill; what it proves comes from the API.
            $code = (string) ($request['post']['billcode'] ?? '');
            return preg_match('/^[A-Za-z0-9]{4,40}$/', $code) ? $this->lookup($code, (string) ($request['post']['order_id'] ?? ''), null) : null;
        }
        $code = (string) ($request['reference'] ?? '');
        if ($code === '' || !preg_match('/^[A-Za-z0-9]{4,40}$/', $code)) {
            return null;
        }
        $given = $request['query']['billcode'] ?? null;
        if (is_string($given) && $given !== '' && $given !== $code) {
            return null;
        }
        return $this->lookup($code, $request['payment_id'], (string) ($request['query']['status_id'] ?? ''));
    }

    /**
     * The bill's transactions, from ToyyibPay (billpaymentStatus 1 successful, 2 and 4 pending,
     * 3 unsuccessful). $returned is the status_id on a buyer's return address: only trusted to say
     * a payment did not go through when ToyyibPay has no transaction for the bill at all.
     */
    private function lookup(string $code, string $paymentId, ?string $returned): ?array
    {
        $r = $this->http('POST', $this->base() . '/index.php/api/getBillTransactions', ['Content-Type: application/x-www-form-urlencoded'],
            ['billCode' => $code, 'userSecretKey' => trim($this->setting('secret_key'))]);
        if ($r['status'] !== 200) {
            throw new \RuntimeException('ToyyibPay said ' . $r['status'] . ' when asked about bill ' . $code . '.');
        }
        $list = is_array($r['json']) && array_is_list($r['json']) ? array_values(array_filter($r['json'], 'is_array')) : [];
        if (!$list) {
            // Nothing paid yet. A buyer back from a failed try can pick another way to pay.
            return $returned === '3' && $paymentId !== ''
                ? ['payment_id' => $paymentId, 'status' => 'failed', 'amount_minor' => 0, 'currency' => 'MYR', 'reference' => $code] : null;
        }
        // A bill this site made names its payment (billExternalReferenceNo). A bill without one (made
        // by hand in the ToyyibPay account), or one for another payment, proves nothing.
        $ref = '';
        foreach ($list as $t) {
            $ref = $ref !== '' ? $ref : (string) ($t['billExternalReferenceNo'] ?? '');
        }
        if ($ref === '' || ($paymentId !== '' && $ref !== $paymentId)) {
            return null;
        }
        $paymentId = $ref;
        foreach ($list as $t) {
            if ((string) ($t['billpaymentStatus'] ?? '') === '1' && is_numeric($t['billpaymentAmount'] ?? null)) {
                return $this->result($paymentId, 'paid', (string) $t['billpaymentAmount'], (string) ($t['billpaymentInvoiceNo'] ?? $code));
            }
        }
        $last = $list[0]; // newest first
        $status = (string) ($last['billpaymentStatus'] ?? '');
        return $this->result($paymentId, $status === '3' ? 'failed' : 'pending', (string) ($last['billpaymentAmount'] ?? '0'), $code);
    }

    private function result(string $paymentId, string $status, string $amount, string $reference): array
    {
        return ['payment_id' => $paymentId, 'status' => $status, 'amount_minor' => $this->minor(is_numeric($amount) ? $amount : '0', 'MYR'),
            'currency' => 'MYR', 'reference' => $reference];
    }

    /** Letters, digits, spaces and _ only, at most $max characters. */
    private static function plain(string $text, int $max): string
    {
        $t = trim((string) preg_replace('/\s+/', ' ', (string) preg_replace('/[^A-Za-z0-9 _]+/', ' ', $text)));
        return trim(substr($t, 0, $max));
    }

    /** A Malaysian phone number as digits (0123456789); '' for anything else. */
    private static function phone(string $phone): string
    {
        $digits = (string) preg_replace('/\D+/', '', $phone);
        if (preg_match('/^60(1\d{7,9})$/', $digits, $m)) {
            return '0' . $m[1];
        }
        return preg_match('/^01\d{7,9}$/', $digits) ? $digits : '';
    }

    /** ToyyibPay's error text (JSON {"msg"} or a plain code like [KEY-DID-NOT-EXIST]), never more than 200 characters. */
    private function error(array $r): string
    {
        $msg = is_array($r['json']) ? ($r['json']['msg'] ?? $r['json'][0]['msg'] ?? null) : null;
        if (!is_string($msg) || $msg === '') {
            $msg = trim(strip_tags($r['body'])) ?: 'HTTP ' . $r['status'];
        }
        return mb_substr($msg, 0, 200);
    }
}
