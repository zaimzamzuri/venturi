<?php
// Work that happens after the buyer's page has loaded: emails, webhooks, ad events, visit counts.
// Jobs wait in the jobs table. `php venturi worker` runs them (from cron each minute, or as a
// service); on hosting without cron, a few run after Studio and checkout pages have been sent.
// A failed job tries again later (1 min, 5 min, 30 min, 2 h, 6 h), then gives up and is logged.

declare(strict_types=1);

namespace Venturi;

final class Jobs
{
    private const BACKOFF = [60, 300, 1800, 7200, 21600];
    private static array $handlers = [];
    private static bool $background = false;
    /** This request changed what the pages show: don't wait for the next round. */
    private static bool $soon = false;

    /** Register what runs a job type: fn(array $payload): void. Throw to retry later. */
    public static function handle(string $type, callable $fn): void
    {
        self::$handlers[$type] = $fn;
    }

    /** Drop the handlers whose type starts with $prefix ("meta.": a module turned off). */
    public static function forget(string $prefix): void
    {
        foreach (array_keys(self::$handlers) as $type) {
            if (str_starts_with($type, $prefix)) {
                unset(self::$handlers[$type]);
            }
        }
    }

    public static function push(string $type, array $payload = [], int $delaySeconds = 0, int $maxAttempts = 6): int
    {
        self::$soon = self::$soon || ($type === 'publish' && $delaySeconds === 0);
        return Db::insert('jobs', [
            'type' => $type,
            'payload' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'run_at' => gmdate('Y-m-d H:i:s', time() + $delaySeconds),
            'max_attempts' => $maxAttempts,
            'created_at' => now(),
        ]);
    }

    /** Run due jobs for up to $seconds, only those of one $type when it is given. Returns how many ran. */
    public static function work(int $seconds = 50, int $max = 500, ?string $type = null): int
    {
        $until = microtime(true) + $seconds;
        $ran = 0;
        $was = self::$background;
        self::$background = true;
        try {
            while ($ran < $max && microtime(true) < $until) {
                Packages::refreshModules();
                $job = self::claim($type);
                if (!$job) {
                    break;
                }
                self::runOne($job);
                $ran++;
            }
        } finally {
            self::$background = $was;
        }
        return $ran;
    }

    /**
     * True while jobs run. Their links (receipts, download links, ad events) then use the address the Studio was
     * last used at, not the address of whatever request they happen to run after: that request may come from
     * anyone, with a made-up host name.
     */
    public static function inBackground(): bool
    {
        return self::$background;
    }

    /**
     * After the response is sent, run a few jobs, at most once per 20 s for the whole site. Pages this very request
     * changed don't wait for that, nor for older jobs: whoever saved something in Studio looks at the page next.
     * PHP-FPM and LiteSpeed's PHP (lsphp) can hand the visitor their page first; elsewhere (mod_php, CGI) the cron
     * line does this work best.
     */
    public static function afterResponse(): void
    {
        if (!INSTALLED || PHP_SAPI === 'cli') {
            return;
        }
        $lock = STORAGE . '/tmp/after-response.lock';
        $recent = is_file($lock) && filemtime($lock) > time() - 20;
        if (!$recent) {
            @touch($lock);
        }
        register_shutdown_function(function () use ($recent) {
            if ($recent && !self::$soon) {
                return;
            }
            // Hand the visitor their page before the jobs start. LiteSpeed has its own name for this, and without it
            // the visitor would wait for every email, ad event and webhook (measured: 2 s of jobs, 2 s of waiting).
            if (function_exists('fastcgi_finish_request')) {
                fastcgi_finish_request();
            } elseif (function_exists('litespeed_finish_request')) {
                litespeed_finish_request();
            }
            try {
                if (self::$soon) {
                    self::work(8, 10, 'publish');
                }
                if (!$recent) {
                    Visits::aggregate(2);
                    self::work(8, 25);
                }
            } catch (\Throwable $e) {
                Log::error($e);
            }
        });
    }

