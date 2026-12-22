<?php
// Publishing: every page of a live flow is written once as a finished HTML file, plus a small map
// (storage/cache/routes.php) of address => file. public/index.php answers from those alone, so a
// page under an ad campaign never waits for PHP code or the database. Pages that change per buyer
// (thank-you pages) are marked dynamic and made fresh each time.
//
// Links inside pages are paths ("/glow/serum-order"), so a store works on the main address, under
// a path prefix, or on its own domain pointed at this server.

declare(strict_types=1);

namespace Venturi;

final class Publisher
{
    /**
     * Until Archivo arrives, text is drawn in the phone's Arial (computers, iPhones) or Roboto (Android), scaled so
     * each weight is as wide as Archivo at that weight: lines wrap the same and nothing jumps when it swaps in.
     * Archivo grows wider as it gets bolder, so each range of weights the pages use has its own size, and its
     * figures are wider than Arial's, so 0-9 get their own size too (prices then take the same room).
     * Measured on shop text in English and Malay: [weights, Arial %, Roboto %, Arial 0-9 %, Roboto 0-9 %], with
     * the Archivo weight each was matched to. From 575 up the bold Arial and Roboto are used.
     */
    private const FALLBACK_FACES = [
        ['100 449', 98.24, 98.08, 101.29, 100.06],   // 400: body text
        ['450 574', 99.93, 99.76, 102.38, 101.14],   // 500
        ['575 624', 95.30, 101.23, 103.53, 100.36],  // 600
        ['625 674', 96.91, 102.95, 105.33, 102.10],  // 650: form labels, buttons
        ['675 709', 98.49, 104.63, 107.13, 103.85],  // 700
        ['710 739', 99.42, 105.61, 108.19, 104.88],  // 720: bold words in text
        ['740 764', 100.86, 107.14, 109.81, 106.44], // 750
        ['765 789', 102.30, 108.67, 111.43, 108.01], // 780: headings
        ['790 809', 103.28, 109.71, 112.40, 108.95], // 800
        ['810 900', 104.60, 111.12, 113.94, 110.45], // 820: prices
    ];

    /** Headings and prices drawn Narrow (88%) or Wide (112%), matched to Archivo 780 and 820 at that width. */
    private const FALLBACK_STRETCH = [
        'narrow' => ['50% 99%', [['100 799', 91.77, 97.48, 99.45, 96.40], ['800 900', 93.66, 99.49, 101.54, 98.43]]],
        'wide'   => ['101% 200%', [['100 799', 114.68, 121.82, 124.43, 120.61], ['800 900', 116.72, 123.99, 126.55, 122.67]]],
    ];

    /** The @font-face rules for Archivo's stand-ins: Arial first, then Roboto where Arial isn't there. */
    private static function fontFallback(string $headings): string
    {
        $css = '';
        $faces = array_map(fn($f) => [...$f, ''], self::FALLBACK_FACES);
        if (isset(self::FALLBACK_STRETCH[$headings])) {
            [$stretch, $list] = self::FALLBACK_STRETCH[$headings];
            foreach ($list as $f) {
                $faces[] = [...$f, ';font-stretch:' . $stretch];
            }
        }
        foreach ($faces as [$weights, $arial, $roboto, $arialDigits, $robotoDigits, $stretch]) {
            $bold = $stretch !== '' || (int) $weights >= 575;
            foreach ([
                ['Archivo Fallback', $bold ? 'local("Arial Bold"),local("Arial-BoldMT")' : 'local("Arial"),local("ArialMT")', $arial, $arialDigits],
                // Newer Android has one Roboto file for every weight, so the bold faces can fall back to it.
                ['Archivo Fallback R', $bold ? 'local("Roboto Bold"),local("Roboto-Bold"),local("Roboto-Regular")' : 'local("Roboto"),local("Roboto-Regular")', $roboto, $robotoDigits],
            ] as [$family, $src, $size, $digits]) {
                // The 0-9 face comes second: for the characters it covers, the browser tries the last one first.
                foreach (['' => $size, ';unicode-range:U+30-39' => $digits] as $range => $s) {
                    // Archivo's line: 0.878 above the baseline, 0.21 below, no gap; the stand-in's line is made the same.
                    $css .= '@font-face{font-family:"' . $family . '";src:' . $src . ';font-weight:' . $weights . $stretch . $range
                        . ';size-adjust:' . $s . '%;ascent-override:' . round(8780 / $s, 2) . '%;descent-override:'
                        . round(2100 / $s, 2) . '%;line-gap-override:0%}';
                }
            }
        }
        return $css;
    }

