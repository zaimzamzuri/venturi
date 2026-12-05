<?php
// Venturi starts here for every request that isn't a published page (public/index.php serves those
// on its own, without the database). It loads the config, the helpers and the class loader, connects
// error handling, and leaves the rest to the router.

declare(strict_types=1);

const VENTURI_VERSION = '0.11.2';
define('ROOT', dirname(__DIR__));
// tests/run.php points this at a temporary folder, so a test run never touches the shop's files.
defined('STORAGE') || define('STORAGE', ROOT . '/storage');

// Before anything else runs, say in plain words what the server is missing: a blank error page
// helps nobody. (On cPanel, a PHP version picked for one folder can come without these turned on.)
$missing = array_values(array_filter(['mbstring', 'pdo_mysql', 'curl', 'openssl', 'sodium'], fn($e) => !extension_loaded($e)));
if (PHP_VERSION_ID < 80300 || $missing) {
    $why = PHP_VERSION_ID < 80300
        ? 'Venturi needs PHP 8.3 or newer. This server runs PHP ' . PHP_VERSION . '.'
        : 'Venturi needs these PHP extensions, which are off on this server: ' . implode(', ', $missing) . '.';
    $why .= ' On cPanel hosting, open Select PHP Version (or MultiPHP Manager), choose PHP 8.3 or newer and tick'
        . ' mbstring, pdo_mysql, curl, openssl and sodium. Elsewhere, install them with your PHP (for example php8.3-mbstring).';
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, $why . ' (This is the PHP at ' . PHP_BINARY . ".)\n");
        exit(1);
    }
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    exit($why);
}
unset($missing);

// Classes: Venturi\X is app/X.php, Venturi\Controllers\X is app/Controllers/X.php.
spl_autoload_register(function (string $class): void {
    if (str_starts_with($class, 'Venturi\\')) {
        $file = ROOT . '/app/' . str_replace('\\', '/', substr($class, 8)) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});

require ROOT . '/app/helpers.php';

if (is_file(ROOT . '/config.php')) {
    require ROOT . '/config.php';
}
define('INSTALLED', defined('DB_NAME') && defined('APP_KEY'));
if (!defined('DEBUG')) {
    define('DEBUG', false);
}

date_default_timezone_set('UTC');
mb_internal_encoding('UTF-8');
ini_set('display_errors', DEBUG ? '1' : '0');
error_reporting(E_ALL);

set_error_handler(function (int $no, string $msg, string $file, int $line): bool {
    if (!(error_reporting() & $no)) {
        return false;
    }
    throw new ErrorException($msg, 0, $no, $file, $line);
});

set_exception_handler(function (Throwable $e): void {
    Venturi\Log::error($e);
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, $e->getMessage() . ' (' . $e->getFile() . ':' . $e->getLine() . ")\n");
        exit(1);
    }
    if (!headers_sent()) {
        http_response_code(500);
    }
    if (wants_json()) {
        echo json_encode(['error' => 'server_error', 'message' => DEBUG ? $e->getMessage() : 'Something went wrong on our side.']);
        return;
    }
    $detail = DEBUG ? e($e->getMessage() . ' — ' . $e->getFile() . ':' . $e->getLine()) : '';
    echo error_page(500, 'Something went wrong on our side', 'It has been written to the error log. Try again in a moment.', $detail);
});
