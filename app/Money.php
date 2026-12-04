<?php
// Money is kept as whole minor units (cents, sen) in integers: never floats. Each currency has its
// own number of decimals (ISO 4217): JPY has none, KWD has three.

declare(strict_types=1);

namespace Venturi;

final class Money
{
    /** Common currencies: code => [symbol, name, decimals]. Others still work with 2 decimals. */
    public const CURRENCIES = [
        'USD' => ['$', 'US dollar', 2], 'EUR' => ['€', 'Euro', 2], 'GBP' => ['£', 'Pound sterling', 2],
        'MYR' => ['RM', 'Malaysian ringgit', 2], 'SGD' => ['S$', 'Singapore dollar', 2], 'IDR' => ['Rp', 'Indonesian rupiah', 2],
        'THB' => ['฿', 'Thai baht', 2], 'PHP' => ['₱', 'Philippine peso', 2], 'VND' => ['₫', 'Vietnamese dong', 0],
        'BND' => ['B$', 'Brunei dollar', 2], 'INR' => ['₹', 'Indian rupee', 2], 'PKR' => ['Rs', 'Pakistani rupee', 2],
        'BDT' => ['৳', 'Bangladeshi taka', 2], 'AUD' => ['A$', 'Australian dollar', 2], 'NZD' => ['NZ$', 'New Zealand dollar', 2],
        'CAD' => ['C$', 'Canadian dollar', 2], 'JPY' => ['¥', 'Japanese yen', 0], 'KRW' => ['₩', 'South Korean won', 0],
        'CNY' => ['¥', 'Chinese yuan', 2], 'HKD' => ['HK$', 'Hong Kong dollar', 2], 'TWD' => ['NT$', 'New Taiwan dollar', 2],
        'AED' => ['AED', 'UAE dirham', 2], 'SAR' => ['SAR', 'Saudi riyal', 2], 'QAR' => ['QAR', 'Qatari riyal', 2],
        'KWD' => ['KD', 'Kuwaiti dinar', 3], 'BHD' => ['BD', 'Bahraini dinar', 3], 'OMR' => ['OMR', 'Omani rial', 3],
        'TRY' => ['₺', 'Turkish lira', 2], 'EGP' => ['E£', 'Egyptian pound', 2], 'NGN' => ['₦', 'Nigerian naira', 2],
        'GHS' => ['GH₵', 'Ghanaian cedi', 2], 'KES' => ['KSh', 'Kenyan shilling', 2], 'ZAR' => ['R', 'South African rand', 2],
        'BRL' => ['R$', 'Brazilian real', 2], 'MXN' => ['MX$', 'Mexican peso', 2], 'ARS' => ['AR$', 'Argentine peso', 2],
        'CLP' => ['CLP$', 'Chilean peso', 0], 'COP' => ['COL$', 'Colombian peso', 2], 'PEN' => ['S/', 'Peruvian sol', 2],
        'CHF' => ['CHF', 'Swiss franc', 2], 'SEK' => ['kr', 'Swedish krona', 2], 'NOK' => ['kr', 'Norwegian krone', 2],
        'DKK' => ['kr', 'Danish krone', 2], 'PLN' => ['zł', 'Polish złoty', 2], 'CZK' => ['Kč', 'Czech koruna', 2],
        'HUF' => ['Ft', 'Hungarian forint', 2], 'RON' => ['lei', 'Romanian leu', 2],
    ];

    public static function decimals(string $currency): int
    {
        return self::CURRENCIES[strtoupper($currency)][2] ?? 2;
    }

    public static function symbol(string $currency): string
    {
        return self::CURRENCIES[strtoupper($currency)][0] ?? strtoupper($currency);
    }

    /** "RM 49.90", "$1,200.00", "¥5,000". */
    public static function format(int $minor, string $currency): string
    {
        $d = self::decimals($currency);
        $sym = self::symbol($currency);
        $num = number_format(abs($minor) / (10 ** $d), $d, '.', ',');
        $sep = preg_match('/^[A-Za-z]/u', $sym) && mb_strlen($sym) > 1 && !str_contains($sym, '$') ? ' ' : '';
        return ($minor < 0 ? '−' : '') . $sym . $sep . $num;
    }

    /** The amount in major units as text with the currency's decimals: "49.90", "5000", "1.500". */
    public static function major(int $minor, string $currency): string
    {
        $d = self::decimals($currency);
        return number_format($minor / (10 ** $d), $d, '.', '');
    }

    /** Parse what someone typed ("49.9", "1,200", "RM 10") into minor units. Null when it isn't a price. */
    public static function parse(string $text, string $currency): ?int
    {
        $t = preg_replace('/[^\d.,\-]/', '', $text);
        if ($t === '' || $t === null) {
            return null;
        }
        // "1.234,56" (comma decimals) vs "1,234.56"
        if (preg_match('/,\d{1,2}$/', $t) && !str_contains(substr($t, -3), '.')) {
            $t = str_replace(['.', ','], ['', '.'], $t);
        } else {
            $t = str_replace(',', '', $t);
        }
        if (!is_numeric($t)) {
            return null;
        }
        return (int) round(((float) $t) * (10 ** self::decimals($currency)));
    }

    public static function options(): array
    {
        $out = [];
        foreach (self::CURRENCIES as $code => [$sym, $name]) {
            $out[$code] = "$code — $name";
        }
        return $out;
    }
}
