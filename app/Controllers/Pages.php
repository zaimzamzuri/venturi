<?php
// Buyer pages that public/index.php could not answer from a ready-made file:
//  - thank-you pages (they show the buyer's own order, so they are made fresh each time),
//  - a live page whose file isn't written yet (the publish job is still on its way),
//  - pages of a paused flow (a friendly "short break" page, not an error),
//  - the store's home address, and a not-found page in the store's own look.

declare(strict_types=1);

namespace Venturi\Controllers;

use Venturi\Db;
use Venturi\Flow;
use Venturi\Lang;
use Venturi\Members;
use Venturi\Orders;
use Venturi\Publisher;
use Venturi\Subscriptions;

final class Pages
{
    /**
     * A font of ours for another site's frame on a shop's page: a payment service's card fields, so they
     * look like the rest of the order form. Browsers want a file for that to say other sites may load it.
     */
    public function font(string $name): void
    {
        $file = ROOT . '/public/assets/fonts/' . $name . '.woff2';
        if (!preg_match('/^[a-z]+(-[a-z]+)*$/', $name) || !is_file($file)) {
            abort(404);
        }
        header('Content-Type: font/woff2');
        header('Access-Control-Allow-Origin: *');
        header('Cache-Control: public, max-age=31536000, immutable'); // its address carries ?v= and changes with it
        header('X-Content-Type-Options: nosniff');
        readfile($file);
        exit;
    }

    public function serve(string $path): void
    {
        [$store, $slug] = self::resolve($path);
        if ($store === null) {
            $path === '/' ? redirect('studio') : abort(404);
        }
        if ($slug === '') {
            $home = trim((string) ($store['settings']['home'] ?? ''));
            if ($home === '') {
                // The main address with no home page chosen: the owner goes to Studio, anyone else sees a quiet page.
                if (!($store['domain'] ?? '') && trim($path, '/') === '') {
                    redirect('studio');
                }
                self::notice($store, '', 404, 'Page not found', 'This page doesn\'t exist, or it moved.');
            }
            $slug = $home;
        }

        $step = Db::one("SELECT s.*, f.status flow_status FROM steps s JOIN flows f ON f.id = s.flow_id
            WHERE s.store_id = ? AND s.slug = ? AND s.deleted_at IS NULL AND f.deleted_at IS NULL", [$store['id'], $slug]);
        if (!$step) {
            self::notice($store, $slug, 404, 'Page not found', 'This page doesn\'t exist, or it moved.');
        }
        if ($step['flow_status'] !== 'live') {
            self::notice($store, $slug, 503, 'This page is taking a short break', 'Please come back a little later.');
        }
        $variant = self::pick($step);
        if (!$variant) {
            self::notice($store, $slug, 503, 'This page is taking a short break', 'Please come back a little later.');
        }
        // Members only: a buyer of one of its products, signed in (else to the sign-in page, and back here after).
        $members = Members::isMembersPage($step);
        if ($members) {
            $rule = Members::rule($step);
            $c = Members::current((int) $store['id']);
            if (!$c) {
                header('Cache-Control: no-store, private');
                header('Location: ' . Members::accountUrl($store, Publisher::path($store, $step['slug'])), true, 303);
                exit;
            }
            $a = Members::access((int) $c['id'], $rule['products'], $rule['drip']);
            if (!$a['ok']) {
                $a['since'] !== null
                    ? self::notice($store, $slug, 403, 'Members only', sprintf(Lang::t('This page opens on %s.', $store), Subscriptions::date(gmdate('Y-m-d H:i:s', (int) $a['opens']), $store)))
                    : self::notice($store, $slug, 403, 'Members only', 'This page is for members. Sign in with the email you used to buy.', Members::accountUrl($store, Publisher::path($store, $step['slug'])));
            }
        }

        $order = null;
        if ($step['kind'] === 'thankyou' || !empty(Flow::KINDS[$step['kind']][3])) {
            $order = self::buyerOrder((int) $store['id']);
        }
        $ctx = Publisher::context($step, $variant, false, $order, $store);
        [$html, $csp] = Publisher::html(json_col($variant['published_doc']), $ctx);
        self::track((int) $step['id'], (int) $variant['id']);

        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-store, private');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Content-Security-Policy: ' . $csp);
        if ($order !== null || $members || !empty(json_col($variant['published_doc'])['meta']['noindex'])) {
            header('X-Robots-Tag: noindex');
        }
        if (method() !== 'HEAD') {
            echo $html;
        }
        exit;
    }

