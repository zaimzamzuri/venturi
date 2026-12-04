<?php
// Numbers for the Studio: sales, orders, visitors and conversion over a stretch of the store's days.
// Only real counts: when there is no data yet, the Studio says so instead of showing zeros as trends.

declare(strict_types=1);

namespace Venturi;

final class Stats
{
    /** Orders that count as sales: paid, or placed with an offline method (COD, bank transfer). */
    public const SOLD = "('paid','awaiting','fulfilled')";

    /**
     * The store's local days as UTC bounds. $days days ending today (minus $offset days).
     * Returns [startUtc, endUtc, firstDay 'Y-m-d', lastDay 'Y-m-d'].
     */
    public static function bounds(array $store, int $days, int $offset = 0): array
    {
        $tz = new \DateTimeZone($store['timezone'] ?: 'UTC');
        $end = (new \DateTimeImmutable('tomorrow', $tz))->modify("-$offset days");
        $start = $end->modify("-$days days");
        $utc = new \DateTimeZone('UTC');
        return [$start->setTimezone($utc)->format('Y-m-d H:i:s'), $end->setTimezone($utc)->format('Y-m-d H:i:s'),
            $start->format('Y-m-d'), $end->modify('-1 day')->format('Y-m-d')];
    }

    /** Sales, orders, visitors, conversion for $days days (and the same for the days before, to compare). */
    public static function summary(array $store, int $days): array
    {
        $out = [];
        foreach (['now' => 0, 'before' => $days] as $k => $offset) {
            [$from, $to, $d1, $d2] = self::bounds($store, $days, $offset);
            $o = Db::one('SELECT COUNT(*) n, COALESCE(SUM(total_minor), 0) sales FROM orders WHERE store_id = ? AND status IN ' . self::SOLD . ' AND created_at >= ? AND created_at < ?',
                [$store['id'], $from, $to]);
            $visitors = (int) Db::value('SELECT COALESCE(SUM(sd.uniques), 0) FROM stats_daily sd JOIN steps s ON s.id = sd.step_id
                WHERE s.store_id = ? AND sd.day BETWEEN ? AND ? AND s.position = (SELECT MIN(s2.position) FROM steps s2 WHERE s2.flow_id = s.flow_id AND s2.deleted_at IS NULL)',
                [$store['id'], $d1, $d2]);
            $out[$k] = ['sales' => (int) $o['sales'], 'orders' => (int) $o['n'], 'visitors' => $visitors,
                'conversion' => $visitors > 0 ? $o['n'] / $visitors : null];
        }
        return $out;
    }

    /** Sales per day for the last $days days: ['Y-m-d' => minor]. */
    public static function salesByDay(array $store, int $days): array
    {
        [$from, $to, $d1] = self::bounds($store, $days);
        $tz = new \DateTimeZone($store['timezone'] ?: 'UTC');
        $out = [];
        $day = new \DateTimeImmutable($d1, $tz);
        for ($i = 0; $i < $days; $i++) {
            $out[$day->format('Y-m-d')] = ['sales' => 0, 'orders' => 0];
            $day = $day->modify('+1 day');
        }
        foreach (Db::all('SELECT created_at, total_minor FROM orders WHERE store_id = ? AND status IN ' . self::SOLD . ' AND created_at >= ? AND created_at < ?', [$store['id'], $from, $to]) as $r) {
            $d = (new \DateTimeImmutable($r['created_at'], new \DateTimeZone('UTC')))->setTimezone($tz)->format('Y-m-d');
            if (isset($out[$d])) {
                $out[$d]['sales'] += (int) $r['total_minor'];
                $out[$d]['orders']++;
            }
        }
        return $out;
    }

    /** Per step of a flow: uniques, views, conversions, revenue over $days days. */
    public static function flow(array $store, int $flowId, int $days = 30): array
    {
        [, , $d1, $d2] = self::bounds($store, $days);
        $rows = Db::all('SELECT sd.step_id, SUM(sd.views) views, SUM(sd.uniques) uniques, SUM(sd.conversions) conversions, SUM(sd.revenue_minor) revenue
            FROM stats_daily sd JOIN steps s ON s.id = sd.step_id WHERE s.flow_id = ? AND sd.day BETWEEN ? AND ? GROUP BY sd.step_id', [$flowId, $d1, $d2]);
        $out = [];
        foreach ($rows as $r) {
            $out[(int) $r['step_id']] = array_map('intval', $r);
        }
        return $out;
    }

    /** Per variant of a step (split tests). */
    public static function variants(array $store, int $stepId, int $days = 30): array
    {
        [, , $d1, $d2] = self::bounds($store, $days);
        $out = [];
        foreach (Db::all('SELECT variant_id, SUM(views) views, SUM(uniques) uniques, SUM(conversions) conversions, SUM(revenue_minor) revenue
            FROM stats_daily WHERE step_id = ? AND day BETWEEN ? AND ? GROUP BY variant_id', [$stepId, $d1, $d2]) as $r) {
            $out[(int) $r['variant_id']] = array_map('intval', $r);
        }
        return $out;
    }

    /** "+12%" style change, or null when there's nothing to compare with. */
    public static function change(int|float|null $now, int|float|null $before): ?float
    {
        if ($now === null || $before === null || $before == 0) {
            return null;
        }
        return ($now - $before) / $before;
    }

    /** Compact number: 1 234, 12.3k, 1.2M. */
    public static function short(int|float $n): string
    {
        if ($n >= 1_000_000) return rtrim(rtrim(number_format($n / 1_000_000, 1), '0'), '.') . 'M';
        if ($n >= 10_000) return rtrim(rtrim(number_format($n / 1000, 1), '0'), '.') . 'k';
        return number_format($n);
    }
}