    /** Publish every live page of a store (and rebuild the map). Returns how many pages were written. */
    public static function store(int $storeId): int
    {
        $store = self::loadStore($storeId);
        if (!$store) {
            return 0;
        }
        $dir = STORAGE . '/cache/pages/' . $storeId;
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $written = [];
        $steps = Db::all("SELECT s.* FROM steps s JOIN flows f ON f.id = s.flow_id WHERE s.store_id = ? AND s.deleted_at IS NULL AND f.deleted_at IS NULL AND f.status = 'live'", [$storeId]);
        foreach ($steps as $step) {
            if (Members::isMembersPage($step)) {
                continue; // members only: checked on every visit, never a file the web server hands out
            }
            foreach (Db::all('SELECT * FROM variants WHERE step_id = ? AND active = 1 AND published_doc IS NOT NULL', [$step['id']]) as $v) {
                $ctx = self::context($step, $v, false, null, $store);
                [$html, $csp] = self::html(json_col($v['published_doc']), $ctx);
                $file = $dir . '/' . $v['id'] . '.html';
                self::write($file, $html);
                @file_put_contents($dir . '/' . $v['id'] . '.csp', $csp, LOCK_EX);
                $written[] = $v['id'] . '.html';
            }
        }
        // Remove files of pages that are no longer live.
        foreach (glob($dir . '/*.html') ?: [] as $f) {
            if (!in_array(basename($f), $written, true)) {
                @unlink($f);
                @unlink(substr($f, 0, -5) . '.csp');
            }
        }
        self::map();
        return count($written);
    }

    /** Rebuild storage/cache/routes.php for every store. */
    public static function map(): void
    {
        $stores = Db::all('SELECT id, slug, domain, prefix FROM stores WHERE deleted_at IS NULL ORDER BY id');
        $map = ['base' => base_path(), 'reserved' => array_fill_keys(Flow::RESERVED, 1), 'hosts' => [], 'prefixes' => [], 'root' => null,
            'https' => str_starts_with(self::siteAddress(), 'https://'), 'to_https' => self::httpsTarget(), 'proxy' => trusted_proxy(), 'pages' => []];
        foreach ($stores as $s) {
            if ($s['domain']) {
                $map['hosts'][strtolower($s['domain'])] = (int) $s['id'];
            }
            if ($s['prefix'] !== '') {
                $map['prefixes'][$s['prefix']] = (int) $s['id'];
            } elseif ($map['root'] === null) {
                $map['root'] = (int) $s['id'];
            }
        }
        $rows = Db::all("SELECT s.id step_id, s.store_id, s.slug, s.kind, s.settings, v.id variant_id, v.weight, v.published_doc FROM steps s
            JOIN flows f ON f.id = s.flow_id JOIN variants v ON v.step_id = s.id
            WHERE s.deleted_at IS NULL AND f.deleted_at IS NULL AND f.status = 'live' AND v.active = 1 AND v.published_doc IS NOT NULL ORDER BY v.id");
        foreach ($rows as $r) {
            $key = $r['store_id'] . '/' . $r['slug'];
            $file = $r['store_id'] . '/' . $r['variant_id'] . '.html';
            $dynamic = Flow::dynamic($r);
            if (!$dynamic && !is_file(STORAGE . '/cache/pages/' . $file)) {
                continue;
            }
            $map['pages'][$key] ??= ['step' => (int) $r['step_id'], 'dynamic' => $dynamic, 'noindex' => Demo::on() || $dynamic && $r['kind'] !== 'thankyou' || (bool) (json_col($r['published_doc'])['meta']['noindex'] ?? false), 'variants' => []];
            $map['pages'][$key]['variants'][] = ['id' => (int) $r['variant_id'], 'weight' => max(1, (int) $r['weight']), 'file' => $file,
                'csp' => (string) @file_get_contents(STORAGE . '/cache/pages/' . $r['store_id'] . '/' . $r['variant_id'] . '.csp') ?: self::cspFor([])];
        }
        // The stamp lets the web server notice a new map at once, even when PHP's code cache keeps
        // the old one (the worker runs outside the web server, so it can't clear that cache itself).
        $map['stamp'] = bin2hex(random_bytes(8));
        self::write(STORAGE . '/cache/routes.php', "<?php\n// Written by Venturi's publisher. Don't edit: it is rebuilt on every publish.\nreturn " . var_export($map, true) . ";\n");
        self::write(STORAGE . '/cache/routes.stamp', $map['stamp']);
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate(STORAGE . '/cache/routes.php', true);
        }
    }

