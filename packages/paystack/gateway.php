<?php
// Paystack: the buyer pays on Paystack's checkout page (card, bank, bank transfer, USSD, mobile
// money: whatever the account offers). Venturi starts a transaction with the payment's code as its
// reference, sends the buyer to it and confirms it with Paystack's Verify Transaction API. A card
// Paystack marks reusable is kept for one-click upsells (Charge Authorization).
//
// Test or live is decided by the secret key (sk_test_ or sk_live_). Paystack has one API address
// for both, so Test mode changes nothing here.

declare(strict_types=1);

namespace Pkg\Paystack;

final class Gateway extends \Venturi\PaymentGateway
{
    private const API = 'https://api.paystack.co';

    /** Added to the reference of a one-click charge, so a fallback payment can still use the plain code. */
    private const ONE_CLICK = '.oneclick';

    public function fields(): array
    {
        return [
            ['key' => 'secret_key', 'label' => 'Secret key', 'type' => 'secret', 'required' => true, 'placeholder' => 'sk_live_...',
                'help' => 'Paystack Dashboard › Settings › API Keys & Webhooks (Developers in newer dashboards). sk_test_ keys only take test payments; sk_live_ keys take real money. The same key checks Paystack\'s webhooks: paste the notification address below as the Webhook URL for the same mode (test or live).'],
        ];
    }

