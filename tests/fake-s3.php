<?php
// A stand-in for S3-compatible storage, for the Backups checks in tests/run.php, which start it
// with PHP's own server:  php -S 127.0.0.1:PORT tests/fake-s3.php  (FAKE_S3_DIR names its folder).
// Path-style, /{bucket}/{key}. Every request's AWS Signature Version 4 is worked out again here from
// what arrived, with the payload's hash, and checked. Set it up with POST /_control {"key", "secret",
// "region", "bucket", "page": keys per list page}, make methods fail with POST /_control/set
// {"fail": ["PUT"]}, and read the objects and requests with GET /_control. Never deploy tests/.

declare(strict_types=1);

$dir = (string) getenv('FAKE_S3_DIR');
if ($dir === '' || PHP_SAPI !== 'cli-server') {
    http_response_code(404);
    exit;
}
@mkdir($dir, 0777, true);
$stateFile = $dir . '/.state.json';
$st = (json_decode((string) @file_get_contents($stateFile), true) ?: []) + ['key' => '', 'secret' => '', 'region' => 'us-east-1', 'bucket' => '', 'page' => 1000, 'fail' => [], 'requests' => []];
$keep = function () use (&$st, $stateFile) {
    file_put_contents($stateFile, json_encode($st), LOCK_EX);
};
$method = $_SERVER['REQUEST_METHOD'];
$rawPath = explode('?', $_SERVER['REQUEST_URI'], 2)[0];
$body = (string) file_get_contents('php://input');
$json = function ($data) {
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
};
$wipe = function (string $d) use (&$wipe) {
    foreach (glob($d . '/{,.}[!.]*', GLOB_BRACE) ?: [] as $f) {
        is_dir($f) ? $wipe($f) : unlink($f);
    }
    @rmdir($d);
};
$objects = function () use ($dir, &$st) {
    $root = $dir . '/objects';
    $out = [];
    if (is_dir($root)) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $f) {
            $out[str_replace('\\', '/', substr($f->getPathname(), strlen($root) + 1))] = ['size' => $f->getSize(), 'time' => $f->getMTime()];
        }
    }
    ksort($out, SORT_STRING);
    return $out;
};

if ($rawPath === '/_control' && $method === 'POST') {
    $in = (array) json_decode($body, true);
    $wipe($dir . '/objects');
    $wipe($dir . '/uploads');
    $st = ['key' => (string) ($in['key'] ?? ''), 'secret' => (string) ($in['secret'] ?? ''), 'region' => (string) ($in['region'] ?? 'us-east-1'),
        'bucket' => (string) ($in['bucket'] ?? ''), 'page' => (int) ($in['page'] ?? 1000), 'fail' => [], 'requests' => []];
    $keep();
    $json(['ok' => true]);
}
if ($rawPath === '/_control/set' && $method === 'POST') {
    foreach ((array) json_decode($body, true) as $k => $v) {
        if (in_array($k, ['fail', 'page'], true)) {
            $st[$k] = $v;
        }
    }
    $keep();
    $json(['ok' => true]);
}
if ($rawPath === '/_control') {
    $json(['objects' => $objects(), 'requests' => $st['requests']]);
}

$xml = function (int $code, string $out) {
    http_response_code($code);
    header('Content-Type: application/xml');
    echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . $out;
    exit;
};
$fail = fn(int $code, string $c, string $m) => $xml($code, '<Error><Code>' . $c . '</Code><Message>' . htmlspecialchars($m, ENT_XML1) . '</Message></Error>');
$H = array_change_key_case(getallheaders(), CASE_LOWER);

