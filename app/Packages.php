<?php
// Packages: payment methods and modules. Built-in ones live in packages/<id>/, uploaded ones in
// storage/packages/<id>/. Both have the same shape:
//
//   venturi.json   what it is: id, type ("payment" or "module"), name, version, ...
//   gateway.php    (payment) namespace Pkg\<Studly>; class Gateway extends \Venturi\PaymentGateway
//   module.php     (module)  namespace Pkg\<Studly>; class Module extends \Venturi\Module
//   icon.svg       a square icon
//   README.md      optional; migrations/*.sql optional (modules)
//
// Whether each one is on, and its settings (secrets sealed), are kept in the packages table.

declare(strict_types=1);

namespace Venturi;

final class Packages
{
    public const ID_RULE = '/^[a-z][a-z0-9-]{1,38}$/';
    public const CAPABILITIES = ['redirect', 'one_click', 'refund', 'webhook', 'fixed_return', 'on_page'];
    private const ALLOWED_FILES = '/\.(php|json|svg|png|webp|md|txt|sql|css|js)$/i';

    private static ?array $all = null;
    private static array $instances = [];
    /** Code files that have loaded fine before, as id => path|time|size (storage/cache/packages-ok.php). */
    private static ?array $loadedOk = null;
    /** Each package's settings as stored (sealed), read with the list: kept here, never in what the list returns. */
    private static array $sealed = [];
    private static array $problems = [];
    /** Modules started in this process, and the packages_rev setting when they started. */
    private static array $booted = [];
    private static ?string $rev = null;

    /** Every package by id: built-in first, then uploaded. */
    public static function all(): array
    {
        if (self::$all !== null) {
            return self::$all;
        }
        self::$all = [];
        self::$sealed = [];
        $rows = [];
        if (INSTALLED) {
            try {
                foreach (Db::all('SELECT * FROM packages') as $r) {
                    $rows[$r['id']] = $r;
                }
            } catch (\Throwable) {
                // before the first migration
            }
        }
        foreach (self::manifests() as $file => [$m, $err]) {
            $dir = dirname($file);
            $builtin = str_starts_with($file, ROOT . '/packages/');
            $id = is_array($m) ? (string) ($m['id'] ?? basename($dir)) : basename($dir);
            if ($err !== null || $id !== basename($dir)) {
                self::$problems[basename($dir)] = $err ?? "The folder must be named after the id ($id).";
                continue;
            }
            if (isset(self::$all[$id])) {
                self::$problems[$id . ' (upload)'] = "The id '$id' is already used by a built-in package.";
                continue;
            }
            $row = $rows[$id] ?? null;
            self::$all[$id] = [
                'id' => $id,
                'type' => $m['type'],
                'name' => (string) $m['name'],
                'version' => (string) ($m['version'] ?? '1.0.0'),
                'description' => (string) ($m['description'] ?? ''),
                'author' => (string) ($m['author'] ?? ''),
                'homepage' => (string) ($m['homepage'] ?? ''),
                'currencies' => array_values(array_map('strtoupper', (array) ($m['currencies'] ?? []))),
                'countries' => array_values(array_map('strtoupper', (array) ($m['countries'] ?? []))),
                'capabilities' => array_values(array_intersect((array) ($m['capabilities'] ?? []), self::CAPABILITIES)),
                'offline' => !empty($m['offline']),
                'manifest' => $m,
                'dir' => $dir,
                'builtin' => $builtin,
                'enabled' => (bool) ($row['enabled'] ?? false),
                'installed' => $row !== null,
            ];
            self::$sealed[$id] = (string) ($row['settings'] ?? '');
        }
        return self::$all;
    }

    public static function get(string $id): ?array
    {
        return self::all()[$id] ?? null;
    }

    /** Packages of one type ('payment' or 'module'). */
    public static function ofType(string $type): array
    {
        return array_filter(self::all(), fn($p) => $p['type'] === $type);
    }

    /** Problems found while reading packages, as folder => message, for Studio to show. */
    public static function problems(): array
    {
        self::all();
        return self::$problems;
    }

