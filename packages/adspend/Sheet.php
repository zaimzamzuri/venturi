<?php
// Exports from Ads Manager, TikTok Ads Manager and Google Ads: read a CSV (UTF-8, UTF-16 or
// Windows-1252; comma, semicolon or tab) or an Excel file (.xlsx), find the header row under any
// title lines, tell what each column holds, and turn the rows into each campaign's spend per day.
// The platforms don't publish their export layouts, so the columns are found by their names, and the
// owner can point at them by hand when a file uses other names (another language, say).

declare(strict_types=1);

namespace Pkg\Adspend;

final class Sheet
{
    /** Each role with the header names that mean it, best first (lower case, a currency in brackets taken off). */
    public const ROLES = [
        'day' => ['day', 'date', 'by day', 'reporting starts', 'tarikh', 'stat_time_day', 'segments.date', 'date_start'],
        'campaign' => ['campaign name', 'campaign', 'campaign_name'],
        'campaign_id' => ['campaign id', 'campaign_id'],
        'spend' => ['amount spent', 'spend', 'cost', 'amaun dibelanjakan', 'net cost'],
        'currency' => ['currency', 'currency code', 'account currency', 'account_currency'],
        'impressions' => ['impressions', 'impr.'],
        'clicks' => ['link clicks', 'clicks (destination)', 'clicks', 'clicks (all)'],
        'account' => ['account id', 'ad account id', 'advertiser id', 'customer id', 'account_id'],
        'ends' => ['reporting ends', 'date_stop'],
    ];

    /** The roles a file must have. */
    public const NEEDED = ['day', 'campaign', 'spend'];

    public const MAX_BYTES = 15_000_000;
    public const MAX_ROWS = 100_000;

    /** The cells of every row of an uploaded file. Throws \RuntimeException with a sentence for the owner. */
    public static function read(string $path): array
    {
        $size = (int) @filesize($path);
        if ($size <= 0) {
            throw new \RuntimeException('The file is empty.');
        }
        if ($size > self::MAX_BYTES) {
            throw new \RuntimeException('The file is too big (over 15 MB). Export a shorter date range.');
        }
        $head = (string) file_get_contents($path, false, null, 0, 4);
        if (str_starts_with($head, "PK\x03\x04")) {
            return self::xlsx($path);
        }
        if (str_starts_with($head, "\xD0\xCF\x11\xE0")) {
            throw new \RuntimeException('That\'s an old Excel file (.xls). Export a CSV, or save it as .xlsx.');
        }
        return self::csv(self::utf8((string) file_get_contents($path)));
    }

    /** Text in UTF-8, whatever it came in: a BOM tells UTF-8 or UTF-16; UTF-16 without one shows its zero bytes. */
    public static function utf8(string $raw): string
    {
        if (str_starts_with($raw, "\xEF\xBB\xBF")) {
            return substr($raw, 3);
        }
        if (str_starts_with($raw, "\xFF\xFE")) {
            return (string) mb_convert_encoding(substr($raw, 2), 'UTF-8', 'UTF-16LE');
        }
        if (str_starts_with($raw, "\xFE\xFF")) {
            return (string) mb_convert_encoding(substr($raw, 2), 'UTF-8', 'UTF-16BE');
        }
        $start = substr($raw, 0, 400);
        if (strlen($start) >= 4 && substr_count($start, "\0") > strlen($start) / 4) {
            return (string) mb_convert_encoding($raw, 'UTF-8', $start[0] === "\0" ? 'UTF-16BE' : 'UTF-16LE');
        }
        return mb_check_encoding($raw, 'UTF-8') ? $raw : (string) mb_convert_encoding($raw, 'UTF-8', 'Windows-1252');
    }

    /** Rows of a CSV text, its delimiter guessed from the first lines (comma, semicolon or tab). */
    public static function csv(string $text): array
    {
        $lines = array_slice(array_values(array_filter(preg_split('/\r\n|\r|\n/', substr($text, 0, 20000)) ?: [], fn($l) => trim($l) !== '')), 0, 12);
        $best = ',';
        $score = -1;
        foreach ([',', ';', "\t"] as $d) {
            $counts = array_map(fn($l) => count(str_getcsv($l, $d, '"', '')) - 1, $lines);
            rsort($counts);
            // the delimiter that splits the most lines into the most columns (title lines above the header have none)
            $s = $counts ? $counts[(int) floor(count($counts) / 2)] * 1000 + max($counts) : 0;
            if ($s > $score) {
                [$best, $score] = [$d, $s];
            }
        }
        $h = fopen('php://temp', 'r+');
        fwrite($h, $text);
        rewind($h);
        $rows = [];
        while (($r = fgetcsv($h, 0, $best, '"', '')) !== false) {
            if ($r === [null]) {
                continue;
            }
            $rows[] = array_map(fn($v) => trim((string) $v, " \t\xC2\xA0"), $r);
            if (count($rows) > self::MAX_ROWS) {
                fclose($h);
                throw new \RuntimeException('The file has more than ' . number_format(self::MAX_ROWS) . ' rows. Export a shorter date range.');
            }
        }
        fclose($h);
        return $rows;
    }

