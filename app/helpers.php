<?php
// Small functions used everywhere. Kept plain on purpose: read one, and you know what it does.

declare(strict_types=1);

use Venturi\Db;
use Venturi\Settings;

// ---- Text and HTML -----------------------------------------------------------------------------

/** HTML-escape for text and attribute values. */
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** JSON safe to put inside a <script> element. */
function js_json(mixed $value): string
{
    return json_encode($value, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

function slugify(string $text, int $max = 60): string
{
    $text = strtolower(trim($text));
    if (function_exists('transliterator_transliterate')) {
        $text = (string) transliterator_transliterate('Any-Latin; Latin-ASCII; Lower()', $text);
    }
    $text = preg_replace('/[^a-z0-9]+/', '-', $text);
    return substr(trim((string) $text, '-'), 0, $max) ?: 'page';
}

function str_limit(string $text, int $max): string
{
    return mb_strlen($text) > $max ? rtrim(mb_substr($text, 0, $max - 1)) . '…' : $text;
}

/** A random token for links and keys: URL-safe, $bytes of randomness. */
function token(int $bytes = 24): string
{
    return rtrim(strtr(base64_encode(random_bytes($bytes)), '+/', '-_'), '=');
}

/** This request's script nonce in Studio: <script nonce="<?= csp_nonce() ?>"> runs (module panels too). */
function csp_nonce(): string
{
    static $nonce = null;
    return $nonce ??= token(12);
}

/** An SVG icon from the sprite (public/assets/icons.svg). */
function icon(string $name, string $class = ''): string
{
    return '<svg class="i' . ($class !== '' ? ' ' . e($class) : '') . '" aria-hidden="true"><use href="' . e(asset('icons.svg')) . '#' . e($name) . '"/></svg>';
}

// ---- Time ---------------------------------------------------------------------------------------

function now(): string
{
    return gmdate('Y-m-d H:i:s');
}

/** "3 min ago", "yesterday", "12 Mar": short and human, for lists. */
function ago(?string $datetime): string
{
    if (!$datetime) {
        return '—';
    }
    $t = strtotime($datetime . ' UTC');
    $d = time() - $t;
    if ($d < 45) return 'just now';
    if ($d < 3600) return max(1, (int) round($d / 60)) . ' min ago';
    if ($d < 86400) return (int) round($d / 3600) . ' h ago';
    if ($d < 172800) return 'yesterday';
    if ($d < 604800) return (int) floor($d / 86400) . ' days ago';
    return gmdate($d < 31536000 ? 'j M' : 'j M Y', $t);
}

/** Up to two letters for an avatar: "Aina Rahman" -> "AR". */
function initials(string $name): string
{
    $words = array_slice(preg_split('/\s+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: ['?'], 0, 2);
    return mb_strtoupper(implode('', array_map(fn($w) => mb_substr($w, 0, 1), $words)));
}

/** <time> with a relative label that the Studio keeps fresh. $datetime is UTC 'Y-m-d H:i:s'. */
function time_ago(?string $datetime): string
{
    if (!$datetime) {
        return '<span class="faint">—</span>';
    }
    return '<time datetime="' . e(str_replace(' ', 'T', $datetime)) . '" data-ago title="' . e($datetime) . ' UTC">' . e(ago($datetime)) . '</time>';
}

// ---- Requests -----------------------------------------------------------------------------------

function method(): string
{
    return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
}

/** The request path without the install's base folder, always starting with "/". */
function path(): string
{
    $p = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH));
    $base = base_path();
    if ($base !== '' && str_starts_with($p, $base)) {
        $p = substr($p, strlen($base));
    }
    return '/' . ltrim($p, '/');
}

/** The folder Venturi is installed in under the domain ('' at the root, '/shop' in a subfolder). */
function base_path(): string
{
    static $base = null;
    if ($base === null && PHP_SAPI === 'cli' && !defined('BASE_PATH') && defined('INSTALLED') && INSTALLED) {
        // From the command line (the worker), use the address last seen in the Studio.
        $base = rtrim((string) parse_url((string) Settings::get('site_url', ''), PHP_URL_PATH), '/');
    }
    if ($base === null) {
        $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
        $base = base_from_folder(dirname($script));
        if (defined('BASE_PATH')) {
            $base = rtrim((string) BASE_PATH, '/');
        }
    }
    return $base;
}

/**
 * The install's base folder from the folder of the script that runs: "/shop/public" and "/shop" are "/shop",
 * "/public", "/" and "." are ''. On Windows, dirname("/index.php") is "\", which made every link "\/studio".
 */
function base_from_folder(string $dir): string
{
    $dir = str_replace('\\', '/', $dir);
    return rtrim((string) preg_replace('#/public$#', '', $dir), '/.');
}

function is_https(): bool
{
    if (defined('FORCE_HTTPS') && FORCE_HTTPS) return true;
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') return true;
    return trusted_proxy() && strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
}

function trusted_proxy(): bool
{
    return defined('TRUST_PROXY') && TRUST_PROXY;
}

/**
 * This site's host name, with its port when it isn't the usual one ("shop.example.com",
 * "127.0.0.1:8080"). Some servers leave the port out (Debian's nginx): set APP_URL in config.php then.
 */
function host(): string
{
    $h = strtolower((string) ($_SERVER['HTTP_HOST'] ?? 'localhost'));
    if (!preg_match('/^[a-z0-9.\-:\[\]]+$/', $h)) {
        return 'localhost';
    }
    return (string) preg_replace(is_https() ? '/:443$/' : '/:80$/', '', $h);
}

/**
 * Absolute URL on this install. From the command line and in background jobs: the address a signed-in Studio user
 * last reached the site at (Core::rememberAddress), never the host name of the request the jobs run after.
 */
function url(string $to = ''): string
{
    if (preg_match('#^https?://#', $to)) {
        return $to;
    }
    if (defined('APP_URL') && APP_URL !== '') {
        $origin = rtrim((string) APP_URL, '/');
    } elseif ((PHP_SAPI === 'cli' || Venturi\Jobs::inBackground()) && defined('INSTALLED') && INSTALLED && Settings::get('site_url')) {
        $origin = rtrim((string) Settings::get('site_url'), '/');
    } else {
        $origin = (is_https() ? 'https://' : 'http://') . host() . base_path();
    }
    return $origin . '/' . ltrim($to, '/');
}

/** A path on this install without the host ("/shop/assets/page.js"): for links inside buyer pages. */
function site_path(string $to = ''): string
{
    return base_path() . '/' . ltrim($to, '/');
}

function studio_url(string $to = ''): string
{
    return url('studio' . ($to === '' ? '' : '/' . ltrim($to, '/')));
}

/** A file in public/assets with its change time, so browsers fetch a new copy after an update. */
function asset(string $file): string
{
    static $seen = [];
    if (!isset($seen[$file])) {
        $t = @filemtime(ROOT . '/public/assets/' . $file) ?: 0;
        $seen[$file] = base_path() . '/assets/' . $file . '?v=' . base_convert((string) $t, 10, 36);
    }
    return $seen[$file];
}

function client_ip(): string
{
    if (trusted_proxy()) {
        $cf = (string) ($_SERVER['HTTP_CF_CONNECTING_IP'] ?? '');
        if (filter_var($cf, FILTER_VALIDATE_IP)) return $cf;
        $xff = trim(explode(',', (string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''))[0]);
        if (filter_var($xff, FILTER_VALIDATE_IP)) return $xff;
    }
    return (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
}

function wants_json(): bool
{
    return str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json')
        || str_starts_with(path(), '/api/')
        || ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch';
}

/** A field from the form or query, trimmed. */
function input(string $key, mixed $default = ''): mixed
{
    static $json = null;
    if ($json === null) {
        $json = [];
        if (str_contains((string) ($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json')) {
            $decoded = json_decode((string) file_get_contents('php://input'), true);
            $json = is_array($decoded) ? $decoded : [];
        }
    }
    $v = $_POST[$key] ?? $json[$key] ?? $_GET[$key] ?? $default;
    return is_string($v) ? trim($v) : $v;
}

function input_int(string $key, int $default = 0): int
{
    $v = input($key, $default);
    return is_numeric($v) ? (int) $v : $default;
}

function input_bool(string $key): bool
{
    return in_array(input($key, '0'), ['1', 'on', 'true', 'yes', true, 1], true);
}

// ---- Responses ----------------------------------------------------------------------------------

function redirect(string $to, int $status = 303): never
{
    header('Location: ' . (preg_match('#^https?://#', $to) ? $to : url($to)), true, $status);
    exit;
}

function back(string $fallback = 'studio'): never
{
    $ref = (string) ($_SERVER['HTTP_REFERER'] ?? '');
    $same = $ref !== '' && parse_url($ref, PHP_URL_HOST) === parse_url(url(), PHP_URL_HOST);
    redirect($same ? $ref : url($fallback));
}

function json_out(mixed $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/** Render views/$template.php with $data as variables, returning the HTML. */
function render(string $template, array $data = []): string
{
    $__file = ROOT . '/views/' . $template . '.php';
    if (!is_file($__file)) {
        throw new RuntimeException("View not found: $template");
    }
    extract($data, EXTR_SKIP);
    ob_start();
    try {
        require $__file;
    } catch (Throwable $e) {
        ob_end_clean();
        throw $e;
    }
    return (string) ob_get_clean();
}

/** A Studio page: the view inside the Studio layout. */
function studio_page(string $template, array $data = []): never
{
    $data['content'] = render($template, $data);
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: same-origin');
    echo render('layout/studio', $data);
    exit;
}

/** Pages that modules add to Studio's side menu (the studio.menu filter): [[key, label, path, icon], ...]. */
function studio_menu(): array
{
    $out = [];
    foreach ((array) \Venturi\Hooks::filter('studio.menu', []) as $i) {
        if (is_array($i) && count($i) >= 3 && preg_match('/^[a-z0-9-]{1,30}$/', (string) $i[0]) && preg_match('#^studio/[a-z0-9/_-]+$#', (string) $i[2])) {
            $out[] = [(string) $i[0], mb_substr((string) $i[1], 0, 24), (string) $i[2], preg_match('/^[a-z0-9-]{1,30}$/', (string) ($i[3] ?? '')) ? (string) $i[3] : 'chart'];
        }
    }
    return $out;
}

function error_page(int $status, string $title, string $text = '', string $detail = ''): string
{
    return render('layout/error', compact('status', 'title', 'text', 'detail'));
}

function abort(int $status, string $title = '', string $text = ''): never
{
    http_response_code($status);
    $defaults = [
        403 => ['Not allowed', 'Your account can\'t open this page.'],
        404 => ['Nothing here', 'The page you asked for doesn\'t exist, or it moved.'],
        405 => ['Not allowed', 'That kind of request isn\'t accepted here.'],
        419 => ['This page expired', 'Go back, reload the page and try again.'],
        429 => ['Slow down a little', 'Too many tries in a short time. Wait a minute, then try again.'],
    ];
    [$t, $x] = $defaults[$status] ?? ['Something went wrong', ''];
    if (wants_json()) {
        json_out(['error' => $status, 'message' => $title ?: $t], $status);
    }
    echo error_page($status, $title ?: $t, $text ?: $x);
    exit;
}

// ---- Sessions, form tokens and messages --------------------------------------------------------

function session_start_once(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    // On the command line (the worker, the checks) after output, there is no browser to keep a
    // session for: pages that need a form token get one that lasts as long as the run. The same for
    // jobs that run after a visitor's page: that visitor has nothing to do with them, so no cookie.
    if ((PHP_SAPI === 'cli' && headers_sent()) || Venturi\Jobs::inBackground()) {
        $_SESSION ??= [];
        return;
    }
    session_name('vtsid');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => base_path() . '/',
        'secure' => is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    $dir = STORAGE . '/sessions';
    if (is_dir($dir) && is_writable($dir)) {
        session_save_path($dir);
    }
    ini_set('session.use_strict_mode', '1');
    ini_set('session.gc_maxlifetime', '43200');
    session_start();
}

function csrf_token(): string
{
    session_start_once();
    if (empty($_SESSION['_csrf'])) {
        $_SESSION['_csrf'] = token(32);
    }
    return $_SESSION['_csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function csrf_ok(): bool
{
    $sent = (string) ($_POST['_csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? input('_csrf', ''));
    return $sent !== '' && hash_equals(csrf_token(), $sent);
}

/** A one-time message shown on the next page: $type 'ok', 'error' or 'info'. */
function flash(string $type, string $message): void
{
    session_start_once();
    $_SESSION['_flash'][] = [$type, $message];
}

function flashes(): array
{
    session_start_once();
    $out = $_SESSION['_flash'] ?? [];
    unset($_SESSION['_flash']);
    return $out;
}

/** Keep what was typed, so a form shown again after an error isn't empty. */
function keep_old(): void
{
    session_start_once();
    $_SESSION['_old'] = array_diff_key($_POST, ['_csrf' => 1, 'password' => 1, 'password_confirm' => 1]);
}

function old(string $key, mixed $default = ''): mixed
{
    static $old = null;
    if ($old === null) {
        session_start_once();
        $old = $_SESSION['_old'] ?? [];
        unset($_SESSION['_old']);
    }
    return $old[$key] ?? $default;
}

// ---- Settings and the current user/store -------------------------------------------------------

function setting(string $key, ?string $default = null): ?string
{
    return Settings::get($key, $default);
}

function user(): ?array
{
    return Venturi\Auth::user();
}

/** The store chosen in the Studio switcher (falls back to the first store). */
function current_store(): ?array
{
    static $store = false;
    if ($store !== false) {
        return $store;
    }
    session_start_once();
    $id = (int) ($_SESSION['store_id'] ?? 0);
    if (Venturi\Demo::on() && Venturi\Demo::isDemoUser(Venturi\Auth::user())) {
        $id = (int) ($_SESSION['demo_store'] ?? 0); // the public demo: a visitor sees their own demo store, and only it
        $store = $id ? Db::one('SELECT * FROM stores WHERE id = ? AND deleted_at IS NULL', [$id]) : null;
        if (!$store) {
            return $store = null;
        }
    } else {
        $store = $id ? Db::one('SELECT * FROM stores WHERE id = ? AND deleted_at IS NULL', [$id]) : null;
        $store ??= Db::one('SELECT * FROM stores WHERE deleted_at IS NULL ORDER BY id LIMIT 1');
    }
    if ($store) {
        $_SESSION['store_id'] = (int) $store['id'];
        $store['theme'] = json_decode((string) $store['theme'], true) ?: [];
        $store['settings'] = json_decode((string) $store['settings'], true) ?: [];
    }
    return $store;
}

function store_id(): int
{
    return (int) (current_store()['id'] ?? 0);
}

// ---- Money --------------------------------------------------------------------------------------

function money(int|string|null $minor, string $currency): string
{
    return Venturi\Money::format((int) $minor, $currency);
}

// ---- Arrays -------------------------------------------------------------------------------------

function array_get(array $a, string $path, mixed $default = null): mixed
{
    foreach (explode('.', $path) as $k) {
        if (!is_array($a) || !array_key_exists($k, $a)) {
            return $default;
        }
        $a = $a[$k];
    }
    return $a;
}

function json_col(?string $json): array
{
    $v = json_decode((string) $json, true);
    return is_array($v) ? $v : [];
}
