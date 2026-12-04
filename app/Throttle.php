<?php
// Counting tries in a time window (sign-ins, checkouts, uploads), kept in the database so it works
// across PHP processes.

declare(strict_types=1);

namespace Venturi;

final class Throttle
{
    public static function tooMany(string $key, int $max, int $window): bool
    {
        $row = Db::one('SELECT hits, reset_at FROM throttle WHERE k = ?', [substr($key, 0, 120)]);
        return $row && (int) $row['reset_at'] > time() && (int) $row['hits'] >= $max;
    }

    public static function hit(string $key, int $window): void
    {
        $key = substr($key, 0, 120);
        Db::run('INSERT INTO throttle (k, hits, reset_at) VALUES (?, 1, ?)
                 ON DUPLICATE KEY UPDATE hits = IF(reset_at < UNIX_TIMESTAMP(), 1, hits + 1),
                                         reset_at = IF(reset_at < UNIX_TIMESTAMP(), VALUES(reset_at), reset_at)', [$key, time() + $window]);
    }

    /** Count a try and say whether it's over the limit (true = refuse it). */
    public static function check(string $key, int $max, int $window): bool
    {
        if (self::tooMany($key, $max, $window)) {
            return true;
        }
        self::hit($key, $window);
        return false;
    }

    public static function clear(string $key): void
    {
        Db::run('DELETE FROM throttle WHERE k = ?', [substr($key, 0, 120)]);
    }
}
