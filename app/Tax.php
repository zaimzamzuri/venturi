<?php
// Tax on orders (Settings › Store › Tax). One rate for the store, and a product can have its own rate
// or none. Prices either include the tax (the buyer pays the price; receipts show the tax part of it)
// or have it added at checkout. Rates are kept in hundredths of a percent: 800 is 8%.
// Tax is worked out per rate on what the buyer really pays: a discount code lowers it (spread over
// the items by their price), and delivery is taxed at the store's rate when the owner says so.
// The order keeps how it was worked out, so receipts and invoices never change afterwards.

declare(strict_types=1);

namespace Venturi;

final class Tax
{
    /** The store's tax settings, with defaults. */
    public static function of(array $store): array
    {
        $t = (array) ($store['settings']['tax'] ?? []);
        $name = trim((string) ($t['name'] ?? ''));
        return [
            'on' => !empty($t['on']) && (int) ($t['rate'] ?? 0) >= 0,
            'name' => $name !== '' ? mb_substr($name, 0, 30) : 'Tax',
            'rate' => self::clamp((int) ($t['rate'] ?? 0)),
            'included' => (string) ($t['included'] ?? '1') === '1',
            'shipping' => !empty($t['shipping']),
            'number' => mb_substr(trim((string) ($t['number'] ?? '')), 0, 40),
        ];
    }

    public static function clamp(int $bp): int
    {
        return max(0, min(10000, $bp));
    }

    /** A rate typed by the owner ("8", "6.5", "8%") in hundredths of a percent, or null when it isn't one. */
    public static function parse(string $v): ?int
    {
        $v = str_replace([',', '%', ' '], ['.', '', ''], trim($v));
        if ($v === '' || !preg_match('/^\d{1,3}(\.\d{1,2})?$/', $v)) {
            return null;
        }
        $bp = (int) round((float) $v * 100);
        return $bp <= 10000 ? $bp : null;
    }

    /** 800 → "8%", 650 → "6.5%". */
    public static function pct(int $bp): string
    {
        return rtrim(rtrim(number_format($bp / 100, 2, '.', ''), '0'), '.') . '%';
    }

    /** The rate a product is taxed at: its own, or the store's. 0 when the store charges no tax. */
    public static function rate(array $store, ?array $product): int
    {
        $t = self::of($store);
        if (!$t['on']) {
            return 0;
        }
        $own = $product['tax_bp'] ?? null;
        return $own === null || $own === '' ? $t['rate'] : self::clamp((int) $own);
    }

    /**
     * The tax on an order. $items: rows with total_minor and tax_bp (the rate of each). $itemsOff: the
     * discount on the items; $shipping and $shipOff: delivery and the discount on it.
     * Returns ['tax' => minor, 'added' => what it adds to the total (0 when prices include it),
     * 'detail' => what the order keeps (null when there's no tax)].
     */
    public static function work(array $store, array $items, int $itemsOff, int $shipping, int $shipOff): array
    {
        $t = self::of($store);
        if (!$t['on']) {
            return ['tax' => 0, 'added' => 0, 'detail' => null];
        }
        $bases = [];
        $sum = array_sum(array_map(fn($i) => max(0, (int) $i['total_minor']), $items));
        $off = max(0, min($itemsOff, $sum));
        // The discount spread over the items by their price; the last cent goes to the biggest item.
        $shares = [];
        $given = 0;
        foreach ($items as $k => $i) {
            $shares[$k] = $sum > 0 ? intdiv(max(0, (int) $i['total_minor']) * $off, $sum) : 0;
            $given += $shares[$k];
        }
        if ($given < $off && $items) {
            $biggest = array_key_first($items);
            foreach ($items as $k => $i) {
                if ((int) $i['total_minor'] > (int) $items[$biggest]['total_minor']) {
                    $biggest = $k;
                }
            }
            $shares[$biggest] += $off - $given;
        }
        foreach ($items as $k => $i) {
            $rate = self::clamp((int) ($i['tax_bp'] ?? 0));
            $bases[$rate] = ($bases[$rate] ?? 0) + max(0, (int) $i['total_minor']) - $shares[$k];
        }
        if ($t['shipping'] && $shipping > 0) {
            $bases[$t['rate']] = ($bases[$t['rate']] ?? 0) + max(0, $shipping - $shipOff);
        }
        $lines = [];
        $tax = 0;
        ksort($bases);
        foreach ($bases as $rate => $base) {
            if ($rate <= 0 || $base <= 0) {
                continue;
            }
            $part = self::amount($base, $rate, $t['included']);
            $lines[] = ['rate' => $rate, 'base' => $base, 'tax' => $part];
            $tax += $part;
        }
        if (!$lines) {
            return ['tax' => 0, 'added' => 0, 'detail' => null];
        }
        return ['tax' => $tax, 'added' => $t['included'] ? 0 : $tax,
            'detail' => ['name' => $t['name'], 'included' => $t['included'], 'number' => $t['number'], 'rate' => $t['rate'], 'ship' => $t['shipping'], 'ship_off' => $shipOff, 'lines' => $lines]];
    }

    /** The tax on $base at $rate: added on top, or the part of $base that is tax. Rounded half up. */
    public static function amount(int $base, int $rate, bool $included): int
    {
        return $included ? $base - (int) round($base * 10000 / (10000 + $rate)) : (int) round($base * $rate / 10000);
    }

    /** An order's tax detail joined with more of it (an upsell added later). */
    public static function merge(?array $detail, ?array $more): ?array
    {
        if (!$more) {
            return $detail;
        }
        if (!$detail) {
            return $more;
        }
        $by = [];
        foreach (array_merge($detail['lines'] ?? [], $more['lines'] ?? []) as $l) {
            $r = (int) $l['rate'];
            $by[$r] = ['rate' => $r, 'base' => ($by[$r]['base'] ?? 0) + (int) $l['base'], 'tax' => ($by[$r]['tax'] ?? 0) + (int) $l['tax']];
        }
        ksort($by);
        return ['lines' => array_values($by)] + $detail;
    }

    /**
     * How the tax reads on receipts: "SST 8%" (or "SST" with several rates), and with prices that
     * include it, "Includes SST 8%" in the store's words.
     */
    public static function label(?array $detail, array|string|null $ctx): string
    {
        if (!$detail) {
            return '';
        }
        $rates = array_unique(array_map(fn($l) => (int) $l['rate'], $detail['lines'] ?? []));
        $name = (string) ($detail['name'] ?? 'Tax') . (count($rates) === 1 ? ' ' . self::pct((int) reset($rates)) : '');
        return !empty($detail['included']) ? sprintf(Lang::t('Includes %s', $ctx), $name) : $name;
    }

    /** What the order form needs to show the tax as the buyer picks: the store's settings for page.js. */
    public static function formData(array $store): string
    {
        $t = self::of($store);
        if (!$t['on']) {
            return '';
        }
        return ' data-tax-rate="' . $t['rate'] . '" data-tax-incl="' . ($t['included'] ? 1 : 0) . '" data-tax-ship="' . ($t['shipping'] ? 1 : 0) . '"';
    }
}
