<?php
// Venturi's own checks. Run them from the Venturi folder:
//
//   php tests/run.php                                  what needs no database (a few seconds)
//   VENTURI_TEST_DB=venturi_tests php tests/run.php    everything, including whole sales
//
// The second form needs an EMPTY database of its own, on the server and with the user that
// config.php names:  CREATE DATABASE venturi_tests;  GRANT ALL ON venturi_tests.* TO 'venturi'@'localhost';
// It refuses the shop's own database and any database holding tables it didn't make. Pages it
// publishes and logs it writes go to a temporary folder that is removed at the end.
// Plain PHP, nothing to install. Exit code 0 when every check passes, 1 when one fails.

declare(strict_types=1);

use Venturi\Checkout;
use Venturi\Countries;
use Venturi\Crypto;
use Venturi\Db;
use Venturi\Flow;
use Venturi\Hooks;
use Venturi\Jobs;
use Venturi\Lang;
use Venturi\Markdown;
use Venturi\Migrator;
use Venturi\Money;
use Venturi\Orders;
use Venturi\Packages;
use Venturi\PaymentGateway;
use Venturi\Publisher;
use Venturi\Settings;
use Venturi\Theme;
use Venturi\Words;

if (PHP_SAPI !== 'cli') {
    exit("Run this from the command line: php tests/run.php\n");
}

define('STORAGE', sys_get_temp_dir() . '/venturi-tests-' . getmypid() . '-' . bin2hex(random_bytes(3)));
mkdir(STORAGE . '/tmp', 0775, true);
register_shutdown_function(fn() => remove_tree(STORAGE));
require dirname(__DIR__) . '/app/boot.php';
if (!defined('APP_KEY')) {
    define('APP_KEY', base64_encode(random_bytes(32))); // no config.php: a key for this run only
}

/** The checks' bookkeeping: sections of checks, each line "ok" or why not. */
final class T
{
    public static int $passed = 0;
    public static array $failed = [];
    private static int $ok = 0;
    private static array $bad = [];

    public static function section(string $name, callable $fn): void
    {
        self::$ok = 0;
        self::$bad = [];
        try {
            $fn();
        } catch (\Throwable $e) {
            self::$bad[] = 'stopped: ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')';
        }
        $line = str_pad($name . ' ', 50, '.') . ' ';
        echo $line . (self::$bad ? count(self::$bad) . ' FAILED, ' . self::$ok . ' ok' : self::$ok . ' ok') . "\n";
        foreach (self::$bad as $why) {
            echo "    FAIL $why\n";
            self::$failed[] = "$name: $why";
        }
        self::$passed += self::$ok;
    }

    public static function ok(string $what, bool $passed, string $why = ''): void
    {
        if ($passed) {
            self::$ok++;
        } else {
            self::$bad[] = $what . ($why !== '' ? " ($why)" : '');
        }
    }

    public static function same(string $what, mixed $got, mixed $want): void
    {
        self::ok($what, $got === $want, 'got ' . self::show($got) . ', expected ' . self::show($want));
    }

    private static function show(mixed $v): string
    {
        return mb_strimwidth((string) preg_replace('/\s+/', ' ', var_export($v, true)), 0, 200, '...');
    }
}

function remove_tree(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $f) {
        $f->isDir() && !$f->isLink() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
    }
    @rmdir($dir);
}

/** Every .php file under these folders. */
function php_files(array $dirs): array
{
    $out = [];
    foreach ($dirs as $dir) {
        if (is_file($dir)) {
            $out[] = $dir;
            continue;
        }
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $f) {
            if (str_ends_with($f->getFilename(), '.php') && !str_contains($f->getPathname(), DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR)) {
                $out[] = $f->getPathname();
            }
        }
    }
    sort($out);
    return $out;
}

/** A zip of a folder, as someone would upload it. */
function zip_dir(string $dir, string $zipPath): void
{
    $zip = new ZipArchive();
    $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $f) {
        $zip->addFile($f->getPathname(), str_replace('\\', '/', substr($f->getPathname(), strlen($dir) + 1)));
    }
    $zip->close();
}

/** A zip made of [name => contents]. */
function zip_of(array $files): string
{
    static $n = 0;
    $path = STORAGE . '/tmp/made-' . (++$n) . '.zip';
    $zip = new ZipArchive();
    $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    foreach ($files as $name => $body) {
        $zip->addFromString($name, $body);
    }
    $zip->close();
    return $path;
}

/** The placeholders in a phrase ("%s", "{name}"), sorted, so a translation must keep the same ones. */
function placeholders(string $s): array
{
    preg_match_all('/%(?:\d\$)?s|\{[a-z_]+\}/', $s, $m);
    $p = array_map(fn($x) => preg_replace('/^%\d\$s$/', '%s', $x), $m[0]);
    sort($p);
    return $p;
}

echo 'Venturi ' . VENTURI_VERSION . ' checks, PHP ' . PHP_VERSION . "\n\n";

// =================================================================================================
// Without a database
// =================================================================================================

T::section('Every PHP file parses', function () {
    $files = php_files([ROOT . '/app', ROOT . '/views', ROOT . '/packages', ROOT . '/public', ROOT . '/tests', ROOT . '/venturi']);
    foreach ($files as $f) {
        try {
            token_get_all((string) file_get_contents($f), TOKEN_PARSE);
            T::ok($f, true);
        } catch (\ParseError $e) {
            T::ok(substr($f, strlen(ROOT) + 1) . ' line ' . $e->getLine(), false, $e->getMessage());
        }
    }
    T::ok('no Composer, no npm: nothing to install', !is_file(ROOT . '/composer.json') && !is_file(ROOT . '/package.json') && !is_dir(ROOT . '/vendor'));
});

T::section('Money', function () {
    T::same('ringgit', Money::format(4990, 'MYR'), 'RM 49.90');
    T::same('dollars with thousands', Money::format(120000, 'USD'), '$1,200.00');
    T::same('yen has no decimals', Money::format(5000, 'JPY'), '¥5,000');
    T::same('dinar has three', Money::format(1500, 'KWD'), 'KD 1.500');
    T::same('a refund shows a minus', Money::format(-990, 'EUR'), '−€9.90');
    T::same('major units', Money::major(4990, 'MYR'), '49.90');
    T::same('major units, yen', Money::major(5000, 'JPY'), '5000');
    T::same('typed "49.9"', Money::parse('49.9', 'MYR'), 4990);
    T::same('typed "RM 10"', Money::parse('RM 10', 'MYR'), 1000);
    T::same('typed "1,200"', Money::parse('1,200', 'USD'), 120000);
    T::same('typed "1.234,56"', Money::parse('1.234,56', 'EUR'), 123456);
    T::same('typed yen', Money::parse('5000', 'JPY'), 5000);
    T::same('not a price', Money::parse('free', 'USD'), null);
    $odd = array_keys(array_filter(Money::CURRENCIES, fn($c) => !is_string($c[0]) || $c[0] === '' || !is_string($c[1]) || !in_array($c[2], [0, 2, 3], true)));
    T::same('every currency has a symbol, a name and 0, 2 or 3 decimals', $odd, []);
});

