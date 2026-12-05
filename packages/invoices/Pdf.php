<?php
// A small PDF writer for invoices, with no library: A4 pages, text in the two fonts every PDF reader
// has built in (Helvetica and Helvetica Bold), lines and a shaded table header, and the e-invoice
// QR code when there is one. Those fonts write Latin letters (Windows-1252): accents are fine;
// letters of other scripts become "?" in the PDF, so the invoice page (print it or save it as a PDF
// from the browser) is the one that shows them exactly. Ported from LaunchX's invoices.

declare(strict_types=1);

namespace Pkg\Invoices;

final class Pdf
{
    private const W = 595.28;
    private const H = 841.89;
    private const L = 50;      // left margin
    private const R = 545.28;  // right edge of the text

    // Helvetica and Helvetica Bold widths (1/1000 of the size), for characters 32 to 126
    private const REG = [278, 278, 355, 556, 556, 889, 667, 191, 333, 333, 389, 584, 278, 333, 278, 278, 556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 278, 278, 584, 584, 584, 556,
        1015, 667, 667, 722, 722, 667, 611, 778, 722, 278, 500, 667, 556, 833, 722, 778, 667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 278, 278, 278, 469, 556,
        333, 556, 556, 500, 556, 556, 278, 556, 556, 222, 222, 500, 222, 833, 556, 556, 556, 556, 333, 500, 278, 556, 500, 722, 500, 500, 500, 334, 260, 334, 584];
    private const BOLD = [278, 333, 474, 556, 556, 889, 722, 238, 333, 333, 389, 584, 278, 333, 278, 278, 556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 333, 333, 584, 584, 584, 611,
        975, 722, 722, 722, 722, 667, 611, 778, 722, 278, 556, 722, 611, 833, 722, 778, 667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 333, 278, 333, 584, 556,
        333, 556, 611, 556, 611, 556, 333, 611, 611, 278, 278, 556, 278, 889, 611, 611, 611, 611, 389, 556, 333, 611, 556, 778, 556, 556, 500, 389, 280, 389, 584];

    private array $pages = [];
    private string $page = '';
    private float $y = 0;
    private array $doc = [];

    // The invoice as PDF bytes. $doc is Module::document(): the words in the buyer's language are in $doc['words'].
    public static function render(array $doc): string
    {
        $pdf = new self();
        $pdf->doc = $doc;
        $pdf->draw();
        return $pdf->output($pdf->w('Invoice') . ' ' . $doc['number']);
    }

    // Whether the PDF fonts can write $s exactly
    public static function writable(string $s): bool
    {
        $s = self::plain($s);
        if (preg_match('/^[\x20-\x7E]*$/', $s)) {
            return true;
        }
        if (!function_exists('mb_convert_encoding')) {
            return false;
        }
        return mb_convert_encoding(mb_convert_encoding($s, 'CP1252', 'UTF-8'), 'UTF-8', 'CP1252') === $s;
    }

    private static function plain(string $s): string
    {
        return strtr($s, ["\u{2212}" => '-', "\u{00A0}" => ' ', "\u{202F}" => ' ', "\u{2009}" => ' ', "\u{2007}" => ' ', "\t" => ' ', "\r" => '', "\n" => ' ']);
    }

    // UTF-8 to the fonts' Windows-1252
    private static function enc(string $s): string
    {
        $s = self::plain($s);
        if (preg_match('/^[\x20-\x7E]*$/', $s)) {
            return $s;
        }
        if (function_exists('iconv')) {
            $out = @iconv('UTF-8', 'CP1252//TRANSLIT//IGNORE', $s);
            if (is_string($out) && $out !== '') {
                return $out;
            }
        }
        if (function_exists('mb_convert_encoding')) {
            return (string) mb_convert_encoding($s, 'CP1252', 'UTF-8');
        }
        return (string) preg_replace('/[^\x20-\x7E]/', '?', $s);
    }

