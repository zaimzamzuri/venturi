<?php
// A stand-in for LHDN MyInvois, for the Invoices checks in tests/run.php, which start it with PHP's
// own server:  php -S 127.0.0.1:PORT tests/fake-myinvois.php  (FAKE_MI_DIR names its folder).
// It signs clients in, takes submissions and checks every document the way LHDN's SDK describes:
// the hash of the bytes sent, the version-1.1 signature (worked out again here, independently),
// every sum (price × quantity, discounts, tax by category, the totals), the general TIN rules
// and the state codes. Set it up with POST /_control {"client_id", "client_secret", "tin",
// "id_type", "id_value"}; make it answer differently with POST /_control/set {"invalid": [codes
// found invalid after submission], "reject": [codes refused at once], "busy": N (N answers of 503),
// "late": true (cancelling is past 72 hours)}; read what came with GET /_control. Never deploy tests/.

declare(strict_types=1);

$dir = (string) getenv('FAKE_MI_DIR');
if ($dir === '' || PHP_SAPI !== 'cli-server') {
    http_response_code(404);
    exit;
}
@mkdir($dir, 0777, true);
$stateFile = $dir . '/.state.json';
$fresh = ['client_id' => '', 'client_secret' => '', 'tin' => '', 'id_type' => '', 'id_value' => '', 'token' => '', 'logins' => 0, 'invalid' => [], 'reject' => [],
    'busy' => 0, 'late' => false, 'docs' => [], 'subs' => [], 'problems' => [], 'requests' => []];
$st = (json_decode((string) @file_get_contents($stateFile), true) ?: []) + $fresh;
$keep = function () use (&$st, $stateFile) {
    file_put_contents($stateFile, json_encode($st, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), LOCK_EX);
};
$method = $_SERVER['REQUEST_METHOD'];
$path = explode('?', $_SERVER['REQUEST_URI'], 2)[0];
$body = (string) file_get_contents('php://input');
$out = function (int $status, $data) {
    http_response_code($status);
    header('Content-Type: application/json');
    echo json_encode($data, JSON_UNESCAPED_SLASHES);
    exit;
};
$id26 = fn() => strtoupper(substr(str_replace(['+', '/', '='], '', base64_encode(random_bytes(30))), 0, 26));

if ($path === '/_control' && $method === 'POST') {
    $st = array_intersect_key((array) json_decode($body, true), array_flip(['client_id', 'client_secret', 'tin', 'id_type', 'id_value'])) + $fresh;
    $keep();
    $out(200, ['ok' => true]);
}
if ($path === '/_control/set' && $method === 'POST') {
    foreach ((array) json_decode($body, true) as $k => $v) {
        if (in_array($k, ['invalid', 'reject', 'busy', 'late'], true)) {
            $st[$k] = $v;
        }
    }
    $keep();
    $out(200, ['ok' => true]);
}
if ($path === '/_control' && $method === 'GET') {
    $out(200, $st);
}

$st['requests'][] = ['method' => $method, 'path' => $path];
if ($st['busy'] > 0) {
    $st['busy']--;
    $keep();
    $out(503, ['error' => 'Service Unavailable']);
}

if ($path === '/connect/token' && $method === 'POST') {
    parse_str($body, $f);
    if (($_SERVER['CONTENT_TYPE'] ?? '') !== 'application/x-www-form-urlencoded' || ($f['grant_type'] ?? '') !== 'client_credentials') {
        $out(400, ['error' => 'unsupported_grant_type', 'error_description' => 'grant_type must be client_credentials']);
    }
    if (($f['client_id'] ?? '') !== $st['client_id'] || ($f['client_secret'] ?? '') !== $st['client_secret']) {
        $keep();
        $out(400, ['error' => 'invalid_client', 'error_description' => 'Invalid client', 'error_uri' => null]);
    }
    $st['token'] = bin2hex(random_bytes(16));
    $st['logins']++;
    $keep();
    $out(200, ['access_token' => $st['token'], 'token_type' => 'Bearer', 'expires_in' => 3600, 'scope' => 'InvoicingAPI']);
}