// The signature, worked out again from the request as it arrived.
if (!preg_match('#^AWS4-HMAC-SHA256 Credential=([^/]+)/(\d{8})/([^/]+)/s3/aws4_request, ?SignedHeaders=([a-z0-9;-]+), ?Signature=([0-9a-f]{64})$#', $H['authorization'] ?? '', $am)) {
    $fail(403, 'AccessDenied', 'The request is not signed with AWS Signature Version 4');
}
if ($am[1] !== $st['key']) {
    $fail(403, 'InvalidAccessKeyId', 'The AWS Access Key Id you provided does not exist in our records.');
}
if ($am[3] !== $st['region']) {
    $fail(400, 'AuthorizationHeaderMalformed', "the region '$am[3]' is wrong; expecting '{$st['region']}'");
}
$signedNames = explode(';', $am[4]);
foreach (['host', 'x-amz-content-sha256', 'x-amz-date'] as $need) {
    if (!in_array($need, $signedNames, true)) {
        $fail(403, 'AccessDenied', "$need must be signed");
    }
}
$amzDate = (string) ($H['x-amz-date'] ?? '');
$when = DateTime::createFromFormat('Ymd\THis\Z', $amzDate, new DateTimeZone('UTC'));
if (!$when || abs($when->getTimestamp() - time()) > 900 || substr($amzDate, 0, 8) !== $am[2]) {
    $fail(403, 'RequestTimeTooSkewed', 'The difference between the request time and the current time is too large.');
}
$payload = (string) ($H['x-amz-content-sha256'] ?? '');
if ($payload !== hash('sha256', $body)) {
    $fail(400, 'XAmzContentSHA256Mismatch', 'The provided x-amz-content-sha256 header does not match what was computed.');
}
$qs = (string) ($_SERVER['QUERY_STRING'] ?? '');
$pairs = [];
foreach ($qs === '' ? [] : explode('&', $qs) as $p) {
    [$k, $v] = array_pad(explode('=', $p, 2), 2, '');
    $pairs[] = [rawurlencode(rawurldecode($k)), rawurlencode(rawurldecode($v))];
}
sort($pairs);
$canonHeaders = '';
foreach ($signedNames as $h) {
    $canonHeaders .= $h . ':' . trim((string) preg_replace('/\s+/', ' ', (string) ($H[$h] ?? ''))) . "\n";
}
$canonical = "$method\n$rawPath\n" . implode('&', array_map(fn($p) => $p[0] . '=' . $p[1], $pairs)) . "\n$canonHeaders\n$am[4]\n$payload";
$toSign = "AWS4-HMAC-SHA256\n$amzDate\n$am[2]/$am[3]/s3/aws4_request\n" . hash('sha256', $canonical);
$sk = hash_hmac('sha256', $am[2], 'AWS4' . $st['secret'], true);
foreach ([$am[3], 's3', 'aws4_request'] as $part) {
    $sk = hash_hmac('sha256', $part, $sk, true);
}
if (!hash_equals(hash_hmac('sha256', $toSign, $sk), $am[5])) {
    $fail(403, 'SignatureDoesNotMatch', 'The request signature we calculated does not match the signature you provided.');
}

[$bucket, $rawKey] = array_pad(explode('/', substr($rawPath, 1), 2), 2, '');
$bucket = rawurldecode($bucket);
$key = rawurldecode($rawKey);
parse_str($qs, $qq);
$st['requests'][] = ['method' => $method, 'key' => $key, 'query' => array_keys($qq), 'bytes' => strlen($body)];
$st['requests'] = array_slice($st['requests'], -300);
$keep();
if ($bucket !== $st['bucket']) {
    $fail(404, 'NoSuchBucket', 'The specified bucket does not exist');
}
if (in_array($method, (array) $st['fail'], true)) {
    $fail(500, 'InternalError', 'We encountered an internal error. Please try again.');
}
if (str_contains('/' . $key . '/', '/../')) {
    $fail(400, 'InvalidArgument', 'No dots, please');
}
$file = $dir . '/objects/' . $key;
$uploads = $dir . '/uploads';

