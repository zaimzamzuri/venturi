<?php
// Countries for address forms: ISO 3166-1 alpha-2 code => English name (from Unicode CLDR).

declare(strict_types=1);

namespace Venturi;

final class Countries
{
    public const ALL = [
        'AF' => 'Afghanistan',
        'AL' => 'Albania',
        'DZ' => 'Algeria',
        'AS' => 'American Samoa',
        'AD' => 'Andorra',
        'AO' => 'Angola',
        'AI' => 'Anguilla',
        'AQ' => 'Antarctica',
        'AG' => 'Antigua & Barbuda',
        'AR' => 'Argentina',
        'AM' => 'Armenia',
        'AW' => 'Aruba',
        'AC' => 'Ascension Island',
        'AU' => 'Australia',
        'AT' => 'Austria',
        'AZ' => 'Azerbaijan',
        'BS' => 'Bahamas',
        'BH' => 'Bahrain',
        'BD' => 'Bangladesh',
        'BB' => 'Barbados',
        'BY' => 'Belarus',
        'BE' => 'Belgium',
        'BZ' => 'Belize',
        'BJ' => 'Benin',
        'BM' => 'Bermuda',
        'BT' => 'Bhutan',
        'BO' => 'Bolivia',
        'BA' => 'Bosnia & Herzegovina',
        'BW' => 'Botswana',
        'BV' => 'Bouvet Island',
        'BR' => 'Brazil',
        'IO' => 'British Indian Ocean Territory',
        'VG' => 'British Virgin Islands',
        'BN' => 'Brunei',
        'BG' => 'Bulgaria',
        'BF' => 'Burkina Faso',
        'BI' => 'Burundi',
        'KH' => 'Cambodia',
        'CM' => 'Cameroon',
        'CA' => 'Canada',
        'IC' => 'Canary Islands',
        'CV' => 'Cape Verde',
        'BQ' => 'Caribbean Netherlands',
        'KY' => 'Cayman Islands',
        'CF' => 'Central African Republic',
        'EA' => 'Ceuta & Melilla',
        'TD' => 'Chad',
        'CL' => 'Chile',
        'CN' => 'China',
        'CX' => 'Christmas Island',
        'CP' => 'Clipperton Island',
        'CC' => 'Cocos (Keeling) Islands',
        'CO' => 'Colombia',
        'KM' => 'Comoros',
        'CG' => 'Congo - Brazzaville',
        'CD' => 'Congo - Kinshasa',
        'CK' => 'Cook Islands',
        'CR' => 'Costa Rica',
        'HR' => 'Croatia',
        'CU' => 'Cuba',
        'CW' => 'Curaçao',
        'CY' => 'Cyprus',
        'CZ' => 'Czechia',
        'CI' => 'Côte d’Ivoire',
        'DK' => 'Denmark',
        'DG' => 'Diego Garcia',
        'DJ' => 'Djibouti',
        'DM' => 'Dominica',
        'DO' => 'Dominican Republic',
        'EC' => 'Ecuador',
        'EG' => 'Egypt',
        'SV' => 'El Salvador',
        'GQ' => 'Equatorial Guinea',
        'ER' => 'Eritrea',
        'EE' => 'Estonia',
        'SZ' => 'Eswatini',
        'ET' => 'Ethiopia',
        'FK' => 'Falkland Islands',
        'FO' => 'Faroe Islands',
        'FJ' => 'Fiji',
        'FI' => 'Finland',
        'FR' => 'France',
        'GF' => 'French Guiana',
        'PF' => 'French Polynesia',
        'TF' => 'French Southern Territories',
        'GA' => 'Gabon',
        'GM' => 'Gambia',
        'GE' => 'Georgia',
        'DE' => 'Germany',
        'GH' => 'Ghana',
        'GI' => 'Gibraltar',
        'GR' => 'Greece',
        'GL' => 'Greenland',
        'GD' => 'Grenada',
        'GP' => 'Guadeloupe',
        'GU' => 'Guam',
        'GT' => 'Guatemala',
        'GG' => 'Guernsey',
        'GN' => 'Guinea',
        'GW' => 'Guinea-Bissau',
        'GY' => 'Guyana',
        'HT' => 'Haiti',
        'HM' => 'Heard & McDonald Islands',
        'HN' => 'Honduras',
        'HK' => 'Hong Kong SAR China',
        'HU' => 'Hungary',
        'IS' => 'Iceland',
        'IN' => 'India',
        'ID' => 'Indonesia',
        'IR' => 'Iran',
        'IQ' => 'Iraq',
        'IE' => 'Ireland',
        'IM' => 'Isle of Man',
        'IL' => 'Israel',
        'IT' => 'Italy',
        'JM' => 'Jamaica',
        'JP' => 'Japan',
        'JE' => 'Jersey',
        'JO' => 'Jordan',
        'KZ' => 'Kazakhstan',
        'KE' => 'Kenya',
        'KI' => 'Kiribati',
        'KW' => 'Kuwait',
        'KG' => 'Kyrgyzstan',
        'LA' => 'Laos',
        'LV' => 'Latvia',
        'LB' => 'Lebanon',
        'LS' => 'Lesotho',
        'LR' => 'Liberia',
        'LY' => 'Libya',
        'LI' => 'Liechtenstein',
        'LT' => 'Lithuania',
        'LU' => 'Luxembourg',
        'MO' => 'Macao SAR China',
        'MG' => 'Madagascar',
        'MW' => 'Malawi',
        'MY' => 'Malaysia',
        'MV' => 'Maldives',
        'ML' => 'Mali',
        'MT' => 'Malta',
        'MH' => 'Marshall Islands',
        'MQ' => 'Martinique',
        'MR' => 'Mauritania',
        'MU' => 'Mauritius',
        'YT' => 'Mayotte',
        'MX' => 'Mexico',
        'FM' => 'Micronesia',
        'MD' => 'Moldova',
        'MC' => 'Monaco',
        'MN' => 'Mongolia',
        'ME' => 'Montenegro',
        'MS' => 'Montserrat',
        'MA' => 'Morocco',
        'MZ' => 'Mozambique',
        'MM' => 'Myanmar (Burma)',
        'NA' => 'Namibia',
        'NR' => 'Nauru',
        'NP' => 'Nepal',
        'NL' => 'Netherlands',
        'NC' => 'New Caledonia',
        'NZ' => 'New Zealand',
        'NI' => 'Nicaragua',
        'NE' => 'Niger',
        'NG' => 'Nigeria',
        'NU' => 'Niue',
        'NF' => 'Norfolk Island',
        'KP' => 'North Korea',
        'MK' => 'North Macedonia',
        'MP' => 'Northern Mariana Islands',
        'NO' => 'Norway',
        'OM' => 'Oman',
        'PK' => 'Pakistan',
        'PW' => 'Palau',
        'PS' => 'Palestinian Territories',
        'PA' => 'Panama',
        'PG' => 'Papua New Guinea',
        'PY' => 'Paraguay',
        'PE' => 'Peru',
        'PH' => 'Philippines',
        'PN' => 'Pitcairn Islands',
        'PL' => 'Poland',
        'PT' => 'Portugal',
        'PR' => 'Puerto Rico',
        'QA' => 'Qatar',
        'RO' => 'Romania',
        'RU' => 'Russia',
        'RW' => 'Rwanda',
        'RE' => 'Réunion',
        'WS' => 'Samoa',
        'SM' => 'San Marino',
        'CQ' => 'Sark',
        'SA' => 'Saudi Arabia',
        'SN' => 'Senegal',
        'RS' => 'Serbia',
        'SC' => 'Seychelles',
        'SL' => 'Sierra Leone',
        'SG' => 'Singapore',
        'SX' => 'Sint Maarten',
        'SK' => 'Slovakia',
        'SI' => 'Slovenia',
        'SB' => 'Solomon Islands',
        'SO' => 'Somalia',
        'ZA' => 'South Africa',
        'GS' => 'South Georgia & South Sandwich Islands',
        'KR' => 'South Korea',
        'SS' => 'South Sudan',
        'ES' => 'Spain',
        'LK' => 'Sri Lanka',
        'BL' => 'St. Barthélemy',
        'SH' => 'St. Helena',
        'KN' => 'St. Kitts & Nevis',
        'LC' => 'St. Lucia',
        'MF' => 'St. Martin',
        'PM' => 'St. Pierre & Miquelon',
        'VC' => 'St. Vincent & Grenadines',
        'SD' => 'Sudan',
        'SR' => 'Suriname',
        'SJ' => 'Svalbard & Jan Mayen',
        'SE' => 'Sweden',
        'CH' => 'Switzerland',
        'SY' => 'Syria',
        'ST' => 'São Tomé & Príncipe',
        'TW' => 'Taiwan',
        'TJ' => 'Tajikistan',
        'TZ' => 'Tanzania',
        'TH' => 'Thailand',
        'TL' => 'Timor-Leste',
        'TG' => 'Togo',
        'TK' => 'Tokelau',
        'TO' => 'Tonga',
        'TT' => 'Trinidad & Tobago',
        'TA' => 'Tristan da Cunha',
        'TN' => 'Tunisia',
        'TM' => 'Turkmenistan',
        'TC' => 'Turks & Caicos Islands',
        'TV' => 'Tuvalu',
        'TR' => 'Türkiye',
        'UM' => 'U.S. Outlying Islands',
        'VI' => 'U.S. Virgin Islands',
        'UG' => 'Uganda',
        'UA' => 'Ukraine',
        'AE' => 'United Arab Emirates',
        'GB' => 'United Kingdom',
        'US' => 'United States',
        'UY' => 'Uruguay',
        'UZ' => 'Uzbekistan',
        'VU' => 'Vanuatu',
        'VA' => 'Vatican City',
        'VE' => 'Venezuela',
        'VN' => 'Vietnam',
        'WF' => 'Wallis & Futuna',
        'EH' => 'Western Sahara',
        'YE' => 'Yemen',
        'ZM' => 'Zambia',
        'ZW' => 'Zimbabwe',
        'AX' => 'Åland Islands',
    ];

