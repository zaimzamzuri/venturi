<?php
// A store's look on its buyer pages: one accent colour, a font, heading width, corner roundness. Everything else
// (text colour on buttons, hover shades) is worked out so it always reads well.

declare(strict_types=1);

namespace Venturi;

final class Theme
{
    public const PRESETS = [
        'coral'  => ['Coral', '#ff5a36'],
        'ocean'  => ['Ocean', '#1f5fe0'],
        'forest' => ['Forest', '#16794a'],
        'plum'   => ['Plum', '#7438e8'],
        'sun'    => ['Sun', '#ffc21a'],
        'rose'   => ['Rose', '#d6295f'],
        'ink'    => ['Ink', '#15161a'],
    ];

    /** Page backgrounds for light pages (any other light colour works too). */
    public const PAGES = [
        'white' => ['White', '#ffffff'],
        'paper' => ['Paper', '#faf8f4'],
        'cream' => ['Cream', '#fff6e5'],
        'mist'  => ['Mist', '#f1f5fa'],
        'blush' => ['Blush', '#fdf1ee'],
        'sage'  => ['Sage', '#f1f6f0'],
    ];

    public const FONTS = [
        'archivo' => ['Archivo', 'Bold and modern', "'Archivo', 'Archivo Fallback', 'Archivo Fallback R', system-ui, sans-serif"],
        'system'  => ['System', 'The phone\'s own font, fastest', "system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif"],
        'serif'   => ['Serif', 'Classic and calm', "Charter, 'Bitstream Charter', 'Sitka Text', Cambria, Georgia, serif"],
        'rounded' => ['Rounded', 'Soft and friendly', "ui-rounded, 'SF Pro Rounded', 'Nunito', 'Quicksand', system-ui, sans-serif"],
    ];

    /** How wide headings and prices are drawn (Archivo has every width; other fonts keep their own). */
    public const HEADINGS = [
        'normal' => ['Normal', '100%'],
        'narrow' => ['Narrow', '88%'],
        'wide'   => ['Wide', '112%'],
    ];

    public static function defaults(): array
    {
        return ['accent' => '#ff5a36', 'font' => 'archivo', 'headings' => 'normal', 'radius' => 14, 'bg' => '#ffffff', 'dark' => false];
    }

    public static function merge(array $t): array
    {
        $d = self::defaults();
        $t = array_intersect_key($t, $d) + $d;
        $t['accent'] = self::hex((string) $t['accent']) ?? $d['accent'];
        $t['bg'] = self::hex((string) $t['bg']) ?? $d['bg'];
        $t['font'] = isset(self::FONTS[$t['font']]) ? $t['font'] : 'archivo';
        $t['headings'] = isset(self::HEADINGS[$t['headings']]) ? $t['headings'] : 'normal';
        $t['radius'] = max(0, min(28, (int) $t['radius']));
        $t['dark'] = (bool) $t['dark'];
        if (!self::lightEnough($t['bg'])) {
            $t['bg'] = $d['bg'];
        }
        return $t;
    }

    /** A light page's background must keep its dark text (and grey notes) easy to read. */
    public static function lightEnough(string $bg): bool
    {
        return self::contrast($bg, '#555861') >= 5;
    }

