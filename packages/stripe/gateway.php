<?php
// Stripe: the buyer pays on Stripe Checkout, Stripe's own hosted payment page (cards, wallets and
// the other methods turned on in the Stripe Dashboard). A return or a webhook counts only after the
// Checkout Session is read back from Stripe's API with the secret key. When one-click upsells
// follow, Checkout saves the card on a Stripe customer and chargeSaved() charges it again
// off-session. Refunds go through the Refunds API. README.md lists the Stripe docs this follows.

declare(strict_types=1);

namespace Pkg\Stripe;

final class Gateway extends \Venturi\PaymentGateway
{
    private const API = 'https://api.stripe.com/v1';

    /** The API version this code was written against (docs.stripe.com/api/versioning). */
    private const VERSION = '2026-11-18.endive';

    /** Seconds a webhook signature stays good: the 5 minutes Stripe's own libraries use. */
    private const TOLERANCE = 300;

    /** Sent in whole units, "the charge and the amount are the same" (docs.stripe.com/currencies#zero-decimal). */
    private const ZERO_DECIMAL = ['BIF', 'CLP', 'DJF', 'GNF', 'JPY', 'KMF', 'KRW', 'MGA', 'PYG', 'RWF', 'VND', 'VUV', 'XAF', 'XOF', 'XPF'];

    /** Three-decimal currencies Stripe charges in. */
    private const THREE_DECIMAL = ['BHD', 'JOD', 'KWD', 'OMR', 'TND'];

    /**
     * Special cases: whole units only, but written with two decimals that are always 00 ("to charge
     * 5 ISK, provide an amount value of 500"; the same for UGX). UGX also appears in Stripe's
     * zero-decimal list; the special-case rule is the specific one, so it wins here.
     */
    private const WHOLE_IN_CENTS = ['ISK', 'UGX'];

    /** Languages Stripe Checkout can show (the locale parameter). */
    private const LOCALES = ['bg', 'cs', 'da', 'de', 'el', 'en', 'en-GB', 'es', 'es-419', 'et', 'fi', 'fil', 'fr', 'fr-CA', 'hr', 'hu', 'id',
        'it', 'ja', 'ko', 'lt', 'lv', 'ms', 'mt', 'nb', 'nl', 'pl', 'pt', 'pt-BR', 'ro', 'ru', 'sk', 'sl', 'sv', 'th', 'tr', 'vi', 'zh', 'zh-HK', 'zh-TW'];

    public function fields(): array
    {
        return [
            ['key' => 'secret_key', 'label' => 'Secret key', 'type' => 'secret', 'required' => true, 'placeholder' => 'sk_live_...',
                'help' => 'Stripe Dashboard › Developers › API keys. With Test mode on, paste the test key (sk_test_...) instead.'],
            ['key' => 'webhook_secret', 'label' => 'Webhook signing secret', 'type' => 'secret', 'placeholder' => 'whsec_...',
                'help' => 'Recommended. In Stripe Workbench › Webhooks, add a destination with the notification address shown here and the events '
                    . 'checkout.session.completed, checkout.session.async_payment_succeeded, checkout.session.async_payment_failed and '
                    . 'checkout.session.expired, then reveal its signing secret. Without it, payments are still confirmed when the buyer comes back from Stripe.'],
        ];
    }

    public function ready(): ?string
    {
        $missing = parent::ready();
        if ($missing !== null) {
            return $missing;
        }
        // Keys say which mode they belong to: catch a live key in test mode and the other way round.
        if (preg_match('/^(?:sk|rk)_(test|live)_/', trim($this->setting('secret_key')), $m)) {
            if ($this->testMode() && $m[1] === 'live') {
                return 'Test mode is on but the secret key is a live key: paste your test key (sk_test_...) or turn Test mode off.';
            }
            if (!$this->testMode() && $m[1] === 'test') {
                return 'The secret key is a test key: paste your live key (sk_live_...) or turn Test mode on.';
            }
        }
        return null;
    }