    /** Rows of an Excel file's first sheet (plain PHP: the zip, its shared texts and the sheet's XML). */
    public static function xlsx(string $path): array
    {
        if (!class_exists(\ZipArchive::class)) {
            throw new \RuntimeException('This server can\'t open Excel files (PHP\'s zip extension isn\'t installed). Export a CSV instead.');
        }
        $z = new \ZipArchive();
        if ($z->open($path) !== true) {
            throw new \RuntimeException('That Excel file couldn\'t be opened. Export a CSV instead.');
        }
        try {
            $sheet = 'xl/worksheets/sheet1.xml';
            if ($z->locateName($sheet) === false) {
                $sheet = '';
                for ($i = 0; $i < $z->numFiles; $i++) {
                    $n = (string) $z->getNameIndex($i);
                    if (preg_match('#^xl/worksheets/sheet\d+\.xml$#', $n)) {
                        $sheet = $n;
                        break;
                    }
                }
            }
            $stat = $sheet !== '' ? $z->statName($sheet) : false;
            if (!$stat) {
                throw new \RuntimeException('That Excel file has no sheet to read. Export a CSV instead.');
            }
            if ((int) $stat['size'] > 80_000_000) {
                throw new \RuntimeException('That Excel file is too big to read. Export a shorter date range.');
            }
            $strings = [];
            $ss = $z->getFromName('xl/sharedStrings.xml');
            if ($ss !== false && $ss !== '') {
                $x = @simplexml_load_string($ss, \SimpleXMLElement::class, LIBXML_NONET | LIBXML_COMPACT);
                foreach ($x ? $x->si : [] as $si) {
                    $t = isset($si->t) ? (string) $si->t : '';
                    foreach ($si->r as $r) {
                        $t .= (string) $r->t;
                    }
                    $strings[] = $t;
                }
            }
            $x = @simplexml_load_string((string) $z->getFromName($sheet), \SimpleXMLElement::class, LIBXML_NONET | LIBXML_COMPACT);
        } finally {
            $z->close();
        }
        if (!$x) {
            throw new \RuntimeException('That Excel file couldn\'t be read. Export a CSV instead.');
        }
        $rows = [];
        foreach ($x->sheetData->row as $row) {
            $cells = [];
            $next = 0;
            foreach ($row->c as $c) {
                $col = preg_match('/^([A-Z]+)/', (string) $c['r'], $m) ? self::column($m[1]) : $next;
                $t = (string) $c['t'];
                $v = match ($t) {
                    's' => $strings[(int) $c->v] ?? '',
                    'inlineStr' => (string) ($c->is->t ?? ''),
                    default => (string) $c->v,
                };
                for ($i = count($cells); $i < $col; $i++) {
                    $cells[$i] = '';
                }
                $cells[$col] = trim($v);
                $next = $col + 1;
            }
            $rows[] = $cells;
            if (count($rows) > self::MAX_ROWS) {
                throw new \RuntimeException('The file has more than ' . number_format(self::MAX_ROWS) . ' rows. Export a shorter date range.');
            }
        }
        return $rows;
    }

    private static function column(string $letters): int
    {
        $n = 0;
        foreach (str_split($letters) as $ch) {
            $n = $n * 26 + (ord($ch) - 64);
        }
        return $n - 1;
    }

    /** A header cell as compared: lower case, spaces tidied, a currency in brackets taken off. Returns [name, currency]. */
    public static function header(string $cell): array
    {
        $h = mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', str_replace("\xEF\xBB\xBF", '', $cell))));
        $cur = '';
        if (preg_match('/^(.*?)\s*[(\[]([a-z]{3})[)\]]$/u', $h, $m)) {
            [$h, $cur] = [trim($m[1]), strtoupper($m[2])];
        }
        return [$h, $cur];
    }

