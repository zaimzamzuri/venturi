<?php
// Billplz (Malaysia): the buyer pays a bill on Billplz's own page, with FPX online banking or the
// other channels switched on for the collection (cards, e-wallets). Venturi creates the bill (API
// v3, HTTP Basic with the API secret key) and sends the buyer to its url. It trusts only what
// Billplz itself says: a callback whose X Signature (HMAC-SHA256 with the X Signature key) is
// right, or the bill read back from the API with the secret key.
//
// API: https://www.billplz.com/api/v3 (sandbox: https://www.billplz-sandbox.com/api/v3).

declare(strict_types=1);

namespace Pkg\Billplz;

final class Gateway extends \Venturi\PaymentGateway
{
    public function fields(): array
    {
        return [
            ['key' => 'secret_key', 'label' => 'API secret key', 'type' => 'secret', 'required' => true,
                'help' => 'Billplz › Settings › Keys & Integration › API Secret Key. The sandbox (billplz-sandbox.com) is a separate account with its own keys: use them while Test mode is on.'],
            ['key' => 'collection_id', 'label' => 'Collection ID', 'type' => 'text', 'required' => true, 'placeholder' => 'inbmmepb',
                'help' => 'Billplz › Billing › the collection these payments go to: its ID is in the collection\'s address and details.'],
            ['key' => 'x_signature', 'label' => 'X Signature key', 'type' => 'secret', 'required' => true,
                'help' => 'Billplz › Settings › Keys & Integration › X Signature Key (turn X Signature on there). It checks that each payment notice really came from Billplz.'],
        ];
    }

    private function api(): string
    {
        return $this->testMode() ? 'https://www.billplz-sandbox.com/api/v3' : 'https://www.billplz.com/api/v3';
    }

    public function start(array $payment): array
    {
        if ($payment['currency'] !== 'MYR') {
            throw new \RuntimeException('Billplz takes MYR only; this payment is in ' . $payment['currency'] . '.');
        }
        $c = $payment['customer'];
        $email = trim((string) $c['email']);
        $mobile = self::mobile((string) ($c['phone'] ?? ''));
        if ($email === '' && $mobile === '') {
            throw new \RuntimeException('Billplz needs the buyer\'s email or a Malaysian mobile number.');
        }
        $name = trim((string) $c['name']) ?: 'Customer';
        $data = [
            'collection_id' => trim($this->setting('collection_id')),
            'name' => mb_substr($name, 0, 255),
            'amount' => (string) $payment['amount_minor'],
            'description' => mb_substr(trim((string) $payment['description']) ?: 'Order ' . $payment['order'], 0, 200),
            'callback_url' => $payment['notify_url'],
            'redirect_url' => $payment['return_url'],
            'reference_1_label' => 'Order',
            'reference_1' => $payment['payment_id'],
        ];
        if ($email !== '') {
            $data['email'] = $email;
        }
        if ($mobile !== '') {
            $data['mobile'] = $mobile;
        }
        $r = $this->http('POST', $this->api() . '/bills', $this->auth(), $data);
        if (!in_array($r['status'], [200, 201], true) || empty($r['json']['url']) || empty($r['json']['id'])) {
            throw new \RuntimeException('Billplz said ' . $r['status'] . ': ' . $this->error($r));
        }
        return ['url' => (string) $r['json']['url'], 'reference' => (string) $r['json']['id']];
    }

    public function confirm(array $request): ?array
    {
        if ($request['kind'] === 'notify') {
            // The callback: a form POST of the bill, signed. It names the bill, not the order:
            // Venturi finds the payment by the bill id start() returned.
            $f = $request['post'];
            if (!isset($f['id'], $f['x_signature']) || !$this->signed($f)) {
                return null;
            }
            return $this->result('', $f);
        }
        // The buyer came back: ask the API about the bill start() created for this payment (the
        // signed billplz[] fields on the address carry no amount).
        $id = (string) ($request['reference'] ?? '');
        $given = $request['query']['billplz']['id'] ?? null;
        if ($id === '' || (is_string($given) && $given !== $id) || !preg_match('/^[A-Za-z0-9_-]{1,40}$/', $id)) {
            return null;
        }
        $r = $this->http('GET', $this->api() . '/bills/' . rawurlencode($id), $this->auth());
        if ($r['status'] === 404) {
            return null;
        }
        if ($r['status'] !== 200 || !is_array($r['json'])) {
            throw new \RuntimeException('Billplz said ' . $r['status'] . ' when asked about bill ' . $id . ': ' . $this->error($r));
        }
        $bill = $r['json'];
        if ((string) ($bill['reference_1'] ?? '') !== $request['payment_id']) {
            return null;
        }
        return $this->result($request['payment_id'], $bill);
    }

