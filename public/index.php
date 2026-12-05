<?php
// Every request comes here. A published page is answered right away from its ready-made file
// (storage/cache/pages), using only the small map in storage/cache/routes.php: no database,
// no session, no framework. That is why landing pages stay fast when an ad sends a crowd.
// Everything else (Studio, checkout, payments, API) goes on to app/start.php.

declare(strict_types=1);

$root = dirname(__DIR__);
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
// Many hosts announce their PHP version on every answer (expose_php); nobody needs to know it.
header_remove('X-Powered-By');

if (($method === 'GET' || $method === 'HEAD') && is_file($root . '/storage/cache/routes.php')) {
    $map = require $root . '/storage/cache/routes.php';
    // Just published from the worker? PHP's code cache may still hold the old map: reload it.
    $stamp = @file_get_contents($root . '/storage/cache/routes.stamp');
    if ($stamp !== false && $stamp !== ($map['stamp'] ?? '') && function_exists('opcache_invalidate')) {
        opcache_invalidate($root . '/storage/cache/routes.php', true);
        $map = require $root . '/storage/cache/routes.php';
    }
    // Plain http:// visitors go on to https:// when the owner turned that on (Settings › System). Only GET
    // and HEAD come here: a form, or a payment service's notification, sent to an http:// address still arrives.
    if (!empty($map['to_https']) && !((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (!empty($map['proxy']) && strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https'))) {
        $h = strtolower((string) preg_replace('/:\d+$/', '', (string) ($_SERVER['HTTP_HOST'] ?? '')));
        if (preg_match('/^[a-z0-9.\-]+$/', $h)) {
            $port = $h === $map['to_https']['host'] && $map['to_https']['port'] !== 443 ? ':' . $map['to_https']['port'] : '';
            header('Location: https://' . $h . $port . ($_SERVER['REQUEST_URI'] ?? '/'), true, 301);
            exit;
        }
    }
    $path = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH));
    if ($map['base'] !== '' && str_starts_with($path, $map['base'])) {
        $path = substr($path, strlen($map['base']));
    }
    $path = trim($path, '/');
    $first = explode('/', $path, 2)[0];
    if (!isset($map['reserved'][$first])) {
        $host = strtolower(preg_replace('/:\d+$/', '', (string) ($_SERVER['HTTP_HOST'] ?? '')));
        $store = $map['hosts'][$host] ?? null;
        $slug = $path;
        if ($store === null) {
            if (isset($map['prefixes'][$first])) {
                $store = $map['prefixes'][$first];
                $slug = trim(substr($path, strlen($first)), '/');
            } else {
                $store = $map['root'];
            }
        }
        $page = $store !== null ? ($map['pages'][$store . '/' . $slug] ?? null) : null;
        if ($page !== null && empty($page['dynamic'])) {
            $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($map['https'] ?? false);
            $cookie = fn(string $name, string $value, int $days) => setcookie($name, $value, [
                'expires' => time() + $days * 86400, 'path' => $map['base'] . '/', 'secure' => $https,
                'httponly' => true, 'samesite' => 'Lax',
            ]);

            // The variant (split tests keep each visitor on the one they first saw).
            $variants = $page['variants'];
            $chosen = $variants[0];
            if (count($variants) > 1) {
                $vkey = '_vv' . $page['step'];
                $had = (int) ($_COOKIE[$vkey] ?? 0);
                $chosen = null;
                foreach ($variants as $v) {
                    if ($v['id'] === $had) {
                        $chosen = $v;
                    }
                }
                if ($chosen === null) {
                    $pick = random_int(1, max(1, array_sum(array_column($variants, 'weight'))));
                    foreach ($variants as $v) {
                        $pick -= $v['weight'];
                        if ($pick <= 0) {
                            $chosen = $v;
                            break;
                        }
                    }
                    $chosen ??= $variants[0];
                    $cookie($vkey, (string) $chosen['id'], 30);
                }
            }

            // The visitor: a random id in a first-party cookie, for unique counts and ad attribution.
            $vid = (string) ($_COOKIE['_vt'] ?? '');
            $new = !preg_match('/^[a-f0-9]{16}$/', $vid);
            if ($new) {
                $vid = bin2hex(random_bytes(8));
                $cookie('_vt', $vid, 395);
            }
            // Where they came from: kept from the first visit, and replaced when they come back through another
            // campaign link, so the last ad they clicked gets the sale. An ad click id is kept whenever one arrives.
            $q = $_GET;
            $tag = fn(string $k, int $n) => is_string($q[$k] ?? null) ? substr($q[$k], 0, $n) : '';
            if ($new || !isset($_COOKIE['_vta']) || $tag('utm_source', 80) !== '' || $tag('utm_campaign', 120) !== '' || $tag('utm_id', 80) !== '') {
                $touch = array_filter([
                    'src' => $tag('utm_source', 80), 'med' => $tag('utm_medium', 80), 'cmp' => $tag('utm_campaign', 120), 'cid' => $tag('utm_id', 80),
                    'cnt' => $tag('utm_content', 120), 'trm' => $tag('utm_term', 80), 'ref' => substr((string) ($_SERVER['HTTP_REFERER'] ?? ''), 0, 200),
                    'lp' => $slug, 't' => time(),
                ], fn($v) => $v !== '');
                $cookie('_vta', rtrim(strtr(base64_encode((string) json_encode($touch)), '+/', '-_'), '='), 90);
            }
            foreach (['fbclid' => '_vfb', 'ttclid' => '_vtt', 'gclid' => '_vgc'] as $param => $name) {
                $id = (string) ($q[$param] ?? '');
                if ($id !== '' && strlen($id) < 500 && preg_match('/^[\w\-.]+$/', $id)) {
                    $cookie($name, $param === 'fbclid' ? 'fb.1.' . (int) (microtime(true) * 1000) . '.' . $id : $id, 90);
                }
            }

            $human = !preg_match('/bot|crawl|spider|slurp|facebookexternalhit|preview|monitor/i', (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
            if ($method === 'GET' && $human) {
                @file_put_contents($root . '/storage/visits/' . gmdate('YmdH') . '.log',
                    time() . "\t" . $page['step'] . "\t" . $chosen['id'] . "\t" . $vid . "\t" . ($new ? 1 : 0) . "\n", FILE_APPEND | LOCK_EX);
            }
            // An affiliate's link (?ref=their-code), while the Affiliates module is on: remember who sent this visitor,
            // for as many days as the store says, and count the click. The module writes the codes to this file.
            if ($q && $human && is_file($root . '/storage/cache/affiliates.php')) {
                $aff = require $root . '/storage/cache/affiliates.php';
                $rule = $aff['stores'][$store] ?? null;
                $code = $rule ? strtolower(trim((string) ($q[$rule['param']] ?? ''))) : '';
                $affId = $code !== '' ? ($aff['codes'][$store . '/' . $code] ?? null) : null;
                if ($affId !== null) {
                    $had = explode('.', (string) ($_COOKIE['_vaf'] ?? ''));
                    // First link wins: keep the cookie of another affiliate whose days aren't over.
                    $keep = $rule['first'] && count($had) === 2 && (int) $had[0] !== $affId && (int) $had[1] > time() - $rule['days'] * 86400;
                    if (!$keep) {
                        $cookie('_vaf', $affId . '.' . time(), $rule['days']);
                    }
                    if ($method === 'GET') {
                        @file_put_contents($root . '/storage/visits/' . gmdate('YmdH') . '.aff',
                            time() . "\t" . $affId . "\t" . $vid . "\t" . ((int) $had[0] !== $affId && !$keep ? 1 : 0) . "\n", FILE_APPEND | LOCK_EX);
                    }
                }
            }

            header('Content-Type: text/html; charset=utf-8');
            header('Cache-Control: no-cache');
            header('X-Content-Type-Options: nosniff');
            header('Referrer-Policy: strict-origin-when-cross-origin');
            header('Content-Security-Policy: ' . $chosen['csp']);
            if (!empty($page['noindex'])) {
                header('X-Robots-Tag: noindex');
            }
            // The page's size, sent up front. Without one, OpenLiteSpeed 1.9.5 stalled kept-alive connections on PHP
            // answers over about 8 KB once a few visitors came together. Not when PHP compresses (the size would be wrong).
            // Size and page come from one open file: a Publish swapping the file in between can't make them differ.
            $fh = fopen($root . '/storage/cache/pages/' . $chosen['file'], 'rb');
            if ($fh && !ini_get('zlib.output_compression') && !array_diff(ob_list_handlers(), ['default output handler'])) {
                header('Content-Length: ' . fstat($fh)['size']);
            }
            if ($fh && $method === 'GET') {
                fpassthru($fh);
            }
            exit;
        }
    }
}

require $root . '/app/start.php';
