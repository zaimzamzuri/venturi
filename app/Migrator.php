<?php
// Database changes: each file in database/migrations runs once, in name order, and is remembered in
// the migrations table. Modules can ship their own (packages/<id>/migrations/*.sql).

declare(strict_types=1);

namespace Venturi;

final class Migrator
{
    /** Run what hasn't run yet. Returns the names that ran. */
    public static function up(): array
    {
        $pdo = Db::pdo();
        $pdo->exec('CREATE TABLE IF NOT EXISTS migrations (name VARCHAR(190) PRIMARY KEY, ran_at DATETIME NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        $done = array_flip(array_column(Db::all('SELECT name FROM migrations'), 'name'));
        $ran = [];
        foreach (self::files() as $name => $file) {
            if (isset($done[$name])) {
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
        foreach (glob(ROOT . '/database/migrations/*.sql') ?: [] as $f) {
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