T::section('Phone numbers (WhatsApp, ad matching)', function () {
    T::same('a local Malaysian number', Countries::intl('012-345 6789', 'MY'), '60123456789');
    T::same('a local Indonesian number', Countries::intl('0812-3456-7890', 'ID'), '6281234567890');
    T::same('already international', Countries::intl('+60 12-345 6789', 'ID'), '60123456789');
    T::same('with 00 in front', Countries::intl('0060123456789', 'MY'), '60123456789');
    T::same('country code without the +', Countries::intl('60123456789', 'MY'), '60123456789');
    T::same('Italy keeps its leading 0', Countries::intl('06 1234 5678', 'IT'), '390612345678');
    T::same('an unknown country', Countries::intl('0123456789', 'ZZ'), '');
    T::same('no digits at all', Countries::intl('n/a', 'MY'), '');
    T::same('country names', Countries::name('MY'), 'Malaysia');
    T::same('every dialling code belongs to a listed country', array_values(array_diff(array_keys(Countries::DIAL), array_keys(Countries::ALL))), []);
});

T::section('Campaign tags', function () {
    $t = \Venturi\Orders::sourceNames(['src' => 'facebook', 'cmp' => 'raya', 'med' => '', 'fbc' => 'fb.1.2.abc']);
    T::same('short tags also read under their usual names', [$t['utm_source'] ?? '', $t['utm_campaign'] ?? '', $t['utm_medium'] ?? null], ['facebook', 'raya', null]);
    T::same('ad click ids stay', $t['fbc'] ?? '', 'fb.1.2.abc');
    T::same('a usual name already there wins', \Venturi\Orders::sourceNames(['src' => 'a', 'utm_source' => 'b'])['utm_source'], 'b');
});

T::section('Markdown (package READMEs)', function () {
    $h = Markdown::html("# Title\n\nHello <script>alert(1)</script> **bold** and *it*.\n\n- [Docs](https://example.com/a?b=1&c=2)\n- [bad](javascript:alert(1))\n\n```\n<b>code</b>\n```");
    T::ok('no raw HTML gets through', !str_contains($h, '<script'));
    T::ok('it shows as text instead', str_contains($h, '&lt;script&gt;'));
    T::ok('bold and italic', str_contains($h, '<b>bold</b>') && str_contains($h, '<i>it</i>'));
    T::ok('https links work', str_contains($h, 'href="https://example.com/a?b=1&amp;c=2"'));
    T::ok('javascript: links do not', !str_contains($h, 'javascript:alert(1)"') && !str_contains($h, 'href="javascript'));
    T::ok('code blocks are escaped', str_contains($h, '&lt;b&gt;code&lt;/b&gt;'));
    T::ok('a top heading becomes a small one (the card has the title)', str_contains($h, '<h3>Title</h3>'));
});

T::section('Built-in packages', function () {
    foreach (glob(ROOT . '/packages/*', GLOB_ONLYDIR) ?: [] as $dir) {
        $id = basename($dir);
        $m = json_decode((string) @file_get_contents("$dir/venturi.json"), true);
        if (!is_array($m)) {
            T::ok("$id: venturi.json is valid JSON", false);
            continue;
        }
        T::same("$id: venturi.json", Packages::checkManifest($m), null);
        T::same("$id: its id is its folder's name", $m['id'] ?? '', $id);
        $entry = ($m['type'] ?? '') === 'payment' ? 'gateway.php' : 'module.php';
        T::ok("$id: has $entry and icon.svg", is_file("$dir/$entry") && is_file("$dir/icon.svg"));
        zip_dir($dir, $zip = STORAGE . "/tmp/$id.zip");
        $r = Packages::inspectZip($zip);
        T::ok("$id: zipped, it passes the upload checks", $r['ok'], trim(($r['error'] ?? '') . ' ' . implode(' ', $r['details'] ?? [])));
        T::same("$id: no warnings", $r['warnings'] ?? [], []);
    }
});

T::section('Upload checks refuse bad packages', function () {
    $manifest = fn(array $over = []) => json_encode($over + ['id' => 'bad-probe', 'type' => 'module', 'name' => 'Probe', 'version' => '1.0.0']);
    $module = "<?php\nnamespace Pkg\\BadProbe;\n\nfinal class Module extends \\Venturi\\Module\n{\n}\n";
    $icon = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/></svg>';
    $good = Packages::inspectZip(zip_of(['venturi.json' => $manifest(), 'module.php' => $module, 'icon.svg' => $icon]));
    T::ok('a correct package passes', $good['ok'], (string) ($good['error'] ?? ''));
    $folder = Packages::inspectZip(zip_of(['bad-probe/venturi.json' => $manifest(), 'bad-probe/module.php' => $module, 'bad-probe/icon.svg' => $icon]));
    T::ok('... also zipped inside a folder (as AI tools often do)', $folder['ok'], (string) ($folder['error'] ?? ''));
    $cases = [
        'a reserved id' => ['venturi.json' => $manifest(['id' => 'order']), 'module.php' => $module],
        'an id with capitals' => ['venturi.json' => $manifest(['id' => 'Bad']), 'module.php' => $module],
        'a newer Venturi than this one' => ['venturi.json' => $manifest(['requires' => '99.0.0']), 'module.php' => $module],
        'a type that does not exist' => ['venturi.json' => $manifest(['type' => 'theme']), 'module.php' => $module],
        'a missing module.php' => ['venturi.json' => $manifest()],
        'another namespace' => ['venturi.json' => $manifest(), 'module.php' => str_replace('BadProbe', 'Other', $module)],
        'PHP that does not parse' => ['venturi.json' => $manifest(), 'module.php' => "<?php\nnamespace Pkg\\BadProbe;\nfunction (\n"],
        'a script in the icon' => ['venturi.json' => $manifest(), 'module.php' => $module, 'icon.svg' => '<svg onload="alert(1)"/>'],
        'a path that climbs out' => ['venturi.json' => $manifest(), 'module.php' => $module, '../evil.txt' => 'hello'],
        'a file type packages never need' => ['venturi.json' => $manifest(), 'module.php' => $module, 'run.sh' => 'echo hi'],
        'Composer packages' => ['venturi.json' => $manifest(), 'module.php' => str_replace("\n\nfinal", "\nrequire __DIR__ . '/vendor/autoload.php';\nfinal", $module)],
        'a broken venturi.json' => ['venturi.json' => '{"id": ', 'module.php' => $module],
    ];
    foreach ($cases as $what => $files) {
        T::ok("refuses $what", !Packages::inspectZip(zip_of($files))['ok']);
    }
    $shell = Packages::inspectZip(zip_of(['venturi.json' => $manifest(), 'icon.svg' => $icon,
        'module.php' => str_replace("{\n}", "{\n    public function boot(): void { shell_exec('ls'); }\n}", $module)]));
    T::ok('warns about shell_exec()', $shell['ok'] && $shell['warnings'] !== []);
});