    /** Country calling codes, for turning a local number into an international one (WhatsApp links). */
    public const DIAL = [
        'MY' => '60', 'SG' => '65', 'ID' => '62', 'TH' => '66', 'PH' => '63', 'VN' => '84', 'BN' => '673', 'KH' => '855', 'LA' => '856',
        'MM' => '95', 'TL' => '670', 'IN' => '91', 'PK' => '92', 'BD' => '880', 'LK' => '94', 'NP' => '977', 'MV' => '960', 'CN' => '86',
        'HK' => '852', 'MO' => '853', 'TW' => '886', 'JP' => '81', 'KR' => '82', 'MN' => '976', 'AU' => '61', 'NZ' => '64', 'FJ' => '679',
        'PG' => '675', 'AE' => '971', 'SA' => '966', 'QA' => '974', 'KW' => '965', 'BH' => '973', 'OM' => '968', 'JO' => '962', 'LB' => '961',
        'IL' => '972', 'TR' => '90', 'IR' => '98', 'IQ' => '964', 'EG' => '20', 'MA' => '212', 'DZ' => '213', 'TN' => '216', 'NG' => '234',
        'GH' => '233', 'KE' => '254', 'UG' => '256', 'TZ' => '255', 'RW' => '250', 'ET' => '251', 'ZA' => '27', 'ZM' => '260', 'ZW' => '263',
        'CI' => '225', 'SN' => '221', 'CM' => '237', 'US' => '1', 'CA' => '1', 'MX' => '52', 'BR' => '55', 'AR' => '54', 'CL' => '56',
        'CO' => '57', 'PE' => '51', 'EC' => '593', 'VE' => '58', 'UY' => '598', 'PY' => '595', 'BO' => '591', 'CR' => '506', 'PA' => '507',
        'GT' => '502', 'DO' => '1', 'PR' => '1', 'JM' => '1', 'TT' => '1', 'GB' => '44', 'IE' => '353', 'FR' => '33', 'DE' => '49',
        'NL' => '31', 'BE' => '32', 'LU' => '352', 'CH' => '41', 'AT' => '43', 'IT' => '39', 'ES' => '34', 'PT' => '351', 'DK' => '45',
        'SE' => '46', 'NO' => '47', 'FI' => '358', 'IS' => '354', 'PL' => '48', 'CZ' => '420', 'SK' => '421', 'HU' => '36', 'RO' => '40',
        'BG' => '359', 'GR' => '30', 'HR' => '385', 'SI' => '386', 'RS' => '381', 'UA' => '380', 'EE' => '372', 'LV' => '371', 'LT' => '370',
        'CY' => '357', 'MT' => '356', 'RU' => '7', 'KZ' => '7', 'UZ' => '998', 'GE' => '995', 'AM' => '374', 'AZ' => '994',
    ];