    /** Everything a page needs to render. */
    public static function context(array $step, array $variant, bool $preview = false, ?array $order = null, ?array $store = null): array
    {
        $store ??= self::loadStore((int) $step['store_id']);
        $flowSteps = Db::all('SELECT id, slug, kind, name, position, flow_id, settings FROM steps WHERE flow_id = ? AND deleted_at IS NULL ORDER BY position', [$step['flow_id']]);
        $urls = [];
        foreach ($flowSteps as $s) {
            $urls[(int) $s['id']] = self::path($store, $s['slug']);
        }
        $next = Flow::nextStep($step);
        $products = [];
        foreach (Db::all('SELECT * FROM products WHERE store_id = ? AND deleted_at IS NULL', [$store['id']]) as $p) {
            $products[(int) $p['id']] = $p;
        }
        $gateways = $step['kind'] === 'checkout' ? self::gateways($store) : [];
        return ['store' => $store, 'step' => $step, 'variant_id' => (int) $variant['id'], 'flow_steps' => $flowSteps, 'urls' => $urls,
            'next_url' => $next ? $urls[(int) $next['id']] ?? '#' : '#', 'products' => $products, 'gateways' => $gateways, 'preview' => $preview, 'order' => $order];
    }

    /**
     * Where plain http:// visitors are sent when Settings › System says so: the site's host and https
     * port (['host' => 'shop.example.com', 'port' => 443]), or null. Never with FORCE_HTTPS (the server
     * then can't tell http from https, and visitors would go round in circles).
     */
    public static function httpsTarget(): ?array
    {
        if (Settings::get('https_redirect') !== '1' || (defined('FORCE_HTTPS') && FORCE_HTTPS)) {
            return null;
        }
        $site = self::siteAddress();
        if (!str_starts_with($site, 'https://')) {
            return null;
        }
        $u = parse_url($site);
        return ['host' => strtolower((string) ($u['host'] ?? '')), 'port' => (int) ($u['port'] ?? 443)];
    }

    /** The ways to pay a store's buyers see, in its language: [[id, offline, label, hint, icon], ...]. */
    public static function gateways(array $store): array
    {
        $out = [];
        foreach (Packages::gatewaysFor($store['currency']) as $id => $p) {
            $saved = Packages::settings($id);
            [$label, $hint] = PackageForm::defaults($p, $store);
            $out[] = ['id' => $id, 'offline' => !empty($p['manifest']['offline']),
                'label' => trim((string) ($saved['label'] ?? '')) ?: $label,
                'hint' => trim((string) ($saved['hint'] ?? '')) ?: $hint,
                'icon' => Packages::iconSvg($p), 'on_page' => self::onPage($p, $store)];
        }
        return $out;
    }