T::section('The guides for AI match the code', function () {
    $mods = (string) file_get_contents(ROOT . '/docs/MODULES.md');
    $pay = (string) file_get_contents(ROOT . '/docs/PAYMENT_PACKAGE_BLUEPRINT.md');
    foreach ([[$mods, \Venturi\Module::class, 'MODULES.md'], [$pay, PaymentGateway::class, 'PAYMENT_PACKAGE_BLUEPRINT.md']] as [$doc, $class, $file]) {
        preg_match_all('/\$this->(\w+)\(/', $doc, $calls);
        preg_match_all('/function\s+(\w+)\s*\(/', $doc, $defs);
        $r = new ReflectionClass($class);
        $missing = array_values(array_filter(array_unique($calls[1]), fn($m) => !in_array($m, $defs[1], true) && !$r->hasMethod($m)));
        T::same("$file only names methods that exist", $missing, []);
        preg_match_all('/"requires":\s*"([^"]+)"/', $doc, $req);
        foreach ($req[1] as $v) {
            T::ok("$file: its example requires $v, which this version meets", version_compare(VENTURI_VERSION, $v, '>='));
        }
    }
    foreach ((new ReflectionClass(PaymentGateway::class))->getMethods(ReflectionMethod::IS_ABSTRACT) as $m) {
        T::ok("PAYMENT_PACKAGE_BLUEPRINT.md explains {$m->name}()", str_contains($pay, $m->name . '('));
    }
    $fired = [];
    foreach (php_files([ROOT . '/app']) as $f) {
        preg_match_all("/Hooks::(?:fire|filter)\\(\\s*'([a-z_.]+)'/", (string) file_get_contents($f), $m);
        foreach ($m[1] as $h) {
            $fired[$h] = true;
        }
    }
    preg_match_all('/^\| `([a-z_.<>]+)` \| (?:event|filter) \|/m', $mods, $m);
    $documented = array_map(fn($h) => str_replace('<type>', '', $h), $m[1]);
    T::same('every hook Venturi fires is in MODULES.md', array_values(array_diff(array_keys($fired), $documented)), []);
    T::same('every hook in MODULES.md is fired', array_values(array_diff($documented, array_keys($fired))), []);
});

T::section('Translations', function () {
    $words = (new ReflectionClass(Lang::class))->getConstant('WORDS');
    $phrases = array_column(Lang::phrases(), 0);
    $all = array_values(array_unique(array_merge($phrases, array_column(Words::KEYS, 0))));
    T::same('no phrase is listed twice', count($phrases), count(array_unique($phrases)));
    foreach (Lang::NAMES as $code => $name) {
        if ($code === 'en') {
            continue;
        }
        $tr = (array) ($words[$code] ?? []);
        T::same("$name: nothing missing", array_values(array_diff($all, array_keys($tr))), []);
        T::same("$name: nothing left over", array_values(array_diff(array_keys($tr), $all)), []);
        T::same("$name: no empty translation", array_keys(array_filter($tr, fn($t) => trim((string) $t) === '')), []);
        T::same("$name: placeholders kept (%s, {name})", array_keys(array_filter($tr, fn($t, $en) => placeholders((string) $en) !== placeholders((string) $t), ARRAY_FILTER_USE_BOTH)), []);
    }
    $used = [];
    foreach (php_files([ROOT . '/app', ROOT . '/views', ROOT . '/packages']) as $f) {
        preg_match_all("/Lang::t\\(\\s*'((?:[^'\\\\]|\\\\.)*)'/", (string) file_get_contents($f), $m);
        foreach ($m[1] as $s) {
            $used[stripslashes($s)] = true;
        }
    }
    T::same('every phrase buyers see can be reworded (Settings > Wording)', array_values(array_diff(array_keys($used), $phrases)), []);
    T::same('a translation', Lang::t('Continue', 'de'), 'Weiter');
    T::same('an unknown language falls back to English', Lang::t('Continue', 'xx'), 'Continue');
    $store = ['currency' => 'EUR', 'locale' => 'de', 'settings' => ['words' => ['Continue' => "Los geht's"]]];
    T::same("the owner's own words win", Lang::t('Continue', $store), "Los geht's");
    T::same('placeholders are filled in', Words::fill('Hi {name}, order #{order}', ['name' => 'Aina', 'order' => 1001]), 'Hi Aina, order #1001');
});

T::section('Hooks', function () {
    $log = [];
    Hooks::on('t.event', function () use (&$log) { $log[] = 'late'; }, 20);
    Hooks::on('t.event', function () use (&$log) { $log[] = 'early'; }, 5);
    Hooks::on('t.event', function () { throw new RuntimeException('a broken listener (expected by the tests)'); }, 10, 'module:broken');
    Hooks::on('t.event', function () use (&$log) { $log[] = 'normal'; }, 10);
    Hooks::fire('t.event');
    T::same('listeners run by priority; a failing one does not stop the rest', $log, ['early', 'normal', 'late']);
    Hooks::on('t.filter', fn(string $v) => $v . 'b', 10, 'module:probe');
    Hooks::on('t.filter', fn(string $v) => $v . 'c', 10);
    T::same('a filter passes the value along', Hooks::filter('t.filter', 'a'), 'abc');
    Hooks::forget('module:probe');
    T::same("forget() removes only that module's listeners", Hooks::filter('t.filter', 'a'), 'ac');
    T::ok('has()', Hooks::has('t.filter') && !Hooks::has('t.nothing'));
});