if (($_SERVER['HTTP_AUTHORIZATION'] ?? '') !== 'Bearer ' . $st['token'] || $st['token'] === '') {
    $keep();
    $out(401, ['error' => 'Unauthorized']);
}

if (preg_match('#^/api/v1\.0/taxpayer/validate/([A-Z0-9]+)$#', $path, $m) && $method === 'GET') {
    $keep();
    $ok = $m[1] === $st['tin'] && ($_GET['idType'] ?? '') === $st['id_type'] && ($_GET['idValue'] ?? '') === $st['id_value'];
    $ok ? $out(200, []) : $out(404, ['error' => ['code' => 'NotFound', 'message' => 'Taxpayer not found']]);
}

/** Everything LHDN's validators would object to in a document, as a list of sentences. */
function problems(array $doc, string $code): array
{
    $p = [];
    foreach (['_D', '_A', '_B'] as $ns) {
        if (!isset($doc[$ns])) {
            $p[] = "no namespace $ns";
        }
    }
    $inv = $doc['Invoice'][0] ?? [];
    $v = fn(array $node, string ...$keys) => array_reduce($keys, fn($n, $k) => is_array($n) ? ($n[$k][0] ?? null) : null, $node);
    $val = fn($n) => is_array($n) ? ($n['_'] ?? null) : null;
    $num = function ($n, string $what) use (&$p, $val) {
        $x = $val($n);
        if (!is_int($x) && !is_float($x)) {
            $p[] = "$what is not a number";
            return 0;
        }
        return (int) round($x * 100);
    };
    if ($val($v($inv, 'ID')) !== $code) {
        $p[] = 'ID differs from codeNumber';
    }
    if ($val($v($inv, 'IssueDate')) !== gmdate('Y-m-d') || !preg_match('/^\d\d:\d\d:\d\dZ$/', (string) $val($v($inv, 'IssueTime')))) {
        $p[] = 'IssueDate/IssueTime must be now, in UTC';
    }
    $version = $v($inv, 'InvoiceTypeCode')['listVersionID'] ?? '';
    if (!in_array($version, ['1.0', '1.1'], true) || !in_array($val($v($inv, 'InvoiceTypeCode')), ['01', '02', '03', '04'], true)) {
        $p[] = 'bad InvoiceTypeCode';
    }
    if ($version === '1.1') {
        $p = array_merge($p, signatureProblems($doc));
    } elseif (isset($inv['UBLExtensions'])) {
        $p[] = 'a 1.0 document carries a signature';
    }
    foreach (['AccountingSupplierParty', 'AccountingCustomerParty'] as $who) {
        $party = $v($inv, $who, 'Party') ?? [];
        $ids = [];
        foreach ((array) ($party['PartyIdentification'] ?? []) as $pi) {
            $ids[$pi['ID'][0]['schemeID'] ?? ''] = (string) ($pi['ID'][0]['_'] ?? '');
        }
        foreach (['TIN', 'SST', 'TTX'] as $k) {
            if (($ids[$k] ?? '') === '') {
                $p[] = "$who has no $k";
            }
        }
        if (!array_intersect(array_keys($ids), ['BRN', 'NRIC', 'PASSPORT', 'ARMY'])) {
            $p[] = "$who has no registration or ID";
        }
        $state = (string) $val($v($party, 'PostalAddress', 'CountrySubentityCode'));
        if (!preg_match('/^(0[1-9]|1[0-7])$/', $state)) {
            $p[] = "$who state code $state";
        }
        $phone = (string) $val($v($party, 'Contact', 'Telephone'));
        if ($phone !== 'NA' && !preg_match('/^\+\d{7,19}$/', $phone)) {
            $p[] = "$who phone $phone";
        }
        if ($val($v($party, 'PartyLegalEntity', 'RegistrationName')) === null) {
            $p[] = "$who has no name";
        }
        if ($who === 'AccountingSupplierParty' && !preg_match('/^\d{5}$/', (string) $val($v($party, 'IndustryClassificationCode')))) {
            $p[] = 'supplier MSIC';
        }
        if ($who === 'AccountingCustomerParty') {
            $classes = array_map(fn($l) => $l['Item'][0]['CommodityClassification'][0]['ItemClassificationCode'][0]['_'] ?? '', (array) ($inv['InvoiceLine'] ?? []));
            $consolidated = $classes && !array_diff($classes, ['004']);
            if (($ids['TIN'] ?? '') === 'EI00000000010' && in_array($ids['BRN'] ?? $ids['NRIC'] ?? '', ['NA'], true) && !$consolidated) {
                $p[] = 'ERR236 general public TIN with NA only on a consolidated e-invoice';
            }
            if ($state === '17' && !$consolidated) {
                $p[] = 'CV317 state 17 outside a consolidated e-invoice';
            }
        }
    }
    // The sums (SDK, "mathematical mappings"), to the sen.
    $lines = 0;
    $cats = [];
    foreach ((array) ($inv['InvoiceLine'] ?? []) as $i => $l) {
        $qty = $val($v($l, 'InvoicedQuantity'));
        $price = $num($v($l, 'Price', 'PriceAmount'), "line $i price");
        $sub = $num($v($l, 'ItemPriceExtension', 'Amount'), "line $i subtotal");
        $ext = $num($v($l, 'LineExtensionAmount'), "line $i amount");
        if (!is_int($qty) || $qty < 1 || $price * $qty !== $sub) {
            $p[] = "line $i: price × quantity isn't the subtotal";
        }
        $off = 0;
        foreach ((array) ($l['AllowanceCharge'] ?? []) as $ac) {
            $off += ($ac['ChargeIndicator'][0]['_'] ?? true) === false ? $num($v($ac, 'Amount'), "line $i discount") : -$num($v($ac, 'Amount'), "line $i charge");
        }
        if ($sub - $off !== $ext) {
            $p[] = "line $i: subtotal − discount isn't the line amount";
        }
        $lt = 0;
        $taxable = 0;
        foreach ((array) ($l['TaxTotal'][0]['TaxSubtotal'] ?? []) as $ts) {
            $t = $num($v($ts, 'TaxAmount'), "line $i tax");
            $b = $num($v($ts, 'TaxableAmount'), "line $i taxable");
            $type = (string) $val($v($ts, 'TaxCategory', 'ID'));
            if (!in_array($type, ['01', '02', '03', '04', '05', '06', 'E'], true)) {
                $p[] = "line $i tax type $type";
            }
            if ($type === '06' && $t !== 0) {
                $p[] = "line $i: tax under 'not applicable'";
            }
            $lt += $t;
            $taxable += $b;
            $cats[$type] = [($cats[$type][0] ?? 0) + $b, ($cats[$type][1] ?? 0) + $t];
        }
        if ($taxable !== $ext) {
            $p[] = "line $i: taxable amounts don't add up to the line amount";
        }
        if ($num($v($l, 'TaxTotal', 'TaxAmount'), "line $i tax total") !== $lt) {
            $p[] = "line $i: tax total isn't the sum of its parts";
        }
        if ((string) $val($v($l, 'Item', 'CommodityClassification', 'ItemClassificationCode')) === '' || (string) $val($v($l, 'Item', 'Description')) === '') {
            $p[] = "line $i: classification or description missing";
        }
        $lines += $ext;
    }
    $tot = $v($inv, 'LegalMonetaryTotal') ?? [];
    $taxTotal = $num($v($inv, 'TaxTotal', 'TaxAmount'), 'tax total');
    $subs = 0;
    $inv_cats = [];
    foreach ((array) ($inv['TaxTotal'][0]['TaxSubtotal'] ?? []) as $ts) {
        $type = (string) $val($v($ts, 'TaxCategory', 'ID'));
        $inv_cats[$type] = [($inv_cats[$type][0] ?? 0) + $num($v($ts, 'TaxableAmount'), 'taxable'), ($inv_cats[$type][1] ?? 0) + $num($v($ts, 'TaxAmount'), 'tax')];
        $subs += $num($v($ts, 'TaxAmount'), 'tax');
    }
    ksort($cats);
    ksort($inv_cats);
    if ($subs !== $taxTotal) {
        $p[] = "the tax total isn't the sum of its parts";
    }
    if ($cats !== $inv_cats) {
        $p[] = "the tax by category doesn't match the lines' (" . json_encode($cats) . ' vs ' . json_encode($inv_cats) . ')';
    }
    $le = $num($v($tot, 'LineExtensionAmount'), 'LineExtensionAmount');
    $ex = $num($v($tot, 'TaxExclusiveAmount'), 'TaxExclusiveAmount');
    $in = $num($v($tot, 'TaxInclusiveAmount'), 'TaxInclusiveAmount');
    $pay = $num($v($tot, 'PayableAmount'), 'PayableAmount');
    if ($le !== $lines || $ex !== $le || $in !== $ex + $taxTotal || $pay !== $in) {
        $p[] = "the totals don't add up ($lines lines, $le, $ex, $in, $pay, tax $taxTotal)";
    }
    if ($val($v($inv, 'InvoiceTypeCode')) === '04' && ($v($inv, 'BillingReference', 'InvoiceDocumentReference') ?? null) === null) {
        $p[] = 'a refund note must point at the original';
    }
    return $p;
}