    /**
     * What an order form needs to show a payment method's own form (card fields in the service's
     * frame), or null when buyers pay on the service's page.
     */
    public static function onPage(array $p, array $store): ?array
    {
        $g = $p['gateway'] ?? null;
        $file = $p['dir'] . '/form.js';
        if (!$g || !$g->can('on_page') || !is_file($file) || Demo::on()) {
            return null; // the public demo loads nothing from outside
        }
        try {
            $r = $g->onPage(['currency' => $store['currency'], 'country' => $store['country'], 'locale' => $store['locale'] ?: 'en',
                'name' => $store['name'], 'origin' => self::origin($store, true), 'font' => self::font($store)]);
        } catch (\Throwable $e) {
            Log::error($e);
            return null; // the service's own page still works
        }
        return is_array($r) ? ['src' => site_path('_v/pay/' . $p['id'] . '/form') . '?v=' . substr((string) md5_file($file), 0, 10), 'test' => $g->isTest() ? (string) ($r['try'] ?? '') : null,
            'keeps' => $g->can('one_click'), 'data' => (array) ($r['data'] ?? []), 'csp' => array_map(fn($l) => (array) $l, (array) ($r['csp'] ?? []))] : null;
    }

    /** The store's web font, at an address other sites' frames may load it from. Null for the fonts phones have themselves. */
    private static function font(array $store): ?array
    {
        return Theme::merge($store['theme'])['font'] !== 'archivo' ? null : ['name' => 'Archivo', 'weight' => '100 900',
            'src' => self::origin($store, true) . site_path('_v/font/archivo-latin') . '?v=' . self::assetVersion('fonts/archivo-latin.woff2')];
    }

    /** Where a payment method's notifications arrive: one address per domain the stores use. */
    public static function notifyUrls(string $gatewayId): array
    {
        $out = [];
        foreach (Db::all('SELECT id, domain FROM stores WHERE deleted_at IS NULL ORDER BY id') as $s) {
            $out[self::origin($s, true) . site_path('_v/pay/' . $gatewayId . '/notify')] = true;
        }
        return array_keys($out);
    }