    /**
     * The header row (in the first 15 rows) and the column of each role found there:
     * ['header' => row index, 'cols' => [role => column], 'currency' => from a header like
     * "Amount spent (MYR)", 'platform' => 'meta'|'tiktok'|'google'|'' guessed from the names].
     */
    public static function detect(array $rows): array
    {
        $best = ['header' => 0, 'cols' => [], 'currency' => '', 'platform' => ''];
        $bestScore = -1;
        foreach (array_slice($rows, 0, 15, true) as $i => $row) {
            $cols = [];
            $rank = [];
            $cur = '';
            $names = [];
            foreach ($row as $c => $cell) {
                [$h, $hc] = self::header((string) $cell);
                $names[] = $h;
                foreach (self::ROLES as $role => $words) {
                    $at = array_search($h, $words, true);
                    if ($at !== false && (!isset($rank[$role]) || $at < $rank[$role])) {
                        [$cols[$role], $rank[$role]] = [$c, $at];
                        if ($role === 'spend' && $hc !== '') {
                            $cur = $hc;
                        }
                    }
                }
            }
            if (isset($cols['ends']) && ($rank['day'] ?? -1) !== array_search('reporting starts', self::ROLES['day'], true)) {
                unset($cols['ends']); // a real day column: the report's start and end don't matter
            }
            $score = count(array_intersect_key($cols, array_flip(self::NEEDED))) * 10 + count($cols);
            if ($score > $bestScore) {
                $bestScore = $score;
                $best = ['header' => $i, 'cols' => $cols, 'currency' => $cur, 'platform' => self::platform($names)];
            }
        }
        return $best;
    }

    /** Which ad platform made a file, from its header names: '' when it can't tell. */
    public static function platform(array $names): string
    {
        $has = fn(string ...$n) => (bool) array_intersect($n, $names);
        return match (true) {
            $has('amount spent', 'reporting starts', 'amaun dibelanjakan', 'clicks (all)') => 'meta',
            $has('by day', 'clicks (destination)', 'net cost') => 'tiktok',
            $has('impr.', 'currency code') => 'google',
            default => '',
        };
    }

    /**
     * Spend per campaign and day from the rows under the header, with $cols (role => column):
     * ['rows' => [key => [day, campaign, campaign_id, account, spend (float), currency, impressions, clicks]],
     *  'skipped' => rows that weren't a day of a campaign (totals, blank lines), 'from', 'to'].
     * Rows of the same day and campaign add up (an export by ad set or by ad). Throws when the file
     * has no day breakdown, or nothing could be read.
     */
    public static function rows(array $rows, int $header, array $cols, string $currency, string $order = ''): array
    {
        foreach (self::NEEDED as $need) {
            if (!isset($cols[$need])) {
                throw new \RuntimeException('Choose the column with the ' . ['day' => 'day', 'campaign' => 'campaign name', 'spend' => 'amount spent'][$need] . '.');
            }
        }
        $body = array_slice($rows, $header + 1);
        $cell = fn(array $r, string $role) => isset($cols[$role]) ? trim((string) ($r[$cols[$role]] ?? '')) : '';
        $order = $order ?: self::dayOrder(array_map(fn($r) => $cell($r, 'day'), $body));
        $out = [];
        $skipped = 0;
        $from = $to = '';
        foreach ($body as $r) {
            $name = $cell($r, 'campaign');
            $first = trim((string) ($r[0] ?? ''));
            if (($name === '' && $cell($r, 'campaign_id') === '') || preg_match('/^(total|totals|jumlah|grand total)\b/i', $first) || preg_match('/^(total|jumlah)\b/i', $name)) {
                $skipped++;
                continue;
            }
            $day = self::day($cell($r, 'day'), $order);
            if ($day === null) {
                $skipped++;
                continue;
            }
            if (isset($cols['ends']) && ($end = self::day($cell($r, 'ends'), $order)) !== null && $end !== $day) {
                throw new \RuntimeException('Each row covers ' . $day . ' to ' . $end . ', not one day. In Ads Manager, add the breakdown By time › Day, then export again.');
            }
            $spend = self::number($cell($r, 'spend'));
            if ($spend === null) {
                $skipped++;
                continue;
            }
            $cur = strtoupper($cell($r, 'currency')) ?: $currency;
            if (!preg_match('/^[A-Z]{3}$/', $cur)) {
                throw new \RuntimeException('The file doesn\'t say its currency. Choose it, then import again.');
            }
            $cid = preg_replace('/\.0+$/', '', $cell($r, 'campaign_id')) ?? '';
            $acc = preg_replace('/^act_/', '', $cell($r, 'account')) ?? '';
            $k = $acc . '|' . ($cid !== '' ? $cid : Report::norm($name)) . '|' . $day;
            $o = $out[$k] ?? ['day' => $day, 'campaign' => $name, 'campaign_id' => $cid, 'account' => $acc, 'spend' => 0.0, 'currency' => $cur, 'impressions' => 0, 'clicks' => 0];
            $o['spend'] += $spend;
            $o['impressions'] += (int) round((float) self::number($cell($r, 'impressions')));
            $o['clicks'] += (int) round((float) self::number($cell($r, 'clicks')));
            $o['campaign'] = $o['campaign'] !== '' ? $o['campaign'] : $name;
            $out[$k] = $o;
            $from = $from === '' || $day < $from ? $day : $from;
            $to = $day > $to ? $day : $to;
        }
        if (!$out) {
            throw new \RuntimeException('No days of spend were found under the header row. Check the columns chosen, and that the export is broken down by day.');
        }
        return ['rows' => $out, 'skipped' => $skipped, 'from' => $from, 'to' => $to, 'order' => $order];
    }