/** The version-1.1 signature checked from scratch: the document digest and RSA signature, the certificate's and the signed properties' digests. */
function signatureProblems(array $doc): array
{
    $sig = $doc['Invoice'][0]['UBLExtensions'][0]['UBLExtension'][0]['ExtensionContent'][0]['UBLDocumentSignatures'][0]['SignatureInformation'][0]['Signature'][0] ?? null;
    if (!$sig || !isset($doc['Invoice'][0]['Signature'])) {
        return ['a 1.1 document without its signature'];
    }
    $plain = $doc;
    unset($plain['Invoice'][0]['UBLExtensions'], $plain['Invoice'][0]['Signature']);
    ini_set('serialize_precision', '-1');
    $min = json_encode($plain, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    $b64 = (string) ($sig['KeyInfo'][0]['X509Data'][0]['X509Certificate'][0]['_'] ?? '');
    $cert = openssl_x509_read("-----BEGIN CERTIFICATE-----\n" . chunk_split($b64, 64, "\n") . "-----END CERTIFICATE-----\n");
    $p = [];
    if (!$cert || openssl_verify($min, base64_decode((string) ($sig['SignatureValue'][0]['_'] ?? '')), $cert, OPENSSL_ALGO_SHA256) !== 1) {
        $p[] = 'DS: the signature does not verify';
    }
    $refs = $sig['SignedInfo'][0]['Reference'] ?? [];
    $props = $sig['Object'][0]['QualifyingProperties'][0] ?? [];
    if (($refs[1]['DigestValue'][0]['_'] ?? '') !== base64_encode(hash('sha256', $min, true))) {
        $p[] = 'DS322: the document digest differs';
    }
    if (($refs[0]['DigestValue'][0]['_'] ?? '') !== base64_encode(hash('sha256', json_encode($props, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), true))) {
        $p[] = 'the signed properties digest differs';
    }
    $certDigest = $props['SignedProperties'][0]['SignedSignatureProperties'][0]['SigningCertificate'][0]['Cert'][0]['CertDigest'][0]['DigestValue'][0]['_'] ?? '';
    if ($certDigest !== base64_encode(hash('sha256', base64_decode($b64), true))) {
        $p[] = 'the certificate digest differs';
    }
    return $p;
}

if ($path === '/api/v1.0/documentsubmissions/' && $method === 'POST') {
    $in = json_decode($body, true);
    $docs = (array) ($in['documents'] ?? []);
    if (!$docs || count($docs) > 100) {
        $out(400, ['error' => ['code' => 'BadStructure', 'message' => 'Between 1 and 100 documents']]);
    }
    $sub = $id26();
    $accepted = $rejected = [];
    foreach ($docs as $d) {
        $code = (string) ($d['codeNumber'] ?? '');
        $raw = base64_decode((string) ($d['document'] ?? ''), true);
        $problems = [];
        if ($raw === false || hash('sha256', $raw) !== ($d['documentHash'] ?? '')) {
            $problems[] = 'documentHash is not the SHA-256 of the document';
        }
        $doc = json_decode((string) $raw, true);
        $problems = array_merge($problems, is_array($doc) ? problems($doc, $code) : ['not JSON']);
        if (in_array($code, (array) $st['reject'], true)) {
            $problems[] = 'refused on purpose';
        }
        $st['problems'][$code] = $problems;
        if ($problems) {
            $rejected[] = ['invoiceCodeNumber' => $code, 'error' => ['propertyName' => null, 'propertyPath' => null, 'errorCode' => 'CV000', 'error' => 'Validation failed',
                'innerError' => array_map(fn($x) => ['errorCode' => 'CV001', 'error' => $x, 'propertyPath' => null, 'innerError' => null], $problems)]];
            continue;
        }
        $uuid = $id26();
        $invalid = in_array($code, (array) $st['invalid'], true);
        $st['docs'][$uuid] = ['code' => $code, 'sub' => $sub, 'status' => $invalid ? 'Invalid' : 'Valid', 'longId' => $invalid ? '' : $id26() . $id26(),
            'type' => $doc['Invoice'][0]['InvoiceTypeCode'][0]['_'] ?? '', 'version' => $doc['Invoice'][0]['InvoiceTypeCode'][0]['listVersionID'] ?? '', 'doc' => $doc];
        $st['subs'][$sub][] = $uuid;
        $accepted[] = ['uuid' => $uuid, 'invoiceCodeNumber' => $code];
    }
    $keep();
    $out(202, ['submissionUID' => $sub, 'acceptedDocuments' => $accepted, 'rejectedDocuments' => $rejected]);
}

if (preg_match('#^/api/v1\.0/documentsubmissions/([A-Z0-9]+)$#', $path, $m) && $method === 'GET') {
    $keep();
    if (!isset($st['subs'][$m[1]])) {
        $out(404, ['error' => ['code' => 'NotFound', 'message' => 'No such submission']]);
    }
    $sum = array_map(fn($u) => ['uuid' => $u, 'submissionUid' => $m[1], 'longId' => $st['docs'][$u]['longId'], 'internalId' => $st['docs'][$u]['code'], 'status' => $st['docs'][$u]['status']], $st['subs'][$m[1]]);
    $out(200, ['submissionUid' => $m[1], 'documentCount' => count($sum), 'overallStatus' => 'Valid', 'documentSummary' => $sum]);
}

if (preg_match('#^/api/v1\.0/documents/([A-Z0-9]+)/details$#', $path, $m) && $method === 'GET') {
    $keep();
    $d = $st['docs'][$m[1]] ?? null;
    if (!$d) {
        $out(404, ['error' => ['code' => 'NotFound']]);
    }
    $steps = $d['status'] === 'Invalid' ? [['name' => 'Step03-Taxpayer Validator', 'status' => 'Invalid', 'error' => ['errorCode' => 'ERR209', 'error' => 'The buyer TIN does not match the ID given']]] : [];
    $out(200, ['uuid' => $m[1], 'status' => $d['status'], 'longId' => $d['longId'], 'validationResults' => ['status' => $d['status'], 'validationSteps' => $steps]]);
}

if (preg_match('#^/api/v1\.0/documents/state/([A-Z0-9]+)/state$#', $path, $m) && $method === 'PUT') {
    $in = (array) json_decode($body, true);
    if (!isset($st['docs'][$m[1]])) {
        $keep();
        $out(404, ['error' => ['code' => 'NotFound']]);
    }
    if ($st['late']) {
        $keep();
        $out(400, ['error' => ['code' => 'OperationPeriodOver', 'message' => 'The time to cancel is over']]);
    }
    if (($in['status'] ?? '') !== 'cancelled' || trim((string) ($in['reason'] ?? '')) === '') {
        $keep();
        $out(400, ['error' => ['code' => 'BadArgument', 'message' => 'status and reason']]);
    }
    $st['docs'][$m[1]]['status'] = 'Cancelled';
    $keep();
    $out(200, ['uuid' => $m[1], 'status' => 'Cancelled']);
}

$keep();
$out(404, ['error' => ['code' => 'NotFound', 'message' => $method . ' ' . $path]]);