    private static function claim(?string $type): ?array
    {
        return Db::tx(function () use ($type) {
            $job = Db::one('SELECT * FROM jobs WHERE done_at IS NULL AND failed_at IS NULL AND run_at <= ?
                            AND (locked_until IS NULL OR locked_until < ?)' . ($type !== null ? ' AND type = ?' : '') . '
                            ORDER BY run_at, id LIMIT 1 FOR UPDATE SKIP LOCKED', $type !== null ? [now(), now(), $type] : [now(), now()]);
            if ($job) {
                Db::update('jobs', ['locked_until' => gmdate('Y-m-d H:i:s', time() + 120), 'attempts' => (int) $job['attempts'] + 1], 'id = ?', [$job['id']]);
                $job['attempts'] = (int) $job['attempts'] + 1;
            }
            return $job;
        });
    }

    private static function runOne(array $job): void
    {
        $fn = self::$handlers[$job['type']] ?? null;
        try {
            if (!$fn) {
                throw new \RuntimeException('No handler for job type ' . $job['type'] . ' (a module that is off?)');
            }
            $fn(json_col($job['payload']));
            Db::update('jobs', ['done_at' => now(), 'locked_until' => null, 'last_error' => null], 'id = ?', [$job['id']]);
        } catch (\Throwable $e) {
            $attempt = (int) $job['attempts'];
            if ($attempt >= (int) $job['max_attempts']) {
                Db::update('jobs', ['failed_at' => now(), 'locked_until' => null, 'last_error' => substr($e->getMessage(), 0, 2000)], 'id = ?', [$job['id']]);
                Log::warning('Job ' . $job['type'] . ' #' . $job['id'] . ' gave up after ' . $attempt . ' tries: ' . $e->getMessage());
            } else {
                $wait = self::BACKOFF[min($attempt - 1, count(self::BACKOFF) - 1)];
                Db::update('jobs', ['run_at' => gmdate('Y-m-d H:i:s', time() + $wait), 'locked_until' => null, 'last_error' => substr($e->getMessage(), 0, 2000)], 'id = ?', [$job['id']]);
            }
        }
    }

    /** Remove finished jobs older than 14 days. */
    public static function prune(): void
    {
        Db::run('DELETE FROM jobs WHERE done_at < ?', [gmdate('Y-m-d H:i:s', time() - 14 * 86400)]);
    }

    /** The cron line Settings › System shows: every minute, with a PHP that runs on the command line. */
    public static function cronLine(): string
    {
        // Quoted only when the path needs it, so the usual line stays easy to read.
        $q = fn(string $s) => preg_match('#^[\w./:-]+$#', $s) ? $s : escapeshellarg($s);
        return '* * * * * ' . $q(self::cliPhp()) . ' ' . $q(ROOT . '/venturi') . ' worker >/dev/null 2>&1';
    }

    /**
     * The command-line PHP of the version serving the site. A plain `php` in cron can be another version,
     * or (on cPanel hosting) PHP's web build, so name the one that matches when it can be found.
     */
    public static function cliPhp(): string
    {
        if (PHP_SAPI === 'cli') {
            return PHP_BINARY ?: 'php';
        }
        $v = PHP_MAJOR_VERSION . PHP_MINOR_VERSION;
        $try = [];
        if (PHP_BINARY !== '') {
            // lsphp, php-cgi and php side by side: CloudLinux PHP Selector, cPanel's own builds, LiteSpeed's.
            $try[] = dirname(PHP_BINARY) . (PHP_OS_FAMILY === 'Windows' ? '\\php.exe' : '/php');
        }
        array_push($try, "/opt/alt/php$v/usr/bin/php", "/opt/cpanel/ea-php$v/root/usr/bin/php",
            '/usr/bin/php' . PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION);
        foreach ($try as $p) {
            if (@is_file($p) && @is_executable($p)) {
                return $p;
            }
        }
        return 'php';
    }

    public static function stats(): array
    {
        return Db::one('SELECT SUM(done_at IS NULL AND failed_at IS NULL) AS waiting, SUM(failed_at IS NOT NULL) AS failed,
                               MAX(done_at) AS last_done FROM jobs') ?: [];
    }
}
