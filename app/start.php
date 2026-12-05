<?php
// Everything that isn't a published page: the installer, Studio, checkout, payments, the API.

declare(strict_types=1);

// Every answer goes out with its size (Content-Length), held until it is complete. Without one, OpenLiteSpeed 1.9.5
// stalled kept-alive connections on PHP answers over about 8 KB once a few visitors came together. Answers over 2 MB
// (exports) still go out in pieces without a size, so memory stays small; downloads send their own size.
if (!ini_get('zlib.output_compression') && !array_diff(ob_list_handlers(), ['default output handler'])) {
    ob_start(static function (string $out, int $phase): string {
        if (($phase & PHP_OUTPUT_HANDLER_START) && ($phase & PHP_OUTPUT_HANDLER_FINAL) && !($phase & PHP_OUTPUT_HANDLER_CLEAN)
            && !headers_sent() && ($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'HEAD'
            && !in_array(http_response_code(), [204, 304], true) && !preg_grep('/^content-length:/i', headers_list())) {
            header('Content-Length: ' . strlen($out));
        }
        return $out;
    }, 2 << 20);
}

require __DIR__ . '/boot.php';

use Venturi\Router;

$path = path();

if (!INSTALLED) {
    if (!str_starts_with($path, '/install') && !str_starts_with($path, '/assets/')) {
        redirect('install');
    }
    $c = new Venturi\Controllers\Install();
    method() === 'POST' ? $c->save() : $c->show();
    exit;
}

// Plain http:// visitors go on to https:// when the owner turned that on (Settings › System). Only GET and
// HEAD: a form, or a payment service's notification, sent to an http:// address still arrives.
if (in_array(method(), ['GET', 'HEAD'], true) && !is_https() && ($to = Venturi\Publisher::httpsTarget())) {
    $h = (string) preg_replace('/:\d+$/', '', host());
    header('Location: https://' . $h . ($h === $to['host'] && $to['port'] !== 443 ? ':' . $to['port'] : '') . ($_SERVER['REQUEST_URI'] ?? '/'), true, 301);
    exit;
}

require __DIR__ . '/routes.php';
Venturi\Core::boot();
Venturi\Packages::bootModules();
if (str_starts_with($path, '/studio') || str_starts_with($path, '/_v/')) {
    Venturi\Jobs::afterResponse();
}
Router::dispatch(method(), $path);