    // ---- Settings and on/off ---------------------------------------------------------------

    /** True when the package is installed and turned on. */
    public static function on(string $id): bool
    {
        return !empty(self::get($id)['enabled']);
    }

    public static function settings(string $id): array
    {
        $row = Db::one('SELECT settings FROM packages WHERE id = ?', [$id]);
        return self::open($row ? (string) $row['settings'] : '');
    }

    private static function open(string $sealed): array
    {
        $v = json_decode($sealed === '' ? '' : Crypto::open($sealed), true);
        return is_array($v) ? $v : [];
    }

    public static function saveSettings(string $id, array $values): void
    {
        self::ensureRow($id);
        Db::update('packages', ['settings' => Crypto::seal(json_encode($values, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)), 'updated_at' => now()], 'id = ?', [$id]);
        self::$all = null;
        unset(self::$instances[$id]);
        self::changed();
    }

    public static function setEnabled(string $id, bool $on): void
    {
        self::ensureRow($id);
        Db::update('packages', ['enabled' => $on ? 1 : 0, 'updated_at' => now()], 'id = ?', [$id]);
        self::$all = null;
        unset(self::$instances[$id]);
        self::changed();
    }

    private static function ensureRow(string $id): void
    {
        $p = self::get($id);
        Db::run('INSERT IGNORE INTO packages (id, enabled, settings, version, installed_at, updated_at) VALUES (?, 0, ?, ?, ?, ?)',
            [$id, Crypto::seal('{}'), $p['version'] ?? '', now(), now()]);
    }

    // ---- Loading -----------------------------------------------------------------------------

    /** The gateway object of a payment package, or null (with the reason in problems()). */
    public static function gateway(string $id): ?PaymentGateway
    {
        $p = self::get($id);
        if (!$p || $p['type'] !== 'payment') {
            return null;
        }
        $obj = self::instance($p, 'gateway.php', 'Gateway', PaymentGateway::class);
        return $obj instanceof PaymentGateway ? $obj : null;
    }

    public static function module(string $id): ?Module
    {
        $p = self::get($id);
        if (!$p || $p['type'] !== 'module') {
            return null;
        }
        $obj = self::instance($p, 'module.php', 'Module', Module::class);
        return $obj instanceof Module ? $obj : null;
    }

    /** Load every module that is on, and let it register its hooks and routes. */
    public static function bootModules(?string $rev = null): void
    {
        // The settings were read moments ago, at the start of this request or worker run: no need to ask again.
        self::$rev = $rev ?? (string) Settings::get('packages_rev', '');
        foreach (self::ofType('module') as $p) {
            if ($p['enabled'] && ($m = self::module($p['id']))) {
                self::$booted[] = $p['id'];
                try {
                    $m->boot();
                } catch (\Throwable $e) {
                    Log::error($e);
                    self::$problems[$p['id']] = $p['name'] . ' could not start: ' . $e->getMessage();
                }
            }
        }
    }

    /**
     * Run before each background job. When a package was turned on or off, installed, removed or
     * its settings saved since the modules started (in this request, or in Studio while a worker
     * runs), start the modules again, so the job (a publish, an ad event) sees the change.
     * An uploaded new version of a module that is already loaded runs from the next process on.
     */
    public static function refreshModules(): void
    {
        $now = self::rev();
        if (self::$rev === null || $now === self::$rev) {
            return;
        }
        foreach (self::$booted as $id) {
            Hooks::forget('module:' . $id);
            Jobs::forget($id . '.');
        }
        self::$booted = [];
        self::forget();
        self::bootModules($now);
    }

    /** Changes whenever a package changes (see refreshModules). Read fresh: another process may have changed it. */
    private static function rev(): string
    {
        return (string) (Db::one("SELECT v FROM settings WHERE k = 'packages_rev'")['v'] ?? '');
    }

    private static function changed(): void
    {
        Settings::set('packages_rev', token(8));
    }