    private static function charWidth(int $c, bool $bold): int
    {
        if ($c >= 32 && $c <= 126) {
            return ($bold ? self::BOLD : self::REG)[$c - 32];
        }
        // Accented letters are as wide as their plain letter
        static $base = null;
        if ($base === null) {
            $base = [];
            foreach (['A' => [0xC0, 0xC5], 'E' => [0xC8, 0xCB], 'I' => [0xCC, 0xCF], 'O' => [0xD2, 0xD6], 'U' => [0xD9, 0xDC],
                'a' => [0xE0, 0xE5], 'e' => [0xE8, 0xEB], 'i' => [0xEC, 0xEF], 'o' => [0xF2, 0xF6], 'u' => [0xF9, 0xFC]] as $ch => [$from, $to]) {
                for ($k = $from; $k <= $to; $k++) {
                    $base[$k] = ord($ch);
                }
            }
            $base += [0xC7 => ord('C'), 0xD1 => ord('N'), 0xD8 => ord('O'), 0xDD => ord('Y'), 0xE7 => ord('c'), 0xF1 => ord('n'),
                0xF8 => ord('o'), 0xFD => ord('y'), 0xFF => ord('y'), 0x8A => ord('S'), 0x9A => ord('s'), 0x8E => ord('Z'), 0x9E => ord('z')];
        }
        if (isset($base[$c])) {
            return self::charWidth($base[$c], $bold);
        }
        $other = [0x97 => 1000, 0x96 => 556, 0xB7 => 278, 0x95 => 350, 0x91 => 222, 0x92 => 222, 0x93 => 333, 0x94 => 333, 0xA0 => 278, 0xDF => 611, 0xC6 => 1000, 0xE6 => 889];
        return $other[$c] ?? 556;
    }

    private static function width(string $encoded, float $size, bool $bold): float
    {
        $w = 0;
        $n = strlen($encoded);
        for ($i = 0; $i < $n; $i++) {
            $w += self::charWidth(ord($encoded[$i]), $bold);
        }
        return $w * $size / 1000;
    }

    // Lines of $text (UTF-8) no wider than $max points
    private static function wrap(string $text, float $size, bool $bold, float $max): array
    {
        $out = [];
        foreach (preg_split('/\r?\n/', $text) as $para) {
            $line = '';
            foreach (preg_split('/ +/', trim($para)) as $word) {
                $try = $line === '' ? $word : $line . ' ' . $word;
                if (self::width(self::enc($try), $size, $bold) <= $max) {
                    $line = $try;
                    continue;
                }
                if ($line !== '') {
                    $out[] = $line;
                }
                // A word longer than the line is cut where it must be
                while (self::width(self::enc($word), $size, $bold) > $max && mb_strlen($word) > 1) {
                    $cut = mb_strlen($word);
                    while ($cut > 1 && self::width(self::enc(mb_substr($word, 0, $cut)), $size, $bold) > $max) {
                        $cut--;
                    }
                    $out[] = mb_substr($word, 0, $cut);
                    $word = mb_substr($word, $cut);
                }
                $line = $word;
            }
            $out[] = $line;
        }
        return $out;
    }

