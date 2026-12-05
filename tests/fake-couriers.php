<?php
// A stand-in for the courier services, for the Couriers checks in tests/run.php and the test box:
//   php -S 127.0.0.1:PORT tests/fake-couriers.php   (FAKE_CR_DIR names its folder)
// /ep/...  EasyParcel's Open API 2026-09: the OAuth sign-in (code and refresh, the client ID and
//          secret checked), quotations, submit_orders (with Idempotency-Key), details,
//          tracking_status, cancel, wallet.
// /epk/... EasyParcel's API-key API (?ac=EPRateCheckingBulk, EPSubmitOrderBulk, EPPayOrderBulk...).
// /dv/...  Delyva v1.0: instantQuote, order (process, idempotency-key), order details, track,
//          cancel, label (a PDF), webhook, customer, user.
// Each request is checked against the service's documented fields (required ones present, a
// Malaysian state as that service writes it, phones as it wants them, COD only where offered); what
// is wrong goes into "problems". Set it up with POST /_control {"ep_id", "ep_secret", "epk_key",
// "dv_key"}; change its answers with POST /_control/set {"awb_later": true (tracking numbers come
// later), "busy": N (N answers of 503), "low_credit": true, "expires": seconds}; read it all with
// GET /_control. Never deploy tests/.

declare(strict_types=1);

$dir = (string) getenv('FAKE_CR_DIR');
if ($dir === '' || PHP_SAPI !== 'cli-server') {
    http_response_code(404);
    exit;
}
@mkdir($dir, 0777, true);
$stateFile = $dir . '/.state.json';
$fresh = ['ep_id' => 'ep-client', 'ep_secret' => 'ep-secret', 'epk_key' => 'EP-KEY-1', 'dv_key' => 'dv-key', 'dv_secret' => 'dv-api-secret',
    'codes' => [], 'tokens' => [], 'refreshes' => [], 'logins' => 0, 'refreshed' => 0, 'expires' => 36000, 'awb_later' => false, 'busy' => 0, 'low_credit' => false,
    'ships' => [], 'idem' => [], 'hooks' => [], 'problems' => [], 'requests' => [], 'n' => 0];
$st = (json_decode((string) @file_get_contents($stateFile), true) ?: []) + $fresh;
$keep = function () use (&$st, $stateFile) {
    file_put_contents($stateFile, json_encode($st, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), LOCK_EX);
};
$method = $_SERVER['REQUEST_METHOD'];
$uri = $_SERVER['REQUEST_URI'];
$path = explode('?', $uri, 2)[0];
$raw = (string) file_get_contents('php://input');
$json = json_decode($raw, true);
$out = function (int $status, $data) use (&$st, $keep) {
    $keep();
    http_response_code($status);
    header('Content-Type: application/json');
    echo json_encode($data, JSON_UNESCAPED_SLASHES);
    exit;
};
$problem = function (string $p) use (&$st) {
    $st['problems'][] = $p;
};
$hdr = fn(string $n) => (string) ($_SERVER['HTTP_' . strtoupper(str_replace('-', '_', $n))] ?? '');

if ($path === '/_control' && $method === 'POST') {
    $st = array_intersect_key((array) $json, array_flip(['ep_id', 'ep_secret', 'epk_key', 'dv_key', 'dv_secret'])) + $fresh;
    $out(200, ['ok' => true]);
}
if ($path === '/_control/set' && $method === 'POST') {
    foreach ((array) $json as $k => $v) {
        if (in_array($k, ['awb_later', 'busy', 'low_credit', 'expires', 'problems'], true)) {
            $st[$k] = $v;
        }
    }
    $out(200, ['ok' => true]);
}
if ($path === '/_control' && $method === 'GET') {
    $out(200, $st);
}
// The browser's half of EasyParcel's sign-in: hands out a code for the redirect URI it was given.
if ($path === '/_control/code' && $method === 'POST') {
    $code = 'code-' . bin2hex(random_bytes(6));
    $st['codes'][$code] = (string) ($json['redirect_uri'] ?? '');
    $out(200, ['code' => $code]);
}

$st['requests'][] = $method . ' ' . $uri;
if ($st['busy'] > 0) {
    $st['busy']--;
    $out(503, ['message' => 'Service Unavailable']);
}

