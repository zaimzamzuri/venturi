<?php
// Ad spend next to the orders it brought. Each order goes to the campaign of the last ad link the
// buyer clicked: by its campaign ID (utm_id) when the link carries one, else by its campaign name
// (utm_campaign), else by a tag the owner matched to a campaign by hand. Sales count the way the
// Today page counts them (paid, or placed with cash on delivery or bank transfer), so the numbers agree.

declare(strict_types=1);

namespace Pkg\Adspend;

use Venturi\Db;
use Venturi\Stats;

final class Report
{
    public const PLATFORMS = ['meta' => 'Meta', 'tiktok' => 'TikTok', 'google' => 'Google', 'other' => 'Other'];

    /** utm_source values that mean Meta's apps ({{site_source_name}} gives fb, ig, msg, an and th). */
    private const META = ['fb', 'ig', 'msg', 'an', 'th', 'meta', 'messenger', 'threads', 'audience_network'];

    /** A campaign name or tag as compared: decoded if it came encoded, "+" as a space, spaces tidied, lower case. */
    public static function norm(string $s): string
    {
        if (preg_match('/%[0-9A-Fa-f]{2}/', $s)) {
            $s = rawurldecode($s);
        }
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', str_replace('+', ' ', $s))));
    }

    /** The ad platform an order came from, by its utm_source (or, without one, an ad click id): '' when none. */
    public static function platformOf(array $att): string
    {
        $src = mb_strtolower(trim((string) ($att['src'] ?? '')));
        if ($src === '') {
            return match (true) {
                ($att['ttclid'] ?? '') !== '' => 'tiktok',
                ($att['gclid'] ?? '') !== '' => 'google',
                ($att['fbc'] ?? '') !== '' => 'meta',
                default => '',
            };
        }
        return match (true) {
            in_array($src, self::META, true) || str_contains($src, 'facebook') || str_contains($src, 'instagram') => 'meta',
            str_contains($src, 'tiktok') => 'tiktok',
            str_contains($src, 'google') || $src === 'adwords' => 'google',
            default => 'other',
        };
    }

    /** The store's local days $from..$to as UTC bounds [start, end). */
    public static function bounds(array $store, string $from, string $to): array
    {
        $tz = new \DateTimeZone($store['timezone'] ?: 'UTC');
        $utc = new \DateTimeZone('UTC');
        return [(new \DateTimeImmutable($from, $tz))->setTimezone($utc)->format('Y-m-d H:i:s'),
            (new \DateTimeImmutable($to, $tz))->modify('+1 day')->setTimezone($utc)->format('Y-m-d H:i:s')];
    }

