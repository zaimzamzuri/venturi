<?php
// Install-wide settings (key => text). All of them are read once per request, on first use.
// Values marked secret are sealed with Crypto before they're saved.

declare(strict_types=1);

namespace Venturi;

final class Settings
{
    private static ?array $all = null;

    public static function get(string $key, ?string $default = null): ?string
    {
        self::load();
        if (!array_key_exists($key, self::$all)) {
            return $default;
        }
        $v = self::$all[$key];
        return Crypto::isSealed($v) ? Crypto::open($v) : $v;
    }

    public static function set(string $key, ?string $value, bool $secret = false): void
    {
        self::load();
        if ($value === null) {
            Db::run('DELETE FROM settings WHERE k = ?', [$key]);
            unset(self::$all[$key]);
            return;
        }
        $stored = $secret ? Crypto::seal($value) : $value;
        Db::run('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)', [$key, $stored]);
        self::$all[$key] = $stored;
    }

    public static function many(array $values): void
    {
        foreach ($values as $k => $v) {
            self::set((string) $k, $v === null ? null : (string) $v);
        }
    }

    private static function load(): void
    {
        if (self::$all === null) {
            self::$all = [];
            foreach (Db::all('SELECT k, v FROM settings') as $r) {
                self::$all[$r['k']] = $r['v'];
            }
        }
    }

    public static function forget(): void
    {
        self::$all = null;
    }
}
