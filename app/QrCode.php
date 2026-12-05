<?php
// A QR code in plain PHP, for setting up two-step sign-in: the authenticator app reads the setup
// address from it. Brought over from LaunchX (same author, MIT), unchanged but for the namespace.

declare(strict_types=1);

namespace Venturi;

/**
 * QR code generator (ISO/IEC 18004) in plain PHP: byte mode, versions 1–40, ECC levels L/M/Q/H.
 * Used for authenticator-app setup links (otpauth://totp/...).
 *
 *   echo QrCode::svg($otpauthUri, ['label' => 'Authenticator setup code', 'size' => 220]);
 *   $rows = QrCode::matrix($otpauthUri, 'M'); // rows of booleans, true = dark, no quiet zone
 */
final class QrCode
{
    /** Format-information value of each ECC level (ISO/IEC 18004:2015 table 12). */
    private const ECC_FORMAT = ['L' => 1, 'M' => 0, 'Q' => 3, 'H' => 2];

    /** Error-correction codewords per block, by level, for versions 1–40 (ISO/IEC 18004:2015 table 9). */
    private const ECC_PER_BLOCK = [
        'L' => [7, 10, 15, 20, 26, 18, 20, 24, 30, 18, 20, 24, 26, 30, 22, 24, 28, 30, 28, 28,
                28, 28, 30, 30, 26, 28, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30],
        'M' => [10, 16, 26, 18, 24, 16, 18, 22, 22, 26, 30, 22, 22, 24, 24, 28, 28, 26, 26, 26,
                26, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28],
        'Q' => [13, 22, 18, 26, 18, 24, 18, 22, 20, 24, 28, 26, 24, 20, 30, 24, 28, 28, 26, 30,
                28, 30, 30, 30, 30, 28, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30],
        'H' => [17, 28, 22, 16, 22, 28, 26, 26, 24, 28, 24, 28, 22, 24, 24, 30, 28, 28, 26, 28,
                30, 24, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30],
    ];

    /** Number of error-correction blocks, by level, for versions 1–40 (ISO/IEC 18004:2015 table 9). */
    private const BLOCKS = [
        'L' => [1, 1, 1, 1, 1, 2, 2, 2, 2, 4, 4, 4, 4, 4, 6, 6, 6, 6, 7, 8,
                8, 9, 9, 10, 12, 12, 12, 13, 14, 15, 16, 17, 18, 19, 19, 20, 21, 22, 24, 25],
        'M' => [1, 1, 1, 2, 2, 4, 4, 4, 5, 5, 5, 8, 9, 9, 10, 10, 11, 13, 14, 16,
                17, 17, 18, 20, 21, 23, 25, 26, 28, 29, 31, 33, 35, 37, 38, 40, 43, 45, 47, 49],
        'Q' => [1, 1, 2, 2, 4, 4, 6, 6, 8, 8, 8, 10, 12, 16, 12, 17, 16, 18, 21, 20,
                23, 23, 25, 27, 29, 34, 34, 35, 38, 40, 43, 45, 48, 51, 53, 56, 59, 62, 65, 68],
        'H' => [1, 1, 2, 4, 4, 4, 5, 6, 8, 8, 11, 11, 16, 16, 18, 16, 19, 21, 25, 25,
                25, 34, 30, 32, 35, 37, 40, 42, 45, 48, 51, 54, 57, 60, 63, 66, 70, 74, 77, 81],
    ];

    /** GF(256) exponent and logarithm tables (primitive polynomial 0x11D), filled on first use. */
    private static array $exp = [];
    private static array $log = [];

    /** Module matrix: rows of booleans (true = dark), no quiet zone. */
    public static function matrix(string $data, string $ecc = 'M'): array
    {
        return array_map(static fn (array $row): array => array_map('boolval', $row), self::build($data, $ecc));
    }

