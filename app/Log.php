<?php
// The error log: storage/logs/venturi-YYYY-MM.log, one line per entry. Studio > Settings > System
// shows the newest entries. Never write keys, passwords or card details here.

declare(strict_types=1);

namespace Venturi;

final class Log
{
    public static function error(\Throwable $e): void
    {
        self::write('error', $e->getMessage() . ' @ ' . self::short($e->getFile()) . ':' . $e->getLine()
            . ' | ' . str_replace("\n", ' | ', substr($e->getTraceAsString(), 0, 1500)));
    }

    public static function warning(string $message): void
    {
        self::write('warning', $message);
    }

    public static function info(string $message): void
    {
        self::write('info', $message);
    }

    public static function write(string $level, string $message): void
    {
        $dir = STORAGE . '/logs';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $line = gmdate('Y-m-d H:i:s') . "\t" . $level . "\t" . str_replace(["\r", "\n", "\t"], ' ', $message) . "\n";
        @file_put_contents($dir . '/venturi-' . gmdate('Y-m') . '.log', $line, FILE_APPEND | LOCK_EX);
    }

    /** The newest $limit entries, newest first: [time, level, message]. */
    public static function recent(int $limit = 100): array
    {
        $files = glob(STORAGE . '/logs/venturi-*.log') ?: [];
        rsort($files);
        $out = [];
        foreach ($files as $f) {
            $lines = array_reverse(file($f, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []);
            foreach ($lines as $l) {
                $out[] = explode("\t", $l, 3) + ['', '', ''];
                if (count($out) >= $limit) {
                    return $out;
                }
            }
        }
        return $out;
    }

    private static function short(string $file): string
    {
        return str_starts_with($file, ROOT) ? substr($file, strlen(ROOT) + 1) : $file;
    }
}
