<?php
// A small, safe Markdown reader for package READMEs shown in Studio. Packages come from anyone,
// so raw HTML is never passed through: every character is escaped first, then only these turn
// into tags: # headings, paragraphs, - and 1. lists, | tables |, ``` code blocks ```, > quotes,
// **bold**, *italic*, `code` and [links](https://...) (https and mailto only).

declare(strict_types=1);

namespace Venturi;

final class Markdown
{
    public static function html(string $md): string
    {
        $lines = preg_split('/\R/', str_replace("\t", '    ', $md)) ?: [];
        $out = [];
        $n = count($lines);
        for ($i = 0; $i < $n; $i++) {
            $line = $lines[$i];
            $t = trim($line);
            if ($t === '') {
                continue;
            }
            // ``` code block
            if (str_starts_with($t, '```')) {
                $code = [];
                for ($i++; $i < $n && !str_starts_with(trim($lines[$i]), '```'); $i++) {
                    $code[] = $lines[$i];
                }
                $out[] = '<pre><code>' . e(implode("\n", $code)) . '</code></pre>';
                continue;
            }
            // # Heading (the first-level one becomes a smaller heading: the card already has a title)
            if (preg_match('/^(#{1,6})\s+(.+?)\s*#*$/', $t, $m)) {
                $level = min(6, strlen($m[1]) + 2);
                $out[] = "<h$level>" . self::inline($m[2]) . "</h$level>";
                continue;
            }
            // | table |
            if (str_starts_with($t, '|') && $i + 1 < $n && preg_match('/^\|?\s*:?-{2,}/', trim($lines[$i + 1]))) {
                $head = self::cells($t);
                $rows = [];
                for ($i += 2; $i < $n && str_starts_with(trim($lines[$i]), '|'); $i++) {
                    $rows[] = self::cells(trim($lines[$i]));
                }
                $i--;
                $html = '<div class="md-table"><table><thead><tr>' . implode('', array_map(fn($c) => '<th>' . self::inline($c) . '</th>', $head)) . '</tr></thead><tbody>';
                foreach ($rows as $r) {
                    $html .= '<tr>' . implode('', array_map(fn($c) => '<td>' . self::inline($c) . '</td>', $r)) . '</tr>';
                }
                $out[] = $html . '</tbody></table></div>';
                continue;
            }
            // - list / 1. list
            if (preg_match('/^([-*+]|\d+[.)])\s+/', $t, $m)) {
                $ordered = !in_array($m[1], ['-', '*', '+'], true);
                $items = [];
                for (; $i < $n; $i++) {
                    $l = trim($lines[$i]);
                    if (preg_match('/^([-*+]|\d+[.)])\s+(.*)$/', $l, $mm)) {
                        $items[] = $mm[2];
                    } elseif ($l !== '' && $items && preg_match('/^\s{2,}/', $lines[$i])) {
                        $items[count($items) - 1] .= ' ' . $l;
                    } else {
                        break;
                    }
                }
                $i--;
                $tag = $ordered ? 'ol' : 'ul';
                $out[] = "<$tag>" . implode('', array_map(fn($x) => '<li>' . self::inline($x) . '</li>', $items)) . "</$tag>";
                continue;
            }
            // > quote
            if (str_starts_with($t, '>')) {
                $q = [];
                for (; $i < $n && str_starts_with(trim($lines[$i]), '>'); $i++) {
                    $q[] = ltrim(substr(trim($lines[$i]), 1));
                }
                $i--;
                $out[] = '<blockquote>' . self::inline(implode(' ', $q)) . '</blockquote>';
                continue;
            }
            // A paragraph: lines until a blank line or another kind of block.
            $p = [$t];
            for ($i++; $i < $n; $i++) {
                $l = trim($lines[$i]);
                if ($l === '' || preg_match('/^(#{1,6}\s|```|\||>|[-*+]\s|\d+[.)]\s)/', $l)) {
                    break;
                }
                $p[] = $l;
            }
            $i--;
            $out[] = '<p>' . self::inline(implode(' ', $p)) . '</p>';
        }
        return implode("\n", $out);
    }

    /** Bold, italic, code and links inside one line, after escaping everything. */
    public static function inline(string $s): string
    {
        $codes = [];
        $s = preg_replace_callback('/`([^`]+)`/', function ($m) use (&$codes) {
            $codes[] = '<code>' . e($m[1]) . '</code>';
            return "\x01" . (count($codes) - 1) . "\x01";
        }, $s);
        $s = e($s);
        $s = preg_replace_callback('/\[([^\]]+)\]\(((?:https:\/\/|mailto:)[^)\s]+)\)/', fn($m) => '<a href="' . $m[2] . '" target="_blank" rel="noopener noreferrer">' . $m[1] . '</a>', $s);
        $s = preg_replace_callback('/&lt;(https:\/\/[^\s&]+(?:&amp;[^\s&]+)*)&gt;/', fn($m) => '<a href="' . $m[1] . '" target="_blank" rel="noopener noreferrer">' . $m[1] . '</a>', $s);
        $s = preg_replace('/\*\*(.+?)\*\*/', '<b>$1</b>', $s);
        $s = preg_replace('/(?<![\w*])\*(?!\s)(.+?)(?<!\s)\*(?![\w*])/', '<i>$1</i>', $s);
        return preg_replace_callback("/\x01(\d+)\x01/", fn($m) => $codes[(int) $m[1]], $s);
    }

    private static function cells(string $row): array
    {
        $row = trim($row);
        $row = preg_replace('/^\||\|$/', '', $row);
        return array_map('trim', preg_split('/(?<!\\\\)\|/', $row) ?: []);
    }
}