    /**
     * Whether $fields carry a right X Signature: every field but x_signature as key + value
     * (nested ones as parent + key + value, e.g. billplz[id] => "billplzid..."), sorted
     * ascending without regard to case, joined with |, HMAC-SHA256 with the X Signature key.
     */
    public function signed(array $fields): bool
    {
        $given = $fields['x_signature'] ?? '';
        unset($fields['x_signature']);
        if (is_array($fields['billplz'] ?? null)) {
            $given = $fields['billplz']['x_signature'] ?? $given;
            unset($fields['billplz']['x_signature']);
        }
        $key = trim($this->setting('x_signature'));
        if (!is_string($given) || $given === '' || $key === '') {
            return false;
        }
        return $this->same(hash_hmac('sha256', self::source($fields), $key), strtolower($given));
    }

    /** The text an X Signature signs. */
    public static function source(array $fields): string
    {
        $parts = [];
        $walk = function (array $data, string $prefix) use (&$walk, &$parts): void {
            foreach ($data as $k => $v) {
                if (is_array($v)) {
                    $walk($v, $prefix . $k);
                } else {
                    $parts[] = $prefix . $k . (is_bool($v) ? ($v ? 'true' : 'false') : (string) $v);
                }
            }
        };
        $walk($fields, '');
        sort($parts, SORT_STRING | SORT_FLAG_CASE);
        return implode('|', $parts);
    }

    // ---- Helpers -----------------------------------------------------------------------------

    private function auth(): array
    {
        return ['Authorization: Basic ' . base64_encode(trim($this->setting('secret_key')) . ':'),
            'Content-Type: application/x-www-form-urlencoded'];
    }

    /** Venturi's answer from a bill (state: due, paid or deleted; amounts in sen). */
    private function result(string $paymentId, array $bill): ?array
    {
        $paid = in_array(strtolower((string) ($bill['paid'] ?? '')), ['true', '1'], true) || ($bill['paid'] ?? null) === true;
        $amount = $paid && is_numeric($bill['paid_amount'] ?? null) && (int) $bill['paid_amount'] > 0 ? $bill['paid_amount'] : ($bill['amount'] ?? null);
        if (!is_numeric($amount)) {
            return null;
        }
        $state = strtolower((string) ($bill['state'] ?? ''));
        return [
            'payment_id' => $paymentId,
            'status' => $paid || $state === 'paid' ? 'paid' : ($state === 'deleted' ? 'cancelled' : 'pending'),
            'amount_minor' => (int) $amount,
            'currency' => 'MYR',
            'reference' => (string) ($bill['id'] ?? ''),
        ];
    }

    /** A Malaysian mobile number with its country code (60123456789); '' for anything else. */
    private static function mobile(string $phone): string
    {
        $digits = (string) preg_replace('/\D+/', '', $phone);
        if (preg_match('/^0(1\d{7,9})$/', $digits, $m)) {
            return '60' . $m[1];
        }
        return preg_match('/^601\d{7,9}$/', $digits) ? $digits : '';
    }

    /** The first error message in Billplz's answer (never the whole body). */
    private function error(array $r): string
    {
        $e = $r['json']['error'] ?? null;
        $msg = is_array($e) ? ($e['message'] ?? $e['type'] ?? null) : $e;
        if (is_array($msg)) {
            $msg = implode(' ', array_filter($msg, 'is_string'));
        }
        return mb_substr(is_string($msg) && $msg !== '' ? $msg : 'HTTP ' . $r['status'], 0, 200);
    }
}
