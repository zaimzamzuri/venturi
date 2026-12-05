<?php
// A stand-in for the ad platforms' reporting APIs, for the Ad spend checks in tests/run.php and the
// test box:  php -S 127.0.0.1:PORT tests/fake-ads.php   (FAKE_AD_DIR names its folder)
// /meta/v27.0/act_{id}             Meta's ad account (name, currency, timezone_name, account_status)
// /meta/v27.0/act_{id}/insights    insights by campaign and day: level, fields, time_increment=1 and
//                                  time_range checked; pages of "page" rows linked by paging.next (an
//                                  absolute graph.facebook.com address, as Meta sends), one of them empty
// /tiktok/open_api/v1.3/oauth2/access_token/     the auth code traded for a long-term token
// /tiktok/open_api/v1.3/report/integrated/get/   the basic report by campaign and day (Access-Token header)
// Each campaign spends its "spend" every day. A request outside the documented fields, or a range of
// more than 30 days, goes into "problems". POST /_control resets it (with any of the keys below);
// POST /_control/set {"busy": N (N answers of Meta's rate limit, code 17), "page": rows per page,
// "meta_token", "tt_token"}; GET /_control reads it all. Never deploy tests/.

declare(strict_types=1);

$dir = (string) getenv('FAKE_AD_DIR');
if ($dir === '' || PHP_SAPI !== 'cli-server') {
    http_response_code(404);
    exit;
}
@mkdir($dir, 0777, true);
$stateFile = $dir . '/.state.json';
$fresh = ['meta_account' => '1234567890', 'meta_token' => 'meta-token', 'meta_currency' => 'MYR', 'meta_tz' => 'Asia/Kuala_Lumpur',
    'meta_campaigns' => [['id' => '120200000001', 'name' => 'Raya Promo', 'spend' => '45.50', 'impressions' => 4000, 'clicks' => 90],
        ['id' => '120200000002', 'name' => 'Retargeting + Lookalike', 'spend' => '12.25', 'impressions' => 900, 'clicks' => 30]],
    'tt_app' => 'tt-app', 'tt_secret' => 'tt-secret', 'tt_code' => 'tt-code', 'tt_token' => 'tt-token', 'tt_advertiser' => '7001',
    'tt_campaigns' => [['id' => '1790000000000001', 'name' => 'BFCM MY', 'spend' => '14.68', 'impressions' => 1079, 'clicks' => 23]],
    'page' => 3, 'busy' => 0, 'problems' => [], 'calls' => []];
$st = (json_decode((string) @file_get_contents($stateFile), true) ?: []) + $fresh;
$keep = function () use (&$st, $stateFile) {
    file_put_contents($stateFile, json_encode($st, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), LOCK_EX);
};
$method = $_SERVER['REQUEST_METHOD'];
$path = explode('?', $_SERVER['REQUEST_URI'], 2)[0];
$q = $_GET;
$json = json_decode((string) file_get_contents('php://input'), true);
$out = function (int $status, $data) use ($keep) {
    $keep();
    http_response_code($status);
    header('Content-Type: application/json');
    echo json_encode($data, JSON_UNESCAPED_SLASHES);
    exit;
};
$problem = function (string $p) use (&$st) {
    $st['problems'][] = $p;
};
$days = function (string $a, string $b) use ($problem): array {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $a) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $b) || $a > $b) {
        $problem("bad date range $a..$b");
        return [];
    }
    $out = [];
    for ($d = new DateTimeImmutable($a); $d->format('Y-m-d') <= $b; $d = $d->modify('+1 day')) {
        $out[] = $d->format('Y-m-d');
    }
    if (count($out) > 30) {
        $problem('more than 30 days asked at once: ' . count($out));
    }
    return $out;
};

if ($path === '/_control' && $method === 'POST') {
    $st = array_intersect_key((array) $json, $fresh) + $fresh;
    $out(200, ['ok' => true]);
}
if ($path === '/_control/set' && $method === 'POST') {
    foreach ((array) $json as $k => $v) {
        if (array_key_exists($k, $fresh)) {
            $st[$k] = $v;
        }
    }
    $out(200, ['ok' => true]);
}
if ($path === '/_control') {
    $out(200, $st);
}