    /**
     * A complete <svg> element with a white background and a 4-module quiet zone.
     * Options: 'size' (pixels, default 200), 'label' (aria-label, default 'QR code'), 'ecc' (default 'M').
     */
    public static function svg(string $data, array $opts = []): string
    {
        $rows = self::build($data, (string) ($opts['ecc'] ?? 'M'));
        $n = count($rows) + 8;
        $size = max(1, (int) ($opts['size'] ?? 200));
        $label = htmlspecialchars((string) ($opts['label'] ?? 'QR code'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        // One path for all dark modules; each horizontal run becomes a single 1-module-high rectangle.
        $d = '';
        foreach ($rows as $y => $row) {
            preg_match_all('/1+/', implode('', $row), $runs, PREG_OFFSET_CAPTURE);
            foreach ($runs[0] as [$run, $x]) {
                $d .= sprintf('M%d %dh%dv1h-%dz', $x + 4, $y + 4, strlen($run), strlen($run));
            }
        }

        return sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" width="%d" height="%d" viewBox="0 0 %d %d" '
            . 'shape-rendering="crispEdges" role="img" aria-label="%s">'
            . '<rect width="%d" height="%d" fill="#fff"/><path fill="#000" d="%s"/></svg>',
            $size, $size, $n, $n, $label, $n, $n, $d
        );
    }

    /**
     * Builds the symbol as rows of 0/1. $version and $mask exist for tests only: null picks
     * the smallest version that fits and the mask with the lowest penalty score.
     */
    private static function build(string $data, string $ecc, ?int $version = null, ?int $mask = null): array
    {
        $ecc = strtoupper($ecc);
        if (!isset(self::ECC_FORMAT[$ecc])) {
            throw new \InvalidArgumentException('QR error correction level must be L, M, Q or H.');
        }
        if (($version !== null && ($version < 1 || $version > 40)) || ($mask !== null && ($mask < 0 || $mask > 7))) {
            throw new \InvalidArgumentException('QR version must be 1–40 and mask 0–7.');
        }
        $length = strlen($data);
        $v = $version ?? 1;
        while ($version === null && $v < 40 && !self::fits($length, $v, $ecc)) {
            $v++;
        }
        if (!self::fits($length, $v, $ecc)) {
            $max = intdiv(self::dataCodewords(40, $ecc) * 8 - 20, 8);
            throw new \InvalidArgumentException("QR code data is too long ($length bytes; the limit at level $ecc is $max).");
        }

        [$m, $fn] = self::functionPatterns($v);
        self::placeData($m, $fn, self::codewords($data, $v, $ecc));

        // Score every mask while the format/version areas and dark module are still blank (light),
        // keep the lowest (first on a tie), then write that information as the final step.
        $best = [];
        $bestScore = PHP_INT_MAX;
        $chosen = 0;
        foreach ($mask === null ? range(0, 7) : [$mask] as $k) {
            $candidate = self::applyMask($m, $fn, $k);
            $score = $mask === null ? self::penalty($candidate) : 0;
            if ($score < $bestScore) {
                [$best, $bestScore, $chosen] = [$candidate, $score, $k];
            }
        }
        self::drawInfo($best, $v, $ecc, $chosen);
        return $best;
    }

    /** Modules left for data and EC codewords after function patterns and format/version areas. */
    private static function rawModules(int $v): int
    {
        $n = (16 * $v + 128) * $v + 64;
        if ($v >= 2) {
            $align = intdiv($v, 7) + 2;
            $n -= (25 * $align - 10) * $align - 55; // alignment patterns, less their timing overlap
            if ($v >= 7) {
                $n -= 36; // two 6×3 version-information blocks
            }
        }
        return $n;
    }

    private static function dataCodewords(int $v, string $ecc): int
    {
        return intdiv(self::rawModules($v), 8) - self::ECC_PER_BLOCK[$ecc][$v - 1] * self::BLOCKS[$ecc][$v - 1];
    }

    /** Byte mode needs a 4-bit mode indicator, an 8-bit (v1–9) or 16-bit count, then 8 bits per byte. */
    private static function fits(int $length, int $v, string $ecc): bool
    {
        return 4 + ($v < 10 ? 8 : 16) + 8 * $length <= 8 * self::dataCodewords($v, $ecc);
    }

    /** Data codewords plus Reed–Solomon EC codewords, split into blocks and interleaved. */
    private static function codewords(string $data, int $v, string $ecc): array
    {
        $capacity = self::dataCodewords($v, $ecc);
        $bits = '0100' . sprintf('%0' . ($v < 10 ? 8 : 16) . 'b', strlen($data));
        foreach (unpack('C*', $data) as $byte) {
            $bits .= sprintf('%08b', $byte);
        }
        $bits .= str_repeat('0', min(4, 8 * $capacity - strlen($bits))); // terminator
        $bits .= str_repeat('0', (8 - strlen($bits) % 8) % 8);           // pad to a byte boundary
        $bytes = array_map('bindec', str_split($bits, 8));
        for ($pad = 0xEC; count($bytes) < $capacity; $pad ^= 0xEC ^ 0x11) {
            $bytes[] = $pad; // alternate pad codewords 0xEC, 0x11
        }

        // Short blocks come first; the remaining blocks hold one more data codeword each.
        $numBlocks = self::BLOCKS[$ecc][$v - 1];
        $eccLength = self::ECC_PER_BLOCK[$ecc][$v - 1];
        $raw = intdiv(self::rawModules($v), 8);
        $numShort = $numBlocks - $raw % $numBlocks;
        $shortLength = intdiv($raw, $numBlocks) - $eccLength;
        $generator = self::rsGenerator($eccLength);
        $dataBlocks = $eccBlocks = [];
        for ($i = 0, $offset = 0; $i < $numBlocks; $i++) {
            $block = array_slice($bytes, $offset, $shortLength + ($i < $numShort ? 0 : 1));
            $offset += count($block);
            $dataBlocks[] = $block;
            $eccBlocks[] = self::rsRemainder($block, $generator);
        }

        // Interleave: codeword i of every block in turn, data first, then EC.
        $out = [];
        for ($i = 0; $i <= $shortLength; $i++) {
            foreach ($dataBlocks as $block) {
                if (isset($block[$i])) {
                    $out[] = $block[$i];
                }
            }
        }
        for ($i = 0; $i < $eccLength; $i++) {
            foreach ($eccBlocks as $block) {
                $out[] = $block[$i];
            }
        }
        return $out;
    }

    private static function gfMultiply(int $a, int $b): int
    {
        return $a && $b ? self::$exp[self::$log[$a] + self::$log[$b]] : 0;
    }

    /** Generator polynomial (x − α^0)(x − α^1)…(x − α^(n−1)), coefficients highest degree first. */
    private static function rsGenerator(int $degree): array
    {
        if (!self::$exp) { // α = 2; exp is doubled in length so gfMultiply needs no modulo
            for ($i = 0, $x = 1; $i < 255; $i++, $x = ($x << 1) ^ ($x & 0x80 ? 0x11D : 0)) {
                self::$exp[$i] = self::$exp[$i + 255] = $x;
                self::$log[$x] = $i;
            }
        }
        $g = [1];
        for ($i = 0; $i < $degree; $i++) {
            $next = array_fill(0, count($g) + 1, 0);
            foreach ($g as $j => $c) {
                $next[$j] ^= $c;                                       // c·x
                $next[$j + 1] ^= self::gfMultiply($c, self::$exp[$i]); // c·α^i
            }
            $g = $next;
        }
        return $g;
    }

    /** EC codewords: remainder of data(x)·x^n divided by the generator polynomial. */
    private static function rsRemainder(array $data, array $generator): array
    {
        $n = count($generator) - 1;
        $remainder = array_fill(0, $n, 0);
        foreach ($data as $byte) {
            $factor = $byte ^ array_shift($remainder);
            $remainder[] = 0;
            for ($i = 0; $i < $n; $i++) {
                $remainder[$i] ^= self::gfMultiply($generator[$i + 1], $factor);
            }
        }
        return $remainder;
    }

    /**
     * Draws finder, separator, timing and alignment patterns and reserves the format and version
     * areas. Returns [modules, isFunction], both indexed [row][column] with 0/1 values.
     */
    private static function functionPatterns(int $v): array
    {
        $size = 4 * $v + 17;
        $m = $fn = array_fill(0, $size, array_fill(0, $size, 0));
        $set = static function (int $row, int $col, int $dark) use (&$m, &$fn): void {
            $m[$row][$col] = $dark;
            $fn[$row][$col] = 1;
        };

        for ($i = 0; $i < $size; $i++) { // timing patterns
            $set(6, $i, 1 - $i % 2);
            $set($i, 6, 1 - $i % 2);
        }
        foreach ([[3, 3], [3, $size - 4], [$size - 4, 3]] as [$cr, $cc]) { // finders and separators
            for ($dr = -4; $dr <= 4; $dr++) {
                for ($dc = -4; $dc <= 4; $dc++) {
                    $d = max(abs($dr), abs($dc));
                    if ($cr + $dr >= 0 && $cr + $dr < $size && $cc + $dc >= 0 && $cc + $dc < $size) {
                        $set($cr + $dr, $cc + $dc, (int) ($d !== 2 && $d !== 4));
                    }
                }
            }
        }

        // Alignment pattern centres (reproduces ISO/IEC 18004:2015 annex E), skipping the finder corners.
        $pos = [];
        if ($v > 1) {
            $count = intdiv($v, 7) + 2;
            $step = intdiv($v * 8 + $count * 3 + 5, $count * 4 - 4) * 2;
            for ($p = $size - 7; count($pos) < $count - 1; $p -= $step) {
                array_unshift($pos, $p);
            }
            array_unshift($pos, 6);
        }
        $last = count($pos) - 1;
        foreach ($pos as $i => $r) {
            foreach ($pos as $j => $c) {
                if (($i === 0 && $j === 0) || ($i === 0 && $j === $last) || ($i === $last && $j === 0)) {
                    continue;
                }
                for ($dr = -2; $dr <= 2; $dr++) {
                    for ($dc = -2; $dc <= 2; $dc++) {
                        $set($r + $dr, $c + $dc, (int) (max(abs($dr), abs($dc)) !== 1));
                    }
                }
            }
        }

        // Reserve (leave light) the format areas, the dark module and, for v7+, the two 6×3
        // version blocks; drawInfo() fills them once the mask is chosen.
        for ($i = 0; $i < 9; $i++) {
            $fn[8][$i] = $fn[$i][8] = 1;
        }
        for ($i = 0; $i < 8; $i++) {
            $fn[8][$size - 1 - $i] = $fn[$size - 1 - $i][8] = 1;
        }
        for ($i = 0; $v >= 7 && $i < 18; $i++) {
            $fn[intdiv($i, 3)][$size - 11 + $i % 3] = $fn[$size - 11 + $i % 3][intdiv($i, 3)] = 1;
        }
        return [$m, $fn];
    }

    /** Places the codeword bits in the two-column zigzag, skipping function modules. */
    private static function placeData(array &$m, array $fn, array $codewords): void
    {
        $size = count($m);
        $total = count($codewords) * 8;
        $i = 0;
        for ($right = $size - 1; $right >= 1; $right -= 2) {
            if ($right === 6) {
                $right = 5; // the vertical timing pattern column is skipped
            }
            $upward = (($right + 1) & 2) === 0;
            for ($k = 0; $k < $size; $k++) {
                $row = $upward ? $size - 1 - $k : $k;
                for ($col = $right; $col >= $right - 1; $col--) {
                    if (!$fn[$row][$col] && $i < $total) { // leftover modules stay light (remainder bits)
                        $m[$row][$col] = ($codewords[$i >> 3] >> (7 - ($i & 7))) & 1;
                        $i++;
                    }
                }
            }
        }
    }

    /** Applies data mask 0–7 to every non-function module. */
    private static function applyMask(array $m, array $fn, int $mask): array
    {
        $size = count($m);
        for ($i = 0; $i < $size; $i++) {
            for ($j = 0; $j < $size; $j++) {
                if (!$fn[$i][$j] && match ($mask) {
                    0 => ($i + $j) % 2 === 0,
                    1 => $i % 2 === 0,
                    2 => $j % 3 === 0,
                    3 => ($i + $j) % 3 === 0,
                    4 => (intdiv($i, 2) + intdiv($j, 3)) % 2 === 0,
                    5 => ($i * $j) % 2 + ($i * $j) % 3 === 0,
                    6 => (($i * $j) % 2 + ($i * $j) % 3) % 2 === 0,
                    7 => (($i + $j) % 2 + ($i * $j) % 3) % 2 === 0,
                }) {
                    $m[$i][$j] ^= 1;
                }
            }
        }
        return $m;
    }

    /**
     * Writes both copies of the 15-bit format information (BCH(15,5), XOR 0x5412), the dark
     * module and, for v7+, both copies of the 18-bit version information (BCH(18,6)).
     */
    private static function drawInfo(array &$m, int $v, string $ecc, int $mask): void
    {
        $data = self::ECC_FORMAT[$ecc] << 3 | $mask;
        $rem = $data;
        for ($i = 0; $i < 10; $i++) {
            $rem = ($rem << 1) ^ (($rem >> 9) * 0x537);
        }
        $bits = ($data << 10 | $rem) ^ 0x5412;
        $size = count($m);
        for ($i = 0; $i < 15; $i++) {
            $bit = ($bits >> $i) & 1;
            if ($i < 8) {
                $m[$i < 6 ? $i : $i + 1][8] = $bit;  // copy 1: down column 8 beside the top-left finder...
                $m[8][$size - 1 - $i] = $bit;        // copy 2: row 8 under the top-right finder
            } else {
                $m[8][$i < 9 ? 7 : 14 - $i] = $bit;  // ...then leftwards along row 8
                $m[$size - 15 + $i][8] = $bit;       // copy 2: column 8 beside the bottom-left finder
            }
        }
        $m[$size - 8][8] = 1;

        if ($v >= 7) {
            $rem = $v;
            for ($i = 0; $i < 12; $i++) {
                $rem = ($rem << 1) ^ (($rem >> 11) * 0x1F25);
            }
            $bits = $v << 12 | $rem;
            for ($i = 0; $i < 18; $i++) { // above the bottom-left finder and left of the top-right one
                $m[intdiv($i, 3)][$size - 11 + $i % 3] = $m[$size - 11 + $i % 3][intdiv($i, 3)] = ($bits >> $i) & 1;
            }
        }
    }

    /** Penalty score of a masked symbol (ISO/IEC 18004:2015 section 7.8.3); lower is better. */
    private static function penalty(array $m): int
    {
        $size = count($m);
        $rows = array_map(static fn (array $row): string => implode('', $row), $m);
        $lines = $rows;
        for ($col = 0; $col < $size; $col++) {
            $lines[] = implode('', array_column($m, $col));
        }

        $score = 0;
        foreach ($lines as $line) {
            // Rule 1: a run of 5+ same-colour modules in a row or column scores 3, +1 per extra module.
            preg_match_all('/0{5,}|1{5,}/', $line, $runs);
            foreach ($runs[0] as $run) {
                $score += strlen($run) - 2;
            }
            // Rule 3: dark-light-dark×3-light-dark (1:1:3:1:1) with 4 light modules on either side scores
            // 40 per occurrence; all 11 modules must lie inside the symbol.
            $score += 40 * preg_match_all('/(?=10111010000|00001011101)/', $line);
        }

        // Rule 2: every 2×2 block of one colour scores 3. XOR-ing '0'/'1' strings gives "\0" where
        // two modules match, so a block is uniform where both vertical pairs and the top pair match.
        for ($r = 0; $r < $size - 1; $r++) {
            $vertical = $rows[$r] ^ $rows[$r + 1];
            $horizontal = substr($rows[$r], 0, -1) ^ substr($rows[$r], 1);
            $score += 3 * substr_count(substr($vertical, 0, -1) | substr($vertical, 1) | $horizontal, "\0");
        }

        // Rule 4: 10 points for each full 5% step the dark proportion is away from 50%.
        $total = $size * $size;
        $score += 10 * intdiv(abs(20 * substr_count(implode('', $rows), '1') - 10 * $total), $total);
        return $score;
    }
}