    /** Payment methods that are on, ready, and take $currency. */
    public static function gatewaysFor(string $currency): array
    {
        $out = [];
        foreach (self::ofType('payment') as $p) {
            if (!$p['enabled'] || ($p['currencies'] && !in_array(strtoupper($currency), $p['currencies'], true))) {
                continue;
            }
            $g = self::gateway($p['id']);
            if ($g && $g->ready() === null) {
                $out[$p['id']] = $p + ['gateway' => $g];
            }
        }
        return $out;
    }

    /**
     * What a ready payment method does on its service's side after a save (its afterSave()). What it has to
     * say to the admin is returned, and stays on its settings page until the next save.
     */
    public static function afterSave(array $p, PaymentGateway $g): ?string
    {
        try {
            $note = $g->afterSave();
        } catch (\Throwable $e) {
            Log::error($e);
            $note = 'Venturi couldn\'t reach ' . $p['name'] . ' to finish: ' . mb_substr($e->getMessage(), 0, 200);
        }
        $all = self::settings($p['id']);
        if ((string) ($all['_note'] ?? '') !== (string) $note) {
            $all['_note'] = (string) $note;
            self::saveSettings($p['id'], $all);
        }
        return $note;
    }

    /** A store has a new address: payment methods with their own form on order forms tell their service. */
    public static function addressesChanged(): void
    {
        foreach (self::ofType('payment') as $p) {
            $g = $p['enabled'] ? self::gateway($p['id']) : null;
            if ($g && $g->can('on_page') && $g->ready() === null && ($note = self::afterSave($p, $g)) !== null) {
                Log::warning($p['name'] . ', after a store\'s address changed: ' . $note);
            }
        }
    }

    /** The namespace of a package: "mercado-pago" => "Pkg\MercadoPago". */
    public static function ns(string $id): string
    {
        return 'Pkg\\' . str_replace(' ', '', ucwords(str_replace('-', ' ', $id)));
    }

    /**
     * Load a package's class. A file that stops PHP while loading (a fatal error) would stop every
     * page with it, so a mark is left in storage/tmp while it loads: if the mark is still there
     * more than 10 s later, the load never finished, and the package stays off until its files change.
     */
    private static function instance(array $p, string $file, string $class, string $base): ?object
    {
        if (isset(self::$instances[$p['id']])) {
            return self::$instances[$p['id']];
        }
        $path = $p['dir'] . '/' . $file;
        $fqcn = self::ns($p['id']) . '\\' . $class;
        if (!is_file($path)) {
            self::$problems[$p['id']] = "$file is missing.";
            return null;
        }
        $stamp = @filemtime($path) . '-' . @filesize($path);
        // The crash guard: a mark written before the code loads and removed after, so code that stops PHP outright
        // is switched off next time. Code that has loaded fine before skips it: no disk writes on every visit.
        $guard = (self::loadedOk()[$p['id']] ?? '') !== $path . '|' . $stamp;
        $marks = STORAGE . '/tmp/loading';
        $mark = $marks . '/' . $p['id'];
        if ($guard) {
            if (is_file($mark) && trim((string) @file_get_contents($mark)) === $stamp && @filemtime($mark) < time() - 10) {
                self::$problems[$p['id']] = $p['name'] . ' is switched off: it stopped PHP the last time it loaded (see the error log). Upload a fixed version.';
                return null;
            }
            if (!is_dir($marks)) {
                @mkdir($marks, 0775, true);
            }
            @file_put_contents($mark, $stamp);
        }
        try {
            if (!class_exists($fqcn, false)) {
                require_once $path;
            }
            if (!class_exists($fqcn, false)) {
                self::$problems[$p['id']] = "$file has no class $fqcn.";
                return null;
            }
            if (!is_subclass_of($fqcn, $base)) {
                self::$problems[$p['id']] = "$fqcn must extend \\$base.";
                return null;
            }
            $settings = !INSTALLED ? [] : (isset(self::$sealed[$p['id']]) ? self::open(self::$sealed[$p['id']]) : self::settings($p['id']));
            $obj = (new $fqcn())->bind($p['manifest'], $settings);
            if ($guard) {
                self::rememberOk($p['id'], $path . '|' . $stamp);
            }
            return self::$instances[$p['id']] = $obj;
        } catch (\Throwable $e) {
            Log::error($e);
            self::$problems[$p['id']] = $p['name'] . ' could not load: ' . $e->getMessage() . ' (line ' . $e->getLine() . ')';
            return null;
        } finally {
            if ($guard) {
                @unlink($mark);
            }
        }
    }