// ---- Meta ---------------------------------------------------------------------------------------
if (preg_match('#^/meta/v27\.0/act_(\d+)(/insights)?$#', $path, $m) && $method === 'GET') {
    $st['calls'][] = 'meta ' . (($m[2] ?? '') !== '' ? 'insights' : 'account');
    if ($st['busy'] > 0) {
        $st['busy']--;
        $out(400, ['error' => ['message' => '(#17) User request limit reached', 'type' => 'OAuthException', 'code' => 17, 'error_subcode' => 2446079, 'fbtrace_id' => 'x']]);
    }
    if (($q['access_token'] ?? '') !== $st['meta_token']) {
        $out(400, ['error' => ['message' => 'Error validating access token: Session has expired.', 'type' => 'OAuthException', 'code' => 190, 'error_subcode' => 463, 'fbtrace_id' => 'x']]);
    }
    if ($m[1] !== $st['meta_account']) {
        $out(400, ['error' => ['message' => 'Unsupported get request. Object with ID \'act_' . $m[1] . '\' does not exist.', 'type' => 'GraphMethodException', 'code' => 100, 'error_subcode' => 33, 'fbtrace_id' => 'x']]);
    }
    if (($m[2] ?? '') === '') {
        $out(200, ['name' => 'Kedai Ujian Ads', 'currency' => $st['meta_currency'], 'timezone_name' => $st['meta_tz'], 'account_status' => 1, 'id' => 'act_' . $m[1]]);
    }
    if (($q['level'] ?? '') !== 'campaign') {
        $problem('meta: level is not campaign');
    }
    if ((string) ($q['time_increment'] ?? '') !== '1') {
        $problem('meta: time_increment is not 1');
    }
    if (isset($q['date_preset'])) {
        $problem('meta: date_preset sent with time_range');
    }
    $fields = explode(',', (string) ($q['fields'] ?? ''));
    foreach (['campaign_id', 'campaign_name', 'spend', 'account_currency', 'date_start'] as $f) {
        if (!in_array($f, $fields, true)) {
            $problem("meta: field $f not asked for");
        }
    }
    $range = json_decode((string) ($q['time_range'] ?? ''), true);
    $list = [];
    foreach ($days((string) ($range['since'] ?? ''), (string) ($range['until'] ?? '')) as $d) {
        foreach ($st['meta_campaigns'] as $c) {
            $list[] = ['campaign_id' => $c['id'], 'campaign_name' => $c['name'], 'spend' => $c['spend'], 'account_currency' => $st['meta_currency'],
                'impressions' => (string) $c['impressions'], 'clicks' => (string) $c['clicks'], 'date_start' => $d, 'date_stop' => $d];
        }
    }
    // pages of "page" rows; the first page after the first is empty but still links on (Meta may do that)
    $at = (int) ($q['after'] ?? 0);
    $size = max(1, (int) $st['page']);
    $empty = !isset($q['after']) ? false : ($q['empty'] ?? '') === '';
    $chunk = $empty ? [] : array_slice($list, $at, $size);
    $nextAt = $empty ? $at : $at + $size;
    $next = $nextAt < count($list) ? 'https://graph.facebook.com/v27.0/act_' . $m[1] . '/insights?' . http_build_query(array_diff_key($q, ['after' => 1, 'empty' => 1]) + ['after' => $nextAt] + ($empty ? ['empty' => 'done'] : [])) : '';
    $out(200, ['data' => $chunk, 'paging' => ['cursors' => ['before' => 'b', 'after' => 'a']] + ($next !== '' ? ['next' => $next] : [])]);
}

// ---- TikTok ---------------------------------------------------------------------------------------
if ($path === '/tiktok/open_api/v1.3/oauth2/access_token/' && $method === 'POST') {
    $st['calls'][] = 'tiktok token';
    if (($json['app_id'] ?? '') !== $st['tt_app'] || ($json['secret'] ?? '') !== $st['tt_secret']) {
        $out(200, ['code' => 40131, 'message' => 'App ID and secret do not match.', 'request_id' => 'r']);
    }
    if (($json['auth_code'] ?? '') !== $st['tt_code']) {
        $out(200, ['code' => 40110, 'message' => 'Auth code is invalid or expired.', 'request_id' => 'r']);
    }
    $out(200, ['code' => 0, 'message' => 'OK', 'request_id' => 'r', 'data' => ['access_token' => $st['tt_token'], 'advertiser_ids' => [$st['tt_advertiser']], 'scope' => [4]]]);
}
if ($path === '/tiktok/open_api/v1.3/report/integrated/get/' && $method === 'GET') {
    $st['calls'][] = 'tiktok report';
    if (($_SERVER['HTTP_ACCESS_TOKEN'] ?? '') !== $st['tt_token']) {
        $out(200, ['code' => 40105, 'message' => 'Access token is invalid.', 'request_id' => 'r']);
    }
    foreach (['advertiser_id' => $st['tt_advertiser'], 'report_type' => 'BASIC', 'data_level' => 'AUCTION_CAMPAIGN', 'service_type' => 'AUCTION'] as $k => $want) {
        if ((string) ($q[$k] ?? '') !== $want) {
            $problem("tiktok: $k is not $want");
        }
    }
    $dims = json_decode((string) ($q['dimensions'] ?? ''), true);
    $mets = json_decode((string) ($q['metrics'] ?? ''), true);
    if (!is_array($dims) || array_diff(['campaign_id', 'stat_time_day'], $dims)) {
        $problem('tiktok: dimensions are not campaign_id and stat_time_day');
    }
    if (!is_array($mets) || array_diff(['campaign_name', 'spend', 'currency'], $mets)) {
        $problem('tiktok: metrics miss campaign_name, spend or currency');
    }
    $size = (int) ($q['page_size'] ?? 10);
    if ($size < 1 || $size > 1000) {
        $problem('tiktok: page_size out of 1-1000');
    }
    $list = [];
    foreach ($days((string) ($q['start_date'] ?? ''), (string) ($q['end_date'] ?? '')) as $d) {
        foreach ($st['tt_campaigns'] as $c) {
            $list[] = ['dimensions' => ['campaign_id' => $c['id'], 'stat_time_day' => $d . ' 00:00:00'],
                'metrics' => ['campaign_name' => $c['name'], 'spend' => $c['spend'], 'impressions' => (string) $c['impressions'], 'clicks' => (string) $c['clicks'], 'currency' => 'MYR']];
        }
    }
    $size = min($size, max(1, (int) $st['page'])); // smaller pages than asked, to see every page followed
    $page = max(1, (int) ($q['page'] ?? 1));
    $out(200, ['code' => 0, 'message' => 'OK', 'request_id' => 'r', 'data' => ['list' => array_slice($list, ($page - 1) * $size, $size),
        'page_info' => ['page' => $page, 'page_size' => $size, 'total_number' => count($list), 'total_page' => max(1, (int) ceil(count($list) / $size))]]]);
}

$out(404, ['error' => 'no such address in the stand-in: ' . $method . ' ' . $path]);