    public function start(array $payment): array
    {
        $currency = strtoupper((string) $payment['currency']);
        $meta = $this->meta($payment);
        $name = trim((string) $payment['description']) !== '' ? (string) $payment['description'] : 'Order ' . $payment['order'];
        $body = [
            'mode' => 'payment',
            'line_items' => [[
                'price_data' => [
                    'currency' => strtolower($currency),
                    'unit_amount' => $this->toStripe((int) $payment['amount_minor'], $currency),
                    'product_data' => ['name' => mb_substr($name, 0, 250)],
                ],
                'quantity' => 1,
            ]],
            'success_url' => $payment['return_url'],
            'cancel_url' => $payment['cancel_url'],
            'client_reference_id' => $payment['payment_id'],
            'metadata' => $meta,
            'payment_intent_data' => ['description' => mb_substr('Order ' . $payment['order'] . ': ' . $name, 0, 500), 'metadata' => $meta],
            'locale' => $this->locale((string) ($payment['locale'] ?? '')),
        ];
        $email = trim((string) ($payment['customer']['email'] ?? ''));
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) && strlen($email) <= 800) {
            $body['customer_email'] = $email;
        }
        if (!empty($payment['save_method'])) {
            // One-click upsells follow: keep the card on a Stripe customer for off-session charges.
            $body['customer_creation'] = 'always';
            $body['payment_intent_data']['setup_future_usage'] = 'off_session';
        }
        $r = $this->call('POST', '/checkout/sessions', $body);
        $url = (string) ($r['json']['url'] ?? '');
        if ($r['status'] !== 200 || !str_starts_with($url, 'https://') || empty($r['json']['id'])) {
            throw new \RuntimeException('Stripe did not create a Checkout Session: ' . $this->error($r));
        }
        return ['url' => $url, 'reference' => (string) $r['json']['id']];
    }

    public function confirm(array $request): ?array
    {
        if ($request['kind'] === 'notify') {
            $event = $this->verifiedEvent($request);
            if ($event === null) {
                return null;
            }
            // Snapshot events carry the object in data.object; thin events ("v1.") only name it.
            $type = preg_replace('/^v1\./', '', (string) ($event['type'] ?? ''));
            $id = (string) ($event['data']['object']['id'] ?? $event['related_object']['id'] ?? '');
            if (!str_starts_with((string) $type, 'checkout.session.') || !$this->isId($id, 'cs_')) {
                return null;
            }
            // The event is signed, but its copy may be stale: read the session as it is now.
            $session = $this->session($id);
            return $session ? $this->result($session, (string) $type) : null;
        }
        // The buyer came back: ask Stripe about the session start() created. Never the query fields.
        $ref = (string) ($request['reference'] ?? '');
        if (!$this->isId($ref, 'cs_')) {
            return null;
        }
        $session = $this->session($ref);
        return $session ? $this->result($session, '') : null;
    }

    public function chargeSaved(array $payment, string $savedMethod): array
    {
        if (!preg_match('/^(cus_[A-Za-z0-9_]+)\|(pm_[A-Za-z0-9_]+)$/', $savedMethod, $m)) {
            return ['status' => 'failed', 'reference' => null];
        }
        $currency = strtoupper((string) $payment['currency']);
        $amount = $this->toStripe((int) $payment['amount_minor'], $currency);
        $name = trim((string) $payment['description']) !== '' ? (string) $payment['description'] : 'Order ' . $payment['order'];
        // The same payment never charges twice, even if this request is sent again.
        $key = 'vt-pi-' . substr(hash('sha256', $this->marker() . '|' . $payment['payment_id'] . '|' . $savedMethod . '|' . $amount . '|' . $currency), 0, 48);
        $r = $this->call('POST', '/payment_intents', [
            'amount' => $amount,
            'currency' => strtolower($currency),
            'automatic_payment_methods' => ['enabled' => 'true'],
            'customer' => $m[1],
            'payment_method' => $m[2],
            'return_url' => $payment['return_url'],
            'off_session' => 'true',
            'confirm' => 'true',
            'description' => mb_substr('Order ' . $payment['order'] . ': ' . $name, 0, 500),
            'metadata' => $this->meta($payment),
        ], $key);
        $pi = $r['json'] ?? [];
        if ($r['status'] === 200 && ($pi['object'] ?? '') === 'payment_intent') {
            $ref = (string) ($pi['id'] ?? '');
            if (($pi['status'] ?? '') === 'succeeded' && (int) ($pi['amount_received'] ?? -1) === $amount
                && strtoupper((string) ($pi['currency'] ?? '')) === $currency) {
                return ['status' => 'paid', 'reference' => $ref];
            }
            if (($pi['status'] ?? '') === 'processing') {
                $this->log("one-click charge $ref for {$payment['payment_id']} is still processing at Stripe: check it in the Dashboard before charging again.");
            }
            return ['status' => 'failed', 'reference' => $ref ?: null];
        }
        $error = is_array($pi['error'] ?? null) ? $pi['error'] : [];
        if ($r['status'] === 402) {
            // Declined, or the bank wants the buyer to authenticate (authentication_required). An
            // off-session charge has no page for that, so the buyer pays the upsell on Checkout instead.
            $this->log('one-click charge for ' . $payment['payment_id'] . ' not taken: ' . ($error['code'] ?? 'declined'), 'info');
            return ['status' => 'failed', 'reference' => isset($error['payment_intent']['id']) ? (string) $error['payment_intent']['id'] : null];
        }
        throw new \RuntimeException('Stripe did not charge the saved card: ' . $this->error($r));
    }

    public function refund(array $payment, int $amountMinor): array
    {
        $ref = (string) ($payment['reference'] ?? '');
        $intent = '';
        if ($this->isId($ref, 'pi_')) {
            $intent = $ref; // a one-click charge
        } elseif ($this->isId($ref, 'cs_')) {
            $session = $this->session($ref, false);
            $pi = $session['payment_intent'] ?? null;
            $intent = (string) (is_array($pi) ? ($pi['id'] ?? '') : ($pi ?? ''));
        }
        if (!$this->isId($intent, 'pi_')) {
            return ['status' => 'failed', 'reference' => null, 'error' => 'No Stripe payment was found for it.'];
        }
        $currency = strtoupper((string) $payment['currency']);
        $amount = $this->toStripe($amountMinor, $currency);
        $key = 'vt-re-' . substr(hash('sha256', $this->marker() . '|' . $payment['payment_id'] . '|' . $intent . '|' . $amount), 0, 48);
        $r = $this->call('POST', '/refunds', [
            'payment_intent' => $intent,
            'amount' => $amount,
            'metadata' => ['venturi_payment_id' => (string) $payment['payment_id']],
        ], $key);
        if ($r['status'] !== 200 || ($r['json']['object'] ?? '') !== 'refund') {
            return ['status' => 'failed', 'reference' => null, 'error' => $this->error($r)];
        }
        $status = match ((string) ($r['json']['status'] ?? '')) {
            'succeeded' => 'refunded',
            'pending', 'requires_action' => 'pending',
            default => 'failed',
        };
        return ['status' => $status, 'reference' => (string) ($r['json']['id'] ?? '')];
    }

    // ---- Pieces ----------------------------------------------------------------------------------

    /** A call to Stripe's API: form-encoded, with the secret key and the pinned API version. */
    private function call(string $method, string $path, ?array $form = null, ?string $idempotencyKey = null): array
    {
        $headers = ['Authorization: Bearer ' . trim($this->setting('secret_key')), 'Stripe-Version: ' . self::VERSION];
        if ($form !== null) {
            $headers[] = 'Content-Type: application/x-www-form-urlencoded';
        }
        if ($idempotencyKey !== null) {
            $headers[] = 'Idempotency-Key: ' . $idempotencyKey;
        }
        return $this->http($method, self::API . $path, $headers, $form);
    }

    /** A Checkout Session as Stripe has it now (null when Stripe doesn't know it). */
    private function session(string $id, bool $expand = true): ?array
    {
        $query = $expand ? '?' . http_build_query(['expand' => ['payment_intent.payment_method']]) : '';
        $r = $this->call('GET', '/checkout/sessions/' . rawurlencode($id) . $query);
        if ($r['status'] === 404) {
            return null;
        }
        if ($r['status'] !== 200 || ($r['json']['object'] ?? '') !== 'checkout.session') {
            throw new \RuntimeException('Stripe did not return Checkout Session ' . $id . ': ' . $this->error($r));
        }
        return $r['json'];
    }

    /** What a Checkout Session proves, or null when it isn't one of this site's payments. */
    private function result(array $s, string $eventType): ?array
    {
        $meta = is_array($s['metadata'] ?? null) ? $s['metadata'] : [];
        $paymentId = (string) ($meta['venturi_payment_id'] ?? '');
        // Another site (or app) on the same Stripe account gets the same webhooks: skip its sessions.
        if ($paymentId === '' || ($s['mode'] ?? '') !== 'payment' || !$this->same($this->marker(), (string) ($meta['venturi_site'] ?? ''))) {
            return null;
        }
        $currency = strtoupper((string) ($s['currency'] ?? ''));
        $status = match (true) {
            ($s['payment_status'] ?? '') === 'paid' && ($s['status'] ?? '') === 'complete' => 'paid',
            ($s['status'] ?? '') === 'expired' => 'cancelled',
            $eventType === 'checkout.session.async_payment_failed' => 'failed',
            default => 'pending',
        };
        $out = [
            'payment_id' => $paymentId,
            'status' => $status,
            // -1 (an amount no payment has) when it can't be written in this currency's units: Venturi then holds it for review.
            'amount_minor' => $this->fromStripe((int) ($s['amount_total'] ?? -1), $currency) ?? -1,
            'currency' => $currency,
            'reference' => (string) ($s['id'] ?? ''),
        ];
        if ($status === 'paid' && ($saved = $this->savedMethod($s)) !== null) {
            $out['saved_method'] = $saved;
        }
        return $out;
    }

    /** "cus_...|pm_..." when Checkout saved the card on a customer for later (off-session) charges. */
    private function savedMethod(array $s): ?string
    {
        $customer = $s['customer'] ?? null;
        $customer = is_array($customer) ? (string) ($customer['id'] ?? '') : (string) ($customer ?? '');
        $pm = is_array($s['payment_intent'] ?? null) ? ($s['payment_intent']['payment_method'] ?? null) : null;
        // Only a card attached to that customer: cards answer at once, so a charge is paid or not, never "processing".
        if (!$this->isId($customer, 'cus_') || !is_array($pm) || ($pm['type'] ?? '') !== 'card' || !$this->isId((string) ($pm['id'] ?? ''), 'pm_')) {
            return null;
        }
        $owner = $pm['customer'] ?? null;
        $owner = is_array($owner) ? (string) ($owner['id'] ?? '') : (string) ($owner ?? '');
        return $owner === $customer ? $customer . '|' . $pm['id'] : null;
    }

    /**
     * The event in a webhook, only when its Stripe-Signature header is valid: HMAC-SHA256 of
     * "timestamp.body" with the endpoint's signing secret, matching any v1 entry, signed within the
     * tolerance. Other schemes (v0) and debug entries are ignored, as Stripe's docs require.
     */
    private function verifiedEvent(array $request): ?array
    {
        $secret = trim($this->setting('webhook_secret'));
        $header = (string) ($request['headers']['stripe-signature'] ?? '');
        if ($secret === '' || $header === '') {
            return null;
        }
        $t = '';
        $v1 = [];
        foreach (explode(',', $header) as $part) {
            $kv = explode('=', trim($part), 2);
            if (count($kv) !== 2) {
                continue;
            }
            if ($kv[0] === 't') {
                $t = $kv[1];
            } elseif ($kv[0] === 'v1') {
                $v1[] = $kv[1];
            }
        }
        if (!ctype_digit($t) || !$v1 || abs(time() - (int) $t) > self::TOLERANCE) {
            return null;
        }
        $body = (string) $request['body'];
        $expected = hash_hmac('sha256', $t . '.' . $body, $secret);
        $ok = false;
        foreach ($v1 as $sig) {
            $ok = $this->same($expected, $sig) || $ok;
        }
        if (!$ok) {
            return null;
        }
        $event = json_decode($body, true);
        return is_array($event) ? $event : null;
    }

    /** What every Stripe object made for a payment carries, so webhooks find their payment. */
    private function meta(array $payment): array
    {
        return ['venturi_payment_id' => (string) $payment['payment_id'], 'venturi_order' => (string) $payment['order'], 'venturi_site' => $this->marker()];
    }

    /** A short code only this site makes (from its own secret), to tell its sessions from other sites'. */
    private function marker(): string
    {
        return substr($this->sign('site-marker'), 0, 24);
    }

    private function isId(string $id, string $prefix): bool
    {
        return str_starts_with($id, $prefix) && preg_match('/^[A-Za-z0-9_]{4,255}$/', $id) === 1;
    }

    private function locale(string $locale): string
    {
        $locale = str_replace('_', '-', trim($locale));
        foreach ([$locale, strtolower(explode('-', $locale)[0])] as $try) {
            if (in_array($try, self::LOCALES, true)) {
                return $try;
            }
        }
        return 'auto';
    }

    private function error(array $r): string
    {
        $e = $r['json']['error'] ?? null;
        $msg = is_array($e) ? trim(($e['code'] ?? '') . ' ' . ($e['message'] ?? '')) : '';
        return 'HTTP ' . $r['status'] . ($msg !== '' ? ', ' . mb_substr($msg, 0, 300) : '');
    }

    // ---- Amounts ---------------------------------------------------------------------------------

    /** Decimals of Venturi's minor units for a currency ('0.00' => 2, '0' => 0, '0.000' => 3). */
    private function venturiDecimals(string $currency): int
    {
        $zero = $this->major(0, $currency);
        $dot = strpos($zero, '.');
        return $dot === false ? 0 : strlen($zero) - $dot - 1;
    }

    /** Decimals of the amount Stripe's API expects for a currency. */
    private function stripeDecimals(string $currency): int
    {
        if (in_array($currency, self::ZERO_DECIMAL, true)) {
            return 0;
        }
        return in_array($currency, self::THREE_DECIMAL, true) ? 3 : 2;
    }

    /** Venturi minor units to Stripe's amount. Throws when Stripe can't take the amount exactly. */
    private function toStripe(int $minor, string $currency): int
    {
        $currency = strtoupper($currency);
        $shift = $this->stripeDecimals($currency) - $this->venturiDecimals($currency);
        if ($shift >= 0) {
            $amount = $minor * 10 ** $shift;
        } else {
            $f = 10 ** -$shift;
            if ($minor % $f !== 0) {
                throw new \RuntimeException("Stripe takes $currency in whole units only, and this amount has a fraction.");
            }
            $amount = intdiv($minor, $f);
        }
        if (in_array($currency, self::WHOLE_IN_CENTS, true) && $amount % 100 !== 0) {
            throw new \RuntimeException("Stripe can't charge fractions of $currency.");
        }
        return $amount;
    }

    /** Stripe's amount to Venturi minor units; null when it can't be written exactly. */
    private function fromStripe(int $amount, string $currency): ?int
    {
        if ($amount < 0) {
            return null;
        }
        $shift = $this->stripeDecimals($currency) - $this->venturiDecimals($currency);
        if ($shift <= 0) {
            return $amount * 10 ** -$shift;
        }
        $f = 10 ** $shift;
        return $amount % $f === 0 ? intdiv($amount, $f) : null;
    }
}
