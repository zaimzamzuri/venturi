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
    public static function bounds(array $store, int $days, int $offset = 0, ?int $at = null): array
    {
        $tz = new \DateTimeZone($store['timezone'] ?: 'UTC');
        $end = (new \DateTimeImmutable('@' . ($at ?? time())))->setTimezone($tz)->modify('tomorrow')->modify("-$offset days");
        $start = $end->modify("-$days days");
        $utc = new \DateTimeZone('UTC');
        return [$start->setTimezone($utc)->format('Y-m-d H:i:s'), $end->setTimezone($utc)->format('Y-m-d H:i:s'),
            $start->format('Y-m-d'), $end->modify('-1 day')->format('Y-m-d')];
    }

    /**
     * Sales, orders, visitors, conversion for $days days (and the same for the days before, to compare).
     * Today is compared with yesterday up to the same time, not with the whole of yesterday (at 9 in the
     * morning, a whole day before would always look better). Visits are counted per day, so today's visitors
     * have nothing fair to compare with: 'visitors' before is null, and 'visitors_day' holds yesterday's.
     */
    public static function summary(array $store, int $days, ?int $at = null): array
    {
        $out = [];
        $at ??= time();
        foreach (['now' => 0, 'before' => $days] as $k => $offset) {
            [$from, $to, $d1, $d2] = self::bounds($store, $days, $offset, $at);
            if ($k === 'before' && $days === 1) {
                $to = gmdate('Y-m-d H:i:s', strtotime($from . ' UTC') + max(0, $at - strtotime(self::bounds($store, 1, 0, $at)[0] . ' UTC')));
            }
            $o = Db::one('SELECT COUNT(*) n, COALESCE(SUM(total_minor), 0) sales FROM orders WHERE store_id = ? AND status IN ' . self::SOLD . ' AND created_at >= ? AND created_at < ?',
                [$store['id'], $from, $to]);
            $visitors = (int) Db::value('SELECT COALESCE(SUM(sd.uniques), 0) FROM stats_daily sd JOIN steps s ON s.id = sd.step_id
                WHERE s.store_id = ? AND sd.day BETWEEN ? AND ? AND s.position = (SELECT MIN(s2.position) FROM steps s2 WHERE s2.flow_id = s.flow_id AND s2.deleted_at IS NULL)',
                [$store['id'], $d1, $d2]);
            $out[$k] = ['sales' => (int) $o['sales'], 'orders' => (int) $o['n'], 'visitors' => $visitors,
                'conversion' => $visitors > 0 ? $o['n'] / $visitors : null];
        }
        if ($days === 1) {
            $out['before'] = ['visitors_day' => $out['before']['visitors'], 'visitors' => null, 'conversion' => null] + $out['before'];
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

    // ---- Split tests: how sure we can be ------------------------------------------------------------

    /** Visitors each version needs before Studio puts a number on it. */
    public const MIN_VISITORS = 30;

    /**
     * The chance (0 to 1) that version B really converts better than version A, from the visitors and
     * sales each had: two proportions compared with the normal approximation, each rate counted as
     * (sales + 1) / (visitors + 2) so small numbers don't swing to 0% or 100%. Null when there's too
     * little to say: under MIN_VISITORS on either side, or no sale on either.
     */
    public static function chanceBetter(int $nA, int $cA, int $nB, int $cB): ?float
    {
        if ($nA < self::MIN_VISITORS || $nB < self::MIN_VISITORS || $cA + $cB <= 0) {
            return null;
        }
        $pA = (min($cA, $nA) + 1) / ($nA + 2);
        $pB = (min($cB, $nB) + 1) / ($nB + 2);
        $se = sqrt($pA * (1 - $pA) / ($nA + 2) + $pB * (1 - $pB) / ($nB + 2));
        return $se > 0 ? self::normal(($pB - $pA) / $se) : 0.5;
    }

    /**
     * About how many visitors each version needs in all to tell rates this far apart, 95% sure with an
     * 80% chance of seeing it (the usual sample size for two proportions). Null when they're equal.
     */
    public static function visitorsNeeded(float $pA, float $pB): ?int
    {
        $d = abs($pA - $pB);
        if ($d < 1e-9) {
            return null;
        }
        return (int) ceil((1.959964 + 0.841621) ** 2 * ($pA * (1 - $pA) + $pB * (1 - $pB)) / ($d * $d));
    }

    /**
     * What to tell the owner about a split test. $rows: [name => ['uniques' => n, 'conversions' => n]]
     * of the versions that are on. Returns ['leader' => name or null, 'sure' => 0..1 or null (the
     * smallest chance the leader beats each other version), 'more' => visitors each still needs or
     * null, 'text' => one sentence, 'tone' => ok | warn | plain].
     */
    public static function verdict(array $rows): array
    {
        $out = ['leader' => null, 'sure' => null, 'more' => null, 'tone' => 'plain'];
        if (count($rows) < 2) {
            return $out + ['text' => ''];
        }
        $rate = fn(array $r) => (min((int) $r['conversions'], (int) $r['uniques']) + 1) / ((int) $r['uniques'] + 2);
        $few = array_filter($rows, fn($r) => (int) $r['uniques'] < self::MIN_VISITORS);
        if ($few || !array_sum(array_column($rows, 'conversions'))) {
            $least = min(array_map(fn($r) => (int) $r['uniques'], $rows));
            return $out + ['text' => 'Too early to tell: each version needs at least ' . self::MIN_VISITORS . ' visitors and a sale or two'
                . ($least < self::MIN_VISITORS ? ' (the smallest has ' . number_format($least) . ')' : '') . '.'];
        }
        uasort($rows, fn($a, $b) => $rate($b) <=> $rate($a));
        $leader = (string) array_key_first($rows);
        $best = $rows[$leader];
        $sure = 1.0;
        $more = 0;
        foreach ($rows as $name => $r) {
            if ((string) $name === $leader) {
                continue;
            }
            $sure = min($sure, (float) self::chanceBetter((int) $r['uniques'], (int) $r['conversions'], (int) $best['uniques'], (int) $best['conversions']));
            $need = self::visitorsNeeded($rate($r), $rate($best));
            $more = $need === null ? null : ($more === null ? null : max($more, $need - min((int) $r['uniques'], (int) $best['uniques'])));
        }
        $pct = (int) floor($sure * 100);
        $out = ['leader' => $leader, 'sure' => $sure, 'more' => $more !== null ? max(0, $more) : null];
        if ($sure >= 0.95) {
            return $out + ['tone' => 'ok', 'text' => 'Version ' . $leader . ' is very likely the better one: ' . $pct . '% sure it converts more' . (count($rows) > 2 ? ' than each of the others' : '') . '. You can keep it.'];
        }
        $wait = $out['more'] ? ' About ' . number_format((int) $out['more']) . ' more visitors per version should settle it.' : '';
        if ($sure >= 0.8) {
            return $out + ['tone' => 'warn', 'text' => 'Version ' . $leader . ' is ahead, ' . $pct . '% sure. Wait before you pick: there\'s still about a 1 in ' . max(2, (int) round(1 / max(0.01, 1 - $sure))) . ' chance it isn\'t really better.' . $wait];
        }
        return $out + ['tone' => 'plain', 'text' => $more === null ? 'No difference between the versions so far.' : 'No clear winner yet: version ' . $leader . ' is ahead, but only ' . $pct . '% sure.' . $wait];
    }

    /** The standard normal distribution's cumulative chance at $z (Abramowitz and Stegun 7.1.26, good to 1e-7). */
    public static function normal(float $z): float
    {
        $x = abs($z) / M_SQRT2;
        $t = 1 / (1 + 0.3275911 * $x);
        $erf = 1 - (((((1.061405429 * $t - 1.453152027) * $t) + 1.421413741) * $t - 0.284496736) * $t + 0.254829592) * $t * exp(-$x * $x);
        return 0.5 * (1 + ($z < 0 ? -$erf : $erf));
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