    /**
     * A number as an export writes it, or null when it isn't one: "1,234.56", "1.234,56", "1 234,56",
     * "RM 12.30", "$1,000"; "--", "-" and an empty cell are 0.
     */
    public static function number(string $s): ?float
    {
        $s = trim(str_replace(["\xC2\xA0", "\xE2\x80\xAF", ' ', "'"], '', $s));
        if ($s === '' || $s === '-' || $s === '--' || $s === '—') {
            return 0.0;
        }
        $neg = str_starts_with($s, '-') || (str_starts_with($s, '(') && str_ends_with($s, ')'));
        $s = (string) preg_replace('/[^0-9.,]/', '', $s);
        if ($s === '' || !preg_match('/\d/', $s)) {
            return null;
        }
        $dot = strrpos($s, '.');
        $comma = strrpos($s, ',');
        if ($dot !== false && $comma !== false) {
            // both: the last one is the decimal mark
            $s = $comma > $dot ? str_replace(['.', ','], ['', '.'], $s) : str_replace(',', '', $s);
        } elseif ($comma !== false) {
            // only commas: a decimal comma when one is followed by 1 or 2 digits at the end, else thousands
            $s = substr_count($s, ',') === 1 && preg_match('/,\d{1,2}$/', $s) ? str_replace(',', '.', $s) : str_replace(',', '', $s);
        } elseif ($dot !== false && substr_count($s, '.') > 1) {
            $s = str_replace('.', '', $s); // 1.234.567
        }
        $v = (float) $s;
        return $neg ? -$v : $v;
    }

    /** Day before month (dmy) or month before day (mdy), decided once for the whole column; dmy when nothing tells. */
    public static function dayOrder(array $values): string
    {
        foreach ($values as $v) {
            if (preg_match('#^(\d{1,2})[/.\-](\d{1,2})[/.\-](\d{4})#', trim($v), $m)) {
                if ((int) $m[1] > 12) {
                    return 'dmy';
                }
                if ((int) $m[2] > 12) {
                    return 'mdy';
                }
            }
        }
        return 'dmy';
    }

    /** A day as 'Y-m-d', from the ways exports write one; null when it isn't a day. */
    public static function day(string $v, string $order = 'dmy'): ?string
    {
        $v = trim($v);
        if ($v === '') {
            return null;
        }
        $ok = fn(int $y, int $m, int $d) => $y >= 2000 && $y <= 2100 && checkdate($m, $d, $y) ? sprintf('%04d-%02d-%02d', $y, $m, $d) : null;
        if (preg_match('/^(\d{4})[\-\/.](\d{1,2})[\-\/.](\d{1,2})(?:$|[ T])/', $v, $m)) {
            return $ok((int) $m[1], (int) $m[2], (int) $m[3]);
        }
        if (preg_match('#^(\d{1,2})[/.\-](\d{1,2})[/.\-](\d{4})(?:$|\s)#', $v, $m)) {
            return $order === 'mdy' ? $ok((int) $m[3], (int) $m[1], (int) $m[2]) : $ok((int) $m[3], (int) $m[2], (int) $m[1]);
        }
        if (preg_match('/^\d{5}(\.\d+)?$/', $v) && (int) $v > 36000 && (int) $v < 73000) { // an Excel date number: days since 1899-12-30
            return gmdate('Y-m-d', ((int) $v - 25569) * 86400);
        }
        if (preg_match('/^[A-Za-z]{3,}\.?\s+\d{1,2},?\s+\d{4}$|^\d{1,2}\s+[A-Za-z]{3,}\.?,?\s+\d{4}$|^[A-Za-z]{3,},?\s+[A-Za-z]{3,}\.?\s+\d{1,2},?\s+\d{4}$/', $v)) {
            $t = strtotime(str_replace('.', '', $v) . ' 12:00 UTC');
            return $t ? gmdate('Y-m-d', $t) : null;
        }
        return null;
    }
}