$states = ['01', '02', '03', '04', '05', '06', '07', '08', '09', '10', '11', '12', '13', '14', '15', '16'];
$east = fn(string $st2) => in_array($st2, ['12', '13', '15'], true);
$nextId = function (string $prefix) use (&$st) {
    $st['n']++;
    return $prefix . str_pad((string) $st['n'], 5, '0', STR_PAD_LEFT);
};
// Three couriers on every route, priced by weight; East Malaysia costs more.
$services = function (float $kg, bool $eastM) {
    $add = $eastM ? 900 : 0;
    $w = (int) round(max(0, $kg - 1) * 150);
    return [
        ['id' => 'EP-CS0A1', 'courier' => 'J&T Express', 'name' => 'J&T Express (Pick Up)', 'price' => 650 + $w + $add, 'pickup' => true, 'dropoff' => false, 'cod' => true, 'cod_min' => 1000, 'cod_max' => 100000],
        ['id' => 'EP-CS0B2', 'courier' => 'Pos Laju', 'name' => 'Pos Laju (Drop Off)', 'price' => 580 + $w + $add, 'pickup' => false, 'dropoff' => true, 'cod' => false, 'cod_min' => 0, 'cod_max' => 0],
        ['id' => 'EP-CS0C3', 'courier' => 'Ninja Van', 'name' => 'Ninja Van (Pick Up)', 'price' => 720 + $w + $add, 'pickup' => true, 'dropoff' => true, 'cod' => true, 'cod_min' => 500, 'cod_max' => 20000],
        ['id' => 'EP-CS0D4', 'courier' => 'Locker', 'name' => 'Parcel locker', 'price' => 400 + $w, 'pickup' => true, 'dropoff' => false, 'cod' => false, 'cod_min' => 0, 'cod_max' => 0, 'to_point' => true],
    ];
};
$money = fn(int $m) => number_format($m / 100, 2, '.', '');
$pdf = fn(string $what) => "%PDF-1.4\n% fake label: $what\n%%EOF\n";

