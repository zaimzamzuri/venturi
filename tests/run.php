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
use Venturi\Stats;
use Venturi\Theme;
use Venturi\TwoStep;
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
    foreach (php_files([ROOT . '/app', ROOT . '/packages']) as $f) {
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

T::section('Two-step sign-in codes', function () {
    $rfc = TwoStep::base32('12345678901234567890');
    T::same('the key from RFC 6238, in base32', $rfc, 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ');
    T::same('its codes match the RFC (at 59 s, 1111111109 s and 1234567890 s)', [TwoStep::code($rfc, 1), TwoStep::code($rfc, 37037036), TwoStep::code($rfc, 41152263)], ['287082', '081804', '005924']);
    $bytes = random_bytes(20);
    T::same('base32 there and back', TwoStep::unbase32(TwoStep::base32($bytes)), $bytes);
    $s = TwoStep::newSecret();
    T::ok('a new key: 32 letters and digits an app can take', (bool) preg_match('/^[A-Z2-7]{32}$/', $s));
    T::same('... typed in small letters with spaces, it is the same key', TwoStep::unbase32(strtolower(chunk_split($s, 4, ' '))), TwoStep::unbase32($s));
    $t = 1_800_000_000;
    $at = intdiv($t, 30);
    $c = TwoStep::code($s, $at);
    T::same("this moment's code", TwoStep::match($s, $c, null, $t), $at);
    T::same('a phone 30 seconds behind still signs in', TwoStep::match($s, TwoStep::code($s, $at - 1), null, $t), $at - 1);
    T::same('... 90 seconds behind does not', TwoStep::match($s, TwoStep::code($s, $at - 3), null, $t), null);
    T::same('a code used once is refused', TwoStep::match($s, $c, $at, $t), null);
    T::same('typed with a space in the middle', TwoStep::match($s, substr($c, 0, 3) . ' ' . substr($c, 3), null, $t), $at);
    T::same('a short code', TwoStep::match($s, substr($c, 0, 5), null, $t), null);
    $uri = TwoStep::uri($s, 'owner@example.com');
    T::ok('the address phone apps read', str_starts_with($uri, 'otpauth://totp/') && str_contains($uri, 'secret=' . $s) && str_contains($uri, 'digits=6') && str_contains($uri, 'period=30'));
    $m = Venturi\QrCode::matrix($uri);
    $n = count($m);
    $corner = function (int $r, int $c) use ($m): bool {
        for ($i = 0; $i < 7; $i++) {
            for ($j = 0; $j < 7; $j++) {
                $ring = $i === 0 || $i === 6 || $j === 0 || $j === 6;
                $core = $i >= 2 && $i <= 4 && $j >= 2 && $j <= 4;
                if ($m[$r + $i][$c + $j] !== ($ring || $core)) {
                    return false;
                }
            }
        }
        return true;
    };
    T::ok('its QR code: square, a valid size, the three corner marks', $n >= 21 && ($n - 17) % 4 === 0 && count($m[0]) === $n && $corner(0, 0) && $corner(0, $n - 7) && $corner($n - 7, 0));
    T::ok('... drawn as an SVG', str_starts_with(Venturi\QrCode::svg($uri), '<svg'));
});

T::section('Malaysian payment signatures', function () {
    $load = function (string $id, array $settings): PaymentGateway {
        require_once ROOT . "/packages/$id/gateway.php";
        $class = 'Pkg\\' . str_replace(' ', '', ucwords(str_replace('-', ' ', $id))) . '\\Gateway';
        return (new $class())->bind(json_decode((string) file_get_contents(ROOT . "/packages/$id/venturi.json"), true), $settings);
    };
    // Billplz's own worked example (API docs, X Signature, the redirect).
    $bp = $load('billplz', ['x_signature' => 'S-s7b4yWpp9h7rrkNM1i3Z_g']);
    $back = ['billplz' => ['id' => 'zq0tm2wc', 'paid' => 'true', 'paid_at' => '2018-09-27 15:15:09 +0800']];
    T::same('Billplz: the text an X Signature signs, as in its docs', Pkg\Billplz\Gateway::source($back), 'billplzidzq0tm2wc|billplzpaid_at2018-09-27 15:15:09 +0800|billplzpaidtrue');
    $back['billplz']['x_signature'] = '4aab095fe5a39b1d534500988f9a0cb085cd1b6d5bbb55dd4e02ea6fa102b47b';
    T::ok('Billplz: the docs\' signature is right', $bp->signed($back));
    $back['billplz']['paid'] = 'false';
    T::ok('... and wrong once a field changes', !$bp->signed($back));
    $note = ['id' => 'abc', 'paid' => 'true', 'amount' => '5790', 'state' => 'paid'];
    $note['x_signature'] = hash_hmac('sha256', 'amount5790|idabc|paidtrue|statepaid', 'S-s7b4yWpp9h7rrkNM1i3Z_g');
    T::ok('Billplz: a notice signed over its sorted fields', $bp->signed($note));
    T::ok('... not with another key', !$load('billplz', ['x_signature' => 'other'])->signed($note));
    T::ok('... nor without the key set', !$load('billplz', [])->signed($note));
    // senangPay: secret key, then status_id, order_id, transaction_id, msg (HMAC-SHA256 keyed with the secret, or MD5).
    $sp = $load('senangpay', ['merchant_id' => '123', 'secret_key' => '53-784', 'hash' => 'sha256']);
    $f = ['status_id' => '1', 'order_id' => 'VT-1042-7', 'transaction_id' => '1611', 'msg' => 'Payment_was_successful'];
    $f['hash'] = hash_hmac('sha256', '53-7841VT-1042-71611Payment_was_successful', '53-784');
    T::ok('senangPay: a signed answer', $sp->signed($f));
    T::ok('... not once the status changes', !$sp->signed(['status_id' => '0'] + $f));
    T::ok('... nor with the MD5 type picked', !$load('senangpay', ['secret_key' => '53-784', 'hash' => 'md5'])->signed($f));
    $f['hash'] = md5('53-7841VT-1042-71611Payment_was_successful');
    T::ok('senangPay: an MD5 answer, for older accounts', $load('senangpay', ['secret_key' => '53-784', 'hash' => 'md5'])->signed($f));
    $f2 = ['msg' => 'Payment was successful'] + $f;
    $f2['hash'] = hash_hmac('sha256', '53-7841VT-1042-71611Payment was successful', '53-784');
    T::ok('senangPay: a message with spaces', $sp->signed($f2));
    $start = $sp->start(['payment_id' => 'VT-1042-7', 'order' => '1042', 'amount' => '57.90', 'amount_minor' => 5790, 'currency' => 'MYR',
        'description' => 'Glow Serum (30 ml) + 1 more', 'customer' => ['name' => 'Aina', 'email' => 'aina@example.com', 'phone' => '+60 12-345 6789']]);
    parse_str((string) parse_url($start['url'], PHP_URL_QUERY), $q);
    T::same('senangPay: the payment form', [strtok($start['url'], '?'), $q['detail'], $q['amount'], $q['order_id'], $q['phone']],
        ['https://app.senangpay.my/payment/123', 'Order_1042_Glow_Serum_30_ml_1_more', '57.90', 'VT-1042-7', '+60123456789']);
    T::same('... signed over detail, amount and payment id', $q['hash'], hash_hmac('sha256', '53-784Order_1042_Glow_Serum_30_ml_1_more57.90VT-1042-7', '53-784'));
    T::same('senangPay: the payment a buyer coming back names', $sp->returnedPayment(['query' => ['order_id' => 'VT-1042-7'], 'post' => []]), 'VT-1042-7');
});

T::section('Split tests: how sure we can be', function () {
    $near = fn(?float $a, float $b, float $eps = 1e-4) => $a !== null && abs($a - $b) < $eps;
    T::ok('the normal curve: half at 0, 97.5% at 1.96', $near(Stats::normal(0), 0.5) && $near(Stats::normal(1.96), 0.975) && $near(Stats::normal(-1.96), 0.025));
    T::same('no number under 30 visitors a version', Stats::chanceBetter(29, 5, 500, 40), null);
    T::same('nor before the first sale', Stats::chanceBetter(500, 0, 500, 0), null);
    T::ok('the same results: a coin toss', $near(Stats::chanceBetter(400, 20, 400, 20), 0.5));
    $ab = (float) Stats::chanceBetter(1000, 50, 1000, 80);
    T::ok('5% against 8% of 1,000 visitors each: very sure the 8% is better', $ab > 0.99, (string) $ab);
    T::ok('... and both ways round add up to 100%', $near($ab + (float) Stats::chanceBetter(1000, 80, 1000, 50), 1.0));
    $need = Stats::visitorsNeeded(0.05, 0.06);
    T::ok('telling 5% from 6% takes about 8,000 visitors a version (the usual sample size)', $need > 8000 && $need < 8300, (string) $need);
    T::same('equal rates never separate', Stats::visitorsNeeded(0.05, 0.05), null);
    $v = Stats::verdict(['A' => ['uniques' => 12, 'conversions' => 1], 'B' => ['uniques' => 40, 'conversions' => 3]]);
    T::ok('too early: says what is missing', $v['leader'] === null && str_starts_with($v['text'], 'Too early') && str_contains($v['text'], 'the smallest has 12'), $v['text']);
    $v = Stats::verdict(['A' => ['uniques' => 1000, 'conversions' => 50], 'B' => ['uniques' => 1000, 'conversions' => 80]]);
    T::same('a clear winner', [$v['leader'], $v['tone']], ['B', 'ok']);
    $v = Stats::verdict(['A' => ['uniques' => 500, 'conversions' => 25], 'B' => ['uniques' => 500, 'conversions' => 33]]);
    T::ok('ahead but not sure: wait, with the odds it is luck and about how many more visitors', $v['leader'] === 'B' && $v['tone'] === 'warn' && str_contains($v['text'], '1 in ') && $v['more'] > 0, $v['text']);
    $v = Stats::verdict(['A' => ['uniques' => 300, 'conversions' => 15], 'B' => ['uniques' => 300, 'conversions' => 15]]);
    T::same('no difference', [$v['tone'], $v['text']], ['plain', 'No difference between the versions so far.']);
    $v = Stats::verdict(['A' => ['uniques' => 2000, 'conversions' => 60], 'B' => ['uniques' => 2000, 'conversions' => 140], 'C' => ['uniques' => 2000, 'conversions' => 70]]);
    T::ok('three versions: the leader has to beat each of the others', $v['leader'] === 'B' && $v['tone'] === 'ok' && str_contains($v['text'], 'than each of the others'), $v['text']);
});

T::section('One phone number, however it is written', function () {
    T::same('+60 12-345 6789, 012 345 6789 and 60123456789 match', [Orders::phoneKey('+60 12-345 6789'), Orders::phoneKey('012 345 6789'), Orders::phoneKey('60123456789')], ['123456789', '123456789', '123456789']);
    T::same('too short to tell', Orders::phoneKey('12-345'), '');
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
        T::same('a notice naming only the service\'s own id finds the payment', Orders::paymentCodeByReference('test-pay', $reload($p, 'payments')['reference'] ?? ''), Orders::paymentCode($p, $o));
        T::same('... an id no payment has finds none', Orders::paymentCodeByReference('test-pay', 'tp_nobody'), null);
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
        Settings::set('site_url_pinned', '1');
        Venturi\Core::rememberAddress('https://other.example.com');
        T::same('a pinned address stays, whatever address Studio is opened from', Settings::get('site_url'), 'https://shop.example.com');
        Settings::set('site_url_pinned', null);
        Settings::set('https_redirect', '1');
        T::same('http visitors are sent to the https address', Publisher::httpsTarget(), ['host' => 'shop.example.com', 'port' => 443]);
        Publisher::map();
        T::same('... by the page map too (published pages need no database)', (require STORAGE . '/cache/routes.php')['to_https'] ?? null, ['host' => 'shop.example.com', 'port' => 443]);
        Settings::set('site_url', 'https://shop.example.com:8443');
        T::same('... keeping another port', Publisher::httpsTarget()['port'] ?? null, 8443);
        Settings::set('site_url', 'http://shop.example.com');
        T::same('never to https when the site has no certificate', Publisher::httpsTarget(), null);
        Settings::set('site_url', 'https://shop.example.com');
        Settings::set('https_redirect', null);
        T::same('nor when it is off', Publisher::httpsTarget(), null);
        Publisher::map();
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

    T::section('Finishing an order the buyer left', function () use (&$W, $stock, $reload) {
        $store = $W['store'];
        Db::run('UPDATE products SET stock = 50 WHERE id = ?', [$W['serum']]);
        $buyer = ['name' => 'Cara Test', 'email' => 'cara@example.com', 'phone' => '019-222 3333',
            'address' => ['line1' => '2 Jalan Ujian', 'line2' => '', 'city' => 'Shah Alam', 'state' => 'Selangor', 'postcode' => '40000', 'country' => 'MY']];
        $online = fn() => Orders::create($store, $W['co'], Checkout::quote($W['co'], $store, ['product' => $W['serum']]), $buyer, 'test-pay', false, []);
        $r = $online();
        [$o, $p] = [$r['order'], $r['payment']];
        Orders::markFailed((int) $p['id'], 'failed');
        T::ok('a link to finish it', str_ends_with(Orders::finishUrl($o, $store), '/_v/finish/' . $o['token']));
        parse_str((string) parse_url(Orders::finishUrl($o, $store, 'save10'), PHP_URL_QUERY), $qs);
        $sig = (string) ($qs['s'] ?? '');
        T::ok('a code in the link is signed: for this order and this code only', ($qs['c'] ?? '') === 'SAVE10' && Orders::codeSigned($o, 'save10', $sig)
            && !Orders::codeSigned($o, 'BIG', $sig) && !Orders::codeSigned(['token' => Orders::token()] + $o, 'SAVE10', $sig));
        $before = $stock($W['serum']);
        $used = (int) Db::value("SELECT used FROM coupons WHERE code = 'SAVE10'");
        $coupon = Checkout::coupon($store, 'SAVE10', (int) $o['subtotal_minor'], (int) $o['shipping_minor']);
        $done = Orders::finish($o, 'cod', true, is_array($coupon) ? $coupon : null);
        $f = $done['order'] ?? [];
        T::same('finished with cash on delivery: placed, the code taken off', [$f['status'] ?? null, $f['payment_method'] ?? null, (int) ($f['discount_minor'] ?? 0), (int) ($f['total_minor'] ?? 0)],
            ['awaiting', 'cod', 499, (int) $o['subtotal_minor'] + (int) $o['shipping_minor'] - 499]);
        T::same('... the failed try is closed, a new payment is due for the new total', [$reload($p, 'payments')['status'], (int) ($done['payment']['amount_minor'] ?? 0), $done['payment']['status'] ?? null],
            ['cancelled', (int) ($f['total_minor'] ?? -1), 'pending']);
        T::same("... and the sale counts: stock, and the code's uses", [$stock($W['serum']), (int) Db::value("SELECT used FROM coupons WHERE code = 'SAVE10'")], [$before - 1, $used + 1]);
        T::same('it cannot be finished twice', Orders::finish($o, 'cod', true, null), null);

        $r = $online();
        $before = $stock($W['serum']);
        $done = Orders::finish($r['order'], 'test-pay', false, null);
        T::same('finished online: waits for the payment, and so does stock', [$done['order']['status'] ?? null, $stock($W['serum']), $reload($r['payment'], 'payments')['status']], ['pending', $before, 'cancelled']);
        $total = (int) ($done['order']['total_minor'] ?? 0);
        T::ok('... the new payment goes through', Orders::markPaid((int) $done['payment']['id'], ['amount_minor' => $total, 'currency' => 'MYR', 'reference' => 'tp_f1']));
        T::same('... paid, and now stock goes down', [$reload($done['order'], 'orders')['status'], $stock($W['serum'])], ['paid', $before - 1]);

        $r = $online();
        $before = $stock($W['serum']);
        Orders::cancel($r['order']);
        T::same('cancelling an order never paid leaves stock alone (it was never taken)', [$reload($r['order'], 'orders')['status'], $stock($W['serum'])], ['cancelled', $before]);
    });

    T::section('Cash on delivery: confirming, returns, refusals', function () use (&$W, $stock, $reload) {
        $store = $W['store'];
        $cod = fn(string $phone, string $email = 'dina@example.com') => Orders::create($store, $W['co'], Checkout::quote($W['co'], $store, ['product' => $W['serum']]),
            ['name' => 'Dina Test', 'email' => $email, 'phone' => $phone, 'address' => ['line1' => '3 Jalan Ujian', 'line2' => '', 'city' => 'Ipoh', 'state' => 'Perak', 'postcode' => '30000', 'country' => 'MY']],
            'cod', true, [])['order'];
        $o = $cod('013-111 2222');
        T::same('the number is kept for matching', $o['phone_key'], '131112222');
        T::ok('it waits to be confirmed, with a link for the buyer', Orders::needsConfirming($o) && str_ends_with(Orders::confirmUrl($o, $store), '/_v/confirm/' . $o['token']));
        $heard = [];
        Hooks::on('order.confirmed', function (array $order, string $by) use (&$heard) { $heard[] = [(int) $order['id'], $by]; });
        T::ok('the buyer confirms', Orders::confirm($o, 'buyer'));
        T::ok('... once', !Orders::confirm($o, 'buyer'));
        $o = $reload($o, 'orders');
        T::same('... it is noted, and modules hear it once', [$o['confirmed_by'], Orders::needsConfirming($o), $heard], ['buyer', false, [[(int) $o['id'], 'buyer']]]);
        $before = $stock($W['serum']);
        Orders::setStatus($o, 'returned');
        $o = $reload($o, 'orders');
        T::same('a parcel sent back: stock returns', [$o['status'], $stock($W['serum'])], ['returned', $before + 1]);
        T::ok('... and it cannot be marked sent', is_string(Orders::markSent($o)));
        Orders::cancel($cod('+60 13-111 2222'));
        $h = Orders::history('0131112222');
        T::same("the number's past, however it was written: one sent back, one refused", [$h['returned'], $h['refused'], count($h['orders'])], [1, 1, 2]);
        T::same('... leaving out the order being looked at', Orders::history('0131112222', (int) $o['id'])['returned'], 0);
        T::same('an online order cancelled is not a refusal', Orders::history('019-222 3333')['refused'], 0);

        Packages::setEnabled('cod', true);
        Packages::saveSettings('cod', ['refuse_after' => '2', 'blocked' => "+60 17-999 8888\n"]);
        Packages::forget();
        $g = Packages::gateway('cod');
        T::ok('cash on delivery turns away a number with 2 parcels refused or sent back', $g->turnsAway(['phone' => '013 111 2222']));
        T::ok('... and a number on the blocked list, written another way', $g->turnsAway(['phone' => '0179998888']));
        T::ok('... but not a new number, or none', !$g->turnsAway(['phone' => '011-5555 6666']) && !$g->turnsAway(['phone' => '']));
        Packages::saveSettings('cod', ['refuse_after' => '3']);
        Packages::forget();
        T::ok('with 3 as the limit, that number can order again', !Packages::gateway('cod')->turnsAway(['phone' => '013 111 2222']));

        Packages::saveSettings('cod', ['confirm' => '1', 'cancel_after' => '2']);
        Packages::forget();
        $old = $cod('011-2345 6701', 'old@example.com');
        $kept = $cod('011-2345 6702', 'kept@example.com');
        $fresh = $cod('011-2345 6703', 'fresh@example.com');
        Orders::confirm($kept, 'Studio');
        Db::run('UPDATE orders SET created_at = ? WHERE id IN (?, ?)', [gmdate('Y-m-d H:i:s', time() - 3 * 86400), $old['id'], $kept['id']]);
        $before = $stock($W['serum']);
        Venturi\Core::daily();
        T::same('unconfirmed after 2 days: cancelled and stock back; confirmed or newer ones stay', [$reload($old, 'orders')['status'], $reload($kept, 'orders')['status'], $reload($fresh, 'orders')['status'], $stock($W['serum'])],
            ['cancelled', 'awaiting', 'awaiting', $before + 1]);
        T::same("... and the contact's totals no longer count it", (int) Db::value('SELECT orders_count FROM customers WHERE id = ?', [$old['customer_id']]), 0);
        Packages::saveSettings('cod', []);
        Packages::forget();
    });

    T::section('Unfinished order reminders', function () use (&$W) {
        $store = $W['store'];
        $sid = (int) $store['id'];
        $listed = fn() => in_array('email.reminder.subject', array_column(array_merge(...array_values(Words::catalogue('en'))), 0), true);
        T::ok('their wording is hidden while the module is off', !$listed());
        Packages::setEnabled('recovery', true);
        Packages::saveSettings('recovery', ['_stores' => [$sid => ['email' => '1', 'first' => '60', 'second' => '1440', 'code' => 'SAVE10', 'code_in' => 'last']]]);
        Packages::forget();
        T::ok('... and in Settings > Wording once it is on', $listed());
        $m = Packages::module('recovery');
        $mails = fn(string $to) => array_values(array_filter(array_map(fn($r) => json_col($r['payload']), Db::all("SELECT payload FROM jobs WHERE type = 'mail' ORDER BY id")),
            fn($p) => ($p['to'] ?? '') === $to && str_contains((string) ($p['html'] ?? ''), '/_v/finish/')));
        $left = fn(string $email) => Orders::create($store, $W['co'], Checkout::quote($W['co'], $store, []), ['name' => 'Evan Test', 'email' => $email, 'phone' => '', 'address' => []], 'test-pay', false, []);
        $o = $left('evan@example.com')['order'];
        $m->remind((int) $o['id'], 1);
        $sent = $mails('evan@example.com');
        $vars = ['name' => 'Evan', 'order' => $o['number'], 'store' => $store['name'], 'total' => money($o['total_minor'], $o['currency'])];
        T::same('the first reminder goes out', count($sent), 1);
        T::ok("... in the store's language, with a link back to the order, the code kept for the last one",
            ($sent[0]['subject'] ?? '') === Words::get($store, 'email.reminder.subject', $vars) && str_contains($sent[0]['html'], '/_v/finish/' . $o['token']) && !str_contains($sent[0]['html'], 'SAVE10'));
        $job = Db::one("SELECT payload, run_at FROM jobs WHERE type = 'recovery.remind' ORDER BY id DESC LIMIT 1");
        $jp = $job ? json_col($job['payload']) : [];
        T::ok('... and the second is planned a day later', (int) ($jp['n'] ?? 0) === 2 && (int) ($jp['order_id'] ?? 0) === (int) $o['id'] && strtotime((string) $job['run_at']) > time() + 86000);
        $m->remind((int) $o['id'], 1);
        T::same('... never twice', count($mails('evan@example.com')), 1);
        $m->remind((int) $o['id'], 2);
        $sent = $mails('evan@example.com');
        T::ok('the last one offers the code, and its link applies it', count($sent) === 2 && str_contains($sent[1]['html'], 'SAVE10') && str_contains($sent[1]['html'], '?c=SAVE10&amp;s='));
        T::same('both are noted for the panel', (int) Db::value('SELECT COUNT(*) FROM recovery_sends WHERE order_id = ?', [$o['id']]), 2);
        $paid = $left('gina@example.com');
        Orders::markPaid((int) $paid['payment']['id'], ['amount_minor' => (int) $paid['order']['total_minor'], 'currency' => 'MYR', 'reference' => 'tp_r1']);
        $m->remind((int) $paid['order']['id'], 1);
        T::same('none once the order is paid', count($mails('gina@example.com')), 0);
        $gone = $left('hana@example.com')['order'];
        Orders::create($store, $W['co'], Checkout::quote($W['co'], $store, []), ['name' => 'Hana Test', 'email' => 'hana@example.com', 'phone' => '', 'address' => []], 'cod', true, []);
        $m->remind((int) $gone['id'], 1);
        T::same('none when they bought in another order since', count($mails('hana@example.com')), 0);
        Packages::setEnabled('recovery', false);
        Packages::forget();
    });

    T::section('Affiliates', function () use (&$W, $reload) {
        $store = $W['store'];
        $sid = (int) $store['id'];
        $wording = fn() => array_key_exists('Affiliate pages', Words::catalogue('en'));
        T::ok('their pages\' wording is hidden while the module is off', !$wording());
        Packages::setEnabled('affiliates', true);
        Packages::saveSettings('affiliates', ['_stores' => [$sid => ['rate' => '10', 'base' => 'items', 'days' => '30', 'credit' => 'last', 'hold' => '0', 'signup' => 'approve', 'sale_email' => '1', 'param' => 'ref']]]);
        Packages::forget();
        Venturi\Migrator::up();
        T::ok('... and in Settings > Wording once it is on', $wording());
        $m = Packages::module('affiliates');
        T::same('a percent as typed: 7.5, 10%, 12,5', [$m::bp('7.5'), $m::bp('10%'), $m::bp('12,5')], [750, 1000, 1250]);
        T::same('... not over 100, nor words', [$m::bp('101'), $m::bp('ten'), $m::bp('')], [null, null, null]);
        $now = now();
        $add = fn(string $code, array $extra = []) => (int) Db::insert('affiliates', $extra + ['store_id' => $sid, 'code' => $code, 'name' => ucfirst($code) . ' Test',
            'email' => $code . '@aff.example', 'phone' => '', 'phone_key' => '', 'status' => 'active', 'rate_kind' => 'store', 'rate' => 0,
            'token' => rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '='), 'created_at' => $now, 'updated_at' => $now]);
        $aina = $add('aina', ['phone' => '012-345 6789', 'phone_key' => Orders::phoneKey('012-345 6789')]);
        $ben = $add('ben', ['rate_kind' => 'fixed', 'rate' => 500]);
        $paused = $add('carl', ['status' => 'paused']);
        $m->writeMap();
        $map = require STORAGE . '/cache/affiliates.php';
        T::same('the page server gets the active codes and the store\'s link rule', [$map['codes']["$sid/aina"] ?? null, isset($map['codes']["$sid/carl"]), $map['stores'][$sid] ?? null],
            [$aina, false, ['param' => 'ref', 'days' => 30, 'first' => false]]);
        $order = function (string $email, ?string $aff, string $phone = '') use ($store, $W) {
            $q = Checkout::quote($W['co'], $store, []);
            return Orders::create($store, $W['co'], $q, ['name' => 'Buyer Test', 'email' => $email, 'phone' => $phone, 'address' => []], 'cod', true, $aff !== null ? ['aff' => $aff] : [])['order'];
        };
        $com = fn(array $o) => Db::one('SELECT * FROM affiliate_commissions WHERE order_id = ?', [$o['id']]);
        $o1 = $order('dina@example.com', $aina . '.' . (time() - 3600));
        $m->credit(Orders::find((int) $o1['id']), $store);
        $c1 = $com($o1);
        $items = (int) $o1['total_minor'] - (int) $o1['shipping_minor'];
        T::same('a sale from an affiliate\'s link earns 10% of the products, waiting', [$c1['status'] ?? null, (int) ($c1['amount_minor'] ?? 0), (int) ($c1['base_minor'] ?? 0)],
            ['pending', intdiv($items * 1000 + 5000, 10000), $items]);
        $m->credit(Orders::find((int) $o1['id']), $store);
        T::same('... once', (int) Db::value('SELECT COUNT(*) FROM affiliate_commissions WHERE order_id = ?', [$o1['id']]), 1);
        T::ok('... and the affiliate hears of it', (bool) Db::value("SELECT id FROM jobs WHERE type = 'affiliates.sale' AND payload LIKE ?", ['%"id":' . $c1['id'] . '%']));
        $o2 = $order('eve@example.com', $ben . '.' . time());
        $m->credit(Orders::find((int) $o2['id']), $store);
        T::same('a fixed amount per order', (int) ($com($o2)['amount_minor'] ?? 0), 500);
        $o3 = $order('aina@aff.example', $aina . '.' . time());
        $m->credit(Orders::find((int) $o3['id']), $store);
        $o4 = $order('other@example.com', $aina . '.' . time(), '+60 12-345 6789');
        $m->credit(Orders::find((int) $o4['id']), $store);
        T::same('nothing for buying with their own link (same email, or same phone however written)', [$com($o3), $com($o4)], [null, null]);
        $o5 = $order('fay@example.com', $aina . '.' . (time() - 31 * 86400));
        $m->credit(Orders::find((int) $o5['id']), $store);
        $o6 = $order('gus@example.com', $paused . '.' . time());
        $m->credit(Orders::find((int) $o6['id']), $store);
        $o7 = $order('hal@example.com', null);
        $m->credit(Orders::find((int) $o7['id']), $store);
        T::same('nothing for a link opened 31 days before, a paused affiliate, or no link', [$com($o5), $com($o6), $com($o7)], [null, null, null]);
        Db::update('orders', ['total_minor' => (int) $o1['total_minor'] + 2000], 'id = ?', [$o1['id']]);
        $m->recount((int) $o1['id']);
        T::same('an upsell in the same order counts too', (int) $com($o1)['base_minor'], $items + 2000);
        $m->approve();
        T::same('cash on delivery: it waits until the courier has paid', $com($o1)['status'], 'pending');
        Orders::markPaidByHand($reload($o1, 'orders'));
        $m->approve();
        T::same('... approved once the order is paid and the hold is over', $com($o1)['status'], 'approved');
        Orders::setStatus($reload($o2, 'orders'), 'returned');
        $m->undo((int) $o2['id'], 'returned');
        T::same('a returned parcel takes its commission back', [$com($o2)['status'], $com($o2)['reason']], ['void', 'Order returned']);
        Db::update('affiliate_commissions', ['status' => 'paid'], 'order_id = ?', [$o1['id']]);
        $m->undo((int) $o1['id'], 'refunded');
        T::same('... but one already paid out stays paid, with a note', [$com($o1)['status'], $com($o1)['reason']], ['paid', 'Order refunded after the commission was paid out']);
        $t = time();
        file_put_contents(STORAGE . '/visits/' . gmdate('YmdH', $t - 7200) . '.aff', "$t\t$aina\tv1\t1\n$t\t$aina\tv1\t0\n$t\t$ben\tv2\t1\nbad line\n");
        $m->countClicks();
        T::same('clicks on their links are counted, with new visitors', array_map(fn($r) => [(int) $r['clicks'], (int) $r['visitors']],
            Db::all('SELECT clicks, visitors FROM affiliate_clicks WHERE affiliate_id IN (?, ?) ORDER BY affiliate_id', [$aina, $ben])), [[2, 1], [1, 1]]);
        T::same('... and the log is gone', glob(STORAGE . '/visits/*.aff*') ?: [], []);
        $m->disabled();
        T::ok('turned off, the page server stops counting links', !is_file(STORAGE . '/cache/affiliates.php'));
        Packages::setEnabled('affiliates', false);
        Packages::forget();
    });

    T::section('Backups', function () use (&$W) {
        $sid = (int) $W['store']['id'];
        $A = Pkg\Backups\Archive::class;
        $O = Pkg\Backups\Offsite::class;
        Packages::setEnabled('backups', true);
        $base = ['schedule' => 'daily', 'files' => 'weekly', 'keep' => '3', 'keep_files' => '2', 'passphrase' => 'a long test passphrase', 'offsite' => ''];
        $set = function (array $more) use ($base) {
            Packages::saveSettings('backups', $more + $base);
            Packages::forget();
            return Packages::module('backups');
        };
        $bk = $set([]);
        T::ok('the module loads, ready with backups on this server only', $bk !== null && $bk->ready() === null);
        $A::$media = STORAGE . '/media-test';
        @mkdir(STORAGE . '/media-test/' . $sid, 0775, true);
        @mkdir(STORAGE . '/private/files', 0775, true);
        file_put_contents(STORAGE . '/media-test/' . $sid . '/pic-960.webp', 'RIFF-picture');
        file_put_contents(STORAGE . '/private/files/guide.pdf', '%PDF-guide');

        $sec = 'wJalrXUtnFEMI/K7MDENG/bPxRfiCYEXAMPLEKEY';
        $e = hash('sha256', '');
        $d = '20130524T000000Z';
        $h = 'examplebucket.s3.amazonaws.com';
        $p = hash('sha256', 'Welcome to Amazon S3.');
        T::same("S3 requests are signed exactly as AWS's own examples (GET with a range, PUT, a query with no value, a sorted query)", [
            $O::sign('GET', '/test.txt', [], ['host' => $h, 'range' => 'bytes=0-9', 'x-amz-content-sha256' => $e, 'x-amz-date' => $d], $e, 'us-east-1', $sec, $d)['signature'],
            $O::sign('PUT', '/test%24file.text', [], ['date' => 'Fri, 24 May 2013 00:00:00 GMT', 'host' => $h, 'x-amz-date' => $d, 'x-amz-storage-class' => 'REDUCED_REDUNDANCY', 'x-amz-content-sha256' => $p], $p, 'us-east-1', $sec, $d)['signature'],
            $O::sign('GET', '/', ['lifecycle' => ''], ['host' => $h, 'x-amz-content-sha256' => $e, 'x-amz-date' => $d], $e, 'us-east-1', $sec, $d)['signature'],
            $O::sign('GET', '/', ['prefix' => 'J', 'max-keys' => '2'], ['host' => $h, 'x-amz-content-sha256' => $e, 'x-amz-date' => $d], $e, 'us-east-1', $sec, $d)['signature'],
        ], ['f0e8bdb87c964420e857bd35b5d6ed310bd44f0170aba48dd91039c6036bdb41', '98ad721746da40c64f1a55b78f14c238d841ea1380cd77a1b5971af0ece108bd',
            'fea454ca298b7da1c68078a5d1bdbfbbe0d65c699e0f91ac7a200a0136783543', '34b48302e7b5fa45bde8084f4b7868a86f0a534bc59db6670ed5711ef69dc6f7']);

        // Sealed copies.
        $plain = STORAGE . '/tmp/bk-plain.bin';
        $sealed = $plain . '.enc';
        $open = $plain . '.open';
        $x = $plain . '.x';
        file_put_contents($plain, random_bytes(2 * 1048576 + 500) . "the end\n"); // three chunks of data
        $A::seal($plain, $sealed, 'pass one', ['key' => 'old-server-key']);
        $facts = $A::open($sealed, $open, 'pass one');
        $whole = (string) file_get_contents($sealed);
        T::ok('a sealed copy opens to the same bytes, with the facts sealed in it (none of it readable)', hash_file('sha256', $open) === hash_file('sha256', $plain) && ($facts['key'] ?? '') === 'old-server-key'
            && $A::isSealed($sealed) && !$A::isSealed($plain) && !str_contains($whole, 'the end') && !str_contains($whole, 'old-server-key'));
        $try = function (string $file, string $pass) use ($A, $open) {
            @unlink($open);
            try {
                $A::open($file, $open, $pass);
                return 'opened';
            } catch (\Throwable $ex) {
                return $ex->getMessage() . (is_file($open) ? ' (left a file)' : '');
            }
        };
        $head = substr($whole, 0, 26);
        $chunks = [];
        for ($at = 26; $at < strlen($whole); $at += 33 + $len) {
            $len = unpack('N', substr($whole, $at, 4))[1];
            $chunks[] = substr($whole, $at, 33 + $len);
        }
        $bad = $whole;
        $at = 26 + strlen($chunks[0]) + strlen($chunks[1]) + 100;
        $bad[$at] = chr(ord($bad[$at]) ^ 1);
        $r = [$try($sealed, 'not the passphrase')];
        file_put_contents($x, $bad);
        $r[] = $try($x, 'pass one');
        file_put_contents($x, $head . $chunks[0] . $chunks[1]);
        $r[] = $try($x, 'pass one');
        file_put_contents($x, $head . $chunks[0] . $chunks[2] . $chunks[1] . $chunks[3]);
        $r[] = $try($x, 'pass one');
        file_put_contents($x, $whole . 'more');
        $r[] = $try($x, 'pass one');
        file_put_contents($x, $head . $chunks[1] . $chunks[2] . $chunks[3]);
        $r[] = $try($x, 'pass one');
        T::same('the wrong passphrase, a changed byte, a copy cut short, chunks in another order, something added, the facts taken out: none opens, nothing half-opened is left', $r, [
            "The passphrase doesn't open this copy.", 'This copy was changed or is damaged.', 'This copy is cut short: it may not have finished uploading.',
            'This copy was changed or is damaged.', 'This copy was changed or is damaged.', "The passphrase doesn't open this copy."]);
        foreach ([$plain, $sealed, $x, $open] as $f) {
            @unlink($f);
        }

        // Back up now.
        $r = $bk->run(true);
        $db = (string) ($r['made']['db'] ?? '');
        $zipName = (string) ($r['made']['files'] ?? '');
        $dbFile = $A::dir('db') . '/' . $db;
        T::ok('a backup makes the database dump and the zip of pictures and files', $db !== '' && $zipName !== '' && !$r['errors'] && is_file($dbFile) && is_file($A::dir('files') . '/' . $zipName), (string) json_encode($r));
        T::ok('... a dump of the database Venturi is connected to, with its key sign', $A::looksLikeOurs($dbFile) && $A::signOf($dbFile) === $A::keySign(APP_KEY) && str_contains((string) file_get_contents($dbFile), 'venturi_test_marker'));
        $zip = new ZipArchive();
        $zip->open($A::dir('files') . '/' . $zipName);
        T::ok('... the zip holds the pictures and the files sold', $zip->locateName('public/media/' . $sid . '/pic-960.webp') !== false && $zip->locateName('storage/private/files/guide.pdf') !== false && $zip->locateName('venturi-backup.json') !== false);
        $zip->close();
        T::same('... and the status says it worked', [!empty($bk::status()['db']['ok']), !empty($bk::status()['files']['ok'])], [true, true]);
        T::same('the schedule: every day is due each day, every week only once a week has passed', [$set(['schedule' => 'daily'])->due(), $set(['schedule' => 'weekly'])->due(), $set(['schedule' => 'off'])->due()], [true, false, false]);
        $bk = $set([]);

        // Restoring the database.
        $pid = (int) $W['serum'];
        $name0 = (string) Db::value('SELECT name FROM products WHERE id = ?', [$pid]);
        Db::update('products', ['name' => 'Changed after the backup'], 'id = ?', [$pid]);
        $msg = $bk->restoreDb($dbFile, $db);
        $safety = array_values(array_filter(array_column($A::list('db'), 'name'), fn($n) => str_contains($n, 'before-restore')));
        T::ok('restoring the database puts it back as it was, with the database as it was saved first', Db::value('SELECT name FROM products WHERE id = ?', [$pid]) === $name0 && count($safety) === 1 && str_contains($msg, $safety[0] ?? 'none'), $msg);
        $bk->restoreDb($A::dir('db') . '/' . $safety[0], $safety[0]);
        T::same('... and restoring that copy undoes it', Db::value('SELECT name FROM products WHERE id = ?', [$pid]), 'Changed after the backup');
        Db::update('products', ['name' => $name0], 'id = ?', [$pid]);
        $orders = (int) Db::value('SELECT COUNT(*) FROM orders');
        $broken = STORAGE . '/tmp/broken.sql';
        file_put_contents($broken, "-- Venturi\nCREATE TABLE `stores` (id INT);\nCREATE TABLE `steps` (id INT);\nCREATE TABLE `packages` (id INT);\nINSERT INTO nowhere VALUES (1);\n");
        $said = function (string $file) use ($bk) {
            try {
                $bk->restoreDb($file, basename($file));
                return 'restored';
            } catch (\Throwable $ex) {
                return $ex->getMessage();
            }
        };
        $m1 = $said($broken);
        T::ok('a backup that fails half-way changes nothing', str_contains($m1, 'nothing changed') && (int) Db::value('SELECT COUNT(*) FROM orders') === $orders && Db::value('SELECT name FROM products WHERE id = ?', [$pid]) === $name0, $m1);
        file_put_contents($broken, "SELECT 1;\n");
        T::ok("... and a file that isn't a Venturi backup is refused", str_contains($said($broken), "isn't a database backup of a Venturi site"));
        foreach (['affiliates', 'affiliate_clicks', 'affiliate_commissions', 'affiliate_payouts'] as $t) {
            Db::run("DROP TABLE IF EXISTS $t");
        }
        Db::run("DELETE FROM migrations WHERE name = 'affiliates:001_affiliates'");
        $old = $A::dir('db') . '/venturi_2020-01-01_00-00-00.sql';
        $A::dumpDatabase($old);
        $bk->restoreDb($old, basename($old));
        T::ok('an older backup is brought up to date as it goes back', (bool) Db::value("SELECT name FROM migrations WHERE name = 'affiliates:001_affiliates'") && Db::all("SHOW TABLES LIKE 'affiliate_payouts'") !== []);

        // A backup from another server.
        $other = $A::dir('db') . '/venturi_2020-01-02_00-00-00.sql';
        $otherKey = base64_encode(random_bytes(32));
        file_put_contents($other, preg_replace('/^-- Key: [a-f0-9]{16}$/m', '-- Key: ' . $A::keySign($otherKey), (string) file_get_contents($old), 1));
        $msg = $bk->restoreDb($other, basename($other));
        T::ok('a backup from a server with another key says its saved secrets need that key', str_contains($msg, 'came from a server with another key'), $msg);
        $cfg = STORAGE . '/config-copy.php';
        file_put_contents($cfg, "<?php\ndefine('DB_NAME', 'x');\ndefine('APP_KEY', '" . APP_KEY . "');\n");
        $bk::$configFile = $cfg;
        $A::keepKey('db', basename($other), $otherKey);
        $msg = $bk->restoreDb($other, basename($other));
        T::ok('... and when the key came with it (a sealed copy), config.php takes that key', str_contains((string) file_get_contents($cfg), "define('APP_KEY', '$otherKey');") && str_contains($msg, 'now uses the key'), $msg);
        $undo = array_values(array_filter($A::list('db'), fn($b) => str_contains($b['name'], 'before-restore')))[0] ?? null;
        T::ok("... and the copy saved before it keeps today's key, so undoing it works too", $undo && $undo['key'] && trim((string) file_get_contents($A::keyFile('db', $undo['name']))) === APP_KEY);
        $bk::$configFile = ROOT . '/config.php';

        // Pictures and files.
        unlink(STORAGE . '/media-test/' . $sid . '/pic-960.webp');
        file_put_contents(STORAGE . '/private/files/guide.pdf', 'changed');
        $zip->open($A::dir('files') . '/' . $zipName);
        $entries = $zip->numFiles - 1;
        $zip->close();
        [$done, $left] = $A::restoreFiles($A::dir('files') . '/' . $zipName);
        T::ok('restoring pictures and files puts them back', $done === $entries && $left === 0 && file_get_contents(STORAGE . '/media-test/' . $sid . '/pic-960.webp') === 'RIFF-picture' && file_get_contents(STORAGE . '/private/files/guide.pdf') === '%PDF-guide', "put back $done, left out $left");
        T::same('... only where they belong: no path tricks, no scripts among the pictures', [
            $A::target('public/media/../config.php'), $A::target('public/media/1/shell.php'), $A::target('/etc/passwd'), $A::target('storage/backups/db/x.sql'),
            $A::target('public/media/1/.htaccess'), $A::target('storage\\private\\x'), $A::target('storage/private/files/guide.pdf') === STORAGE . '/private/files/guide.pdf'], [null, null, null, null, null, null, true]);
        $evil = STORAGE . '/tmp/evil.zip';
        $z = new ZipArchive();
        $z->open($evil, ZipArchive::CREATE);
        $z->addFromString('venturi-backup.json', '{}');
        $z->addFromString('public/media/1/shell.php', '<?php echo 1;');
        $z->addFromString('../../escape.txt', 'x');
        $z->addFromString('public/media/1/ok.webp', 'RIFF');
        $z->close();
        [$done, $left] = $A::restoreFiles($evil);
        T::ok('... a crafted zip puts back only what belongs', $done === 1 && $left === 2 && !is_file(STORAGE . '/media-test/1/shell.php') && is_file(STORAGE . '/media-test/1/ok.webp'));

        $bk->run(false);
        $names = array_column($A::list('db'), 'name');
        T::ok('only the newest backups stay here (3 here), with the keys kept for the old ones', count($names) === 3 && !in_array(basename($other), $names, true) && !is_file($A::keyFile('db', basename($other))), implode(', ', $names));

        // Off-site copies, against a stand-in for S3 that checks every signature.
        $port = 18100 + random_int(0, 800);
        $s3dir = STORAGE . '/fake-s3';
        $proc = proc_open([PHP_BINARY, '-S', '127.0.0.1:' . $port, ROOT . '/tests/fake-s3.php'], [0 => ['pipe', 'r'], 1 => ['file', STORAGE . '/fake-s3.log', 'a'], 2 => ['file', STORAGE . '/fake-s3.log', 'a']],
            $pipes, null, ['FAKE_S3_DIR' => $s3dir] + getenv());
        for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $port, $en, $es, 0.2); $i++) {
            usleep(100000);
        }
        $s3 = function (string $path, ?array $body = null) use ($port) {
            $ctx = stream_context_create(['http' => ['method' => $body === null ? 'GET' : 'POST', 'header' => 'Content-Type: application/json', 'content' => $body === null ? '' : json_encode($body), 'ignore_errors' => true]]);
            return json_decode((string) @file_get_contents('http://127.0.0.1:' . $port . $path, false, $ctx), true);
        };
        try {
            $s3('/_control', ['key' => 'AKIDTEST', 'secret' => 'test/secret+key', 'region' => 'ap-southeast-1', 'bucket' => 'shop-backups', 'page' => 2]);
            $c = ['offsite' => 's3', 's3_endpoint' => 'http://127.0.0.1:' . $port, 's3_region' => 'ap-southeast-1', 's3_bucket' => 'shop-backups', 's3_folder' => 'vt', 's3_key' => 'AKIDTEST', 's3_secret' => 'test/secret+key'];
            $bk = $set($c);
            T::same('Test the connection: it sends, lists, reads back and deletes a file', $bk->offsite()->test(), null);
            T::same('... leaving nothing behind', array_keys((array) $s3('/_control')['objects']), []);
            T::ok('... a wrong secret, region or bucket is told plainly', str_contains((string) $set(['s3_secret' => 'wrong'] + $c)->offsite()->test(), "secret access key isn't the one")
                && str_contains((string) $set(['s3_region' => 'us-east-1'] + $c)->offsite()->test(), 'region is wrong')
                && str_contains((string) $set(['s3_bucket' => 'nope'] + $c)->offsite()->test(), 'no bucket with that name'));
            T::same("... and an http:// address other than this machine's is refused", $set(['s3_endpoint' => 'http://example.com'] + $c)->offsite()->problem(), 'The storage address must start with https://.');
            $bk = $set($c);
            $r = $bk->run(false);
            $sent = (string) ($r['offsite']['db'] ?? '');
            T::ok('each backup goes there sealed with the passphrase', str_ends_with($sent, '.sql.enc') && isset($s3('/_control')['objects']['vt/db/' . $sent]) && !isset($r['errors']['offsite_db']), (string) json_encode($r));
            T::ok('... none of it readable there', $A::isSealed($s3dir . '/objects/vt/db/' . $sent) && !str_contains((string) file_get_contents($s3dir . '/objects/vt/db/' . $sent), 'CREATE TABLE'));
            $bk = $set(['offsite_keep' => '3'] + $c);
            for ($i = 0; $i < 4; $i++) {
                $bk->run(false);
            }
            $copies = $bk->offsite()->list('db');
            T::ok('only the newest copies stay there (3 here), listed over several pages', count($copies) === 3
                && count(array_filter((array) $s3('/_control')['requests'], fn($q) => in_array('continuation-token', $q['query'], true))) > 0, count($copies) . ' copies');
            $newest = $copies[0]['name'];
            $plainName = substr($newest, 0, -4);
            $orig = hash_file('sha256', $A::dir('db') . '/' . $plainName);
            $A::remove('db', $plainName);
            $got = $bk->offsite()->fetch('db', $newest);
            T::ok('a copy brought back opens to the same backup', $got === $plainName && hash_file('sha256', $A::dir('db') . '/' . $got) === $orig && !is_file($A::keyFile('db', $got)));
            $f1 = function (string $name) use ($bk) {
                try {
                    $bk->offsite()->fetch('db', $name);
                    return 'fetched';
                } catch (\Throwable $ex) {
                    return $ex->getMessage();
                }
            };
            T::same("... not twice, and not a name that isn't a backup's", [str_contains($f1($newest), 'already on this server'), $f1('../../config.php')], [true, "That isn't a backup's name."]);

            $O::$multipartOver = 4096;
            $O::$partSize = 4096;
            $big = $A::dir('db') . '/venturi_2021-01-01_00-00-00.sql';
            file_put_contents($big, str_repeat("-- a line of a big backup\n", 700));
            $bk = $set(['passphrase' => ''] + $c);
            $before = count((array) $s3('/_control')['requests']);
            $name = $bk->offsite()->send($big, 'db');
            $reqs = array_slice((array) $s3('/_control')['requests'], $before);
            T::ok('a big backup goes up in parts, put together there', $name === basename($big) && hash_file('sha256', $s3dir . '/objects/vt/db/' . $name) === hash_file('sha256', $big)
                && count(array_filter($reqs, fn($q) => in_array('partNumber', $q['query'], true))) === (int) ceil(filesize($big) / 4096));
            $s3('/_control/set', ['fail' => ['PUT']]);
            try {
                $bk->offsite()->send($big, 'db');
                $said = 'sent';
            } catch (\Throwable $ex) {
                $said = $ex->getMessage();
            }
            $reqs = (array) $s3('/_control')['requests'];
            $lastReq = end($reqs);
            T::ok('... and when a part fails, the upload is thrown away there', str_contains($said, 'answered 500') && $lastReq['method'] === 'DELETE' && in_array('uploadId', $lastReq['query'], true), $said);
            $O::$multipartOver = 67108864;
            $O::$partSize = 16777216;
            $heard = [];
            Hooks::on('backup.failed', function (...$a) use (&$heard) {
                $heard[] = $a;
            });
            $r = $bk->run(false);
            T::ok('a copy that fails is reported: in the result, the status and the backup.failed hook', isset($r['errors']['offsite_db']) && empty($bk::status()['offsite_db']['ok']) && ($heard[0][0] ?? '') === 'db' && ($heard[0][1] ?? '') === 'The off-site copy');
            $bk->run(false);
            T::same('... and the owner gets an email about it, once a day', (int) Db::value("SELECT COUNT(*) FROM jobs WHERE type = 'mail' AND payload LIKE '%A backup failed%'"), 1);
            $s3('/_control/set', ['fail' => []]);
        } finally {
            proc_terminate($proc);
            proc_close($proc);
        }
        $A::$media = null;
        Packages::setEnabled('backups', false);
        Packages::forget();
    });

    T::section('Two-step sign-in', function () {
        $uid = Db::insert('users', ['name' => 'Owner', 'email' => 'owner@example.com', 'password' => password_hash('pw', PASSWORD_DEFAULT), 'role' => 'admin', 'created_at' => now()]);
        $user = fn() => Db::one('SELECT * FROM users WHERE id = ?', [$uid]);
        $s = TwoStep::newSecret();
        $at = intdiv(time(), 30);
        $codes = TwoStep::enable($uid, $s, $at - 2);
        T::ok('turned on: the key sealed, ten recovery codes', TwoStep::enabled($user()) && Crypto::isSealed((string) $user()['totp_secret']) && count($codes) === 10 && TwoStep::recoveryLeft($user()) === 10);
        T::ok('... the codes kept as hashes only', !array_filter($codes, fn($c) => str_contains((string) $user()['recovery_codes'], $c)));
        $stale = $user();
        T::ok("the app's code signs in", TwoStep::check($user(), TwoStep::code($s, $at)));
        T::ok('... once: the same code again is refused', !TwoStep::check($user(), TwoStep::code($s, $at)));
        T::ok('... even by a second sign-in sent at the same moment', !TwoStep::check($stale, TwoStep::code($s, $at)));
        T::ok('a recovery code signs in once', TwoStep::check($user(), $codes[0]) && !TwoStep::check($user(), $codes[0]) && TwoStep::recoveryLeft($user()) === 9);
        T::ok('... typed in capitals with a space', TwoStep::check($user(), strtoupper(str_replace('-', ' ', $codes[1]))));
        T::ok('a made-up code does not', !TwoStep::check($user(), 'aaaa-bbbb') && !TwoStep::check($user(), ''));
        TwoStep::disable($uid);
        T::ok('turned off: nothing kept', !TwoStep::enabled($user()) && $user()['totp_secret'] === null && TwoStep::recoveryLeft($user()) === 0);
        Settings::set('two_step_required', '1');
        $req = TwoStep::required();
        Settings::set('two_step_required', null);
        T::ok('the owner can ask everyone to use it', $req && !TwoStep::required());
        Db::run('DELETE FROM users WHERE id = ?', [$uid]);
    });

    drop_all(Db::pdo());
}

$total = T::$passed + count(T::$failed);
echo "\n" . (T::$failed ? count(T::$failed) . " of $total checks FAILED." : "All $total checks passed.") . "\n";
exit(T::$failed ? 1 : 0);