    /**
     * Every venturi.json, read and checked, as file => [manifest or null, what is wrong or null]. Kept in
     * storage/cache/packages.php until a manifest is added, removed or changed (or Venturi is updated), so a
     * visit doesn't read and check every file again.
     */
    private static function manifests(): array
    {
        $files = array_merge(glob(ROOT . '/packages/*/venturi.json') ?: [], glob(STORAGE . '/packages/*/venturi.json') ?: []);
        $sig = VENTURI_VERSION;
        foreach ($files as $f) {
            $sig .= "\n" . $f . '|' . @filemtime($f) . '|' . @filesize($f);
        }
        $sig = md5($sig);
        $cache = STORAGE . '/cache/packages.php';
        $c = is_file($cache) ? @include $cache : null;
        if (is_array($c) && ($c['sig'] ?? '') === $sig && is_array($c['files'] ?? null)) {
            return $c['files'];
        }
        $out = [];
        foreach ($files as $f) {
            $m = json_decode((string) @file_get_contents($f), true);
            $out[$f] = is_array($m) ? [$m, self::checkManifest($m)] : [null, 'venturi.json is not valid JSON.'];
        }
        self::cacheWrite($cache, ['sig' => $sig, 'files' => $out]);
        return $out;
    }

    private static function loadedOk(): array
    {
        if (self::$loadedOk === null) {
            $f = STORAGE . '/cache/packages-ok.php';
            $v = is_file($f) ? @include $f : null;
            self::$loadedOk = is_array($v) ? $v : [];
        }
        return self::$loadedOk;
    }

    private static function rememberOk(string $id, string $stamp): void
    {
        self::$loadedOk = self::loadedOk();
        self::$loadedOk[$id] = $stamp;
        self::cacheWrite(STORAGE . '/cache/packages-ok.php', self::$loadedOk);
    }