    /** A full page: [html, Content-Security-Policy]. */
    public static function html(array $doc, array $ctx): array
    {
        $store = $ctx['store'];
        $step = $ctx['step'];
        $meta = (array) ($doc['meta'] ?? []);
        $title = trim((string) ($meta['title'] ?? '')) ?: self::firstHeading($doc) ?: $step['name'];
        $title = strip_tags(Blocks::inline($title));
        // Search engines and link previews show the description: the page's own, else its first lines of text.
        $desc = trim((string) ($meta['description'] ?? '')) ?: self::firstText($doc);
        $image = (string) ($meta['image'] ?? '') ?: self::firstImage($doc);
        $theme = Theme::merge($store['theme']);
        $page = ['store' => $store, 'step' => $step, 'variant_id' => $ctx['variant_id'], 'preview' => $ctx['preview'], 'order' => $ctx['order'] ?? null,
            'title' => html_entity_decode($title, ENT_QUOTES | ENT_HTML5, 'UTF-8')];
        $body = Blocks::body($doc, $ctx);
        $head = $ctx['preview'] ? '' : (string) Hooks::filter('page.head', '', $page);
        $end = $ctx['preview'] ? '' : (string) Hooks::filter('page.body_end', '', $page);

        // The store's own code (Settings > Custom code) and this page's (editor > Page). CSS shows in
        // the preview too; head and body code only run on the live page.
        $code = self::storeCode($store);
        // The public demo runs nobody's code on a page others open: CSS only, no head or body code, no outside addresses.
        $demo = Demo::on();
        if ($demo) {
            $code = ['head' => '', 'end' => '', 'origins' => [], 'open' => false] + $code;
        }
        $ownCss = trim($code['css'] . "\n" . (string) ($meta['css'] ?? ''));
        $ownHead = $ctx['preview'] || $demo ? '' : $code['head'] . (string) ($meta['head'] ?? '');
        $ownEnd = $ctx['preview'] || $demo ? '' : (string) ($meta['end'] ?? '') . $code['end'];
        $blockCode = '';
        foreach ($demo ? [] : (array) ($doc['blocks'] ?? []) as $b) {
            if (($b['t'] ?? '') === 'html') {
                $blockCode .= (string) ($b['d']['code'] ?? '') . "\n";
            }
        }
        // Payment forms on this page's order form: they need their script, and their service's addresses let in.
        $onPage = $ctx['preview'] ? [] : Checkout::onPage((array) ($doc['blocks'] ?? []), $ctx);
        $origin = self::origin($store, true);
        $canonical = $origin . self::path($store, $step['slug']);
        $font = $theme['font'] === 'archivo'
            ? '<link rel="preload" href="' . e(site_path('assets/fonts/archivo-latin.woff2')) . '" as="font" type="font/woff2" crossorigin><style>@font-face{font-family:Archivo;font-weight:100 900;font-stretch:62% 125%;font-display:swap;src:url(' . e(site_path('assets/fonts/archivo-latin.woff2')) . ') format("woff2")}' . self::fontFallback($theme['headings']) . '</style>'
            : '';
        $css = (string) file_get_contents(ROOT . '/views/page/page.css');
        $html = '<!doctype html><html lang="' . e($store['locale'] ?: 'en') . '"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">'
            . '<title>' . e($title) . '</title>'
            . ($desc !== '' ? '<meta name="description" content="' . e($desc) . '">' : '')
            . (!empty($meta['noindex']) || $demo ? '<meta name="robots" content="noindex' . ($demo ? ', nofollow' : '') . '">' : '')
            . '<link rel="canonical" href="' . e($canonical) . '">'
            . '<meta property="og:type" content="website"><meta property="og:title" content="' . e($title) . '"><meta property="og:url" content="' . e($canonical) . '">'
            . ($desc !== '' ? '<meta property="og:description" content="' . e($desc) . '">' : '')
            . ($image !== '' ? '<meta property="og:image" content="' . e($origin . Media::url($image, 1600)) . '"><meta name="twitter:card" content="summary_large_image">' : '')
            . ($store['logo'] ? '<link rel="icon" href="' . e(Media::url($store['logo'], 480)) . '">'
                : '<link rel="icon" href="data:image/svg+xml,' . rawurlencode('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 32 32"><circle cx="16" cy="16" r="13" fill="' . $theme['accent'] . '"/></svg>') . '">')
            . '<meta name="theme-color" content="' . e($theme['accent']) . '">'
            . $font . '<style>:root{' . Theme::vars($theme) . '}' . $css . '</style>'
            . ($ownCss !== '' ? '<style id="own-css">' . str_ireplace('</style', '<\\/style', $ownCss) . '</style>' : '') . $head . $ownHead
            . '</head><body class="k-' . e($step['kind']) . '">'
            . ($demo && !$ctx['preview'] ? '<p role="note" style="margin:0;padding:9px 16px;background:#1f1a17;color:#fff;font:600 13.5px/1.4 system-ui,sans-serif;text-align:center">'
                . 'A demo store made in Venturi\'s public demo. It\'s removed within the hour, so don\'t enter real details.</p>' : '')
            . '<main>' . $body . '</main>'
            . self::footer($store, $ctx)
            . '<script src="' . e(site_path('assets/page.js') . '?v=' . self::assetVersion('page.js')) . '" defer></script>'
            . ($onPage ? '<script src="' . e(site_path('assets/pay.js') . '?v=' . self::assetVersion('pay.js')) . '" defer></script>' : '') . $end . $ownEnd . '</body></html>';

        // Security policy: our scripts, every inline script on the page (by its hash), and the
        // outside addresses the store's code uses (found in it, listed, or "any https" if allowed).
        $extra = (array) Hooks::filter('page.csp', [], $page);
        foreach ($onPage as $g) {
            foreach ($g['on_page']['csp'] as $k => $list) {
                $extra[$k] = array_merge((array) ($extra[$k] ?? []), $list);
            }
        }
        $origins = array_merge(self::originsIn($ownCss . $ownHead . $ownEnd . $blockCode), $code['origins']);
        if ($code['open']) {
            $origins[] = 'https:';
        }
        foreach (['script', 'style', 'font', 'img', 'connect', 'frame', 'media'] as $k) {
            $extra[$k] = array_values(array_unique(array_merge((array) ($extra[$k] ?? []), $origins)));
        }
        return [$html, self::cspFor(self::inlineScripts($head . $ownHead . $body . $end . $ownEnd), $extra)];
    }