    public static function name(string $code): string
    {
        return self::ALL[strtoupper($code)] ?? strtoupper($code);
    }

    /**
     * Malaysia's states and federal territories, by their ISO 3166-2:MY number (MY-01 ... MY-16).
     * LHDN's MyInvois uses the same numbers, couriers the MY-xx codes or the names.
     */
    public const MY_STATES = ['01' => 'Johor', '02' => 'Kedah', '03' => 'Kelantan', '04' => 'Melaka', '05' => 'Negeri Sembilan', '06' => 'Pahang', '07' => 'Pulau Pinang',
        '08' => 'Perak', '09' => 'Perlis', '10' => 'Selangor', '11' => 'Terengganu', '12' => 'Sabah', '13' => 'Sarawak', '14' => 'Kuala Lumpur', '15' => 'Labuan', '16' => 'Putrajaya'];

    /** The number of a Malaysian state as a buyer wrote it ("W.P. Kuala Lumpur", "Penang", "MY-10", "10"), or ''. */
    public static function myState(string $name): string
    {
        $n = strtolower(trim($name));
        $n = (string) preg_replace('/^my-/', '', $n);
        if (isset(self::MY_STATES[$n])) {
            return (string) $n;
        }
        $n = trim((string) preg_replace(['/\b(w\.?\s?p\.?|wilayah persekutuan|federal territory( of)?)\b/', '/[^a-z ]+/', '/\s+/'], ['', ' ', ' '], $n));
        $alias = ['penang' => '07', 'pulau pinang' => '07', 'pinang' => '07', 'malacca' => '04', 'melaka' => '04', 'negri sembilan' => '05', 'n sembilan' => '05',
            'kl' => '14', 'kuala lumpur' => '14', 'johore' => '01', 'trengganu' => '11'];
        if (isset($alias[$n])) {
            return $alias[$n];
        }
        foreach (self::MY_STATES as $code => $label) {
            if (strtolower($label) === $n) {
                return (string) $code; // PHP keeps '10'...'16' as numbers
            }
        }
        return '';
    }

