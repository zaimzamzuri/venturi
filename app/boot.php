<?php
// Venturi starts here for every request that isn't a published page (public/index.php serves those
// on its own, without the database). It loads the config, the helpers and the class loader, connects
// error handling, and leaves the rest to the router.

declare(strict_types=1);

const VENTURI_VERSION = '0.8.0';
define('ROOT', dirname(__DIR__));
// tests/run.php points this at a temporary folder, so a test run never touches the shop's files.
defined('STORAGE') || define('STORAGE', ROOT . '/storage');

if (PHP_VERSION_ID < 80300) {
    http_response_code(500);
    exit('Venturi needs PHP 8.3 or newer. This server runs PHP ' . PHP_VERSION . '.');
}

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
