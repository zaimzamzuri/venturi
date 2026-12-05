<?php
// The installer: shown until config.php exists. One page: checks the server, connects to the
// database, creates the tables, the owner account and the first store, then writes config.php.

declare(strict_types=1);

namespace Venturi\Controllers;

use Venturi\Db;
use Venturi\Migrator;
use Venturi\Money;

final class Install
{
    public function show(array $errors = []): void
    {
        self::folders();
        echo render('layout/gate', ['title' => 'Install Venturi', 'content' => render('install/form', [
            'checks' => self::checks(),
            'errors' => $errors,
            'v' => $_POST + ['db_host' => '127.0.0.1', 'db_port' => '3306', 'currency' => self::guessCurrency()],
        ])]);
    }

    public function save(): void
    {
        session_start_once();
        if (!csrf_ok()) {
            $this->show(['form' => 'The page expired. Try again.']);
            return;
        }
        foreach (self::checks() as $c) {
            if (!$c['ok'] && $c['must']) {
                $this->show(['form' => 'Fix the server checks first.']);
                return;
            }
        }
        $v = array_map(fn($x) => is_string($x) ? trim($x) : $x, $_POST);
        $errors = [];
        foreach (['db_host' => 'Database host', 'db_name' => 'Database name', 'db_user' => 'Database user', 'name' => 'Your name', 'store' => 'Store name'] as $k => $label) {
            if (($v[$k] ?? '') === '') {
                $errors[$k] = "$label is needed.";
            }
        }
        if (!filter_var($v['email'] ?? '', FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Enter a valid email.';
        }
        if (mb_strlen((string) ($v['password'] ?? '')) < 10) {
            $errors['password'] = 'Use at least 10 characters.';
        }
        $currency = strtoupper((string) ($v['currency'] ?? 'USD'));
        if (!preg_match('/^[A-Z]{3}$/', $currency)) {
            $errors['currency'] = 'Pick a currency.';
        }
        if ($errors) {
            $this->show($errors);
            return;
        }
        try {
            $pdo = Db::connect($v['db_host'], (int) ($v['db_port'] ?: 3306), $v['db_name'], $v['db_user'], (string) ($v['db_pass'] ?? ''));
            $version = (string) $pdo->query('SELECT VERSION()')->fetchColumn();
            if ((int) $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'stores'")->fetchColumn() > 0) {
                $this->show(['db_name' => 'This database already has Venturi tables. Use an empty database (or restore config.php).']);
                return;
            }
        } catch (\Throwable $e) {
            $this->show(['db' => 'Could not connect: ' . $e->getMessage()]);
            return;
        }

        $key = base64_encode(random_bytes(32));
        $config = self::config([
            'DB_HOST' => $v['db_host'], 'DB_PORT' => (int) ($v['db_port'] ?: 3306), 'DB_NAME' => $v['db_name'],
            'DB_USER' => $v['db_user'], 'DB_PASS' => (string) ($v['db_pass'] ?? ''), 'APP_KEY' => $key,
        ]);
        // Define the constants for this request, then build everything.
        foreach (['DB_HOST' => $v['db_host'], 'DB_PORT' => (int) ($v['db_port'] ?: 3306), 'DB_NAME' => $v['db_name'], 'DB_USER' => $v['db_user'], 'DB_PASS' => (string) ($v['db_pass'] ?? ''), 'APP_KEY' => $key] as $k => $val) {
            if (!defined($k)) {
                define($k, $val);
            }
        }
        Migrator::up();
        $uid = Db::insert('users', ['name' => mb_substr($v['name'], 0, 120), 'email' => strtolower($v['email']), 'password' => password_hash((string) $v['password'], PASSWORD_DEFAULT),
            'role' => 'owner', 'created_at' => now()]);
        $slug = slugify($v['store'], 40);
        $tz = in_array($v['timezone'] ?? '', \DateTimeZone::listIdentifiers(), true) ? $v['timezone'] : 'UTC';
        Db::insert('stores', ['name' => mb_substr($v['store'], 0, 120), 'slug' => $slug, 'prefix' => '', 'currency' => $currency,
            'country' => strtoupper(substr((string) ($v['country'] ?? 'US'), 0, 2)) ?: 'US', 'email' => strtolower($v['email']), 'timezone' => $tz,
            'theme' => json_encode(\Venturi\Theme::defaults()), 'settings' => '{}', 'created_at' => now(), 'updated_at' => now()]);
        // The address the site was installed at. Installed over https, it's pinned: signing in from another
        // address (http://, an IP) doesn't change it. Settings › System changes it.
        Db::run("INSERT INTO settings (k, v) VALUES ('installed_at', ?), ('version', ?), ('mail_from_email', ?), ('mail_from_name', ?), ('site_url', ?), ('site_url_pinned', ?)",
            [now(), VENTURI_VERSION, strtolower($v['email']), mb_substr($v['store'], 0, 120), rtrim(url(), '/'), is_https() ? '1' : '0']);

        if (@file_put_contents(ROOT . '/config.php', $config) === false) {
            // The folder isn't writable: show the file so they can save it themselves.
            echo render('layout/gate', ['title' => 'Almost there', 'content' => render('install/manual', ['config' => $config])]);
            return;
        }
        @chmod(ROOT . '/config.php', 0640);
        session_regenerate_id(true);
        $_SESSION['uid'] = $uid;
        $_SESSION['stamp'] = substr(hash_hmac('sha256', (string) Db::value('SELECT password FROM users WHERE id = ?', [$uid]), $key), 0, 32);
        $_SESSION['_csrf'] = token(32);
        $_SESSION['_flash'][] = ['ok', 'Venturi is installed. Welcome!'];
        redirect('studio');
    }

    public static function config(array $c): string
    {
        $lines = ["<?php", "// Venturi's settings for this server. Keep this file private: APP_KEY unlocks stored secrets.", ""];
        foreach ($c as $k => $v) {
            $lines[] = "define('$k', " . var_export($v, true) . ");";
        }
        $lines[] = "";
        $lines[] = "// define('APP_URL', 'https://shop.example.com');   // when the address can't be worked out on its own";
        $lines[] = "// define('TRUST_PROXY', true);                      // behind Cloudflare or a load balancer";
        $lines[] = "// define('DEBUG', false);";
        return implode("\n", $lines) . "\n";
    }

    /** What the server must have. */
    public static function checks(): array
    {
        $ext = fn(string $e) => extension_loaded($e);
        $writable = fn(string $p) => is_dir($p) && is_writable($p);
        return [
            ['label' => 'PHP 8.3 or newer', 'ok' => PHP_VERSION_ID >= 80300, 'must' => true, 'note' => 'This server: PHP ' . PHP_VERSION],
            ['label' => 'MySQL support (pdo_mysql)', 'ok' => $ext('pdo_mysql'), 'must' => true, 'note' => ''],
            ['label' => 'Secure connections (curl, openssl)', 'ok' => $ext('curl') && $ext('openssl'), 'must' => true, 'note' => ''],
            ['label' => 'Encryption (sodium)', 'ok' => $ext('sodium'), 'must' => true, 'note' => ''],
            ['label' => 'Text (mbstring)', 'ok' => $ext('mbstring'), 'must' => true, 'note' => ''],
            ['label' => 'Images (gd)', 'ok' => $ext('gd'), 'must' => false, 'note' => 'Without it, pictures are kept as uploaded (not resized).'],
            ['label' => 'Zip packages (zip)', 'ok' => $ext('zip'), 'must' => false, 'note' => 'Without it, payment methods can\'t be uploaded as zips.'],
            ['label' => 'storage/ is writable', 'ok' => $writable(STORAGE), 'must' => true, 'note' => 'Pages, logs and settings files are written there.'],
            ['label' => 'public/media/ is writable', 'ok' => $writable(ROOT . '/public/media'), 'must' => true, 'note' => 'Pictures you upload are kept there.'],
        ];
    }

    public static function folders(): void
    {
        foreach (['cache/pages', 'visits', 'packages', 'logs', 'tmp', 'sessions', 'private'] as $d) {
            if (!is_dir(STORAGE . '/' . $d)) {
                @mkdir(STORAGE . '/' . $d, 0775, true);
            }
        }
        if (!is_dir(ROOT . '/public/media')) {
            @mkdir(ROOT . '/public/media', 0775, true);
        }
        foreach (['private', 'logs', 'sessions', 'tmp', 'packages', 'visits'] as $d) {
            if (is_dir(STORAGE . '/' . $d) && !is_file(STORAGE . "/$d/.htaccess")) {
                @file_put_contents(STORAGE . "/$d/.htaccess", "Require all denied\n");
            }
        }
    }

    private static function guessCurrency(): string
    {
        $lang = strtolower((string) ($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? ''));
        foreach (['ms' => 'MYR', '-my' => 'MYR', '-sg' => 'SGD', 'id' => 'IDR', '-ph' => 'PHP', 'th' => 'THB', '-gb' => 'GBP', '-in' => 'INR', '-au' => 'AUD',
                  'de' => 'EUR', 'fr' => 'EUR', 'es' => 'EUR', 'it' => 'EUR', 'nl' => 'EUR', 'pt-br' => 'BRL', '-ng' => 'NGN', 'ja' => 'JPY'] as $k => $c) {
            if (str_contains($lang, $k)) {
                return $c;
            }
        }
        return 'USD';
    }
}