// ---- EasyParcel Open API ---------------------------------------------------------------------------
if (str_starts_with($path, '/ep/')) {
    $p = substr($path, 3);
    if ($p === '/oauth/token' && $method === 'POST') {
        $basic = base64_decode(substr($hdr('Authorization'), 6));
        if (!str_starts_with($hdr('Authorization'), 'Basic ') || $basic !== $st['ep_id'] . ':' . $st['ep_secret']) {
            $out(401, ['error' => 'invalid_client', 'error_description' => 'Client authentication failed']);
        }
        if (!str_contains(strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? '')), 'x-www-form-urlencoded')) {
            $problem('token: not form-encoded');
        }
        parse_str($raw, $f);
        if (($f['grant_type'] ?? '') === 'authorization_code') {
            $code = (string) ($f['code'] ?? '');
            if (!isset($st['codes'][$code]) || $st['codes'][$code] !== ($f['redirect_uri'] ?? '')) {
                $out(400, ['error' => 'invalid_grant', 'error_description' => 'The code or redirect_uri is not valid']);
            }
            unset($st['codes'][$code]);
            $st['logins']++;
        } elseif (($f['grant_type'] ?? '') === 'refresh_token') {
            if (!isset($st['refreshes'][$f['refresh_token'] ?? ''])) {
                $out(400, ['error' => 'invalid_grant', 'error_description' => 'Refresh token expired']);
            }
            unset($st['refreshes'][$f['refresh_token']]);
            $st['refreshed']++;
        } else {
            $out(400, ['error' => 'unsupported_grant_type']);
        }
        $at = 'at-' . bin2hex(random_bytes(8));
        $rt = 'rt-' . bin2hex(random_bytes(8));
        $st['tokens'][$at] = time() + (int) $st['expires'];
        $st['refreshes'][$rt] = true;
        $out(200, ['token_type' => 'Bearer', 'expires_in' => (int) $st['expires'], 'access_token' => $at, 'refresh_token' => $rt, 'refresh_token_expires_in' => 31557600]);
    }
    $prefix = '/open_api/2026-09';
    if (!str_starts_with($p, $prefix . '/')) {
        $out(404, ['status_code' => 404, 'message' => 'Not found']);
    }
    $p = substr($p, strlen($prefix));
    $tok = str_starts_with($hdr('Authorization'), 'Bearer ') ? substr($hdr('Authorization'), 7) : '';
    if (!isset($st['tokens'][$tok]) || $st['tokens'][$tok] < time()) {
        $out(401, ['error' => ['statusCode' => 401, 'status' => 401, 'code' => 401, 'name' => $tok === '' ? 'missing_token' : 'invalid_token'], 'status_code' => 401]);
    }
    $place = function (array $x, string $who) use ($problem, $states) {
        if (!preg_match('/^\d{5}$/', (string) ($x['postcode'] ?? ''))) {
            $problem("$who: postcode");
        }
        if (isset($x['subdivision_code']) && !in_array(substr((string) $x['subdivision_code'], 3), $states, true)) {
            $problem("$who: subdivision_code " . $x['subdivision_code']);
        }
        if (($x['country'] ?? $x['country_code'] ?? '') !== 'MY') {
            $problem("$who: country");
        }
    };
    if ($p === '/wallet' && $method === 'GET') {
        $out(200, ['status_code' => 200, 'message' => 'OK', 'data' => ['wallet' => [['balance' => $st['low_credit'] ? 0.5 : 120.5, 'currency' => 'MYR']], 'free_credit_wallet' => []]]);
    }
    if ($p === '/shipment/quotations' && $method === 'POST') {
        $s = $json['shipment'][0] ?? null;
        if (!is_array($s) || !isset($s['sender'], $s['receiver']) || (float) ($s['weight'] ?? 0) <= 0) {
            $out(200, ['status_code' => 200, 'message' => '0 request success, 1 request error.', 'data' => [['status' => 'error', 'errors' => ['The weight field is required']]]]);
        }
        $place($s['sender'], 'quote sender');
        $place($s['receiver'], 'quote receiver');
        $q = [];
        foreach ($services((float) $s['weight'], $east(substr((string) ($s['receiver']['subdivision_code'] ?? ''), 3))) as $v) {
            $q[] = ['courier' => ['service_id' => $v['id'], 'service_name' => $v['name'], 'courier_id' => 'EP-CR' . substr($v['id'], -2), 'courier_name' => $v['courier'],
                'delivery_duration' => '1-3 working day(s)', 'is_pickup' => $v['pickup'], 'is_dropoff' => $v['dropoff'], 'is_deliver_to_point' => !empty($v['to_point'])],
                'pricing' => ['currency' => 'MYR', 'total_amount' => $v['price'] / 100, 'shipment_price' => $v['price'] / 100],
                'features' => [['cod' => ['available' => $v['cod'], 'min_cod_amount' => 'MYR' . $money($v['cod_min']), 'max_cod_amount' => 'MYR' . $money($v['cod_max'])]], ['sms_tracking' => ['sms_price' => '0.20']]]];
        }
        $out(200, ['status_code' => 200, 'message' => '1 request success, 0 request error.', 'data' => [['status' => 'success', 'quotations' => $q]]]);
    }
    if ($p === '/shipment/submit_orders' && $method === 'POST') {
        $key = $hdr('Idempotency-Key');
        if ($key === '') {
            $problem('submit: no Idempotency-Key');
        } elseif (isset($st['idem'][$key])) {
            if ($st['idem'][$key]['body'] !== $raw) {
                $out(200, ['status_code' => 409, 'message' => 'Duplicate Request']);
            }
            $out(200, $st['idem'][$key]['answer']);
        }
        $s = $json['shipment'][0] ?? [];
        $err = [];
        foreach (['service_id', 'collection_date', 'weight', 'height', 'length', 'width', 'item', 'sender', 'receiver'] as $f) {
            if (empty($s[$f])) {
                $err[] = "The $f field is required";
            }
        }
        if (!array_key_exists('feature', $s) || (is_array($s['feature']) && array_is_list($s['feature']) && $s['feature'] !== [])) {
            $err[] = 'The feature field is required';
        }
        if ($raw !== '' && !str_contains($raw, '"feature":{')) {
            $problem('submit: feature is not an object');
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($s['collection_date'] ?? ''))) {
            $problem('submit: collection_date');
        }
        foreach (['sender', 'receiver'] as $who) {
            $x = (array) ($s[$who] ?? []);
            foreach (['name', 'phone_number_country_code', 'phone_number', 'address_1', 'postcode', 'city', 'country_code'] as $f) {
                if (trim((string) ($x[$f] ?? '')) === '') {
                    $err[] = "The $who $f field is required";
                }
            }
            if (($x['phone_number_country_code'] ?? '') !== 'MY' || !preg_match('/^[1-9]\d{7,9}$/', (string) ($x['phone_number'] ?? ''))) {
                $problem("submit $who: phone " . ($x['phone_number_country_code'] ?? '') . ' ' . ($x['phone_number'] ?? ''));
            }
            $place($x, "submit $who");
        }
        foreach ((array) ($s['item'] ?? []) as $it) {
            foreach (['content', 'weight', 'height', 'length', 'width', 'currency_code', 'value', 'quantity'] as $f) {
                if (!isset($it[$f]) || $it[$f] === '') {
                    $err[] = "The item $f field is required";
                }
            }
            if (mb_strlen((string) ($it['content'] ?? '')) > 35) {
                $problem('submit: content longer than 35');
            }
        }
        $svc = null;
        foreach ($services((float) ($s['weight'] ?? 1), $east(substr((string) ($s['receiver']['subdivision_code'] ?? ''), 3))) as $v) {
            if ($v['id'] === ($s['service_id'] ?? '')) {
                $svc = $v;
            }
        }
        if (!$svc) {
            $err[] = 'Service not available for origin/destination';
        } elseif (!$svc['pickup'] && empty($s['sender']['point_code'])) {
            $err[] = 'Drop-off point is required for this drop-off service.';
        }
        if (isset($s['feature']['cod']) && $svc && (!$svc['cod'] || !isset($s['feature']['cod']['cod_amount'], $s['feature']['cod']['cod_currency']))) {
            $problem('submit: COD on a service without it');
        }
        if ($err) {
            $answer = ['status_code' => 200, 'message' => '0 requests success, 1 request error.', 'data' => [['shipments' => [['status' => 'error', 'errors' => $err]]]]];
        } elseif ($st['low_credit']) {
            $answer = ['status_code' => 400, 'message' => 'Validation error', 'data' => ['errors' => ['Insufficient credit balance']]];
        } else {
            $num = $nextId('ES-2612-');
            $awb = $st['awb_later'] ? null : 'EPAWB' . substr($num, -5);
            $st['ships'][$num] = ['awb' => $awb ?? '', 'status' => 2, 'cod' => $s['feature']['cod']['cod_amount'] ?? null, 'service' => $svc['id'], 'body' => $s];
            $answer = ['status_code' => 200, 'message' => '1 requests success, 0 request error.', 'data' => [['order_details' => ['order_number' => 'EI-' . substr($num, 3)],
                'pricing_breakdown' => ['currency_code' => 'MYR', 'total_paid_amount' => $money($svc['price'])],
                'shipments' => [['status' => 'success', 'shipment_number' => $num, 'courier' => $svc['courier'], 'awb_number' => $awb,
                    'awb_url' => $awb ? 'https://app.easyparcel.example/label/' . $num . '?format=A4' : '', 'awb_urls_by_format' => $awb ? ['A4' => 'https://app.easyparcel.example/label/' . $num . '?format=A4', 'A6' => 'https://app.easyparcel.example/label/' . $num . '?format=A6'] : [],
                    'tracking_url' => $awb ? 'https://app.easyparcel.example/track?awb=' . $awb : '', 'pricing_breakdown' => ['currency_code' => 'MYR', 'total_paid_amount' => $money($svc['price'])],
                    'reference' => (string) ($s['reference'] ?? '')]]]]];
        }
        if ($key !== '') {
            $st['idem'][$key] = ['body' => $raw, 'answer' => $answer];
        }
        $out(200, $answer);
    }
    if ($p === '/shipment/details' && $method === 'POST') {
        $num = (string) ($json['shipment_number'] ?? '');
        if (!isset($st['ships'][$num])) {
            $out(200, ['status_code' => 404, 'message' => "No Order with shipment_number $num found from this account", 'data' => []]);
        }
        if ($st['ships'][$num]['awb'] === '' && !$st['awb_later']) {
            $st['ships'][$num]['awb'] = 'EPAWB' . substr($num, -5);
        }
        $awb = $st['ships'][$num]['awb'];
        $out(200, ['status_code' => 200, 'data' => [['shipment_details' => ['shipment_number' => $num, 'awb_number' => $awb ?: null, 'awb_url' => $awb ? 'https://app.easyparcel.example/label/' . $num . '?format=A4' : '',
            'awb_urls_by_format' => $awb ? ['A6' => 'https://app.easyparcel.example/label/' . $num . '?format=A6'] : [], 'tracking_url' => $awb ? 'https://app.easyparcel.example/track?awb=' . $awb : '',
            'shipment_status_code' => $st['ships'][$num]['status']]]]]);
    }
    if ($p === '/shipment/tracking_status' && $method === 'POST') {
        $res = [];
        foreach ((array) ($json['awb_numbers'] ?? []) as $awb) {
            $num = '';
            foreach ($st['ships'] as $n => $x) {
                if ($x['awb'] === $awb) {
                    $num = $n;
                }
            }
            if ($num === '') {
                $res[] = ['status' => 'not_found', 'awb_number' => $awb];
                continue;
            }
            $code = $st['ships'][$num]['status'];
            $names = [0 => 'Cancel', 2 => 'To Be Collected', 3 => 'Collected', 4 => 'Delivery In Transit', 5 => 'Delivered', 6 => 'Returned', 8 => 'On Hold'];
            $log = [['event_date' => gmdate('Y-m-d H:i:s', time() - 7200), 'shipment_status_code' => 2, 'tracking_status' => 'Shipment booked', 'location' => 'Shah Alam']];
            if ($code >= 3) {
                array_unshift($log, ['event_date' => gmdate('Y-m-d H:i:s', time() - 3600), 'shipment_status_code' => 3, 'tracking_status' => 'Parcel picked up', 'location' => 'Shah Alam Hub']);
            }
            if ($code >= 4) {
                array_unshift($log, ['event_date' => gmdate('Y-m-d H:i:s', time() - 600), 'shipment_status_code' => $code, 'tracking_status' => $names[$code] ?? 'Update', 'location' => 'Kuala Lumpur']);
            }
            $res[] = ['status' => 'success', 'awb_number' => $awb, 'shipment_number' => $num, 'latest_shipment_status_code' => $code, 'latest_tracking_status' => $names[$code] ?? 'Update',
                'latest_event_date' => $log[0]['event_date'], 'status_log' => $log];
        }
        $out(200, ['status_code' => 200, 'data' => ['results' => $res]]);
    }
    if ($p === '/shipment/cancel' && $method === 'POST') {
        $data = [];
        foreach ((array) ($json['cancel_list'] ?? []) as $c) {
            $num = (string) ($c['shipment_number'] ?? '');
            if (!isset($st['ships'][$num])) {
                $data[] = ['status' => 'error', 'message' => 'Shipment not found'];
            } elseif ($st['ships'][$num]['status'] >= 3) {
                $data[] = ['status' => 'error', 'message' => 'Shipment Cannot Be Cancelled'];
            } else {
                $st['ships'][$num]['status'] = 0;
                $data[] = ['status' => 'success', 'message' => 'Shipment cancelled'];
            }
        }
        $out(200, ['status_code' => 200, 'data' => $data]);
    }
    $out(404, ['status_code' => 404, 'message' => 'Not found']);
}