    /**
     * The numbers for the store's days $from..$to ('Y-m-d'):
     *  'campaigns' => [key => platform, key, name, id, currency, spend, impressions, clicks, orders, sales, roas|null, cpo|null], most spend first;
     *  'unmatched' => [platform, tag, orders, sales]: orders from an ad whose tag matches no campaign;
     *  'days' => ['Y-m-d' => spend, sales (from ads), orders (from ads), all (every sale)];
     *  'totals' => spend (store currency), sales, orders (from ads), all, allOrders, roas, blended, cpo;
     *  'other' => ['USD' => spend]: spend in another currency, left out of the totals;
     *  'list' => every campaign ever imported, to match a tag by hand [key => "Platform · name"].
     */
    public static function build(array $store, string $from, string $to): array
    {
        $sid = (int) $store['id'];
        $cur = (string) $store['currency'];
        $tz = new \DateTimeZone($store['timezone'] ?: 'UTC');
        $utc = new \DateTimeZone('UTC');
        [$a, $b] = self::bounds($store, $from, $to);

        // Every campaign ever imported (its latest name), to match tags; then what each spent on these days.
        $byId = $byName = $list = $camps = [];
        foreach (Db::all('SELECT s.platform, s.campaign_key, s.campaign_id, s.campaign_name FROM ad_spend s
            JOIN (SELECT platform, campaign_key, MAX(day) day FROM ad_spend WHERE store_id = ? GROUP BY platform, campaign_key) l
              ON l.platform = s.platform AND l.campaign_key = s.campaign_key AND l.day = s.day
            WHERE s.store_id = ? ORDER BY s.day DESC, s.id DESC', [$sid, $sid]) as $r) {
            $k = $r['platform'] . '|' . $r['campaign_key'];
            if (isset($list[$k])) {
                continue;
            }
            $name = $r['campaign_name'] !== '' ? $r['campaign_name'] : $r['campaign_id'];
            $list[$k] = (self::PLATFORMS[$r['platform']] ?? $r['platform']) . ' · ' . $name;
            if ($r['campaign_id'] !== '') {
                $byId[$r['platform']][$r['campaign_id']] ??= $k;
                $byId['*'][$r['campaign_id']] ??= $k;
            }
            if ($r['campaign_name'] !== '') {
                $byName[$r['platform']][self::norm($r['campaign_name'])] ??= $k;
                $byName['*'][self::norm($r['campaign_name'])] ??= $k;
            }
            $camps[$k] = ['platform' => $r['platform'], 'key' => $r['campaign_key'], 'name' => $name, 'id' => $r['campaign_id'], 'currency' => $cur,
                'spend' => 0, 'impressions' => 0, 'clicks' => 0, 'orders' => 0, 'sales' => 0];
        }
        asort($list, SORT_NATURAL | SORT_FLAG_CASE);
        $other = [];
        foreach (Db::all('SELECT platform, campaign_key, currency, SUM(spend_minor) spend, SUM(impressions) imp, SUM(clicks) clk FROM ad_spend
            WHERE store_id = ? AND day BETWEEN ? AND ? GROUP BY platform, campaign_key, currency', [$sid, $from, $to]) as $r) {
            $k = $r['platform'] . '|' . $r['campaign_key'];
            if (!isset($camps[$k])) {
                continue;
            }
            $camps[$k]['spend'] += (int) $r['spend'];
            $camps[$k]['impressions'] += (int) $r['imp'];
            $camps[$k]['clicks'] += (int) $r['clk'];
            $camps[$k]['currency'] = $r['currency'];
            if ($r['currency'] !== $cur) {
                $other[$r['currency']] = ($other[$r['currency']] ?? 0) + (int) $r['spend'];
            }
        }
        $alias = [];
        foreach (Db::all('SELECT platform, tag, campaign_key FROM ad_aliases WHERE store_id = ?', [$sid]) as $r) {
            $alias[$r['platform']][$r['tag']] = $r['campaign_key']; // the campaign's full key: "platform|campaign"
        }

        // The days, each with its spend in the store's currency.
        $days = [];
        for ($d = new \DateTimeImmutable($from); $d->format('Y-m-d') <= $to; $d = $d->modify('+1 day')) {
            $days[$d->format('Y-m-d')] = ['spend' => 0, 'sales' => 0, 'orders' => 0, 'all' => 0];
        }
        foreach (Db::all('SELECT day, SUM(spend_minor) spend FROM ad_spend WHERE store_id = ? AND currency = ? AND day BETWEEN ? AND ? GROUP BY day', [$sid, $cur, $from, $to]) as $r) {
            if (isset($days[$r['day']])) {
                $days[$r['day']]['spend'] = (int) $r['spend'];
            }
        }

        // Each sale to its campaign.
        $unmatched = [];
        $all = $allOrders = 0;
        foreach (Db::all('SELECT total_minor, created_at, attribution FROM orders WHERE store_id = ? AND status IN ' . Stats::SOLD . ' AND created_at >= ? AND created_at < ?', [$sid, $a, $b]) as $o) {
            $day = (new \DateTimeImmutable($o['created_at'], $utc))->setTimezone($tz)->format('Y-m-d');
            $total = (int) $o['total_minor'];
            $all += $total;
            $allOrders++;
            if (isset($days[$day])) {
                $days[$day]['all'] += $total;
            }
            $att = json_col($o['attribution']);
            $p = self::platformOf($att);
            $cid = trim((string) ($att['cid'] ?? ''));
            $tag = trim((string) ($att['cmp'] ?? ''));
            $n = self::norm($tag);
            $any = $p === '' || $p === 'other';
            $k = null;
            if ($cid !== '') {
                $k = $byId[$p][$cid] ?? ($any ? ($byId['*'][$cid] ?? null) : null);
            }
            if ($k === null && $n !== '') {
                $k = $alias[$p ?: 'other'][$n] ?? $byName[$p][$n] ?? ($any ? ($byName['*'][$n] ?? null) : null);
            }
            if ($k !== null && isset($camps[$k])) {
                $camps[$k]['orders']++;
                $camps[$k]['sales'] += $total;
                if (isset($days[$day])) {
                    $days[$day]['sales'] += $total;
                    $days[$day]['orders']++;
                }
            } elseif (($p !== '' && $p !== 'other') || $n !== '') {
                $u = $p . '|' . ($n !== '' ? $n : 'id:' . $cid);
                $unmatched[$u] ??= ['platform' => $p ?: 'other', 'tag' => $tag !== '' ? $tag : ($cid !== '' ? 'ID ' . $cid : ''), 'norm' => $n, 'orders' => 0, 'sales' => 0];
                $unmatched[$u]['orders']++;
                $unmatched[$u]['sales'] += $total;
            }
        }

        // Campaigns with spend or sales on these days, most spend first; ROAS and cost per order in the same currency only.
        $rows = [];
        $spend = $sales = $orders = 0;
        foreach ($camps as $k => $c) {
            if ($c['spend'] === 0 && $c['orders'] === 0 && $c['impressions'] === 0) {
                continue;
            }
            $same = $c['currency'] === $cur;
            $c['roas'] = $same && $c['spend'] > 0 ? $c['sales'] / $c['spend'] : null;
            $c['cpo'] = $same && $c['orders'] > 0 && $c['spend'] > 0 ? (int) round($c['spend'] / $c['orders']) : null;
            $rows[$k] = $c;
            if ($same) {
                $spend += $c['spend'];
            }
            $sales += $c['sales'];
            $orders += $c['orders'];
        }
        uasort($rows, fn($x, $y) => [$y['spend'], $y['sales']] <=> [$x['spend'], $x['sales']]);
        uasort($unmatched, fn($x, $y) => $y['sales'] <=> $x['sales']);
        return [
            'campaigns' => $rows,
            'unmatched' => array_values($unmatched),
            'days' => $days,
            'totals' => ['spend' => $spend, 'sales' => $sales, 'orders' => $orders, 'all' => $all, 'allOrders' => $allOrders,
                'roas' => $spend > 0 ? $sales / $spend : null, 'blended' => $spend > 0 ? $all / $spend : null, 'cpo' => $orders > 0 && $spend > 0 ? (int) round($spend / $orders) : null],
            'other' => $other,
            'list' => $list,
        ];
    }
}