    /** Content-Security-Policy for a published page: our own scripts, the listed inline ones, and what modules and the store's code add. */
    public static function cspFor(array $hashes, array $extra = []): string
    {
        $src = fn(string $k) => implode(' ', array_unique(array_filter((array) ($extra[$k] ?? []), fn($o) => is_string($o) && preg_match('#^(https:|https://[a-z0-9*.-]+(:\d+)?)$#i', $o))));
        return trim("default-src 'self'; script-src 'self' " . implode(' ', array_map(fn($h) => "'sha256-$h'", $hashes)) . ' ' . $src('script')) . '; '
            . trim("style-src 'self' 'unsafe-inline' " . $src('style')) . '; '
            . trim("img-src 'self' data: https: " . $src('img')) . '; '
            . trim("font-src 'self' " . $src('font')) . '; '
            . trim("connect-src 'self' " . $src('connect')) . '; '
            . trim('frame-src https://www.youtube-nocookie.com https://player.vimeo.com ' . $src('frame')) . '; '
            . "media-src 'self' https:; form-action 'self' https:; base-uri 'none'; object-src 'none'; frame-ancestors 'self'";
    }

    /** A store's own code (Settings > Custom code), every key present. */
    public static function storeCode(array $store): array
    {
        $c = (array) ($store['settings']['code'] ?? []);
        return ['css' => (string) ($c['css'] ?? ''), 'head' => (string) ($c['head'] ?? ''), 'end' => (string) ($c['end'] ?? ''),
            'origins' => array_values(array_filter((array) ($c['origins'] ?? []), 'is_string')), 'open' => !empty($c['open'])];
    }

    /** The https origins named in a piece of code ("https://example.com"), at most 40. */
    public static function originsIn(string $code): array
    {
        if ($code === '' || !preg_match_all('#https://([a-z0-9-]+(?:\.[a-z0-9-]+)+)(:\d{2,5})?#i', $code, $m)) {
            return [];
        }
        $out = [];
        foreach ($m[0] as $o) {
            $out[strtolower($o)] = true;
        }
        return array_slice(array_keys($out), 0, 40);
    }

    /** A buyer page's path for a store: "/slug", "/prefix/slug" (no host: works on any domain pointed here). */
    public static function path(array $store, string $slug): string
    {
        if ($store['domain'] ?? '') {
            return '/' . $slug;
        }
        return base_path() . ($store['prefix'] !== '' ? '/' . $store['prefix'] : '') . '/' . $slug;
    }

    /** The store's own origin: its domain, or this site's (for published pages: the address the Studio uses). */
    public static function origin(array $store, bool $published = false): string
    {
        if ($store['domain'] ?? '') {
            return 'https://' . $store['domain'];
        }
        return rtrim((string) preg_replace('#^(https?://[^/]+).*$#', '$1', $published ? self::siteAddress() : url()), '/');
    }