// ---- EasyParcel with an API key (?ac=) ---------------------------------------------------------------
if (str_starts_with($path, '/epk')) {
    parse_str($raw, $f);
    $ac = (string) ($_GET['ac'] ?? '');
    if (($f['api'] ?? '') !== $st['epk_key']) {
        $out(200, ['api_status' => 'Error', 'error_code' => '4', 'error_remark' => 'Invalid api key', 'result' => []]);
    }
    $codes = ['jhr', 'kdh', 'ktn', 'mlk', 'nsn', 'phg', 'png', 'prk', 'pls', 'sgr', 'trg', 'kul', 'pjy', 'srw', 'sbh', 'lbn'];
    $ok = fn($result) => $out(200, ['api_status' => 'Success', 'error_code' => '0', 'error_remark' => '', 'result' => $result]);
    if ($ac === 'EPCheckCreditBalance') {
        $ok($st['low_credit'] ? '0.50' : '88.20');
    }
    if ($ac === 'EPRateCheckingBulk') {
        $b = (array) ($f['bulk'][0] ?? []);
        foreach (['pick', 'send'] as $who) {
            if (!in_array($b[$who . '_state'] ?? '', $codes, true)) {
                $out(200, ['api_status' => 'Error', 'error_code' => '1005', 'error_remark' => 'Invalid collection/delivery state', 'result' => []]);
            }
        }
        $rates = [];
        foreach ($services((float) ($b['weight'] ?? 1), in_array($b['send_state'] ?? '', ['sbh', 'srw', 'lbn'], true)) as $v) {
            if (!empty($v['to_point'])) {
                continue;
            }
            $rates[] = ['rate_id' => 'R' . $v['id'], 'service_id' => $v['id'], 'service_name' => $v['name'], 'courier_name' => $v['courier'], 'service_detail' => $v['pickup'] && $v['dropoff'] ? 'dropoff/pickup' : ($v['pickup'] ? 'pickup' : 'dropoff'),
                'delivery' => '2-3 working day(s)', 'price' => $money($v['price']), 'cod_service_available' => $v['cod'] ? 1 : 0, 'cod_service_min_cod_amount' => $money($v['cod_min']), 'cod_service_max_cod_amount' => $money($v['cod_max']),
                'dropoff_point' => $v['dropoff'] ? [['point_id' => 'PT-' . substr($v['id'], -2), 'point_name' => 'Kedai Drop', 'point_postcode' => '40000']] : []];
        }
        $ok([['status' => 'Success', 'remarks' => '', 'rates' => $rates]]);
    }
    if ($ac === 'EPSubmitOrderBulk') {
        $b = (array) ($f['bulk'][0] ?? []);
        foreach (['weight', 'content', 'value', 'service_id', 'pick_name', 'pick_contact', 'pick_addr1', 'pick_city', 'pick_state', 'pick_code', 'pick_country',
            'send_name', 'send_contact', 'send_addr1', 'send_city', 'send_state', 'send_code', 'send_country', 'collect_date'] as $k) {
            if (trim((string) ($b[$k] ?? '')) === '') {
                $ok([['status' => 'Fail', 'remarks' => "Missing $k"]]);
            }
        }
        foreach (['pick', 'send'] as $who) {
            if (!preg_match('/^0\d{8,10}$/', (string) $b[$who . '_contact'])) {
                $problem("epk submit $who: contact " . $b[$who . '_contact']);
            }
        }
        if (!isset($f['idempotency_key'])) {
            $problem('epk submit: no idempotency_key');
        }
        $num = $nextId('EP-');
        $st['ships'][$num] = ['order' => 'EI-' . substr($num, 3), 'awb' => '', 'paid' => false, 'cod' => $b['cod_amount'] ?? null, 'point' => $b['pick_point'] ?? '', 'status' => 'Pending For Collection'];
        $ok([['REQ_ID' => '', 'parcel_number' => $num, 'order_number' => 'EI-' . substr($num, 3), 'price' => '6.50', 'status' => 'Success', 'remarks' => 'Order Successfully Placed.', 'courier' => 'J&T Express']]);
    }
    if ($ac === 'EPPayOrderBulk') {
        $order = (string) ($f['bulk'][0]['order_no'] ?? '');
        foreach ($st['ships'] as $n => $x) {
            if (($x['order'] ?? '') === $order) {
                if ($st['low_credit']) {
                    $ok([['orderno' => $order, 'messagenow' => 'Insufficient Credit', 'parcel' => [[]]]]);
                }
                $st['ships'][$n]['paid'] = true;
                $st['ships'][$n]['awb'] = $st['awb_later'] ? '' : 'KAWB' . substr($n, -5);
                $ok([['orderno' => $order, 'messagenow' => 'Fully Paid', 'parcel' => [['parcelno' => $n, 'awb' => $st['ships'][$n]['awb'],
                    'awb_id_link' => 'https://connect.easyparcel.example/?ac=AWBLabel&id=' . $n, 'tracking_url' => 'https://easyparcel.example/track/' . $n]]]]);
            }
        }
        $ok([['orderno' => $order, 'messagenow' => 'Order not found', 'parcel' => [[]]]]);
    }
    if ($ac === 'EPParcelStatusBulk') {
        $order = (string) ($f['bulk'][0]['order_no'] ?? '');
        foreach ($st['ships'] as $n => $x) {
            if (($x['order'] ?? '') === $order) {
                if ($x['awb'] === '' && !$st['awb_later']) {
                    $st['ships'][$n]['awb'] = 'KAWB' . substr($n, -5);
                }
                $ok([['order_no' => $order, 'parcel' => [['parcel_number' => $n, 'ship_status' => $x['status'], 'awb' => $st['ships'][$n]['awb'], 'awb_id_link' => 'https://connect.easyparcel.example/?ac=AWBLabel&id=' . $n]]]]);
            }
        }
        $ok([]);
    }
    if ($ac === 'EPTrackingBulk') {
        $awb = (string) ($f['bulk'][0]['awb_no'] ?? '');
        foreach ($st['ships'] as $x) {
            if (($x['awb'] ?? '') === $awb && $awb !== '') {
                $ok([['awb' => $awb, 'latest_status' => $x['status'], 'latest_update' => gmdate('Y-m-d H:i:s'), 'status_list' => ['0' => ['event_date' => date('Y-m-d'), 'event_time' => '10:00:00', 'status' => $x['status'], 'location' => 'Shah Alam']]]]);
            }
        }
        $ok([['awb' => $awb, 'latest_status' => '', 'status_list' => []]]);
    }
    $out(200, ['api_status' => 'Error', 'error_code' => '1000', 'error_remark' => 'Unknown action', 'result' => []]);
}

