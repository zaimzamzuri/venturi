<?php
// Test payments: try a whole funnel (order, one-click upsells, emails, thank-you page) without a
// payment service and without real money. Buyers get a page on this site with Pay and Decline
// buttons. Turn it off before you take real orders.
//
// It is also a small, complete example of a payment package: a payment page of its own (page()),
// signed links, a return that proves itself, one-click charges and refunds.

declare(strict_types=1);

namespace Pkg\TestPay;

final class Gateway extends \Venturi\PaymentGateway
{
    public function start(array $payment): array
    {
        // Our own page, next to the return address: /_v/pay/test-pay/page?p=...
        $page = preg_replace('#/return/[^/?]+\?p=#', '/page?p=', $payment['return_url']);
        $q = [
            'a' => (string) $payment['amount_minor'],
            'c' => $payment['currency'],
            'n' => $payment['store']['name'],
            'd' => $payment['description'],
            'r' => $payment['return_url'],
            'x' => $payment['cancel_url'],
            'm' => $payment['save_method'] ? '1' : '0',
        ];
        $q['s'] = $this->sign('page|' . $payment['payment_id'] . '|' . implode('|', $q));
        return ['url' => $page . '&' . http_build_query($q), 'reference' => null];
    }

    public function page(array $request): ?string
    {
        $q = $request['query'];
        $p = $request['payment_id'];
        $fields = [];
        foreach (['a', 'c', 'n', 'd', 'r', 'x', 'm'] as $k) {
            $fields[$k] = (string) ($q[$k] ?? '');
        }
        if ($p === '' || !$this->same($this->sign('page|' . $p . '|' . implode('|', $fields)), (string) ($q['s'] ?? ''))) {
            return null;
        }
        $t = (string) time();
        $form = function (string $result, string $label, string $class) use ($p, $fields, $t): string {
            $sig = $this->sign('return|' . $p . '|' . $fields['a'] . '|' . $fields['c'] . '|' . $result . '|' . $fields['m'] . '|' . $t);
            $h = fn(string $s) => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
            return '<form method="post" action="' . $h($fields['r']) . '">'
                . '<input type="hidden" name="p" value="' . $h($p) . '"><input type="hidden" name="result" value="' . $h($result) . '">'
                . '<input type="hidden" name="a" value="' . $h($fields['a']) . '"><input type="hidden" name="c" value="' . $h($fields['c']) . '">'
                . '<input type="hidden" name="m" value="' . $h($fields['m']) . '"><input type="hidden" name="t" value="' . $t . '">'
                . '<input type="hidden" name="s" value="' . $sig . '"><button class="' . $class . '" type="submit">' . $h($label) . '</button></form>';
        };
        $h = fn(string $s) => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
        $amount = $this->price((int) $fields['a'], $fields['c']);
        return '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<meta name="robots" content="noindex"><title>Test payment · ' . $h($fields['n']) . '</title><style>'
            . ':root{color-scheme:light dark;--bg:#f4f3ef;--card:#fff;--ink:#15161a;--muted:#5d6069;--line:#e3e0d7;--stripe:#ffd84d}'
            . '@media (prefers-color-scheme:dark){:root{--bg:#0d0e11;--card:#17181c;--ink:#f2f1ed;--muted:#a3a6ae;--line:#2a2c33}}'
            . '*{box-sizing:border-box}body{margin:0;min-height:100dvh;display:grid;place-items:center;padding:20px;background:var(--bg);color:var(--ink);font:16px/1.5 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif}'
            . '.card{width:100%;max-width:400px;background:var(--card);border:1px solid var(--line);border-radius:20px;overflow:hidden}'
            . '.tape{background:repeating-linear-gradient(-45deg,var(--stripe) 0 14px,#15161a 14px 28px);height:10px}'
            . '.in{padding:26px 26px 24px}.tag{display:inline-block;font:700 11px/1 ui-monospace,monospace;letter-spacing:.14em;padding:6px 8px;border-radius:6px;background:var(--stripe);color:#15161a}'
            . '.store{margin:18px 0 2px;color:var(--muted);font-size:14px}.what{margin:0;font-weight:600}'
            . '.amt{font-size:40px;font-weight:800;letter-spacing:-.03em;margin:14px 0 20px;font-variant-numeric:tabular-nums}'
            . 'form{margin:0}button{width:100%;font:inherit;font-weight:700;padding:15px;border-radius:12px;border:0;cursor:pointer;margin-top:10px}'
            . '.pay{background:#15161a;color:#fff}@media (prefers-color-scheme:dark){.pay{background:#f2f1ed;color:#15161a}}'
            . '.no{background:transparent;color:var(--ink);border:1px solid var(--line)}button:focus-visible{outline:3px solid #2f6fe4;outline-offset:2px}'
            . '.back{display:block;text-align:center;margin-top:16px;color:var(--muted);font-size:14px}'
            . '.note{margin:18px 0 0;padding-top:16px;border-top:1px dashed var(--line);font-size:13px;color:var(--muted)}'
            . '</style></head><body><main class="card"><div class="tape" aria-hidden="true"></div><div class="in">'
            . '<span class="tag">TEST PAYMENT</span>'
            . '<p class="store">' . $h($fields['n']) . '</p><p class="what">' . $h($fields['d']) . '</p>'
            . '<div class="amt">' . $h($amount) . '</div>'
            . $form('paid', 'Pay ' . $amount, 'pay')
            . $form('failed', 'Decline the payment', 'no')
            . '<a class="back" href="' . $h($fields['x']) . '">Cancel and go back</a>'
            . '<p class="note">No money moves. This page is from the Test payments method: switch it off in Studio &rsaquo; Payments before taking real orders.</p>'
            . '</div></main></body></html>';
    }

    public function confirm(array $request): ?array
    {
        if ($request['kind'] !== 'return') {
            return null;
        }
        $f = $request['post'];
        $p = (string) ($f['p'] ?? '');
        $result = (string) ($f['result'] ?? '');
        $a = (string) ($f['a'] ?? '');
        $c = (string) ($f['c'] ?? '');
        $m = (string) ($f['m'] ?? '0');
        $t = (string) ($f['t'] ?? '0');
        $sig = $this->sign('return|' . $p . '|' . $a . '|' . $c . '|' . $result . '|' . $m . '|' . $t);
        if ($p === '' || !in_array($result, ['paid', 'failed'], true) || !$this->same($sig, (string) ($f['s'] ?? ''))
            || (int) $t < time() - 3600 || !ctype_digit($a)) {
            return null;
        }
        $out = ['payment_id' => $p, 'status' => $result, 'amount_minor' => (int) $a, 'currency' => $c,
            'reference' => 'test_' . substr($this->sign('ref|' . $p), 0, 16)];
        if ($result === 'paid' && $m === '1') {
            $out['saved_method'] = 'card|' . substr($this->sign('card|' . $p), 0, 24);
        }
        return $out;
    }

    public function chargeSaved(array $payment, string $savedMethod): array
    {
        if (!preg_match('/^card\|[a-f0-9]{24}$/', $savedMethod)) {
            return ['status' => 'failed', 'reference' => null];
        }
        return ['status' => 'paid', 'reference' => 'test_' . substr($this->sign('ref|' . $payment['payment_id']), 0, 16)];
    }

    public function refund(array $payment, int $amountMinor): array
    {
        return ['status' => 'refunded', 'reference' => 'test_re_' . substr($this->sign('refund|' . $payment['payment_id'] . '|' . $amountMinor), 0, 12)];
    }
}
