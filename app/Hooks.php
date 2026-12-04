<?php
// How modules join in without changing core files. Two kinds:
//   Hooks::fire('order.paid', $order, $store)           an event: everyone listening runs
//   Hooks::filter('page.head', $html, $page)            a value passed through every listener
// docs/MODULES.md lists every hook Venturi fires.

declare(strict_types=1);

namespace Venturi;

final class Hooks
{
    private static array $listeners = [];

    /** $owner names who added it ("module:meta"), so forget() can take a module's listeners away. */
    public static function on(string $name, callable $fn, int $priority = 10, string $owner = ''): void
    {
        self::$listeners[$name][$priority][] = [$fn, $owner];
    }

    /** Drop every listener $owner added (a module turned off, or started again with new settings). */
    public static function forget(string $owner): void
    {
        foreach (self::$listeners as $name => $byPriority) {
            foreach ($byPriority as $priority => $list) {
                self::$listeners[$name][$priority] = array_values(array_filter($list, fn(array $l) => $l[1] !== $owner));
            }
        }
    }

    /** Run every listener of an event. A listener that fails is logged and doesn't stop the others. */
    public static function fire(string $name, mixed ...$args): void
    {
        foreach (self::sorted($name) as $fn) {
            try {
                $fn(...$args);
            } catch (\Throwable $e) {
                Log::error($e);
            }
        }
    }

    /** Pass $value through every listener; each returns the (changed) value. */
    public static function filter(string $name, mixed $value, mixed ...$args): mixed
    {
        foreach (self::sorted($name) as $fn) {
            try {
                $value = $fn($value, ...$args);
            } catch (\Throwable $e) {
                Log::error($e);
            }
        }
        return $value;
    }

    public static function has(string $name): bool
    {
        return self::sorted($name) !== [];
    }

    private static function sorted(string $name): array
    {
        if (empty(self::$listeners[$name])) {
            return [];
        }
        ksort(self::$listeners[$name]);
        return array_column(array_merge(...array_values(self::$listeners[$name])), 0);
    }
}