T::section('Page security policy', function () {
    $csp = Publisher::cspFor(['abc='], ['script' => ['https://ok.example.com', "'unsafe-eval'", 'http://plain.example.com', 'https://x.example.com; script-src *'],
        'connect' => ['https://*.example.com:8443']]);
    T::ok('a listed https address is allowed', str_contains($csp, 'https://ok.example.com'));
    T::ok("'unsafe-eval' is dropped", !str_contains($csp, 'unsafe-eval'));
    T::ok('plain http is dropped', !str_contains($csp, 'http://plain'));
    T::ok('an address cannot add rules of its own', !str_contains($csp, 'x.example.com') && substr_count($csp, 'script-src') === 1);
    T::ok('subdomain wildcards and ports are fine', str_contains($csp, 'https://*.example.com:8443'));
    T::ok('inline scripts are allowed by their hash only', str_contains($csp, "'sha256-abc='") && !preg_match("/script-src[^;]*'unsafe-inline'/", $csp));
    T::ok('no plugins, no <base>, framed only by this site', str_contains($csp, "object-src 'none'") && str_contains($csp, "base-uri 'none'") && str_contains($csp, "frame-ancestors 'self'"));
    T::same('addresses found in custom code', Publisher::originsIn('<script src="https://Cdn.Example.com/x.js"></script><img src="http://no.example.com/a.png"><a href="https://cdn.example.com/y">'), ['https://cdn.example.com']);
});

T::section('Page colours always read well', function () {
    $vars = function (array $t): array {
        preg_match_all('/--([a-z-]+):([^;]+);/', Theme::vars($t), $m);
        $v = array_combine($m[1], $m[2]);
        return array_map(fn($x) => preg_match('/^var\(--([a-z-]+)\)$/', $x, $r) ? $v[$r[1]] : $x, $v);
    };
    $accents = array_merge(array_column(Theme::PRESETS, 1), ['#ffffff', '#000000', '#777777', '#a0e0ff', '#f4f4f4', '#ffff00', '#00ff00', '#3a3a3a', '#8a8a8a']);
    $pages = array_merge(array_map(fn($p) => ['bg' => $p[1], 'dark' => false], array_values(Theme::PAGES)), [['bg' => '#e6e6e6', 'dark' => false], ['dark' => true]]);
    $bad = [];
    $n = 0;
    foreach ($accents as $a) {
        foreach ($pages as $p) {
            $v = $vars(['accent' => $a] + $p);
            $tint = Theme::mix($v['bg'], $a, 0.12);
            $c = fn(string $x, string $y) => Theme::contrast($x, $y);
            $checks = [
                'text' => $c($v['text'], $v['bg']) >= 4.5 && $c($v['text'], $v['soft']) >= 4.5,
                'grey notes' => $c($v['muted'], $v['bg']) >= 4.5 && $c($v['muted'], $v['soft']) >= 4.5,
                'accent words' => $c($v['accent-text'], $v['bg']) >= 4.5 && $c($v['accent-text'], $v['soft']) >= 4.5,
                'accent words in dark sections' => $c($v['accent-on-dark'], '#111216') >= 4.5 && $c($v['accent-on-dark'], '#18191e') >= 4.5,
                'words in accent sections' => $c($v['accent-ink'], $a) >= 4.5,
                'chosen-option mark' => $c($v['accent-mark'], $v['bg']) >= 3 && $c($v['accent-mark'], $tint) >= 3,
                'button words' => $c($v['btn-ink'], $v['btn-bg']) >= 4.5 && $c($v['dark-btn-ink'], $v['dark-btn']) >= 4.5,
                'buttons stand out' => $c($v['btn-bg'], $v['bg']) >= 1.25 && $c($v['dark-btn'], '#111216') >= 1.25,
                'pale buttons get an edge' => ($c($v['btn-bg'], $v['bg']) >= 3 || $v['btn-ring'] !== 'transparent')
                    && ($c($v['dark-btn'], '#111216') >= 3 || $v['dark-btn-ring'] !== 'transparent'),
            ];
            foreach ($checks as $what => $fine) {
                $n++;
                if (!$fine) {
                    $bad[] = "$a on " . ($p['bg'] ?? 'dark') . ": $what";
                }
            }
        }
    }
    T::ok("$n colour pairings: words, marks and buttons read on every background", !$bad, implode('; ', array_slice($bad, 0, 5)));
    T::same('a background too dark for dark text falls back to white', Theme::merge(['bg' => '#333333'])['bg'], '#ffffff');
    T::ok('every page background offered is light enough', !array_filter(Theme::PAGES, fn($p) => !Theme::lightEnough($p[1])));
    T::same('mid grey gets black words', Theme::readableOn('#777777'), '#000000');
    T::ok('buttons follow --accent, so the store\'s own CSS can recolour them', str_contains(Theme::vars(['accent' => '#1f5fe0']), '--btn-bg:var(--accent);--btn-ink:var(--accent-ink)'));
});

T::section('This site\'s address', function () {
    $keep = $_SERVER;
    $host = function (string $h, bool $https) {
        $_SERVER['HTTP_HOST'] = $h;
        $_SERVER['HTTPS'] = $https ? 'on' : '';
        return host();
    };
    T::same('lower case', $host('Shop.Example.com', true), 'shop.example.com');
    T::same('the usual https port is left out', $host('shop.example.com:443', true), 'shop.example.com');
    T::same('the usual http port too', $host('shop.example.com:80', false), 'shop.example.com');
    T::same('another port is kept', $host('127.0.0.1:8080', false), '127.0.0.1:8080');
    T::same('IPv6', $host('[::1]:8080', false), '[::1]:8080');
    T::same('a made-up Host header is ignored', $host('evil.example.com/<x>', true), 'localhost');
    $_SERVER = $keep;
});

T::section('Secrets at rest', function () {
    $s = Crypto::seal('sk_live_secret');
    T::ok('a sealed secret is unreadable', Crypto::isSealed($s) && !str_contains($s, 'sk_live'));
    T::same('it opens again', Crypto::open($s), 'sk_live_secret');
    T::ok('sealing twice gives different text', Crypto::seal('x') !== Crypto::seal('x'));
    $raw = (string) base64_decode(substr($s, 7), true);
    $raw[strlen($raw) - 1] = chr(ord($raw[strlen($raw) - 1]) ^ 1);
    T::same('a changed one does not open', Crypto::open('enc:v1:' . base64_encode($raw)), '');
    T::same('empty stays empty', Crypto::seal(''), '');
    T::same('older plain values still read', Crypto::open('plain'), 'plain');
    T::ok('keyed hashes: same input, same hash; other purpose, other hash', Crypto::hash('a', 'x') === Crypto::hash('a', 'x') && Crypto::hash('a', 'x') !== Crypto::hash('a', 'y'));
});

// =================================================================================================
// With a database of its own
// =================================================================================================

function drop_all(PDO $pdo): void
{
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) {
        $pdo->exec('DROP TABLE `' . str_replace('`', '', (string) $t) . '`');
    }
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
}

