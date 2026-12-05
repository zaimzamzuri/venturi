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
        $done = self::run($_POST, rtrim(url(), '/'));
        if (isset($done['errors'])) {
            $this->show($done['errors']);
            return;
        }
        ['config' => $config, 'uid' => $uid, 'key' => $key] = $done;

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

    /**
     * Install: check the values, then build the tables, the owner account, the first store and the settings.
     * The browser form and `php venturi install` both come here. $siteUrl is the address the site answers at;
     * an https one is kept (pinned), so signing in from another address doesn't change it.
     * Returns ['errors' => [field => message]] or ['config' => config.php's text, 'uid' => owner id, 'key' => APP_KEY].
     * Writing config.php is left to the caller.
     */
    public static function run(array $in, string $siteUrl): array
    {
        $v = array_map(fn($x) => is_string($x) ? trim($x) : $x, $in);
        $v += ['db_host' => '127.0.0.1', 'db_port' => '3306', 'db_pass' => '', 'currency' => 'USD', 'country' => 'US', 'timezone' => 'UTC'];
        $errors = [];
        foreach (['db_host' => 'Database host', 'db_name' => 'Database name', 'db_user' => 'Database user', 'name' => 'Your name', 'store' => 'Store name'] as $k => $label) {
            if ((string) ($v[$k] ?? '') === '') {
                $errors[$k] = "$label is needed.";
            }
        }
        if (!filter_var($v['email'] ?? '', FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Enter a valid email.';
        }
        if (mb_strlen((string) ($v['password'] ?? '')) < 10) {
            $errors['password'] = 'Use at least 10 characters.';
        }
        $currency = strtoupper((string) $v['currency']);
        if (!preg_match('/^[A-Z]{3}$/', $currency)) {
            $errors['currency'] = 'Pick a currency.';
        }
        if (!preg_match('#^https?://[^/\s]+(/[^\s]*)?$#i', $siteUrl)) {
            $errors['url'] = 'Give the address the site answers at, such as https://shop.example.com.';
        }
        if ($errors) {
            return ['errors' => $errors];
        }
        $port = (int) ($v['db_port'] ?: 3306);
        try {
            $pdo = Db::connect((string) $v['db_host'], $port, (string) $v['db_name'], (string) $v['db_user'], (string) $v['db_pass']);
            if ((int) $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'stores'")->fetchColumn() > 0) {
                return ['errors' => ['db_name' => 'This database already has Venturi tables. Use an empty database (or restore config.php).']];
            }
        } catch (\Throwable $e) {
            return ['errors' => ['db' => 'Could not connect: ' . $e->getMessage()]];
        }

        $key = base64_encode(random_bytes(32));
        $db = ['DB_HOST' => (string) $v['db_host'], 'DB_PORT' => $port, 'DB_NAME' => (string) $v['db_name'], 'DB_USER' => (string) $v['db_user'], 'DB_PASS' => (string) $v['db_pass']];
        $config = self::config($db + ['APP_KEY' => $key]);
        // Define the constants for this request, then build everything.
        foreach ($db + ['APP_KEY' => $key] as $k => $val) {
            if (!defined($k)) {
                define($k, $val);
            }
        }
        Migrator::up();
        $email = strtolower((string) $v['email']);
        $uid = Db::insert('users', ['name' => mb_substr((string) $v['name'], 0, 120), 'email' => $email, 'password' => password_hash((string) $v['password'], PASSWORD_DEFAULT),
            'role' => 'owner', 'created_at' => now()]);
        $tz = in_array($v['timezone'], \DateTimeZone::listIdentifiers(), true) ? $v['timezone'] : 'UTC';
        Db::insert('stores', ['name' => mb_substr((string) $v['store'], 0, 120), 'slug' => slugify((string) $v['store'], 40), 'prefix' => '', 'currency' => $currency,
            'country' => strtoupper(substr((string) $v['country'], 0, 2)) ?: 'US', 'email' => $email, 'timezone' => $tz,
            'theme' => json_encode(\Venturi\Theme::defaults()), 'settings' => '{}', 'created_at' => now(), 'updated_at' => now()]);
        $siteUrl = rtrim($siteUrl, '/');
        Db::run("INSERT INTO settings (k, v) VALUES ('installed_at', ?), ('version', ?), ('mail_from_email', ?), ('mail_from_name', ?), ('site_url', ?), ('site_url_pinned', ?)",
            [now(), VENTURI_VERSION, $email, mb_substr((string) $v['store'], 0, 120), $siteUrl, str_starts_with(strtolower($siteUrl), 'https://') ? '1' : '0']);
        return ['config' => $config, 'uid' => $uid, 'key' => $key];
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