if ($key === '' && $method === 'GET') {
    if (($qq['list-type'] ?? '') !== '2') {
        $fail(400, 'InvalidArgument', 'List with list-type=2');
    }
    $prefix = (string) ($qq['prefix'] ?? '');
    $all = array_filter($objects(), fn($k) => str_starts_with($k, $prefix), ARRAY_FILTER_USE_KEY);
    $after = isset($qq['continuation-token']) ? base64_decode((string) $qq['continuation-token']) : null;
    if ($after !== null) {
        $all = array_filter($all, fn($k) => strcmp($k, $after) > 0, ARRAY_FILTER_USE_KEY);
    }
    $page = array_slice($all, 0, max(1, (int) $st['page']), true);
    $more = count($all) > count($page);
    $out = '<ListBucketResult><Name>' . htmlspecialchars($bucket, ENT_XML1) . '</Name><Prefix>' . htmlspecialchars($prefix, ENT_XML1) . '</Prefix><KeyCount>' . count($page) . '</KeyCount>';
    foreach ($page as $k => $o) {
        $out .= '<Contents><Key>' . htmlspecialchars((string) $k, ENT_XML1) . '</Key><LastModified>' . gmdate('Y-m-d\TH:i:s.000\Z', $o['time']) . '</LastModified><Size>' . $o['size'] . '</Size></Contents>';
    }
    $out .= '<IsTruncated>' . ($more ? 'true' : 'false') . '</IsTruncated>' . ($more ? '<NextContinuationToken>' . base64_encode((string) array_key_last($page)) . '</NextContinuationToken>' : '');
    $xml(200, $out . '</ListBucketResult>');
}
if ($key === '') {
    $fail(405, 'MethodNotAllowed', 'Not on the bucket');
}
if ($method === 'POST' && array_key_exists('uploads', $qq)) {
    $id = bin2hex(random_bytes(8));
    @mkdir($uploads . '/' . $id, 0777, true);
    file_put_contents($uploads . '/' . $id . '/.key', $key);
    $xml(200, '<InitiateMultipartUploadResult><Bucket>' . htmlspecialchars($bucket, ENT_XML1) . '</Bucket><Key>' . htmlspecialchars($key, ENT_XML1) . '</Key><UploadId>' . $id . '</UploadId></InitiateMultipartUploadResult>');
}
if (isset($qq['uploadId'])) {
    $up = $uploads . '/' . preg_replace('/[^a-f0-9]/', '', (string) $qq['uploadId']);
    if (!is_dir($up) || (string) @file_get_contents($up . '/.key') !== $key) {
        $fail(404, 'NoSuchUpload', 'The specified upload does not exist.');
    }
    if ($method === 'PUT') {
        $n = (int) ($qq['partNumber'] ?? 0);
        if ($n < 1 || $n > 10000) {
            $fail(400, 'InvalidArgument', 'Part number must be an integer between 1 and 10000');
        }
        file_put_contents($up . '/' . $n, $body);
        header('ETag: "' . md5($body) . '"');
        exit;
    }
    if ($method === 'DELETE') {
        $wipe($up);
        http_response_code(204);
        exit;
    }
    preg_match_all('#<Part><PartNumber>(\d+)</PartNumber><ETag>(.*?)</ETag></Part>#', $body, $pm, PREG_SET_ORDER);
    if (!$pm) {
        $fail(400, 'MalformedXML', 'The XML you provided was not well-formed');
    }
    $data = '';
    $last = 0;
    foreach ($pm as [, $n, $etag]) {
        $etag = html_entity_decode($etag, ENT_QUOTES | ENT_XML1);
        if ((int) $n <= $last || !is_file($up . '/' . $n) || $etag !== '"' . md5_file($up . '/' . $n) . '"') {
            $fail(400, 'InvalidPart', 'One or more of the specified parts could not be found or the ETag did not match.');
        }
        $last = (int) $n;
        $data .= file_get_contents($up . '/' . $n);
    }
    @mkdir(dirname($file), 0777, true);
    file_put_contents($file, $data);
    $wipe($up);
    $xml(200, '<CompleteMultipartUploadResult><Key>' . htmlspecialchars($key, ENT_XML1) . '</Key><ETag>"' . md5($data) . '-' . count($pm) . '"</ETag></CompleteMultipartUploadResult>');
}
if ($method === 'PUT') {
    @mkdir(dirname($file), 0777, true);
    file_put_contents($file, $body);
    header('ETag: "' . md5($body) . '"');
    exit;
}
if ($method === 'GET') {
    if (!is_file($file)) {
        $fail(404, 'NoSuchKey', 'The specified key does not exist.');
    }
    header('Content-Type: application/octet-stream');
    header('Content-Length: ' . filesize($file));
    readfile($file);
    exit;
}
if ($method === 'DELETE') {
    @unlink($file);
    http_response_code(204);
    exit;
}
$fail(405, 'MethodNotAllowed', 'The specified method is not allowed against this resource.');