    /**
     * The address published pages carry in their canonical and share links: APP_URL from config.php, else the
     * address a signed-in Studio user last reached the site at, else this request's. Not simply this request's:
     * a publish can run after any visitor's request, and that visitor may have come in on plain http.
     */
    private static function siteAddress(): string
    {
        $seen = (string) Settings::get('site_url', '');
        return (defined('APP_URL') && APP_URL !== '') || $seen === '' ? rtrim(url(), '/') : $seen;
    }

    /** The full public address of a step. */
    public static function stepUrl(array $store, string $slug): string
    {
        return self::origin($store) . self::path($store, $slug);
    }

    public static function loadStore(int $id): ?array
    {
        $s = Db::one('SELECT * FROM stores WHERE id = ? AND deleted_at IS NULL', [$id]);
        if ($s) {
            $s['theme'] = json_col($s['theme']);
            $s['settings'] = json_col($s['settings']);
        }
        return $s;
    }

    private static function footer(array $store, array $ctx): string
    {
        $f = (array) ($store['settings']['footer'] ?? []);
        $links = '';
        foreach ([['terms', 'Terms'], ['privacy', 'Privacy'], ['refunds', 'Refunds'], ['contact', 'Contact']] as [$k, $label]) {
            if (!empty($f[$k])) {
                $links .= '<a href="' . e((string) $f[$k]) . '">' . e(Lang::t($label, $ctx)) . '</a>';
            }
        }
        $text = trim((string) ($f['text'] ?? ''));
        return '<footer class="foot"><div class="w"><span>© ' . gmdate('Y') . ' ' . e($store['name']) . ($text !== '' ? ' · ' . e($text) : '') . '</span>'
            . ($links !== '' ? '<nav>' . $links . '</nav>' : '') . '</div></footer>';
    }

    private static function inlineScripts(string $html): array
    {
        preg_match_all('#<script(?![^>]*\bsrc=)[^>]*>(.*?)</script>#is', $html, $m);
        return array_map(fn($js) => base64_encode(hash('sha256', $js, true)), $m[1]);
    }

    private static function firstHeading(array $doc): string
    {
        foreach ((array) ($doc['blocks'] ?? []) as $b) {
            if (($b['d']['heading'] ?? '') !== '') {
                return (string) $b['d']['heading'];
            }
        }
        return '';
    }

    /** The first lines of text on a page, as plain words, cut at about 160 characters. */
    private static function firstText(array $doc): string
    {
        foreach ((array) ($doc['blocks'] ?? []) as $b) {
            foreach (['text', 'body', 'note'] as $k) {
                $t = trim((string) ($b['d'][$k] ?? ''));
                if ($t === '') {
                    continue;
                }
                $t = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(Blocks::inline($t)), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
                if (mb_strlen($t) > 160) {
                    $cut = mb_substr($t, 0, 157);
                    $t = (mb_strrpos($cut, ' ') > 100 ? mb_substr($cut, 0, (int) mb_strrpos($cut, ' ')) : $cut) . '…';
                }
                if ($t !== '') {
                    return $t;
                }
            }
        }
        return '';
    }

    private static function firstImage(array $doc): string
    {
        foreach ((array) ($doc['blocks'] ?? []) as $b) {
            if (($b['d']['image'] ?? '') !== '') {
                return (string) $b['d']['image'];
            }
        }
        return '';
    }

    public static function assetVersion(string $file): string
    {
        return base_convert((string) (@filemtime(ROOT . '/public/assets/' . $file) ?: 0), 10, 36);
    }

    private static function write(string $file, string $content): void
    {
        $tmp = $file . '.' . getmypid() . '.tmp';
        file_put_contents($tmp, $content, LOCK_EX);
        @chmod($tmp, 0644); // routes.php is run as PHP: never writable by others, whatever the server's umask
        rename($tmp, $file);
    }
}
