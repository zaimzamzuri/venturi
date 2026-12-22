<?php
// A stand-in for Stripe's API, for the Stripe checks in tests/run.php, which start it with PHP's own
// server:  php -S 127.0.0.1:PORT tests/fake-stripe.php  (FAKE_STRIPE_DIR names its folder)
// /v1/setup_intents, payment_intents, checkout/sessions, customers, refunds, payment_method_domains
// and webhook_endpoints, answering the way the real API did when each call was tried on it (version
// 2026-11-18.endive): 401 for a key that isn't the account's, 400 for a parameter it doesn't know,
// for payment_method_types (that version takes no lists of ways to pay) and for an amount that isn't a
// whole number; the same Idempotency-Key gives the same answer; a domain added twice is the same one.
// Every request goes into "calls" and every refusal into "refused". Set it up with POST /_control
// {any of the keys of $fresh below}, change some with POST /_control/set, read it all with
// GET /_control. POST /_control/pay {"id": "pi_..." or "cs_...", "how": "card" | "fpx" | "declined" |
// "processing" | "canceled"} is what the buyer's browser and their bank do. Never deploy tests/.

declare(strict_types=1);

$dir = (string) getenv('FAKE_STRIPE_DIR');
if ($dir === '' || PHP_SAPI !== 'cli-server') {
    http_response_code(404);
    exit;
}
@mkdir($dir, 0777, true);
$file = $dir . '/.state.json';
$fresh = [
    'sk' => 'sk_' . 'test_TheAccountsOwnSecret', 'pk' => 'pk_test_TheAccountsOwnPublic',
    'fail' => [],            // paths that answer 500, like "payment_intents"
    'apple' => 'active',     // a new domain's Apple Pay: active, inactive, or later (inactive until validated)
    'webhooks' => [],        // [id => ['url' => ..., 'enabled_events' => [...]]]
    'objects' => [], 'keys' => [], 'calls' => [], 'refused' => [],
];
$st = (json_decode((string) @file_get_contents($file), true) ?: []) + $fresh;
$answer = function (int $status, array $data) use (&$st, $file): never {
    file_put_contents($file, json_encode($st, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), LOCK_EX);
    http_response_code($status);
    header('Content-Type: application/json');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
};
$method = $_SERVER['REQUEST_METHOD'];
$path = explode('?', $_SERVER['REQUEST_URI'], 2)[0];
$raw = (string) file_get_contents('php://input');
$id = fn(string $prefix) => $prefix . bin2hex(random_bytes(9));

// ---- The checks' side ------------------------------------------------------------------------------

if (str_starts_with($path, '/_control')) {
    $in = json_decode($raw, true) ?: [];
    if ($path === '/_control/pay') {
        $o = &$st['objects'][$in['id']];
        $how = (string) ($in['how'] ?? 'card');
        $pi = &$o;
        if ($o['object'] === 'checkout.session') { // Checkout makes its PaymentIntent when the buyer pays
            $o['payment_intent'] = $id('pi_');
            $st['objects'][$o['payment_intent']] = ['id' => $o['payment_intent'], 'object' => 'payment_intent', 'amount' => $o['amount_total'], 'amount_received' => 0, 'currency' => $o['currency'],
                'customer' => $o['keeps'] ? $id('cus_') : null, 'metadata' => $o['metadata'], 'status' => 'requires_payment_method', 'payment_method' => null, 'last_payment_error' => null, 'keeps' => $o['keeps']];
            $pi = &$st['objects'][$o['payment_intent']];
            [$o['status'], $o['payment_status']] = $how === 'card' || $how === 'fpx' ? ['complete', 'paid'] : ['open', 'unpaid'];
            $o['customer'] = $pi['customer'];
        }
        if ($how === 'card' || $how === 'fpx') {
            $pm = $id('pm_');
            $st['objects'][$pm] = ['id' => $pm, 'object' => 'payment_method', 'type' => $how, 'customer' => $how === 'card' && $pi['keeps'] ? $pi['customer'] : null];
            $pi = ['status' => 'succeeded', 'amount_received' => $pi['amount'], 'payment_method' => $pm, 'last_payment_error' => null] + $pi;
        } else {
            $pi = ['status' => ['declined' => 'requires_payment_method', 'processing' => 'processing', 'canceled' => 'canceled'][$how],
                'last_payment_error' => $how === 'declined' ? ['type' => 'card_error', 'code' => 'card_declined', 'message' => 'Your card was declined.'] : null] + $pi;
        }
        $answer(200, $pi);
    }
    if ($method === 'POST') {
        $st = $path === '/_control/set' ? $in + $st : $in + $fresh;
    }
    $answer(200, $st);
}

// ---- Stripe's side ---------------------------------------------------------------------------------

