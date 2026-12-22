<?php
// Database changes: each file in database/migrations runs once, in name order, and is remembered in
// the migrations table. Modules can ship their own (packages/<id>/migrations/*.sql).

declare(strict_types=1);

namespace Venturi;

final class Migrator
{
    /** For tests: another folder of changes ('dir'), its list ('changes') and when they came ('since'). */
    public static array $as = [];

    /**
     * Whether this version's own changes are all here, whole. A new version copied in by hand (FTP, a hosting
     * panel's file manager) arrives file by file, and visitors come meanwhile. After ten minutes, what's here
     * counts as it is: someone may have changed a file on purpose.
     */
    public static function ready(): bool
    {
        return time() - (self::$as['since'] ?? (int) @filectime(ROOT . '/app/boot.php')) > 600 || self::whole();
    }

    /**
     * This version's own changes that are here but haven't run: a visit came before their files did. Other files
     * that wait are left alone, as they may be the next version's, still being copied in.
     */
    public static function late(): array
    {
        $late = array_values(array_intersect(self::pending(), array_keys(self::$as['changes'] ?? VENTURI_CHANGES)));
        return $late && self::whole() ? $late : [];
    }

    private static function whole(): bool
    {
        foreach (self::$as['changes'] ?? VENTURI_CHANGES as $name => $sum) {
            $file = self::dir() . "/$name.sql";
            if (str_contains($name, ':')) {
                [$package, $change] = explode(':', $name, 2);
                if (!is_dir(ROOT . "/packages/$package")) {
                    continue; // a package the owner took out
                }
                $file = ROOT . "/packages/$package/migrations/$change.sql";
            }
            $sql = @file_get_contents($file);
            // FTP programs may change the line ends
            if ($sql === false || hash('crc32b', str_replace("\r\n", "\n", $sql)) !== $sum) {
                return false;
            }
        }
        return true;
    }

    private static function dir(): string
    {
        return self::$as['dir'] ?? ROOT . '/database/migrations';
    }

    /** Run what hasn't run yet, or of that only the ones named. Returns the names that ran. */
    public static function up(?array $only = null): array
    {
        $pdo = Db::pdo();
        $pdo->exec('CREATE TABLE IF NOT EXISTS migrations (name VARCHAR(190) PRIMARY KEY, ran_at DATETIME NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        $done = array_flip(array_column(Db::all('SELECT name FROM migrations'), 'name'));
        $ran = [];
        foreach (self::files() as $name => $file) {
            if (isset($done[$name]) || ($only !== null && !in_array($name, $only, true))) {
                continue;
            }
            foreach (self::statements((string) file_get_contents($file)) as $sql) {
                $pdo->exec($sql);
            }
            Db::insert('migrations', ['name' => $name, 'ran_at' => now()]);
            $ran[] = $name;
        }
        return $ran;
    }

    /** Pending migrations, for the System page. */
    public static function pending(): array
    {
        try {
            $done = array_flip(array_column(Db::all('SELECT name FROM migrations'), 'name'));
        } catch (\Throwable) {
            $done = [];
        }
        return array_values(array_diff(array_keys(self::files()), array_keys($done)));
    }

    private static function files(): array
    {
        $out = [];
        foreach (glob(self::dir() . '/*.sql') ?: [] as $f) {
            $out[basename($f, '.sql')] = $f;
        }
        foreach (Packages::all() as $p) {
            foreach (glob($p['dir'] . '/migrations/*.sql') ?: [] as $f) {
                $out[$p['id'] . ':' . basename($f, '.sql')] = $f;
            }
        }
        uksort($out, fn($a, $b) => (str_contains($a, ':') <=> str_contains($b, ':')) ?: strcmp($a, $b));
        return $out;
    }

    /** Split a file into statements on semicolons at the end of a line, skipping -- comments. */
    private static function statements(string $sql): array
    {
        $sql = preg_replace('/^\s*--.*$/m', '', $sql);
        return array_values(array_filter(array_map('trim', preg_split('/;\s*$/m', (string) $sql)), fn($s) => $s !== ''));
    }
}