    /** Which store and page an address means: by the store's own domain, by its path prefix, or the main store. */
    public static function resolve(string $path): array
    {
        $path = trim($path, '/');
        $first = explode('/', $path, 2)[0];
        $host = strtolower((string) preg_replace('/:\d+$/', '', (string) ($_SERVER['HTTP_HOST'] ?? '')));
        $stores = Db::all('SELECT id, domain, prefix FROM stores WHERE deleted_at IS NULL ORDER BY id');
        $id = null;
        $slug = $path;
        foreach ($stores as $s) {
            if ($s['domain'] && strtolower($s['domain']) === $host) {
                $id = (int) $s['id'];
                break;
            }
        }
        if ($id === null) {
            foreach ($stores as $s) {
                if ($s['prefix'] !== '' && $s['prefix'] === $first) {
                    $id = (int) $s['id'];
                    $slug = trim(substr($path, strlen($first)), '/');
                    break;
                }
            }
        }
        if ($id === null) {
            foreach ($stores as $s) {
                if ($s['prefix'] === '') {
                    $id = (int) $s['id'];
                    break;
                }
            }
        }
        return [$id !== null ? Publisher::loadStore($id) : null, $slug];
    }

    /** The variant this visitor sees: the one they saw before, or a weighted pick (kept in a cookie). */
    private static function pick(array $step): ?array
    {
        $variants = Db::all('SELECT * FROM variants WHERE step_id = ? AND active = 1 AND published_doc IS NOT NULL ORDER BY id', [$step['id']]);
        if (!$variants) {
            return null;
        }
        if (count($variants) === 1) {
            return $variants[0];
        }
        $key = '_vv' . $step['id'];
        $had = (int) ($_COOKIE[$key] ?? 0);
        foreach ($variants as $v) {
            if ((int) $v['id'] === $had) {
                return $v;
            }
        }
        $pick = random_int(1, max(1, array_sum(array_map(fn($v) => max(1, (int) $v['weight']), $variants))));
        $chosen = $variants[0];
        foreach ($variants as $v) {
            $pick -= max(1, (int) $v['weight']);
            if ($pick <= 0) {
                $chosen = $v;
                break;
            }
        }
        self::cookie($key, (string) $chosen['id'], 30);
        return $chosen;
    }

    /** The buyer's latest order on this device (set at checkout), or one named by its secret token. */
    private static function buyerOrder(int $storeId): ?array
    {
        $token = (string) ($_GET['o'] ?? '') ?: (string) ($_COOKIE['_vo'] ?? '');
        if (!preg_match('/^[A-Za-z0-9_-]{43}$/', $token)) {
            return null;
        }
        $o = Db::one('SELECT * FROM orders WHERE token = ? AND store_id = ?', [$token, $storeId]);
        return $o ? Orders::view($o) : null;
    }

    /** Count the visit, the same way public/index.php does for ready-made pages. */
    private static function track(int $stepId, int $variantId): void
    {
        $vid = (string) ($_COOKIE['_vt'] ?? '');
        $new = !preg_match('/^[a-f0-9]{16}$/', $vid);
        if ($new) {
            $vid = bin2hex(random_bytes(8));
            self::cookie('_vt', $vid, 395);
        }
        if (method() === 'GET' && !preg_match('/bot|crawl|spider|slurp|facebookexternalhit|preview|monitor/i', (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''))) {
            @file_put_contents(STORAGE . '/visits/' . gmdate('YmdH') . '.log',
                time() . "\t" . $stepId . "\t" . $variantId . "\t" . $vid . "\t" . ($new ? 1 : 0) . "\n", FILE_APPEND | LOCK_EX);
        }
    }

    private static function cookie(string $name, string $value, int $days): void
    {
        setcookie($name, $value, ['expires' => time() + $days * 86400, 'path' => base_path() . '/', 'secure' => is_https(),
            'httponly' => true, 'samesite' => 'Lax']);
    }

    /** A quiet page in the store's own look (paused flow, page not found). */
    /** A short page in the store's look: not found, a short break, members only (with $signIn: a Sign in button to that address). */
    private static function notice(array $store, string $slug, int $status, string $title, string $text, string $signIn = ''): never
    {
        $doc = ['blocks' => [['t' => 'hero', 'id' => 'n', 'tone' => 'plain', 'anchor' => '',
            'd' => ['eyebrow' => $store['name'], 'heading' => Lang::t($title, $store), 'text' => Lang::t($text, $store), 'layout' => 'center',
                'button' => $signIn !== '' ? Lang::t('Sign in', $store) : '', 'to' => 'next']]],
            'meta' => ['title' => Lang::t($title, $store), 'noindex' => true]];
        $step = ['id' => 0, 'kind' => 'notice', 'slug' => $slug, 'name' => $title, 'store_id' => $store['id'], 'flow_id' => 0, 'settings' => '{}'];
        $ctx = ['store' => $store, 'step' => $step, 'variant_id' => 0, 'flow_steps' => [], 'urls' => [], 'next_url' => $signIn !== '' ? $signIn : '#', 'products' => [],
            'gateways' => [], 'preview' => true, 'order' => null];
        [$html, $csp] = Publisher::html($doc, $ctx);
        http_response_code($status);
        if ($status === 503) {
            header('Retry-After: 3600');
        }
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-store');
        header('X-Robots-Tag: noindex');
        header('Content-Security-Policy: ' . $csp);
        echo $html;
        exit;
    }
}
