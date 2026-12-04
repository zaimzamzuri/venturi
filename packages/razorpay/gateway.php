<?php
// Razorpay: the buyer pays on a Razorpay Payment Link page (UPI, cards, netbanking and wallets in
// India; cards and online banking with Razorpay Curlec in Malaysia). Venturi creates the link with
// the payment's reference, sends the buyer to it and, when the buyer comes back or Razorpay sends
// a webhook, takes the amount and status from Razorpay itself.
//
// Test or live is decided by the keys: rzp_test_ keys only take test payments. Razorpay has one API
// address for both, so Test mode changes nothing here.

declare(strict_types=1);

namespace Pkg\Razorpay;

final class Gateway extends \Venturi\PaymentGateway
{
    private const API = 'https://api.razorpay.com/v1';

    public function fields(): array
    {
        return [
            ['key' => 'key_id', 'label' => 'Key ID', 'type' => 'text', 'required' => true, 'placeholder' => 'rzp_live_...',
                'help' => 'Razorpay Dashboard › Account & Settings › API Keys (under Website and app settings). Keys made in Test mode start with rzp_test_ and only take test payments; live keys (rzp_live_) take real money.'],
            ['key' => 'key_secret', 'label' => 'Key secret', 'type' => 'secret', 'required' => true,
                'help' => 'Shown once, with the Key ID, when you generate the keys: download them then. If it is lost, regenerate the keys.'],
            ['key' => 'webhook_secret', 'label' => 'Webhook secret', 'type' => 'secret', 'required' => true,
                'help' => 'Account & Settings › Webhooks › Add New Webhook: paste the notification address below as the URL, make up a secret and type it there and here, and tick payment_link.paid, payment_link.cancelled and payment_link.expired. Add it in the same mode (Test or Live) as your keys.'],
        ];
    }

    public function start(array $payment): array
    {
        $currency = (string) $payment['currency'];
        $amount = (int) $payment['amount_minor'];
        // Razorpay counts three-decimal currencies (KWD, BHD, OMR) with the last digit as 0.
        if ($this->minor(1, $currency) === 1000 && $amount % 10 !== 0) {
            throw new \RuntimeException("Razorpay takes $currency amounts whose last digit is 0; this payment is " . $this->major($amount, $currency) . '.');
        }
        $body = [
            'amount' => $amount,
            'currency' => $currency,
            'accept_partial' => false,
            'reference_id' => (string) $payment['payment_id'],
            'description' => mb_substr('Order ' . $payment['order'] . ': ' . $payment['description'], 0, 2048),
            'notify' => ['sms' => false, 'email' => false],
            'reminder_enable' => false,
            'notes' => ['venturi_payment' => (string) $payment['payment_id'], 'order' => (string) $payment['order']],
            'callback_url' => (string) $payment['return_url'],
            'callback_method' => 'get',
            'expire_by' => time() + 86400,
        ];
        $customer = array_filter([
            'name' => mb_substr(trim((string) ($payment['customer']['name'] ?? '')), 0, 100),
            'email' => filter_var((string) ($payment['customer']['email'] ?? ''), FILTER_VALIDATE_EMAIL) ? (string) $payment['customer']['email'] : '',
            'contact' => $this->contact((string) ($payment['customer']['phone'] ?? '')),
        ], fn($v) => $v !== '');
        if ($customer) {
            $body['customer'] = $customer;
        }
        $r = $this->http('POST', self::API . '/payment_links/', $this->auth(), $body);
        if (!in_array($r['status'], [200, 201], true) || empty($r['json']['short_url']) || empty($r['json']['id'])) {
            throw new \RuntimeException('Razorpay said ' . $r['status'] . ': ' . $this->error($r));
        }
        return ['url' => (string) $r['json']['short_url'], 'reference' => (string) $r['json']['id']];
    }

    public function confirm(array $request): ?array
    {
        if ($request['kind'] === 'notify') {
            return $this->notification($request);
        }
        // The buyer came back. The query fields prove nothing on their own: ask Razorpay about the
        // link. Its id is the reference start() kept (or, failing that, the one in the address,
        // which counts only if Razorpay says that link is for this very payment).
        $paymentId = (string) $request['payment_id'];
        $kept = (string) ($request['reference'] ?? '');
        $linkId = str_starts_with($kept, 'plink_') ? $kept : (string) ($request['query']['razorpay_payment_link_id'] ?? '');
        if ($paymentId === '' || !preg_match('/^plink_[A-Za-z0-9]{1,40}$/', $linkId)) {
            return null;
        }
        $link = $this->link($linkId);
        return $link === null ? null : $this->fromLink($link, '', $paymentId);
    }