$p = $_GET;
parse_str($raw, $form);
$p += $form;
$path = (string) preg_replace('#^/v1/#', '', $path);
$st['calls'][] = [$method, $path, $p, (string) ($_SERVER['HTTP_IDEMPOTENCY_KEY'] ?? '')];
$refuse = function (int $status, string $message, string $type = 'invalid_request_error', array $more = []) use (&$st, $answer, $method, $path): never {
    $st['refused'][] = "$method $path: $message";
    $answer($status, ['error' => ['type' => $type, 'message' => $message] + $more]);
};
$key = (string) preg_replace('/^Bearer /', '', (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? ''));
$public = $method === 'GET' && preg_match('#^(setup|payment)_intents/#', $path) && isset($p['client_secret']); // a browser may read one it has the secret of
if ($key !== $st['sk'] && !($public && $key === $st['pk'])) {
    $refuse(401, 'Invalid API Key provided: ' . substr($key, 0, 8) . '...');
}
if (($_SERVER['HTTP_STRIPE_VERSION'] ?? '') !== '2026-11-18.endive') {
    $refuse(400, 'Invalid Stripe API version');
}
[$kind, $name, $does] = array_pad(explode('/', str_replace('checkout/sessions', 'sessions', $path), 3), 3, '');
if (in_array($kind, $st['fail'], true)) {
    $answer(500, ['error' => ['type' => 'api_error', 'message' => 'An unexpected error occurred']]);
}
$takes = [
    'setup_intents' => ['usage'],
    'payment_intents' => ['amount', 'currency', 'automatic_payment_methods', 'customer', 'description', 'metadata', 'excluded_payment_method_types', 'shipping',
        'payment_method_options', 'payment_method', 'return_url', 'off_session', 'confirm'],
    'sessions' => ['mode', 'line_items', 'success_url', 'cancel_url', 'client_reference_id', 'metadata', 'payment_intent_data', 'locale', 'customer_email', 'excluded_payment_method_types',
        'wallet_options', 'payment_method_configuration', 'customer_creation', 'payment_method_options'],
    'customers' => ['name', 'email', 'phone', 'metadata'],
    'refunds' => ['payment_intent', 'amount', 'metadata'],
    'payment_method_domains' => ['domain_name'],
    'webhook_endpoints' => ['enabled_events'],
];
if (isset($p['payment_method_types'])) {
    $refuse(400, 'The `payment_method_types` parameter is no longer supported. Payment methods are now managed from your Dashboard settings.');
}
if (!isset($takes[$kind])) {
    $refuse(404, "Unrecognized request URL ($method: /v1/$path)");
}
if ($method === 'POST' && ($odd = array_diff(array_keys($form), $takes[$kind]))) {
    $refuse(400, 'Received unknown parameter: ' . reset($odd), more: ['code' => 'parameter_unknown']);
}
$again = (string) ($_SERVER['HTTP_IDEMPOTENCY_KEY'] ?? '');
if ($again !== '' && isset($st['keys'][$again])) {
    [$had, $status, $data] = $st['keys'][$again];
    $had === $raw ? $answer($status, $data) : $refuse(400, 'Keys for idempotent requests can only be used with the same parameters they were first used with.', 'idempotency_error');
}
$done = function (int $status, array $data) use (&$st, $answer, $again, $raw): never {
    if ($again !== '') {
        $st['keys'][$again] = [$raw, $status, $data];
    }
    $answer($status, $data);
};
$amount = function (mixed $v) use ($refuse): int {
    return is_string($v) && preg_match('/^[1-9]\d{0,11}$/', $v) ? (int) $v : $refuse(400, 'Invalid integer: ' . (is_string($v) ? $v : gettype($v)));
};
$made = function (array $o) use (&$st, $done): never {
    $st['objects'][$o['id']] = $o;
    $done(200, $o);
};
/** An object as the API shows it, with what "expand" asks for in place of its id. */
$seen = function (array $o) use (&$st, $p): array {
    foreach ((array) ($p['expand'] ?? []) as $way) {
        $at = &$o;
        foreach (explode('.', (string) $way) as $part) {
            if (is_string($at[$part] ?? null)) {
                $at[$part] = $st['objects'][$at[$part]] ?? null;
            }
            if (!is_array($at[$part] ?? null)) {
                break;
            }
            $at = &$at[$part];
        }
        unset($at);
    }
    return $o;
};

if ($method === 'GET' && $name === '') {
    $answer(200, ['object' => 'list', 'data' => $kind === 'webhook_endpoints'
        ? array_map(fn($i, $w) => ['id' => $i, 'object' => 'webhook_endpoint'] + $w, array_keys($st['webhooks']), $st['webhooks']) : []]);
}
if ($kind === 'webhook_endpoints') { // the list sent takes the place of the one it had
    isset($st['webhooks'][$name]) || $refuse(404, "No such webhook endpoint: '$name'");
    $st['webhooks'][$name]['enabled_events'] = array_values((array) $p['enabled_events']);
    $answer(200, ['id' => $name, 'object' => 'webhook_endpoint'] + $st['webhooks'][$name]);
}
if ($name !== '') {
    $o = $st['objects'][$name] ?? $refuse(404, "No such $kind: '$name'", more: ['code' => 'resource_missing']);
    if ($method === 'GET') {
        $public && ($o['client_secret'] ?? '') !== $p['client_secret'] ? $refuse(400, 'The client_secret provided does not match.') : $answer(200, $seen($o));
    }
    if ($does === 'cancel') {
        $made(['status' => 'canceled'] + $o);
    }
    if ($does === 'validate') {
        $made(['apple_pay' => $st['apple'] === 'inactive' ? $o['apple_pay'] : ['status' => 'active']] + $o);
    }
    $refuse(404, "Unrecognized request URL ($method: /v1/$path)");
}