// ---- Delyva -----------------------------------------------------------------------------------------
if (str_starts_with($path, '/dv/v1.0')) {
    $p = substr($path, 8);
    if ($hdr('X-Delyvax-Access-Token') !== $st['dv_key']) {
        $out(401, ['error' => ['message' => 'Invalid access token']]);
    }
    if (in_array($method, ['POST', 'PUT', 'PATCH'], true) && !str_contains(strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? '')), 'application/json')) {
        $out(415, ['error' => ['message' => 'Unsupported Media Type']]);
    }
    $names = ['Johor', 'Kedah', 'Kelantan', 'Melaka', 'Negeri Sembilan', 'Pahang', 'Pulau Pinang', 'Perak', 'Perlis', 'Selangor', 'Terengganu', 'Sabah', 'Sarawak',
        'Wilayah Persekutuan Kuala Lumpur', 'Wilayah Persekutuan Labuan', 'Wilayah Persekutuan Putrajaya'];
    $addr = function (array $x, string $who) use ($problem, $names) {
        foreach (['address1', 'city', 'state', 'postcode', 'country'] as $f) {
            if (trim((string) ($x[$f] ?? '')) === '') {
                $problem("$who: $f missing");
            }
        }
        if (!in_array($x['state'] ?? '', $names, true)) {
            $problem("$who: state " . ($x['state'] ?? ''));
        }
    };
    if ($p === '/customer' && $method === 'GET') {
        $out(200, ['data' => ['id' => 4321, 'name' => 'Test customer']]);
    }
    if ($p === '/user' && $method === 'GET') {
        $out(200, ['data' => ['id' => 99, 'apiSecret' => $st['dv_secret']]]);
    }
    if ($p === '/webhook' && $method === 'GET') {
        $out(200, ['data' => array_values($st['hooks'])]);
    }
    if ($p === '/webhook' && $method === 'POST') {
        $st['hooks'][] = ['id' => count($st['hooks']) + 1, 'event' => (string) ($json['event'] ?? ''), 'url' => (string) ($json['url'] ?? ''), 'status' => 1];
        $out(200, ['data' => end($st['hooks'])]);
    }
    if ($p === '/service/instantQuote' && $method === 'POST') {
        if (!is_int($json['customerId'] ?? null)) {
            $problem('quote: customerId is not a number');
        }
        $addr((array) ($json['origin'] ?? []), 'quote origin');
        $addr((array) ($json['destination'] ?? []), 'quote destination');
        $kg = (float) ($json['weight']['value'] ?? 0);
        if ($kg <= 0 || ($json['weight']['unit'] ?? '') !== 'kg') {
            $problem('quote: weight');
        }
        $eastM = in_array($json['destination']['state'] ?? '', ['Sabah', 'Sarawak', 'Wilayah Persekutuan Labuan'], true);
        $add = $eastM ? 1000 : 0;
        $list = [['code' => 'NDD', 'name' => 'NEXT DAY', 'company' => 'DelyvaX', 'price' => 900 + $add, 'cash' => 1], ['code' => 'NDD-DROP', 'name' => 'NEXT DAY (drop-off)', 'company' => 'DelyvaX', 'price' => 700 + $add, 'cash' => 0],
            ['code' => 'JNT-STD', 'name' => 'Standard', 'company' => 'J&T Express', 'price' => 750 + $add, 'cash' => 1]];
        $svcs = [];
        foreach ($list as $v) {
            $svcs[] = ['price' => ['amount' => $v['price'] / 100, 'currency' => 'MYR'], 'service' => ['id' => 1, 'name' => $v['name'], 'code' => $v['code'], 'collectCash' => $v['cash'],
                'serviceCompany' => ['name' => $v['company'], 'companyCode' => 'DX']], 'duration' => 86400];
        }
        $out(200, ['errors' => [], 'data' => ['services' => $svcs]]);
    }
    if ($p === '/order' && $method === 'POST') {
        $key = $hdr('Idempotency-Key');
        if ($key === '') {
            $problem('order: no idempotency-key');
        } elseif (isset($st['idem'][$key])) {
            $out(200, $st['idem'][$key]['answer']);
        }
        foreach (['customerId', 'serviceCode', 'origin', 'destination'] as $f) {
            if (empty($json[$f])) {
                $out(400, ['error' => ['message' => "$f is required"]]);
            }
        }
        if (($json['process'] ?? false) !== true) {
            $problem('order: not processed (a draft)');
        }
        foreach (['origin', 'destination'] as $who) {
            $c = (array) ($json[$who]['contact'] ?? []);
            $addr($c, "order $who");
            foreach (['name', 'phone', 'address1'] as $f) {
                if (trim((string) ($c[$f] ?? '')) === '') {
                    $problem("order $who: contact $f");
                }
            }
            if (!preg_match('/^60\d{8,10}$/', (string) ($c['phone'] ?? ''))) {
                $problem("order $who: phone " . ($c['phone'] ?? ''));
            }
            if (empty($json[$who]['inventory'][0]['weight']['value'])) {
                $problem("order $who: inventory weight");
            }
        }
        if (isset($json['cod']) && $json['serviceCode'] === 'NDD-DROP') {
            $problem('order: COD on a service without it');
        }
        $id = sprintf('%08x-%04x-4%03x-a%03x-%012x', random_int(0, 0xffffffff), random_int(0, 0xffff), random_int(0, 0xfff), random_int(0, 0xfff), random_int(0, 0xffffffffffff));
        $awb = $st['awb_later'] ? null : 'DVX' . str_pad((string) ++$st['n'], 7, '0', STR_PAD_LEFT) . 'MY';
        $st['ships'][$id] = ['awb' => $awb ?? '', 'code' => 100, 'cod' => $json['cod']['amount'] ?? null];
        $answer = ['data' => ['id' => $id, 'consignmentNo' => $awb, 'statusCode' => 100, 'status' => 'created', 'price' => ['amount' => 9.0, 'currency' => 'MYR'],
            'cod' => isset($json['cod']) ? $json['cod'] : null, 'serviceCode' => $json['serviceCode']]];
        if ($key !== '') {
            $st['idem'][$key] = ['body' => $raw, 'answer' => $answer];
        }
        $out(200, $answer);
    }
    if (preg_match('#^/order/track/([^/]+)$#', $p, $m) && $method === 'GET') {
        foreach ($st['ships'] as $x) {
            if (($x['awb'] ?? '') === $m[1]) {
                $out(200, ['data' => [['consignmentNo' => $m[1], 'statusCode' => $x['code'], 'statusText' => 'Update ' . $x['code'], 'description' => 'Parcel scanned (' . $x['code'] . ')',
                    'location' => 'Petaling Jaya', 'createdAt' => gmdate('Y-m-d\TH:i:s\Z', time() - 900)]], 'page' => 1, 'limit' => 20, 'rowTotal' => 1, 'pageTotal' => 1]);
            }
        }
        $out(200, ['data' => []]);
    }
    if (preg_match('#^/order/([^/]+)/label$#', $p, $m) && $method === 'GET') {
        foreach (explode(',', $m[1]) as $id) {
            if (!isset($st['ships'][$id])) {
                $out(404, ['error' => ['message' => "Order $id not found"]]);
            }
        }
        $keep();
        http_response_code(200);
        header('Content-Type: application/pdf');
        echo $pdf($m[1]);
        exit;
    }
    if (preg_match('#^/order/([^/]+)/cancel$#', $p, $m) && $method === 'POST') {
        $id = $m[1];
        if (!isset($st['ships'][$id])) {
            $out(404, ['error' => ['message' => 'Order not found']]);
        }
        if ($st['ships'][$id]['code'] >= 200) {
            $out(400, ['error' => ['message' => 'Order can no longer be cancelled']]);
        }
        $st['ships'][$id]['code'] = 900;
        $out(200, ['data' => ['id' => $id, 'statusCode' => 900, 'status' => 'cancelled']]);
    }
    if (preg_match('#^/order/([^/]+)$#', $p, $m) && $method === 'GET') {
        $id = $m[1];
        if (!isset($st['ships'][$id])) {
            $out(404, ['error' => ['message' => 'Order not found']]);
        }
        if ($st['ships'][$id]['awb'] === '' && !$st['awb_later']) {
            $st['ships'][$id]['awb'] = 'DVX' . str_pad((string) ++$st['n'], 7, '0', STR_PAD_LEFT) . 'MY';
        }
        $out(200, ['data' => ['id' => $id, 'consignmentNo' => $st['ships'][$id]['awb'] ?: null, 'statusCode' => $st['ships'][$id]['code'], 'status' => 'status ' . $st['ships'][$id]['code']]]);
    }
    // Moving a parcel along, for the checks: POST /dv/v1.0/_move {"id", "code"}; the same for EasyParcel below.
    if ($p === '/_move' && $method === 'POST') {
        $st['ships'][(string) $json['id']]['code'] = (int) $json['code'];
        $out(200, ['ok' => true]);
    }
    $out(404, ['error' => ['message' => 'Not found']]);
}
if ($path === '/_move' && $method === 'POST') {
    // EasyParcel shipments: {"ref": shipment number, "status": code (Open API) or words (API key)}
    $ref = (string) ($json['ref'] ?? '');
    if (isset($st['ships'][$ref])) {
        $st['ships'][$ref]['status'] = $json['status'];
    }
    $out(200, ['ok' => isset($st['ships'][$ref])]);
}
$out(404, ['message' => 'Not found']);
