<?php
// Page views. public/index.php appends one line per view to storage/visits/YYYYMMDDHH.log (no
// database while a crowd arrives). Every so often those lines are counted into stats_daily: views,
// and unique visitors per page variant per day (the store's own day, in its time zone).

declare(strict_types=1);

namespace Venturi;

final class Visits
{
    /** Count up to $maxFiles log files. The current hour's file is counted too (it's moved aside first). */
    public static function aggregate(int $maxFiles = 6): int
    {
        $dir = STORAGE . '/visits';
        $files = glob($dir . '/*.log') ?: [];
        sort($files);
        $done = 0;
        foreach (array_slice($files, 0, $maxFiles) as $file) {
            $work = $file . '.' . getmypid() . '.work';
            if (!@rename($file, $work)) {
                continue;
            }
            // A view written at the moment of the move finishes first: writers hold a lock while appending.
            $fh = fopen($work, 'r');
            if (!$fh) {
                continue;
            }
            flock($fh, LOCK_EX);
            $lines = stream_get_contents($fh);
            flock($fh, LOCK_UN);
            fclose($fh);
            self::count((string) $lines);
            @unlink($work);
            $done++;
        }
        // Leftovers of a run that stopped half-way.
        foreach (glob($dir . '/*.work') ?: [] as $stale) {
            if (filemtime($stale) < time() - 600) {
                self::count((string) file_get_contents($stale));
                @unlink($stale);
            }
        }
        return $done;
    }

    private static function count(string $lines): void
    {
        if (trim($lines) === '') {
            return;
        }
        $zones = [];
        foreach (Db::all('SELECT s.id, st.timezone FROM steps s JOIN stores st ON st.id = s.store_id') as $r) {
            $zones[(int) $r['id']] = $r['timezone'] ?: 'UTC';
        }
        $tz = [];
        $views = [];
        $seen = [];
        foreach (explode("\n", $lines) as $line) {
            $f = explode("\t", trim($line));
            if (count($f) < 5) {
                continue;
            }
            [$time, $step, $variant, $vid] = [(int) $f[0], (int) $f[1], (int) $f[2], $f[3]];
            if (!isset($zones[$step]) || !preg_match('/^[a-f0-9]{16}$/', $vid)) {
                continue;
            }
            $tz[$zones[$step]] ??= new \DateTimeZone($zones[$step]);
            $day = (new \DateTimeImmutable('@' . $time))->setTimezone($tz[$zones[$step]])->format('Y-m-d');
            $k = "$variant|$day";
            $views[$k] ??= ['step' => $step, 'views' => 0, 'vids' => []];
            $views[$k]['views']++;
            $views[$k]['vids'][$vid] = true;
        }
        foreach ($views as $k => $v) {
            [$variant, $day] = explode('|', $k);
            $new = 0;
            foreach (array_chunk(array_keys($v['vids']), 400) as $chunk) {
                $rows = [];
                $params = [];
                foreach ($chunk as $vid) {
                    $rows[] = '(?, ?, ?)';
                    array_push($params, $day, (int) $variant, hex2bin($vid));
                }
                $new += Db::run('INSERT IGNORE INTO visit_seen (day, variant_id, visitor) VALUES ' . implode(',', $rows), $params)->rowCount();
            }
            Db::run('INSERT INTO stats_daily (variant_id, step_id, day, views, uniques) VALUES (?, ?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE views = views + VALUES(views), uniques = uniques + VALUES(uniques)',
                [(int) $variant, $v['step'], $day, $v['views'], $new]);
        }
    }

    /** A sale (or opt-in) counted for the variant the buyer saw. */
    public static function conversion(int $variantId, int $stepId, string $timezone, int $revenueMinor = 0): void
    {
        if ($variantId <= 0) {
            return;
        }
        $day = (new \DateTimeImmutable('now', new \DateTimeZone($timezone ?: 'UTC')))->format('Y-m-d');
        Db::run('INSERT INTO stats_daily (variant_id, step_id, day, conversions, revenue_minor) VALUES (?, ?, ?, 1, ?)
                 ON DUPLICATE KEY UPDATE conversions = conversions + 1, revenue_minor = revenue_minor + VALUES(revenue_minor)',
            [$variantId, $stepId, $day, $revenueMinor]);
    }

    /** Remove the unique-visitor marks older than two days (they're only needed for "today"). */
    public static function prune(): void
    {
        Db::run('DELETE FROM visit_seen WHERE day < ?', [gmdate('Y-m-d', time() - 3 * 86400)]);
    }
}
