<?php
// The app itself over HTTP, for the checks in tests/run.php that act as a buyer's browser. They start
// it with PHP's own server:  php -S 127.0.0.1:PORT tests/serve.php
// It uses the checks' own database (VENTURI_TEST_DB) and temporary folder (VENTURI_TEST_STORAGE), and
// sends the services' requests to the stand-ins in VENTURI_TEST_MAP (JSON). Never deploy tests/.

declare(strict_types=1);

if (PHP_SAPI !== 'cli-server' || !getenv('VENTURI_TEST_DB') || !is_dir((string) getenv('VENTURI_TEST_STORAGE'))) {
    http_response_code(404);
    exit;
}
// config.php defines these again, with the shop's own values: the first ones count, quietly.
ini_set('display_errors', '0');
define('STORAGE', (string) getenv('VENTURI_TEST_STORAGE'));
define('DB_NAME', (string) getenv('VENTURI_TEST_DB'));
define('HTTP_TEST_MAP', json_decode((string) getenv('VENTURI_TEST_MAP'), true) ?: []);
$_SERVER['SCRIPT_NAME'] = '/index.php';
require dirname(__DIR__) . '/app/start.php';