    public function refund(array $payment, int $amountMinor): array
    {
        $payId = (string) ($payment['reference'] ?? '');
        if (str_starts_with($payId, 'plink_')) {
            // Only the link was kept: its captured payment is the one to refund.
            $payId = $this->capturedPayment($this->link($payId) ?? []);
        }
        if (!preg_match('/^pay_[A-Za-z0-9]{1,40}$/', $payId)) {
            return ['status' => 'failed', 'reference' => null, 'error' => 'No Razorpay payment id was kept for this payment: refund it in the Razorpay Dashboard.'];
        }
        $r = $this->http('POST', self::API . '/payments/' . rawurlencode($payId) . '/refund', $this->auth(), [
            'amount' => $amountMinor,
            'notes' => ['venturi_payment' => (string) $payment['payment_id']],
        ]);
        if (!in_array($r['status'], [200, 201], true) || empty($r['json']['id'])) {
            return ['status' => 'failed', 'reference' => null, 'error' => 'Razorpay said ' . $r['status'] . ': ' . $this->error($r)];
        }
        return [
            'status' => match ((string) ($r['json']['status'] ?? '')) {
                'processed' => 'refunded',
                'failed' => 'failed',
                default => 'pending',
            },
            'reference' => (string) $r['json']['id'],
        ];
    }

    /** A webhook: trusted only with a valid X-Razorpay-Signature over the raw body. */
    private function notification(array $request): ?array
    {
        $secret = $this->setting('webhook_secret');
        $given = strtolower(trim((string) ($request['headers']['x-razorpay-signature'] ?? '')));
        if ($secret === '' || $given === '' || !$this->same(hash_hmac('sha256', (string) $request['body'], $secret), $given)) {
            return null;
        }
        $event = json_decode((string) $request['body'], true);
        if (!is_array($event) || !str_starts_with((string) ($event['event'] ?? ''), 'payment_link.')) {
            return null;
        }
        $link = $event['payload']['payment_link']['entity'] ?? null;
        if (!is_array($link)) {
            return null;
        }
        $payment = $event['payload']['payment']['entity'] ?? null;
        $payId = is_array($payment) && ($payment['status'] ?? '') === 'captured' ? (string) ($payment['id'] ?? '') : '';
        return $this->fromLink($link, $payId, '');
    }

    /** What a Payment Link (from the API or a signed webhook) proves. */
    private function fromLink(array $link, string $payId, string $expect): ?array
    {
        $paymentId = (string) ($link['reference_id'] ?? '');
        if ($paymentId === '' || ($expect !== '' && !$this->same($expect, $paymentId))) {
            return null;
        }
        $status = match ((string) ($link['status'] ?? '')) {
            'paid' => 'paid',
            'cancelled', 'expired' => 'cancelled',
            default => 'pending', // created, partially_paid
        };
        if ($payId === '') {
            $payId = $this->capturedPayment($link);
        }
        return [
            'payment_id' => $paymentId,
            'status' => $status,
            'amount_minor' => (int) ($status === 'paid' ? ($link['amount_paid'] ?? 0) : ($link['amount'] ?? 0)),
            'currency' => strtoupper((string) ($link['currency'] ?? '')),
            // Refunds need the payment's id (pay_...); until it is paid, the link's.
            'reference' => $status === 'paid' && $payId !== '' ? $payId : (string) ($link['id'] ?? ''),
        ];
    }

    private function link(string $linkId): ?array
    {
        $r = $this->http('GET', self::API . '/payment_links/' . rawurlencode($linkId), $this->auth());
        if ($r['status'] !== 200 || !is_array($r['json']) || empty($r['json']['id'])) {
            if ($r['status'] !== 404) {
                $this->log('could not read payment link ' . $linkId . ': ' . $r['status'] . ' ' . $this->error($r));
            }
            return null;
        }
        return $r['json'];
    }

    private function capturedPayment(array $link): string
    {
        $id = '';
        foreach ((array) ($link['payments'] ?? []) as $p) {
            if (is_array($p) && ($p['status'] ?? '') === 'captured' && !empty($p['payment_id'])) {
                $id = (string) $p['payment_id'];
            }
        }
        return $id;
    }

    private function auth(): array
    {
        return ['Authorization: Basic ' . base64_encode(trim($this->setting('key_id')) . ':' . trim($this->setting('key_secret')))];
    }

    /** Razorpay wants 8 to 14 characters with the country code (+60...); anything else is left out. */
    private function contact(string $phone): string
    {
        $p = preg_replace('/[^\d+]/', '', $phone) ?? '';
        return preg_match('/^\+\d{7,13}$/', $p) ? $p : '';
    }

    private function error(array $r): string
    {
        $e = $r['json']['error'] ?? null;
        $msg = is_array($e) ? (string) ($e['description'] ?? $e['code'] ?? '') : '';
        return mb_substr($msg !== '' ? $msg : 'no details', 0, 200);
    }
}
