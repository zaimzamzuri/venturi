<?php
// Flutterwave: the buyer pays on Flutterwave's hosted checkout (v3 "Standard": card, mobile money,
// bank transfer and more, by country). Venturi creates the checkout with the payment's code as
// tx_ref, sends the buyer to it and confirms the transaction with Flutterwave's Verify API. A card
// token from a verified card payment is kept for one-click upsells (tokenized charges).
//
// Test or live is decided by the secret key (test keys contain _TEST). Flutterwave has one API
// address for both, so Test mode changes nothing here. The hosted checkout is documented on the
// v3 API (v4 documents direct charges only), so this uses v3.

declare(strict_types=1);

namespace Pkg\Flutterwave;

final class Gateway extends \Venturi\PaymentGateway
{
    private const API = 'https://api.flutterwave.com/v3';

    /** Added to the tx_ref of a one-click charge, so a fallback payment can still use the plain code. */
    private const ONE_CLICK = '.oneclick';

    public function fields(): array
    {
        return [
            ['key' => 'secret_key', 'label' => 'Secret key', 'type' => 'secret', 'required' => true, 'placeholder' => 'FLWSECK-...',
                'help' => 'Flutterwave Dashboard › Settings › API Keys (under Developers). The dashboard shows test or live keys depending on its mode switch: test keys contain _TEST and only take test payments.'],
            ['key' => 'secret_hash', 'label' => 'Webhook secret hash', 'type' => 'secret', 'required' => true,
                'help' => 'Settings › Webhooks: paste the notification address below as the URL, make up a secret hash and type it there and here, then save. Flutterwave sends it back in each webhook so Venturi knows it is real.'],
        ];
    }