    private static function str(string $encoded): string
    {
        return '(' . strtr($encoded, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)']) . ')';
    }

    // Text at x (left, right or centre aligned on x), on the baseline y
    private function text(float $x, float $y, string $s, float $size = 10, bool $bold = false, string $align = 'left', array $rgb = [0.07, 0.09, 0.15]): void
    {
        $e = self::enc($s);
        if ($align === 'right') {
            $x -= self::width($e, $size, $bold);
        } elseif ($align === 'center') {
            $x -= self::width($e, $size, $bold) / 2;
        }
        $this->page .= sprintf("BT /%s %.2F Tf %.3F %.3F %.3F rg %.2F %.2F Td %s Tj ET\n", $bold ? 'F2' : 'F1', $size, $rgb[0], $rgb[1], $rgb[2], $x, $y, self::str($e));
    }

    private function line(float $x1, float $y1, float $x2, float $y2, float $gray = 0.85, float $w = 0.6): void
    {
        $this->page .= sprintf("%.3F G %.2F w %.2F %.2F m %.2F %.2F l S\n", $gray, $w, $x1, $y1, $x2, $y2);
    }

    private function box(float $x, float $y, float $w, float $h, float $gray): void
    {
        $this->page .= sprintf("%.3F g %.2F %.2F %.2F %.2F re f\n", $gray, $x, $y, $w, $h);
    }

    private function newPage(): void
    {
        if ($this->page !== '') {
            $this->pages[] = $this->page;
        }
        $this->page = '';
        $this->y = self::H - 50;
    }

    /** A word in the buyer's language (the page gives them all). */
    private function w(string $k): string
    {
        return (string) ($this->doc['words'][$k] ?? $k);
    }

    private function muted(): array
    {
        return [0.35, 0.38, 0.44];
    }

    private function draw(): void
    {
        $d = $this->doc;
        $this->newPage();
        $top = $this->y;

        // The seller, top left
        $y = $top;
        foreach (self::wrap($d['seller_name'], 15, true, 300) as $l) {
            $this->text(self::L, $y - 4, $l, 15, true);
            $y -= 19;
        }
        $y -= 2;
        foreach ($d['seller_lines'] as $sl) {
            foreach (self::wrap($sl, 9.5, false, 300) as $l) {
                $this->text(self::L, $y, $l, 9.5, false, 'left', $this->muted());
                $y -= 13;
            }
        }
        $leftY = $y;

        // The invoice's details, top right
        $y = $top;
        $this->text(self::R, $y - 6, mb_strtoupper($this->w('Invoice')), 22, true, 'right');
        $y -= 30;
        // [what it is, its value, its label in the member's language]
        $pairs = [['Invoice number', $d['number'], $this->w('Invoice number')], ['Date', $d['date'], $this->w('Date')], ['Order', $d['order'], $this->w('Order')]];
        if ($d['paid_with'] !== '') {
            $pairs[] = ['Paid with', $d['paid_with'], $this->w('Paid with')];
        }
        $pairs[] = ['Status', $d['status'], $this->w('Status')];
        foreach ($pairs as [$k, $v, $label]) {
            $this->text(self::R - 150, $y, $label, 9.5, false, 'right', $this->muted());
            $color = $k === 'Status' ? ($d['paid'] ? [0.08, 0.43, 0.24] : [0.73, 0.11, 0.11]) : [0.07, 0.09, 0.15];
            $this->text(self::R, $y, $v, 9.5, $k === 'Status' || $k === 'Invoice number', 'right', $color);
            $y -= 14;
        }
        $this->y = min($leftY, $y) - 18;

        // The buyer
        $this->text(self::L, $this->y, mb_strtoupper($this->w('Bill to')), 8.5, true, 'left', $this->muted());
        $this->y -= 15;
        foreach (self::wrap($d['buyer_name'], 11, true, 320) as $l) {
            $this->text(self::L, $this->y, $l, 11, true);
            $this->y -= 14;
        }
        foreach ($d['buyer_lines'] as $bl) {
            foreach (self::wrap($bl, 9.5, false, 320) as $l) {
                $this->text(self::L, $this->y, $l, 9.5, false, 'left', $this->muted());
                $this->y -= 13;
            }
        }
        $this->y -= 16;

        // The lines
        $this->tableHead();
        foreach ($d['rows'] as [$desc, $qty, $unit, $amount]) {
            $lines = self::wrap($desc, 10, false, 250);
            $need = count($lines) * 13 + 12;
            if ($this->y - $need < 90) {
                $this->newPage();
                $this->tableHead();
            }
            $rowTop = $this->y;
            foreach ($lines as $i => $l) {
                $this->text(self::L + 8, $rowTop - $i * 13, $l, 10);
            }
            $this->text(360, $rowTop, $qty, 10, false, 'right');
            $this->text(450, $rowTop, $unit, 10, false, 'right');
            $this->text(self::R - 8, $rowTop, $amount, 10, false, 'right');
            $this->y = $rowTop - count($lines) * 13 - 4;
            $this->line(self::L, $this->y + 4, self::R, $this->y + 4, 0.88);
            $this->y -= 10;
        }

        // The totals
        $need = count($d['totals']) * 17 + 20;
        if ($this->y - $need < 70) {
            $this->newPage();
        }
        $this->y -= 4;
        foreach ($d['totals'] as [$label, $value, $strong]) {
            if ($strong) {
                $this->line(310, $this->y + 12, self::R, $this->y + 12, 0.6, 0.8);
                $this->y -= 3;
            }
            $size = $strong ? 12 : 10;
            $this->text(318, $this->y, $label, $size, $strong, 'left', $strong ? [0.07, 0.09, 0.15] : $this->muted());
            $this->text(self::R - 8, $this->y, $value, $size, $strong, 'right');
            $this->y -= $strong ? 20 : 16;
        }

        // Notes
        if ($d['notes']) {
            $this->y -= 10;
            foreach ($d['notes'] as $note) {
                foreach (self::wrap($note, 9.5, false, self::R - self::L) as $l) {
                    if ($this->y < 60) {
                        $this->newPage();
                    }
                    $this->text(self::L, $this->y, $l, 9.5, false, 'left', $this->muted());
                    $this->y -= 13;
                }
                $this->y -= 5;
            }
        }
        // The e-invoice's QR code, which opens its record at the tax office
        if (!empty($d['qr'])) {
            $cells = count($d['qr']);
            $size = 92;
            if ($this->y - $size - 30 < 60) {
                $this->newPage();
            }
            $this->y -= 8;
            $cell = $size / $cells;
            $top = $this->y;
            foreach ($d['qr'] as $r => $row) {
                foreach ($row as $c => $on) {
                    if ($on) {
                        $this->page .= sprintf("0 g %.2F %.2F %.2F %.2F re f\n", self::L + $c * $cell, $top - ($r + 1) * $cell, $cell + 0.05, $cell + 0.05);
                    }
                }
            }
            $x = self::L + $size + 14;
            $ty = $top - 12;
            foreach ($d['qr_lines'] ?? [] as $i => $l) {
                foreach (self::wrap($l, 9, $i === 0, self::R - $x) as $part) {
                    $this->text($x, $ty, $part, 9, $i === 0, 'left', $i === 0 ? [0.07, 0.09, 0.15] : $this->muted());
                    $ty -= 12;
                }
            }
            $this->y = min($top - $size, $ty) - 10;
        }
        $this->pages[] = $this->page;
        $this->page = '';

        // Each page's footer
        $n = count($this->pages);
        foreach ($this->pages as $i => $content) {
            $this->page = $content;
            $this->line(self::L, 48, self::R, 48, 0.88);
            $this->text(self::L, 34, $d['seller_name'] . ' · ' . $d['number'], 8, false, 'left', $this->muted());
            if ($n > 1) {
                $this->text(self::R, 34, sprintf($this->w('Page %s of %s'), $i + 1, $n), 8, false, 'right', $this->muted());
            }
            $this->pages[$i] = $this->page;
        }
        $this->page = '';
    }

    private function tableHead(): void
    {
        $this->box(self::L, $this->y - 7, self::R - self::L, 22, 0.95);
        $this->text(self::L + 8, $this->y, $this->w('Description'), 9, true);
        $this->text(360, $this->y, $this->w('Qty'), 9, true, 'right');
        $this->text(450, $this->y, $this->w('Unit price'), 9, true, 'right');
        $this->text(self::R - 8, $this->y, $this->w('Amount'), 9, true, 'right');
        $this->y -= 26;
    }

    private function output(string $title): string
    {
        $objects = [];
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objects[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        $objects[5] = '<< /Producer (Venturi) /Title ' . self::str(self::enc($title)) . ' /CreationDate (D:' . gmdate('YmdHis') . "Z) >>";
        $kids = [];
        $next = 6;
        $zip = function_exists('gzcompress');
        foreach ($this->pages as $content) {
            $pageId = $next++;
            $streamId = $next++;
            $kids[] = $pageId . ' 0 R';
            $objects[$pageId] = sprintf('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents %d 0 R >>', self::W, self::H, $streamId);
            $body = $zip ? gzcompress($content, 6) : $content;
            $objects[$streamId] = '<< /Length ' . strlen($body) . ($zip ? ' /Filter /FlateDecode' : '') . " >>\nstream\n" . $body . "\nendstream";
        }
        $objects[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . count($kids) . ' >>';
        ksort($objects);

        $out = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objects as $id => $obj) {
            $offsets[$id] = strlen($out);
            $out .= $id . " 0 obj\n" . $obj . "\nendobj\n";
        }
        $xref = strlen($out);
        $count = max(array_keys($objects)) + 1;
        $out .= "xref\n0 " . $count . "\n0000000000 65535 f \n";
        for ($i = 1; $i < $count; $i++) {
            $out .= sprintf("%010d 00000 n \n", $offsets[$i] ?? 0);
        }
        $out .= "trailer\n<< /Size " . $count . " /Root 1 0 R /Info 5 0 R >>\nstartxref\n" . $xref . "\n%%EOF\n";
        return $out;
    }
}