/** Open the test database and give it fresh tables. Null when ready, else why not. */
function db_setup(string $name): ?string
{
    if (!INSTALLED) {
        return 'they need config.php (its server, user and password are used).';
    }
    if (!preg_match('/^[A-Za-z0-9_]{1,64}$/', $name)) {
        return 'the database name can only hold letters, digits and _.';
    }
    if ($name === DB_NAME) {
        return "\"$name\" is the shop's own database. Give the checks an empty one of their own.";
    }
    try {
        $pdo = Db::connect(DB_HOST, (int) (defined('DB_PORT') ? DB_PORT : 3306), $name, DB_USER, DB_PASS);
    } catch (\PDOException $e) {
        return "could not open \"$name\": " . $e->getMessage() . " Create it first: CREATE DATABASE $name;";
    }
    $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    if ($tables && !in_array('venturi_test_marker', $tables, true)) {
        return "\"$name\" holds tables these checks didn't make. Use an empty database.";
    }
    (new ReflectionProperty(Db::class, 'pdo'))->setValue(null, $pdo);
    drop_all($pdo);
    $pdo->exec('CREATE TABLE venturi_test_marker (id INT) ENGINE=InnoDB');
    Migrator::up();
    Settings::forget();
    Packages::forget();
    return null;
}

$testDb = (string) getenv('VENTURI_TEST_DB');
if ($testDb === '') {
    echo "\nThe checks that need a database were skipped (whole sales, coupons, publishing, modules). To run them:\n"
        . "  VENTURI_TEST_DB=venturi_tests php tests/run.php   (an empty database; the server and user from config.php)\n";
} elseif (($why = db_setup($testDb)) !== null) {
    echo "\nThe database checks could not start: $why\n";
    T::$failed[] = "database: $why";
} else {
    echo "\nWith the database \"$testDb\":\n";
    $_SERVER['REMOTE_ADDR'] = '203.0.113.7';
    $W = [];
    $stock = fn(int $id) => Db::value('SELECT stock FROM products WHERE id = ?', [$id]);
    $reload = fn(array $row, string $table) => Db::one("SELECT * FROM $table WHERE id = ?", [$row['id']]);
    $paidJobs = fn(int $orderId) => array_values(array_filter(array_map(fn($r) => json_col($r['payload']), Db::all("SELECT payload FROM jobs WHERE type = 'order.paid'")),
        fn($p) => (int) ($p['order_id'] ?? 0) === $orderId));

    T::section('Stores, products and flows', function () use (&$W) {
        $now = now();
        $sid = Db::insert('stores', ['name' => 'Kedai Ujian', 'slug' => 'kedai', 'currency' => 'MYR', 'locale' => 'ms', 'country' => 'MY', 'timezone' => 'Asia/Kuala_Lumpur',
            'email' => 'shop@example.com', 'theme' => '{}', 'settings' => json_encode(['shipping' => ['flat' => 800, 'free_over' => 20000]]), 'created_at' => $now, 'updated_at' => $now]);
        $product = fn(string $name, string $kind, int $price, ?int $stock = null) => Db::insert('products', ['store_id' => $sid, 'name' => $name, 'kind' => $kind,
            'price_minor' => $price, 'stock' => $stock, 'created_at' => $now, 'updated_at' => $now]);
        $W['serum'] = $product('Glow Serum', 'physical', 4990, 5);
        $W['guide'] = $product('Skin Guide', 'digital', 1900);
        $W['wrap'] = $product('Gift wrap', 'physical', 500);
        $W['set'] = $product('Glow Set', 'physical', 25000);
        $W['store'] = Publisher::loadStore($sid);
        $serum = Db::one('SELECT * FROM products WHERE id = ?', [$W['serum']]);

        $fid = Flow::create($W['store'], 'Glow Serum', 'upsell', $serum);
        $steps = Db::all('SELECT * FROM steps WHERE flow_id = ? ORDER BY position', [$fid]);
        T::same('the upsell template makes its five steps', array_column($steps, 'kind'), ['sales', 'checkout', 'upsell', 'downsell', 'thankyou']);
        T::same('... with readable addresses', array_column($steps, 'slug'), ['glow-serum', 'glow-serum-order', 'glow-serum-special', 'glow-serum-one-more', 'glow-serum-thanks']);
        T::same('the order form sells the chosen product', Checkout::settings($steps[1])['products'], [$W['serum']]);
        $docs = Db::all('SELECT v.doc FROM variants v JOIN steps s ON s.id = v.step_id WHERE s.flow_id = ?', [$fid]);
        T::ok('every step starts with a designed page', count($docs) === 5 && !array_filter($docs, fn($d) => empty(json_col($d['doc'])['blocks'])));
        [$sales, $co, $up, $down, $thanks] = $steps;
        T::same('after the order form: the upsell', Flow::nextStep($co)['id'] ?? null, $up['id']);
        T::same('a yes to the upsell skips the downsell', Flow::nextStep($up, 'accept')['id'] ?? null, $thanks['id']);
        T::same('a no leads to the downsell', Flow::nextStep($up, 'decline')['id'] ?? null, $down['id']);
        T::same('the thank-you page is the end', Flow::nextStep($thanks), null);

        $again = Flow::create($W['store'], 'Glow Serum', 'sales', $serum);
        $slugs = Db::all('SELECT slug FROM steps WHERE store_id = ? AND deleted_at IS NULL', [$sid]);
        T::same('a second flow with the same name gets free addresses', count($slugs), count(array_unique(array_column($slugs, 'slug'))));
        T::same("Venturi's own addresses are never taken", Flow::freeSlug($sid, 'studio'), 'studio-page');
        foreach (Flow::TEMPLATES as $id => [$label, , $kinds]) {
            $tf = Flow::create($W['store'], "Template $id", $id, $serum);
            T::same("template \"$label\"", array_column(Db::all('SELECT kind FROM steps WHERE flow_id = ? ORDER BY position', [$tf]), 'kind'), $kinds);
        }
        $W += ['flow' => $fid, 'sales' => $sales, 'co' => $co, 'up' => $up];
    });

    T::section('Prices at the checkout', function () use (&$W) {
        $store = $W['store'];
        $setForm = function (array $over) use (&$W) {
            Db::update('steps', ['settings' => json_encode($over + Checkout::settings($W['co']))], 'id = ?', [$W['co']['id']]);
            return $W['co'] = Db::one('SELECT * FROM steps WHERE id = ?', [$W['co']['id']]);
        };
        $q = Checkout::quote($W['co'], $store, ['product' => $W['serum']]);
        T::same('prices come from the database, with delivery', [$q['subtotal'], $q['shipping'], $q['discount'], $q['total']], [4990, 800, 0, 5790]);
        T::same('a product that is not on the form cannot be bought through it', Checkout::quote($W['co'], $store, ['product' => $W['set']])['items'][0]['product_id'], $W['serum']);
        $co = $setForm(['bump' => $W['wrap']]);
        $q = Checkout::quote($co, $store, ['product' => $W['serum'], 'bump' => '1']);
        T::same('the order bump adds its product', [count($q['items']), $q['items'][1]['kind'] ?? '', $q['subtotal']], [2, 'bump', 5490]);
        T::same('... only when ticked', Checkout::quote($co, $store, ['product' => $W['serum']])['subtotal'], 4990);
        $co = $setForm(['products' => [$W['guide']]]);
        T::same('nothing to deliver, no delivery charge', Checkout::quote($co, $store, [])['shipping'], 0);
        $co = $setForm(['products' => [$W['set']]]);
        T::same('free delivery over the store\'s amount', Checkout::quote($co, $store, [])['shipping'], 0);
        $co = $setForm(['products' => [$W['serum']]]);
        Db::run('UPDATE products SET active = 0 WHERE id = ?', [$W['serum']]);
        T::same('a product switched off', Checkout::quote($co, $store, [])['error'] ?? null, 'This product is no longer available.');
        Db::run('UPDATE products SET active = 1, stock = 0 WHERE id = ?', [$W['serum']]);
        T::same('a product sold out', Checkout::quote($co, $store, [])['error'] ?? null, 'Sorry, this is sold out.');
        Db::run('UPDATE products SET stock = 5 WHERE id = ?', [$W['serum']]);
    });

    T::section('Discount codes', function () use (&$W) {
        $store = $W['store'];
        $code = fn(string $c, string $kind, int $value, array $more = []) => Db::insert('coupons', $more + ['store_id' => $store['id'], 'code' => $c, 'kind' => $kind, 'value' => $value, 'created_at' => now()]);
        $code('SAVE10', 'percent', 10);
        $code('LESS5', 'fixed', 500, ['min_minor' => 3000]);
        $code('BIG', 'fixed', 100000);
        $code('FREESHIP', 'shipping', 0);
        $code('OLD', 'percent', 50, ['ends_at' => '2020-01-01 00:00:00']);
        $code('GONE', 'percent', 50, ['max_uses' => 1, 'used' => 1]);
        $code('OFF', 'percent', 50, ['active' => 0]);
        T::same('percent off (typed in small letters, with spaces)', Checkout::coupon($store, ' save10 ', 4990)['discount'] ?? null, 499);
        T::same('an amount off', Checkout::coupon($store, 'LESS5', 4990)['discount'] ?? null, 500);
        T::same('never more than the order', Checkout::coupon($store, 'BIG', 4990)['discount'] ?? null, 4990);
        T::same('free delivery', Checkout::coupon($store, 'FREESHIP', 4990, 800)['discount'] ?? null, 800);
        T::same("a minimum order, said in the store's language and money", Checkout::coupon($store, 'LESS5', 2000), 'Kod itu memerlukan pesanan sekurang-kurangnya RM 30.00.');
        foreach (['OLD' => 'that has ended', 'GONE' => 'that is used up', 'OFF' => 'that is switched off', 'NOPE' => 'that does not exist'] as $c => $what) {
            T::same("refuses a code $what", Checkout::coupon($store, $c, 4990), "That code isn't valid.");
        }
        Db::update('steps', ['settings' => json_encode(['coupons' => true] + Checkout::settings($W['co']))], 'id = ?', [$W['co']['id']]);
        $W['co'] = $co = Db::one('SELECT * FROM steps WHERE id = ?', [$W['co']['id']]);
        T::same('codes do nothing while the Discount codes module is off', Checkout::quote($co, $store, ['coupon' => 'SAVE10'])['discount'], 0);
        Packages::setEnabled('coupons', true);
        $q = Checkout::quote($co, $store, ['coupon' => 'SAVE10']);
        T::same('with it on, the order form takes them', [$q['discount'], $q['total'], $q['coupon']['code'] ?? ''], [499, 5291, 'SAVE10']);
        T::same('... and refuses a wrong one', Checkout::quote($co, $store, ['coupon' => 'NOPE'])['error'] ?? null, "That code isn't valid.");
    });

    T::section('A cash-on-delivery sale', function () use (&$W, $stock, $reload, $paidJobs) {
        $store = $W['store'];
        $contacts = 0;
        Hooks::on('contact.created', function () use (&$contacts) { $contacts++; });
        $buyer = ['name' => 'Aina Test', 'email' => 'aina@example.com', 'phone' => '012-345 6789',
            'address' => ['line1' => '1 Jalan Ujian', 'line2' => '', 'city' => 'Shah Alam', 'state' => 'Selangor', 'postcode' => '40000', 'country' => 'MY']];
        $q = Checkout::quote($W['co'], $store, ['product' => $W['serum'], 'coupon' => 'SAVE10']);
        $o = Orders::create($store, $W['co'], $q, $buyer, 'cod', true, ['source' => 'facebook'])['order'];
        T::same('it waits for payment', $o['status'], 'awaiting');
        T::same('order numbers start at 1001', (int) $o['number'], 1001);
        T::same('the amounts are kept', [(int) $o['subtotal_minor'], (int) $o['discount_minor'], (int) $o['total_minor'], $o['coupon']], [4990, 499, 5291, 'SAVE10']);
        T::same('stock goes down when it is placed', $stock($W['serum']), 4);
        T::same('the discount code counts a use', (int) Db::value("SELECT used FROM coupons WHERE code = 'SAVE10'"), 1);
        T::same('a new contact', $contacts, 1);
        $o2 = Orders::create($store, $W['co'], Checkout::quote($W['co'], $store, []), $buyer, 'cod', true, [])['order'];
        T::same('the same buyer again is the same contact', [$contacts, (int) $o2['number'], (int) $o2['customer_id']], [1, 1002, (int) $o['customer_id']]);
        T::same("the contact's orders", (int) Db::value('SELECT orders_count FROM customers WHERE id = ?', [$o['customer_id']]), 2);

        T::same('it can be sent before it is paid', Orders::markSent($o, true, 'JT123'), null);
        $o = $reload($o, 'orders');
        T::same('sent, with its tracking number', [$o['fulfillment'], $o['tracking'], $o['status']], ['fulfilled', 'JT123', 'awaiting']);
        T::ok('the cash is marked collected', Orders::markPaidByHand($o));
        $o = $reload($o, 'orders');
        T::same('a sent order stays sent once paid', $o['status'], 'fulfilled');
        T::same('paid in full', (int) $o['paid_minor'], (int) $o['total_minor']);
        T::same('stock is not counted twice', $stock($W['serum']), 3);
        T::same('nor the contact\'s orders', (int) Db::value('SELECT orders_count FROM customers WHERE id = ?', [$o['customer_id']]), 2);
        $jobs = $paidJobs((int) $o['id']);
        T::same('ad platforms and webhooks are not told twice (it was announced when placed)', [count($jobs), $jobs[0]['first'] ?? null], [1, false]);
        T::ok('marking it paid again does nothing', !Orders::markPaidByHand($o));
    });

    T::section('An online payment', function () use (&$W, $stock, $reload, $paidJobs) {
        $store = $W['store'];
        $buyer = ['name' => 'Ben Test', 'email' => 'ben@example.com', 'phone' => '', 'address' => []];
        $q = Checkout::quote($W['co'], $store, ['product' => $W['serum']]);
        $r = Orders::create($store, $W['co'], $q, $buyer, 'test-pay', false, []);
        [$o, $p] = [$r['order'], $r['payment']];
        T::same('it waits for the payment service', $o['status'], 'pending');
        T::same('stock waits too', $stock($W['serum']), 3);
        T::same('it cannot be marked sent yet', is_string(Orders::markSent($o)), true);
        $total = (int) $o['total_minor'];
        T::ok('a wrong amount is not marked paid', !Orders::markPaid((int) $p['id'], ['amount_minor' => 100, 'currency' => 'MYR', 'reference' => 'tp_x']));
        T::same('... it is left for a person to check', [$reload($p, 'payments')['status'], $reload($o, 'orders')['status']], ['review', 'pending']);
        T::ok('a wrong currency neither', !Orders::markPaid((int) $p['id'], ['amount_minor' => $total, 'currency' => 'USD']));
        T::ok('the exact amount is', Orders::markPaid((int) $p['id'], ['amount_minor' => $total, 'currency' => 'MYR', 'reference' => 'tp_1']));
        $o = $reload($o, 'orders');
        T::same('paid', [$o['status'], (int) $o['paid_minor']], ['paid', $total]);
        T::same('stock goes down now', $stock($W['serum']), 2);
        T::ok('a second confirmation (a webhook after the redirect) changes nothing', !Orders::markPaid((int) $p['id'], ['amount_minor' => $total, 'currency' => 'MYR', 'reference' => 'tp_1']));
        $jobs = $paidJobs((int) $o['id']);
        T::same('the sale is announced once', [count($jobs), $jobs[0]['first'] ?? null], [1, true]);
        T::same('it can be sent now', Orders::markSent($o, true), null);
        T::same('... and moves to Sent', $reload($o, 'orders')['status'], 'fulfilled');
        T::same('... or back', [Orders::markSent($reload($o, 'orders'), false), $reload($o, 'orders')['status']], [null, 'paid']);
    });

    T::section('Background jobs', function () {
        Db::run('DELETE FROM jobs');
        $ran = [];
        Jobs::handle('t.ok', function (array $p) use (&$ran) { $ran[] = $p['n']; });
        Jobs::handle('t.fail', function () { throw new RuntimeException('service down'); });
        Jobs::push('t.ok', ['n' => 1]);
        $retry = Jobs::push('t.fail', [], 0, 3);
        $last = Jobs::push('t.fail', [], 0, 1);
        $later = Jobs::push('t.ok', ['n' => 2], 3600);
        T::same('due jobs run', Jobs::work(10), 3);
        T::same('with their payload', $ran, [1]);
        $j = Db::one('SELECT * FROM jobs WHERE id = ?', [$retry]);
        T::ok('a failing job is tried again later', $j['done_at'] === null && $j['failed_at'] === null && (int) $j['attempts'] === 1
            && strtotime((string) $j['run_at']) > time() + 50 && $j['last_error'] === 'service down');
        T::ok('one out of tries stops', Db::value('SELECT failed_at FROM jobs WHERE id = ?', [$last]) !== null);
        T::same('one for later waits', Db::value('SELECT done_at FROM jobs WHERE id = ?', [$later]), null);
        $seen = null;
        Jobs::handle('t.where', function () use (&$seen) { $seen = Jobs::inBackground(); });
        Jobs::push('t.where');
        Jobs::work(10);
        T::ok('jobs know they run in the background (their links use the address Studio remembered, not the host name of the request they run after)',
            $seen === true && !Jobs::inBackground());
    });

    T::section('Modules', function () use (&$W) {
        $dir = STORAGE . '/packages/vt-probe';
        mkdir($dir, 0775, true);
        file_put_contents("$dir/venturi.json", json_encode(['id' => 'vt-probe', 'type' => 'module', 'name' => 'Probe', 'version' => '1.0.0', 'requires' => VENTURI_VERSION]));
        file_put_contents("$dir/module.php", <<<'PHP'
<?php
namespace Pkg\VtProbe;

final class Module extends \Venturi\Module
{
    public function fields(): array
    {
        return [['key' => 'word', 'label' => 'Word', 'type' => 'text']];
    }

    public function boot(): void
    {
        $this->on('page.head', fn(string $html, array $page) => $html . '<meta name="vt-probe" content="' . e($this->setting('word')) . '">');
        $this->on('page.csp', function (array $csp) {
            $csp['connect'][] = 'https://probe.example.com';
            return $csp;
        });
        $this->handle('ping', fn(array $p) => null);
    }
}
PHP);
        Packages::forget();
        $p = Packages::get('vt-probe');
        T::ok('an uploaded module is found, and starts switched off', $p !== null && !$p['builtin'] && !$p['enabled']);
        Packages::saveSettings('vt-probe', ['word' => 'one']);
        Packages::setEnabled('vt-probe', true);
        Packages::bootModules();
        $variant = Db::one('SELECT * FROM variants WHERE step_id = ?', [$W['sales']['id']]);
        $page = fn(bool $preview = false) => Publisher::html(json_col($variant['doc']), Publisher::context($W['sales'], $variant, $preview, null, $W['store']));
        [$html, $csp] = $page();
        T::same('it adds to the page head, once', substr_count($html, '<meta name="vt-probe" content="one">'), 1);
        T::ok('... and to the security policy', str_contains($csp, 'https://probe.example.com'));
        T::ok('nothing is added in the editor preview', !str_contains($page(true)[0], 'vt-probe'));
        Packages::saveSettings('vt-probe', ['word' => 'two']);
        Packages::refreshModules();
        $html = $page()[0];
        T::ok('saved settings reach modules already running (the worker)', str_contains($html, 'content="two"') && substr_count($html, 'vt-probe') === 1);
        Packages::setEnabled('vt-probe', false);
        Packages::refreshModules();
        T::ok('switched off, it leaves the pages', !str_contains($page()[0], 'vt-probe'));
        $handlers = (new ReflectionProperty(Jobs::class, 'handlers'))->getValue();
        T::ok('... and its background jobs', !isset($handlers['vt-probe.ping']));
    });

    T::section('Publishing', function () use (&$W) {
        $sid = (int) $W['store']['id'];
        Db::update('flows', ['status' => 'live'], 'id = ?', [$W['flow']]);
        Db::run('UPDATE variants v JOIN steps s ON s.id = v.step_id SET v.published_doc = v.doc WHERE s.flow_id = ?', [$W['flow']]);
        T::same('every page of a live flow is published', Publisher::store($sid), 5);
        $files = glob(STORAGE . "/cache/pages/$sid/*.html") ?: [];
        T::same('... as ready files (no database needed to serve them)', count($files), 5);
        T::same('... each with its security policy', count(glob(STORAGE . "/cache/pages/$sid/*.csp") ?: []), 5);
        T::ok('the address map is rebuilt', is_file(STORAGE . '/cache/routes.php'));
        T::ok("in the store's language", $files && str_contains((string) file_get_contents($files[0]), '<html lang="ms"'));
        Db::update('flows', ['status' => 'draft'], 'id = ?', [$W['flow']]);
        T::same('a flow taken offline leaves', [Publisher::store($sid), count(glob(STORAGE . "/cache/pages/$sid/*.html") ?: [])], [0, 0]);
    });

    T::section('The address Studio remembers', function () use (&$W) {
        $auth = new ReflectionProperty(Venturi\Auth::class, 'user');
        $keep = Settings::get('site_url', '');
        $publishes = fn() => (int) Db::value("SELECT COUNT(*) FROM jobs WHERE type = 'publish'");
        $stores = (int) Db::value('SELECT COUNT(*) FROM stores WHERE deleted_at IS NULL');
        Settings::set('site_url', 'http://shop.example.com');
        $before = $publishes();
        $auth->setValue(null, null);
        Venturi\Core::rememberAddress('http://evil.example.com');
        T::same('a visitor who is not signed in, with a made-up host name, changes nothing (receipts link here)',
            [Settings::get('site_url'), $publishes()], ['http://shop.example.com', $before]);
        $auth->setValue(null, ['id' => 1]);
        Venturi\Core::rememberAddress('https://shop.example.com');
        T::same('signed in, the new address is kept (a certificate was added)', Settings::get('site_url'), 'https://shop.example.com');
        T::ok('... and every store is published again, so canonical and share links say https', $stores > 0 && $publishes() - $before === $stores);
        $before = $publishes();
        Venturi\Core::rememberAddress('https://shop.example.com');
        T::same('the same address again publishes nothing', $publishes(), $before);
        Db::update('flows', ['status' => 'live'], 'id = ?', [$W['flow']]);
        $sid = (int) $W['store']['id'];
        Publisher::store($sid);
        $page = (string) @file_get_contents((glob(STORAGE . "/cache/pages/$sid/*.html") ?: [''])[0]);
        T::ok('pages are written with that address: canonical and share links on https', str_contains($page, '<link rel="canonical" href="https://shop.example.com/')
            && str_contains($page, '<meta property="og:url" content="https://shop.example.com/'));
        T::ok('... and the page map knows the site is on https (Secure visitor cookies)', (require STORAGE . '/cache/routes.php')['https'] === true);
        Db::update('flows', ['status' => 'draft'], 'id = ?', [$W['flow']]);
        Publisher::store($sid);
        $auth->setValue(null, false);
        Settings::set('site_url', $keep);
    });

    T::section('Visit counts', function () use (&$W) {
        $step = (int) $W['sales']['id'];
        $variant = (int) Db::value('SELECT id FROM variants WHERE step_id = ? ORDER BY id LIMIT 1', [$step]);
        $day = (new DateTimeImmutable('now', new DateTimeZone('Asia/Kuala_Lumpur')))->format('Y-m-d');
        @mkdir(STORAGE . '/visits', 0775, true);
        $t = time();
        // An id of digits only becomes a number as an array key; it once stopped the whole count.
        file_put_contents(STORAGE . '/visits/' . gmdate('YmdH') . '.log', "$t\t$step\t$variant\t5829301746628301\t1\n"
            . "$t\t$step\t$variant\ta1b2c3d4e5f60718\t1\n$t\t$step\t$variant\t5829301746628301\t0\nnot a visit\n");
        $stats = fn() => Db::one('SELECT views, uniques FROM stats_daily WHERE variant_id = ? AND day = ?', [$variant, $day]) ?: [];
        $before = $stats() + ['views' => 0, 'uniques' => 0];
        T::same('the hour\'s views are counted', Venturi\Visits::aggregate(), 1);
        $after = $stats();
        T::same('... views and unique visitors, an id of digits only included',
            [(int) $after['views'] - (int) $before['views'], (int) $after['uniques'] - (int) $before['uniques']], [3, 2]);
        T::same('... and the file is gone, nothing left half-counted', glob(STORAGE . '/visits/*') ?: [], []);
        Venturi\Visits::aggregate();
        T::same('counting again adds nothing', $stats(), $after);
    });

    T::section('Settings and wording', function () use (&$W) {
        Settings::set('t.plain', 'hello');
        Settings::set('t.secret', 'pw-123', true);
        Settings::forget();
        T::same('settings are kept', Settings::get('t.plain'), 'hello');
        T::same('secret ones too', Settings::get('t.secret'), 'pw-123');
        T::ok('... sealed in the database', Crypto::isSealed((string) Db::value("SELECT v FROM settings WHERE k = 't.secret'")));
        Settings::set('t.plain', null);
        Settings::forget();
        T::same('and removed', Settings::get('t.plain', 'none'), 'none');

        $title = Words::get($W['store'], 'email.receipt.title', ['name' => 'Aina']);
        T::ok("emails come in the store's language", $title === Words::fill(Lang::t('Thank you, {name}', 'ms'), ['name' => 'Aina']) && $title !== 'Thank you, Aina');
        $settings = $W['store']['settings'];
        $settings['words'] = ['email.receipt.title' => 'Terima kasih banyak, {name}!', 'Total' => 'Jumlah semua'];
        Db::update('stores', ['settings' => json_encode($settings)], 'id = ?', [$W['store']['id']]);
        $store = Publisher::loadStore((int) $W['store']['id']);
        T::same("the owner's own words win", Words::get($store, 'email.receipt.title', ['name' => 'Aina']), 'Terima kasih banyak, Aina!');
        $variant = Db::one('SELECT * FROM variants WHERE step_id = ?', [$W['co']['id']]);
        [$html] = Publisher::html(json_col($variant['doc']), Publisher::context($W['co'], $variant, false, null, $store));
        T::ok('... on the order form too', str_contains($html, 'Jumlah semua'));
    });

    drop_all(Db::pdo());
}

$total = T::$passed + count(T::$failed);
echo "\n" . (T::$failed ? count(T::$failed) . " of $total checks FAILED." : "All $total checks passed.") . "\n";
exit(T::$failed ? 1 : 0);