switch ($kind) {
    case 'setup_intents':
        $new = $id('seti_');
        $made(['id' => $new, 'object' => 'setup_intent', 'status' => 'requires_payment_method', 'client_secret' => $new . '_secret_' . bin2hex(random_bytes(8))]);
    case 'customers':
        $made(['id' => $id('cus_'), 'object' => 'customer'] + $form);
    case 'payment_method_domains':
        $host = (string) ($p['domain_name'] ?? '');
        if (!preg_match('/^(?=.{4,253}$)[a-z0-9-]+(\.[a-z0-9-]+)+$/', $host)) {
            $refuse(400, "The domain name '$host' is not valid");
        }
        foreach ($st['objects'] as $o) {
            if (($o['domain_name'] ?? '') === $host) {
                $answer(200, $o);
            }
        }
        $made(['id' => $id('pmd_'), 'object' => 'payment_method_domain', 'domain_name' => $host, 'enabled' => true, 'google_pay' => ['status' => 'active'],
            'apple_pay' => $st['apple'] === 'active' ? ['status' => 'active'] : ['status' => 'inactive', 'status_details' => ['error_message' => 'Unable to verify the domain.']]]);
    case 'sessions':
        $line = $p['line_items'][0]['price_data'] ?? [];
        foreach (['success_url', 'cancel_url'] as $k) {
            preg_match('#^https?://#', (string) ($p[$k] ?? '')) || $refuse(400, "Not a valid URL: $k");
        }
        $new = $id('cs_test_');
        $made(['id' => $new, 'object' => 'checkout.session', 'url' => 'https://checkout.stripe.com/c/pay/' . $new, 'mode' => $p['mode'], 'status' => 'open', 'payment_status' => 'unpaid',
            'amount_total' => $amount($line['unit_amount'] ?? null), 'currency' => $line['currency'], 'metadata' => $p['metadata'] ?? [], 'payment_intent' => null, 'customer' => null,
            'keeps' => ($p['payment_method_options']['card']['setup_future_usage'] ?? '') === 'off_session']);
    case 'payment_intents':
        $n = $amount($p['amount'] ?? null);
        preg_match('/^[a-z]{3}$/', (string) ($p['currency'] ?? '')) || $refuse(400, 'Invalid currency');
        $keep = $p['payment_method_options']['card']['setup_future_usage'] ?? 'none';
        in_array($keep, ['none', 'off_session', 'on_session'], true) || $refuse(400, 'Invalid setup_future_usage');
        if (isset($p['customer']) && ($st['objects'][$p['customer']]['object'] ?? '') !== 'customer' && !in_array($p['customer'], array_column($st['objects'], 'customer'), true)) {
            $refuse(400, "No such customer: '{$p['customer']}'");
        }
        if (isset($p['shipping']) && (empty($p['shipping']['name']) || empty($p['shipping']['address']['line1']))) {
            $refuse(400, 'Missing required param: shipping[name] or shipping[address][line1].');
        }
        $new = $id('pi_');
        $o = ['id' => $new, 'object' => 'payment_intent', 'amount' => $n, 'amount_received' => 0, 'currency' => $p['currency'], 'customer' => $p['customer'] ?? null, 'metadata' => $p['metadata'] ?? [],
            'status' => 'requires_payment_method', 'payment_method' => null, 'last_payment_error' => null, 'client_secret' => $new . '_secret_' . bin2hex(random_bytes(8)), 'keeps' => $keep === 'off_session'];
        if (($p['confirm'] ?? '') === 'true') { // a one-click charge
            $pm = $st['objects'][$p['payment_method'] ?? ''] ?? $refuse(400, 'No such PaymentMethod');
            if ($pm['customer'] !== $o['customer']) {
                $refuse(400, 'The payment method does not belong to the customer.');
            }
            $o = ['status' => 'succeeded', 'amount_received' => $n, 'payment_method' => $pm['id']] + $o;
        }
        $made($o);
    case 'refunds':
        $pi = $st['objects'][$p['payment_intent'] ?? ''] ?? $refuse(404, 'No such payment_intent');
        $n = $amount($p['amount'] ?? null);
        $back = (int) ($pi['refunded'] ?? 0);
        if ($pi['status'] !== 'succeeded' || $n > $pi['amount_received'] - $back) {
            $refuse(400, 'Refund amount is greater than unrefunded amount on charge.');
        }
        $st['objects'][$pi['id']]['refunded'] = $back + $n;
        $made(['id' => $id('re_'), 'object' => 'refund', 'status' => 'succeeded', 'amount' => $n, 'payment_intent' => $pi['id']]);
}