    /**
     * A phone number as international digits without the + ("60123456789"), for wa.me links.
     * "+60 12-345 6789" stays as it is; a local "012-345 6789" gets $country's code (leading 0 dropped,
     * except in Italy where it is part of the number). '' when there's no way to tell.
     */
    public static function intl(string $phone, string $country): string
    {
        $phone = trim($phone);
        $digits = (string) preg_replace('/\D+/', '', $phone);
        if ($digits === '') {
            return '';
        }
        if (str_starts_with($phone, '+')) {
            return $digits;
        }
        if (str_starts_with($digits, '00')) {
            return substr($digits, 2);
        }
        $code = self::DIAL[strtoupper($country)] ?? '';
        if ($code === '') {
            return '';
        }
        if (str_starts_with($digits, $code) && strlen($digits) > strlen($code) + 7) {
            return $digits; // already international, written without the +
        }
        return $code . (strtoupper($country) === 'IT' ? $digits : ltrim($digits, '0'));
    }

    /** <option> list with $selected chosen. */
    public static function options(string $selected): string
    {
        static $html = [];
        if (!isset($html[$selected])) {
            $out = '';
            foreach (self::ALL as $c => $n) {
                $out .= '<option value="' . $c . '"' . ($c === $selected ? ' selected' : '') . '>' . htmlspecialchars($n, ENT_QUOTES) . '</option>';
            }
            $html[$selected] = $out;
        }
        return $html[$selected];
    }
}