    /** The CSS custom properties for a page. */
    public static function vars(array $t): string
    {
        $t = self::merge($t);
        $bg = $t['dark'] ? '#0e0f12' : $t['bg'];
        $text = $t['dark'] ? '#f2f1ed' : '#15161a';
        $muted = $t['dark'] ? '#a9abb3' : '#555861';
        $line = $t['dark'] ? 'rgba(255,255,255,.12)' : 'rgba(17,18,22,.12)';
        $soft = $t['dark'] ? '#17181c' : self::mix($t['bg'], '#15161a', 0.035);
        $accentInk = self::readableOn($t['accent']);
        // Accent-coloured words (links, small headings, badges) on the page, and on dark sections:
        // the accent itself when it reads well, else a darker (or lighter) shade of it that does.
        $accentText = self::readable($t['accent'], [$bg, $soft, self::mix($soft, $t['accent'], 0.12)], $t['dark'] ? '#ffffff' : '#000000');
        $onDark = self::readable($t['accent'], ['#111216', '#18191e', self::mix('#18191e', $t['accent'], 0.12)], '#ffffff');
        // Buttons and ticks keep the owner's colour. Only a colour that all but vanishes into what's
        // behind it (black on a dark page or section, white on a white page) swaps to the text colour;
        // a pale one (yellow on white) keeps its colour and gets a thin edge.
        [$btn, $btnInk] = self::contrast($t['accent'], $bg) >= 1.25 ? [$t['accent'], $accentInk] : [$text, self::readableOn($text)];
        $btnRing = self::contrast($btn, $bg) >= 3 ? 'transparent' : ($t['dark'] ? 'rgba(255,255,255,.24)' : 'rgba(0,0,0,.18)');
        [$darkBtn, $darkBtnInk] = self::contrast($t['accent'], '#111216') >= 1.25 ? [$t['accent'], $accentInk] : ['#f2f1ed', self::readableOn('#f2f1ed')];
        $darkRing = self::contrast($darkBtn, '#111216') >= 3 ? 'transparent' : 'rgba(255,255,255,.24)';
        // Marks on form controls (a chosen option, a focused field): at least 3:1 on the page and on
        // the accent-tinted card of a chosen option.
        $mark = self::readable($t['accent'], [$bg, self::mix($bg, $t['accent'], 0.12)], $t['dark'] ? '#ffffff' : '#000000', 3.0);
        // Error words: a red that reads on the page and on the pale red behind a message.
        $bad = self::readable('#d1343a', [$bg, $soft, self::mix($bg, '#e5484d', 0.1), self::mix($soft, '#e5484d', 0.1)], $t['dark'] ? '#ffffff' : '#000000');
        // Where a colour is the accent itself, it points at --accent, so `:root { --accent: … }` in
        // the store's own CSS recolours buttons, ticks and links too.
        $a = $t['accent'];
        $ref = fn(string $c) => $c === $a ? 'var(--accent)' : $c;
        $inkRef = fn(string $bgc, string $ink) => $bgc === $a ? 'var(--accent-ink)' : $ink;
        return "--bg:$bg;--text:$text;--muted:$muted;--line:$line;--soft:$soft;--bad:$bad;--accent:$a;--accent-ink:$accentInk;"
            . '--accent-text:' . $ref($accentText) . ';--accent-soft:' . self::alpha($a, 0.12) . ';--accent-on-dark:' . $ref($onDark) . ';--accent-mark:' . $ref($mark) . ';'
            . '--btn-bg:' . $ref($btn) . ';--btn-ink:' . $inkRef($btn, $btnInk) . ";--btn-ring:$btnRing;"
            . '--dark-btn:' . $ref($darkBtn) . ';--dark-btn-ink:' . $inkRef($darkBtn, $darkBtnInk) . ";--dark-btn-ring:$darkRing;"
            . '--ink-soft:' . self::alpha($accentInk, 0.14) . ';--ink-line:' . self::alpha($accentInk, 0.3) . ';'
            . '--radius:' . $t['radius'] . 'px;--font:' . self::FONTS[$t['font']][2] . ';--hw:' . self::HEADINGS[$t['headings']][1] . ';';
    }

    /** $hex, moved towards $toward in small steps until it reads ($min:1) on every one of $backgrounds. */
    public static function readable(string $hex, array $backgrounds, string $toward, float $min = 4.5): string
    {
        for ($i = 0; $i <= 20; $i++) {
            $c = self::mix($hex, $toward, $i / 20);
            if (min(array_map(fn($b) => self::contrast($c, $b), $backgrounds)) >= $min) {
                return $c;
            }
        }
        return $toward;
    }

    /** White or ink, whichever reads better on $hex; pure black for the few mid greys where neither reaches 4.5:1. */
    public static function readableOn(string $hex): string
    {
        $white = self::contrast($hex, '#ffffff');
        $ink = self::contrast($hex, '#15161a');
        if (max($white, $ink) < 4.5) {
            return '#000000';
        }
        return $white >= $ink ? '#ffffff' : '#15161a';
    }

    /** WCAG contrast ratio between two colours. */
    public static function contrast(string $a, string $b): float
    {
        $la = self::luminance($a);
        $lb = self::luminance($b);
        return (max($la, $lb) + 0.05) / (min($la, $lb) + 0.05);
    }

    public static function hex(string $v): ?string
    {
        $v = strtolower(trim($v));
        if (preg_match('/^#([0-9a-f]{3})$/', $v, $m)) {
            $v = '#' . $m[1][0] . $m[1][0] . $m[1][1] . $m[1][1] . $m[1][2] . $m[1][2];
        }
        return preg_match('/^#[0-9a-f]{6}$/', $v) ? $v : null;
    }

    public static function mix(string $a, string $b, float $t): string
    {
        [$r1, $g1, $b1] = self::rgb($a);
        [$r2, $g2, $b2] = self::rgb($b);
        return sprintf('#%02x%02x%02x', (int) round($r1 + ($r2 - $r1) * $t), (int) round($g1 + ($g2 - $g1) * $t), (int) round($b1 + ($b2 - $b1) * $t));
    }

    public static function alpha(string $hex, float $a): string
    {
        [$r, $g, $b] = self::rgb($hex);
        return "rgba($r,$g,$b,$a)";
    }

    private static function rgb(string $hex): array
    {
        $hex = self::hex($hex) ?? '#000000';
        return [hexdec(substr($hex, 1, 2)), hexdec(substr($hex, 3, 2)), hexdec(substr($hex, 5, 2))];
    }

    private static function luminance(string $hex): float
    {
        $c = array_map(function ($v) {
            $v /= 255;
            return $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
        }, self::rgb($hex));
        return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
    }
}