    public function start(array $payment): array
    {
        $email = trim((string) ($payment['customer']['email'] ?? ''));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new \RuntimeException('Paystack needs the buyer\'s email address: make the Email field required on the order form.');
        }
        $this->checkAmount($payment);
        $r = $this->http('POST', self::API . '/transaction/initialize', $this->auth(), [
            'email' => $email,
            'amount' => (string) $payment['amount_minor'],
            'currency' => (string) $payment['currency'],
            'reference' => (string) $payment['payment_id'],
            'callback_url' => (string) $payment['return_url'],
            'metadata' => (string) json_encode([
                'venturi_payment' => (string) $payment['payment_id'],
                'order' => (string) $payment['order'],
                'cancel_action' => (string) $payment['cancel_url'],
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        ]);
        $data = $r['json']['data'] ?? null;
        if ($r['status'] !== 200 || ($r['json']['status'] ?? false) !== true || !is_array($data) || empty($data['authorization_url'])) {
            throw new \RuntimeException('Paystack said ' . $r['status'] . ': ' . $this->error($r));
        }
        return ['url' => (string) $data['authorization_url'], 'reference' => (string) ($data['reference'] ?? $payment['payment_id'])];
    }

    public function confirm(array $request): ?array
    {
        if ($request['kind'] === 'notify') {
            // A webhook counts only with a valid x-paystack-signature (HMAC-SHA512 of the body with
            // the secret key); even then its figures are taken from the Verify API, not the body.
            $key = trim($this->setting('secret_key'));
            $given = strtolower(trim((string) ($request['headers']['x-paystack-signature'] ?? '')));
            if ($key === '' || $given === '' || !$this->same(hash_hmac('sha512', (string) $request['body'], $key), $given)) {
                return null;
            }
            $event = json_decode((string) $request['body'], true);
            if (!is_array($event) || ($event['event'] ?? '') !== 'charge.success') {
                return null;
            }
            return $this->verify((string) ($event['data']['reference'] ?? ''), '');
        }
        // The buyer came back (Paystack adds ?reference=, which we don't need: we chose it).
        $paymentId = (string) $request['payment_id'];
        $kept = (string) ($request['reference'] ?? '');
        $reference = $kept !== '' && $this->paymentOf($kept) === $paymentId ? $kept : $paymentId;
        return $paymentId === '' ? null : $this->verify($reference, $paymentId);
    }

    public function chargeSaved(array $payment, string $savedMethod): array
    {
        [$email, $code] = array_pad(explode('|', $savedMethod, 2), 2, '');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || !preg_match('/^[A-Za-z0-9_]{4,100}$/', $code)) {
            return ['status' => 'failed', 'reference' => null];
        }
        $this->checkAmount($payment);
        $reference = $payment['payment_id'] . self::ONE_CLICK;
        $r = $this->http('POST', self::API . '/transaction/charge_authorization', $this->auth(), [
            'authorization_code' => $code,
            'email' => $email,
            'amount' => (string) $payment['amount_minor'],
            'currency' => (string) $payment['currency'],
            'reference' => $reference,
            'callback_url' => (string) $payment['return_url'],
            'metadata' => (string) json_encode([
                'venturi_payment' => (string) $payment['payment_id'],
                'order' => (string) $payment['order'],
                'cancel_action' => (string) $payment['cancel_url'],
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        ]);
        $d = $r['json']['data'] ?? null;
        if ($r['status'] !== 200 || ($r['json']['status'] ?? false) !== true || !is_array($d)) {
            $this->log('one-click charge ' . $reference . ' was refused: ' . $r['status'] . ' ' . $this->error($r));
            return ['status' => 'failed', 'reference' => null];
        }
        // The bank wants the buyer to approve it (OTP, 3-D Secure): send them to Paystack's page.
        if (!empty($d['paused']) && preg_match('#^https://#', (string) ($d['authorization_url'] ?? ''))) {
            return ['status' => 'action', 'reference' => $reference, 'url' => (string) $d['authorization_url']];
        }
        if (($d['status'] ?? '') === 'success' && $this->same($reference, (string) ($d['reference'] ?? ''))
            && (int) ($d['amount'] ?? -1) === (int) $payment['amount_minor']
            && strtoupper((string) ($d['currency'] ?? '')) === strtoupper((string) $payment['currency'])) {
            return ['status' => 'paid', 'reference' => $reference];
        }
        if (in_array($d['status'] ?? '', ['pending', 'ongoing', 'processing', 'queued'], true)) {
            // Not settled yet: Venturi offers the payment page instead; a later charge.success
            // webhook for this reference still marks it paid.
            $this->log('one-click charge ' . $reference . ' is still ' . $d['status'] . '; the buyer was offered the payment page.');
        }
        return ['status' => 'failed', 'reference' => $reference];
    }

    public function refund(array $payment, int $amountMinor): array
    {
        $reference = (string) ($payment['reference'] ?? '');
        if (!preg_match('/^[A-Za-z0-9.=-]{1,100}$/', $reference)) {
            return ['status' => 'failed', 'reference' => null, 'error' => 'No Paystack transaction was kept for this payment: refund it in the Paystack Dashboard.'];
        }
        $r = $this->http('POST', self::API . '/refund', $this->auth(), [
            'transaction' => $reference,
            'amount' => $amountMinor,
            'currency' => (string) $payment['currency'],
        ]);
        $d = $r['json']['data'] ?? null;
        if (!in_array($r['status'], [200, 201], true) || ($r['json']['status'] ?? false) !== true || !is_array($d)) {
            return ['status' => 'failed', 'reference' => null, 'error' => 'Paystack said ' . $r['status'] . ': ' . $this->error($r)];
        }
        return [
            'status' => match ((string) ($d['status'] ?? '')) {
                'processed' => 'refunded',
                'failed' => 'failed',
                default => 'pending', // queued for processing
            },
            'reference' => isset($d['id']) ? (string) $d['id'] : null,
        ];
    }

    /** Ask Paystack about a transaction; $expect is the payment a return was for (or ''). */
    private function verify(string $reference, string $expect): ?array
    {
        if (!preg_match('/^[A-Za-z0-9.=-]{1,100}$/', $reference)) {
            return null;
        }
        $r = $this->http('GET', self::API . '/transaction/verify/' . rawurlencode($reference), $this->auth());
        $t = $r['json']['data'] ?? null;
        if ($r['status'] !== 200 || ($r['json']['status'] ?? false) !== true || !is_array($t)) {
            if ($r['status'] !== 400 && $r['status'] !== 404) {
                $this->log('could not verify ' . $reference . ': ' . $r['status'] . ' ' . $this->error($r));
            }
            return null;
        }
        $got = (string) ($t['reference'] ?? '');
        if ($got === '' || !$this->same($reference, $got)) {
            return null;
        }
        $paymentId = $this->paymentOf($got);
        if ($expect !== '' && !$this->same($expect, $paymentId)) {
            return null;
        }
        $status = match ((string) ($t['status'] ?? '')) {
            'success' => 'paid',
            'failed', 'reversed' => 'failed',
            default => 'pending', // abandoned (not finished yet), ongoing, pending, processing, queued
        };
        $out = [
            'payment_id' => $paymentId,
            'status' => $status,
            'amount_minor' => (int) ($t['amount'] ?? 0),
            'currency' => strtoupper((string) ($t['currency'] ?? '')),
            'reference' => $got,
        ];
        // A reusable card authorization can be charged again, only with the email it was made with.
        $auth = $t['authorization'] ?? null;
        $email = (string) ($t['customer']['email'] ?? '');
        if ($status === 'paid' && is_array($auth) && ($auth['reusable'] ?? false) === true
            && !empty($auth['authorization_code']) && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $out['saved_method'] = $email . '|' . $auth['authorization_code'];
        }
        return $out;
    }

    /** "VT-1042-7.oneclick" => "VT-1042-7" (Venturi's codes have no dots). */
    private function paymentOf(string $reference): string
    {
        $cut = strpos($reference, '.');
        return $cut === false ? $reference : substr($reference, 0, $cut);
    }

    /** XOF has no subunit at Paystack: the amount is sent times 100 and any fraction is dropped. */
    private function checkAmount(array $payment): void
    {
        if (strtoupper((string) $payment['currency']) === 'XOF' && (int) $payment['amount_minor'] % 100 !== 0) {
            throw new \RuntimeException('Paystack takes whole XOF amounts only; this payment is ' . $payment['amount'] . ' XOF.');
        }
    }

    private function auth(): array
    {
        return ['Authorization: Bearer ' . trim($this->setting('secret_key'))];
    }

    private function error(array $r): string
    {
        $msg = is_array($r['json']) ? (string) ($r['json']['message'] ?? '') : '';
        return mb_substr($msg !== '' ? $msg : 'no details', 0, 200);
    }
}