    public function start(array $payment): array
    {
        $email = trim((string) ($payment['customer']['email'] ?? ''));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new \RuntimeException('Flutterwave needs the buyer\'s email address: make the Email field required on the order form.');
        }
        $customer = array_filter([
            'email' => $email,
            'name' => mb_substr(trim((string) ($payment['customer']['name'] ?? '')), 0, 100),
            'phonenumber' => (string) ($payment['customer']['phone'] ?? ''),
        ], fn($v) => $v !== '');
        $r = $this->http('POST', self::API . '/payments', $this->auth(), [
            'tx_ref' => (string) $payment['payment_id'],
            'amount' => $this->number((string) $payment['amount']),
            'currency' => (string) $payment['currency'],
            'redirect_url' => (string) $payment['return_url'],
            'customer' => $customer,
            'customizations' => [
                'title' => mb_substr((string) $payment['store']['name'], 0, 100),
                'description' => mb_substr('Order ' . $payment['order'] . ': ' . $payment['description'], 0, 200),
            ],
        ]);
        $link = (string) ($r['json']['data']['link'] ?? '');
        if ($r['status'] !== 200 || ($r['json']['status'] ?? '') !== 'success' || !preg_match('#^https://#', $link)) {
            throw new \RuntimeException('Flutterwave said ' . $r['status'] . ': ' . $this->error($r));
        }
        return ['url' => $link, 'reference' => (string) $payment['payment_id']];
    }

    public function confirm(array $request): ?array
    {
        if ($request['kind'] === 'notify') {
            // A webhook counts only with the verif-hash header equal to the secret hash; even then
            // its figures are taken from the Verify API, as Flutterwave asks.
            $hash = $this->setting('secret_hash');
            $given = (string) ($request['headers']['verif-hash'] ?? '');
            if ($hash === '' || $given === '' || !$this->same($hash, $given)) {
                return null;
            }
            $event = json_decode((string) $request['body'], true);
            $id = is_array($event) ? (string) ($event['data']['id'] ?? '') : '';
            return ctype_digit($id) ? $this->verifyId($id, '') : null;
        }
        // The buyer came back with ?status=&tx_ref=&transaction_id=. None of it counts on its own:
        // the transaction is fetched from Flutterwave and must carry this payment's tx_ref.
        $paymentId = (string) $request['payment_id'];
        if ($paymentId === '') {
            return null;
        }
        $kept = (string) ($request['reference'] ?? '');
        $txRef = $kept !== '' && $this->paymentOf($kept) === $paymentId ? $kept : $paymentId;
        $id = (string) ($request['query']['transaction_id'] ?? '');
        if (ctype_digit($id) && strlen($id) <= 20) {
            $out = $this->verifyId($id, $txRef);
            if ($out !== null) {
                return $out;
            }
        }
        $r = $this->http('GET', self::API . '/transactions/verify_by_reference?tx_ref=' . rawurlencode($txRef), $this->auth());
        if ($r['status'] === 200 && ($r['json']['status'] ?? '') === 'success' && is_array($r['json']['data'] ?? null)) {
            return $this->fromTransaction($r['json']['data'], $txRef);
        }
        // Flutterwave has no transaction with this reference and the buyer says they cancelled:
        // nothing was paid, so send them back to the order form.
        if (in_array($r['status'], [400, 404], true) && ($request['query']['status'] ?? '') === 'cancelled') {
            return ['payment_id' => $paymentId, 'status' => 'cancelled', 'amount_minor' => 0,
                'currency' => '', 'reference' => $txRef];
        }
        return null;
    }

    public function chargeSaved(array $payment, string $savedMethod): array
    {
        [$email, $token] = array_pad(explode('|', $savedMethod, 2), 2, '');
        $country = strtoupper((string) ($payment['store']['country'] ?? ''));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || !preg_match('/^[A-Za-z0-9_-]{8,200}$/', $token) || !preg_match('/^[A-Z]{2}$/', $country)) {
            return ['status' => 'failed', 'reference' => null];
        }
        $txRef = $payment['payment_id'] . self::ONE_CLICK;
        $r = $this->http('POST', self::API . '/tokenized-charges', $this->auth(), [
            'token' => $token,
            'email' => $email,
            'currency' => (string) $payment['currency'],
            'country' => $country,
            'amount' => $this->number((string) $payment['amount']),
            'tx_ref' => $txRef,
            'redirect_url' => (string) $payment['return_url'],
            'narration' => mb_substr('Order ' . $payment['order'] . ': ' . $payment['description'], 0, 100),
        ]);
        $d = $r['json']['data'] ?? null;
        if ($r['status'] !== 200 || ($r['json']['status'] ?? '') !== 'success' || !is_array($d)) {
            $this->log('one-click charge ' . $txRef . ' was refused: ' . $r['status'] . ' ' . $this->error($r));
            return ['status' => 'failed', 'reference' => null];
        }
        if (($d['status'] ?? '') === 'successful' && isset($d['id']) && ctype_digit((string) $d['id'])) {
            // Settled: confirm it with the Verify API before calling it paid.
            $v = $this->verifyId((string) $d['id'], $txRef);
            if ($v !== null && $v['status'] === 'paid' && $v['amount_minor'] === (int) $payment['amount_minor']
                && $v['currency'] === strtoupper((string) $payment['currency'])) {
                return ['status' => 'paid', 'reference' => $v['reference']];
            }
            return ['status' => 'failed', 'reference' => $txRef];
        }
        // The bank wants the buyer to approve it (3-D Secure): send them to Flutterwave's page.
        $auth = $d['meta']['authorization'] ?? null;
        $url = is_array($auth) ? (string) ($auth['redirect'] ?? '') : '';
        if (is_array($auth) && ($auth['mode'] ?? '') === 'redirect' && preg_match('#^https://#', $url)) {
            return ['status' => 'action', 'reference' => $txRef, 'url' => $url];
        }
        $this->log('one-click charge ' . $txRef . ' came back ' . ($d['status'] ?? 'without a status') . '; the buyer was offered the payment page.');
        return ['status' => 'failed', 'reference' => $txRef];
    }

    public function refund(array $payment, int $amountMinor): array
    {
        $id = (string) ($payment['reference'] ?? '');
        if (!ctype_digit($id) && $id !== '') {
            // Only the tx_ref was kept: look the transaction up.
            $r = $this->http('GET', self::API . '/transactions/verify_by_reference?tx_ref=' . rawurlencode($id), $this->auth());
            $id = $r['status'] === 200 ? (string) ($r['json']['data']['id'] ?? '') : '';
        }
        if (!ctype_digit($id)) {
            return ['status' => 'failed', 'reference' => null, 'error' => 'No Flutterwave transaction was kept for this payment: refund it in the Flutterwave Dashboard.'];
        }
        $r = $this->http('POST', self::API . '/transactions/' . $id . '/refund', $this->auth(), [
            'amount' => $this->number($this->major($amountMinor, (string) $payment['currency'])),
            'comments' => 'Refund of ' . $payment['payment_id'],
        ]);
        $d = $r['json']['data'] ?? null;
        if ($r['status'] !== 200 || ($r['json']['status'] ?? '') !== 'success' || !is_array($d)) {
            return ['status' => 'failed', 'reference' => null, 'error' => 'Flutterwave said ' . $r['status'] . ': ' . $this->error($r)];
        }
        $status = (string) ($d['status'] ?? '');
        return [
            // completed, completed-bank-transfer, completed-momo, ...: done on Flutterwave's side.
            'status' => str_starts_with($status, 'completed') ? 'refunded' : ($status === 'failed' ? 'failed' : 'pending'),
            'reference' => isset($d['id']) ? (string) $d['id'] : null,
        ];
    }

    private function verifyId(string $id, string $expectTxRef): ?array
    {
        $r = $this->http('GET', self::API . '/transactions/' . $id . '/verify', $this->auth());
        if ($r['status'] !== 200 || ($r['json']['status'] ?? '') !== 'success' || !is_array($r['json']['data'] ?? null)) {
            if (!in_array($r['status'], [400, 404], true)) {
                $this->log('could not verify transaction ' . $id . ': ' . $r['status'] . ' ' . $this->error($r));
            }
            return null;
        }
        return $this->fromTransaction($r['json']['data'], $expectTxRef);
    }

    /** What a transaction from the Verify API proves; $expectTxRef: the tx_ref it must carry (or ''). */
    private function fromTransaction(array $t, string $expectTxRef): ?array
    {
        $txRef = (string) ($t['tx_ref'] ?? '');
        if ($txRef === '' || ($expectTxRef !== '' && !$this->same($expectTxRef, $txRef))) {
            return null;
        }
        $currency = strtoupper((string) ($t['currency'] ?? ''));
        $status = match (strtolower((string) ($t['status'] ?? ''))) {
            'successful' => 'paid',
            'failed' => 'failed',
            'cancelled' => 'cancelled',
            default => 'pending',
        };
        $amount = $t['amount'] ?? null;
        $out = [
            'payment_id' => $this->paymentOf($txRef),
            'status' => $status,
            // Flutterwave gives amounts in major units (100 = NGN 100); amount is what was asked,
            // charged_amount can add fees the buyer paid.
            'amount_minor' => is_numeric($amount) && $currency !== '' ? $this->minor((string) $amount, $currency) : -1,
            'currency' => $currency,
            'reference' => isset($t['id']) ? (string) $t['id'] : $txRef,
        ];
        // A card token can be charged again, only with the email it was made with.
        $token = (string) ($t['card']['token'] ?? '');
        $email = (string) ($t['customer']['email'] ?? '');
        if ($status === 'paid' && $token !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $out['saved_method'] = $email . '|' . $token;
        }
        return $out;
    }

    /** "VT-1042-7.oneclick" => "VT-1042-7" (Venturi's codes have no dots). */
    private function paymentOf(string $txRef): string
    {
        $cut = strpos($txRef, '.');
        return $cut === false ? $txRef : substr($txRef, 0, $cut);
    }

    /** Venturi's major-unit text as a JSON number: "5000" => 5000, "49.90" => 49.9. */
    private function number(string $major): int|float
    {
        $f = (float) $major;
        return floor($f) === $f && abs($f) < PHP_INT_MAX ? (int) $f : $f;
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