    /** Write a PHP file that returns $value, in one step (other visits never read half a file). Fine to fail. */
    private static function cacheWrite(string $file, array $value): void
    {
        if (!is_dir(dirname($file))) {
            @mkdir(dirname($file), 0775, true);
        }
        $tmp = $file . '.' . getmypid() . '.tmp';
        if (@file_put_contents($tmp, "<?php\n// Written by Venturi. Safe to delete: it is written again.\nreturn " . var_export($value, true) . ";\n", LOCK_EX) === false) {
            return;
        }
        @chmod($tmp, 0644); // run as PHP: never writable by others, whatever the server's umask
        @rename($tmp, $file) ?: @unlink($tmp);
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($file, true);
        }
    }

    // ---- Checking a manifest -----------------------------------------------------------------

    /** Null when venturi.json is fine, else what is wrong (one sentence). */
    public static function checkManifest(array $m): ?string
    {
        $id = (string) ($m['id'] ?? '');
        if (!preg_match(self::ID_RULE, $id)) {
            return 'id must be 2-39 characters: lowercase letters, digits and -, starting with a letter.';
        }
        // Background jobs are named "<id>.<job>": these would collide with Venturi's own.
        if (in_array($id, ['order', 'mail', 'publish', 'daily', 'venturi', 'core', 'studio'], true)) {
            return "the id \"$id\" is kept for Venturi itself: pick another.";
        }
        if (!in_array($m['type'] ?? '', ['payment', 'module'], true)) {
            return 'type must be "payment" or "module".';
        }
        if (trim((string) ($m['name'] ?? '')) === '' || mb_strlen((string) $m['name']) > 60) {
            return 'name is missing or longer than 60 characters.';
        }
        if (isset($m['version']) && !preg_match('/^\d+\.\d+\.\d+([-.+][0-9A-Za-z.-]+)?$/', (string) $m['version'])) {
            return 'version must look like 1.0.0.';
        }
        foreach ((array) ($m['currencies'] ?? []) as $c) {
            if (!preg_match('/^[A-Za-z]{3}$/', (string) $c)) {
                return "currencies must be ISO 4217 codes like \"USD\" (found \"$c\").";
            }
        }
        foreach ((array) ($m['capabilities'] ?? []) as $c) {
            if (!in_array($c, self::CAPABILITIES, true)) {
                return 'capabilities can only be: ' . implode(', ', self::CAPABILITIES) . " (found \"$c\").";
            }
        }
        if (isset($m['requires']) && version_compare(VENTURI_VERSION, ltrim((string) $m['requires'], '>=v '), '<')) {
            return 'it needs Venturi ' . $m['requires'] . ' (this is ' . VENTURI_VERSION . ').';
        }
        return null;
    }

    // ---- Installing a zip ----------------------------------------------------------------------

    /**
     * Check and install an uploaded zip. Returns ['ok' => true, 'id' => ..., 'updated' => bool] or
     * ['ok' => false, 'error' => what is wrong, 'details' => [more lines]].
     * Nothing is installed unless every check passes. A new package starts switched off.
     */
    public static function installZip(string $zipPath): array
    {
        $check = self::inspectZip($zipPath);
        if (!$check['ok']) {
            return $check;
        }
        $m = $check['manifest'];
        $id = $m['id'];
        $existing = self::get($id);
        if ($existing && $existing['builtin']) {
            return ['ok' => false, 'error' => "The id \"$id\" belongs to a built-in package. Give yours another id in venturi.json.", 'details' => []];
        }
        $staging = STORAGE . '/tmp/pkg-' . token(8);
        @mkdir($staging, 0775, true);
        $zip = new \ZipArchive();
        $zip->open($zipPath);
        foreach ($check['files'] as $inZip => $rel) {
            $to = $staging . '/' . $rel;
            @mkdir(dirname($to), 0775, true);
            file_put_contents($to, (string) $zip->getFromName($inZip));
        }
        $zip->close();

        // Load it once in this process (with the crash guard) before it replaces anything.
        $class = $m['type'] === 'payment' ? 'Gateway' : 'Module';
        $fqcn = self::ns($id) . '\\' . $class;
        if (class_exists($fqcn, false)) {
            // The old version is already loaded in this request: its replacement is checked on the next one.
        } else {
            try {
                require_once $staging . '/' . ($m['type'] === 'payment' ? 'gateway.php' : 'module.php');
                $base = $m['type'] === 'payment' ? PaymentGateway::class : Module::class;
                if (!class_exists($fqcn, false) || !is_subclass_of($fqcn, $base)) {
                    self::rmdir($staging);
                    return ['ok' => false, 'error' => "The package must define $fqcn extending \\$base.", 'details' => []];
                }
                $obj = (new $fqcn())->bind($m, []);
                $obj->fields();
            } catch (\Throwable $e) {
                self::rmdir($staging);
                return ['ok' => false, 'error' => 'The package failed when loaded: ' . $e->getMessage() . ' (line ' . $e->getLine() . ').', 'details' => []];
            }
        }

        $dest = STORAGE . '/packages/' . $id;
        @mkdir(STORAGE . '/packages', 0775, true);
        if (is_dir($dest)) {
            self::rmdir($dest);
        }
        rename($staging, $dest);
        Db::run('INSERT INTO packages (id, enabled, settings, version, installed_at, updated_at) VALUES (?, 0, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE version = VALUES(version), updated_at = VALUES(updated_at)',
            [$id, Crypto::seal('{}'), (string) ($m['version'] ?? '1.0.0'), now(), now()]);
        self::$all = null;
        self::changed();
        return ['ok' => true, 'id' => $id, 'updated' => $existing !== null, 'warnings' => $check['warnings']];
    }

    /**
     * Read a zip without installing it: layout, manifest, PHP syntax, file types and sizes.
     * Returns ['ok' => bool, 'error' => .., 'details' => [..], 'manifest' => [..], 'files' => [path in zip => path in package], 'warnings' => [..]].
     */
    public static function inspectZip(string $zipPath): array
    {
        $fail = fn(string $error, array $details = []) => ['ok' => false, 'error' => $error, 'details' => $details];
        if (!class_exists(\ZipArchive::class)) {
            return $fail('This server\'s PHP has no zip support (the "zip" extension). Ask your host to turn it on.');
        }
        $zip = new \ZipArchive();
        if ($zip->open($zipPath) !== true) {
            return $fail('That file isn\'t a zip.');
        }
        if ($zip->numFiles > 300) {
            $zip->close();
            return $fail('The zip has more than 300 files.');
        }
        // A package may sit at the top of the zip or inside one folder (AI tools often zip a folder).
        $names = [];
        $total = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $st = $zip->statIndex($i);
            $name = (string) $st['name'];
            if (str_ends_with($name, '/')) {
                continue;
            }
            $zip->getExternalAttributesIndex($i, $os, $attr);
            if ($os === \ZipArchive::OPSYS_UNIX && (($attr >> 16) & 0170000) === 0120000) {
                $zip->close();
                return $fail("The zip contains a link ($name). Packages can only contain plain files.");
            }
            if (str_contains($name, '..') || str_starts_with($name, '/') || str_contains($name, '\\') || preg_match('/^[A-Za-z]:/', $name)) {
                $zip->close();
                return $fail("The zip contains an unsafe path ($name).");
            }
            if (str_starts_with(basename($name), '.') || str_contains($name, '__MACOSX/')) {
                continue;
            }
            $total += (int) $st['size'];
            $names[] = $name;
        }
        if ($total > 10 * 1024 * 1024) {
            $zip->close();
            return $fail('The package is larger than 10 MB unpacked.');
        }
        $prefix = '';
        if (!in_array('venturi.json', $names, true)) {
            $tops = array_unique(array_map(fn($n) => explode('/', $n)[0], $names));
            if (count($tops) === 1 && in_array($tops[0] . '/venturi.json', $names, true)) {
                $prefix = $tops[0] . '/';
            } else {
                $zip->close();
                return $fail('venturi.json must be at the top of the zip (or inside a single folder).');
            }
        }
        $files = [];
        $warnings = [];
        foreach ($names as $n) {
            if ($prefix !== '' && !str_starts_with($n, $prefix)) {
                continue;
            }
            $rel = substr($n, strlen($prefix));
            if (!preg_match(self::ALLOWED_FILES, $rel)) {
                $zip->close();
                return $fail("\"$rel\" isn't a file type packages can contain (php, json, svg, png, webp, md, txt, sql, css, js).");
            }
            $files[$n] = $rel;
        }
        $m = json_decode((string) $zip->getFromName($prefix . 'venturi.json'), true);
        if (!is_array($m)) {
            $zip->close();
            return $fail('venturi.json is not valid JSON.');
        }
        if (($err = self::checkManifest($m)) !== null) {
            $zip->close();
            return $fail('venturi.json: ' . $err);
        }
        $entry = $m['type'] === 'payment' ? 'gateway.php' : 'module.php';
        if (!in_array($entry, $files, true)) {
            $zip->close();
            return $fail("A {$m['type']} package needs $entry at its top.");
        }
        if (in_array('on_page', (array) ($m['capabilities'] ?? []), true) && !in_array('form.js', $files, true)) {
            $zip->close();
            return $fail('venturi.json lists "on_page", so the package needs form.js at its top: the script that draws its form.');
        }
        $ns = self::ns($m['id']);
        $details = [];
        foreach ($files as $inZip => $rel) {
            if (!str_ends_with(strtolower($rel), '.php')) {
                continue;
            }
            $code = (string) $zip->getFromName($inZip);
            try {
                token_get_all($code, TOKEN_PARSE);
            } catch (\ParseError $e) {
                $details[] = "$rel line " . $e->getLine() . ': ' . $e->getMessage();
                continue;
            }
            if (!preg_match('/^\s*namespace\s+' . preg_quote($ns, '/') . '\s*;/m', $code)) {
                $details[] = "$rel must start with: namespace $ns;";
            }
            foreach (['exec', 'shell_exec', 'system', 'passthru', 'proc_open', 'popen', 'eval', 'assert', 'create_function', 'pcntl_exec'] as $fn) {
                if (preg_match('/(?<![\w>$:\\\\])' . $fn . '\s*\(/i', $code)) {
                    $warnings[] = "$rel calls $fn(): payment and module code never needs it.";
                }
            }
            if (preg_match('/\b(require|include)(_once)?\b[^;]*(vendor\/autoload|composer)/i', $code)) {
                $details[] = "$rel loads Composer packages: Venturi packages must be self-contained.";
            }
        }
        if (!in_array('icon.svg', $files, true)) {
            $warnings[] = 'No icon.svg: a plain icon is shown instead.';
        } else {
            $svg = (string) $zip->getFromName($prefix . 'icon.svg');
            if (preg_match('/<script|on\w+\s*=|javascript:/i', $svg)) {
                $details[] = 'icon.svg contains a script: icons must be plain drawings.';
            }
        }
        $zip->close();
        if ($details) {
            return $fail('The package has problems:', $details);
        }
        return ['ok' => true, 'manifest' => $m, 'files' => $files, 'warnings' => $warnings, 'error' => null, 'details' => []];
    }

    /** Remove an uploaded package (built-in ones can only be switched off). */
    public static function remove(string $id): bool
    {
        $p = self::get($id);
        if (!$p || $p['builtin']) {
            return false;
        }
        self::rmdir($p['dir']);
        Db::run('DELETE FROM packages WHERE id = ?', [$id]);
        self::$all = null;
        self::changed();
        return true;
    }

    /** A zip of any package, to share it or keep a copy. Returns the temp file path. */
    public static function export(string $id): ?string
    {
        $p = self::get($id);
        if (!$p) {
            return null;
        }
        $out = STORAGE . '/tmp/' . $id . '-' . $p['version'] . '-' . token(4) . '.zip';
        $zip = new \ZipArchive();
        $zip->open($out, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($p['dir'], \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            $rel = substr($f->getPathname(), strlen($p['dir']) + 1);
            $zip->addFile($f->getPathname(), $id . '/' . str_replace('\\', '/', $rel));
        }
        $zip->close();
        return $out;
    }

    /** The icon as inline SVG (sanitised) or a plain fallback. */
    public static function iconSvg(array $p): string
    {
        $file = $p['dir'] . '/icon.svg';
        $svg = is_file($file) ? (string) file_get_contents($file) : '';
        if ($svg === '' || preg_match('/<script|on\w+\s*=|javascript:|<foreignObject/i', $svg) || strlen($svg) > 40000) {
            $letter = e(mb_strtoupper(mb_substr($p['name'], 0, 1)));
            return '<svg viewBox="0 0 48 48" aria-hidden="true"><rect width="48" height="48" rx="12" fill="currentColor" opacity=".12"/><text x="24" y="31" text-anchor="middle" font-size="20" font-weight="700" fill="currentColor">' . $letter . '</text></svg>';
        }
        $svg = preg_replace('/<\?xml.*?\?>|<!DOCTYPE.*?>/s', '', $svg);
        return preg_replace('/<svg\b/', '<svg aria-hidden="true" focusable="false"', (string) $svg, 1);
    }

    private static function rmdir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $f) {
            $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
        }
        @rmdir($dir);
    }

    /** @internal tests */
    public static function forget(): void
    {
        self::$all = null;
        self::$sealed = [];
        self::$instances = [];
        self::$problems = [];
    }
}
