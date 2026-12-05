<?php
// The page editor: the page as blocks, a live preview, autosave, and publishing one page.

declare(strict_types=1);

namespace Venturi\Controllers;

use Venturi\Blocks;
use Venturi\Db;
use Venturi\Flow;
use Venturi\Publisher;
use Venturi\Theme;

final class Editor
{
    public function open(string $id): void
    {
        $store = current_store();
        $step = Flows::step((int) $id);
        $flow = Flows::find((int) $step['flow_id']);
        $variants = Db::all('SELECT id, name, active, weight FROM variants WHERE step_id = ? ORDER BY id', [$step['id']]);
        $vid = input_int('v') ?: (int) $variants[0]['id'];
        $variant = Flows::variant($vid);
        if ((int) $variant['step_id'] !== (int) $step['id']) {
            abort(404);
        }
        $steps = Db::all('SELECT id, name, kind, slug FROM steps WHERE flow_id = ? AND deleted_at IS NULL ORDER BY position', [$flow['id']]);
        $boot = [
            'variant' => ['id' => (int) $variant['id'], 'name' => $variant['name'], 'published' => $variant['published_at'] !== null, 'changed' => $variant['doc'] !== $variant['published_doc']],
            'step' => ['id' => (int) $step['id'], 'kind' => $step['kind'], 'name' => $step['name'], 'slug' => $step['slug'], 'url' => Publisher::stepUrl($store, $step['slug'])],
            'flow' => ['id' => (int) $flow['id'], 'name' => $flow['name'], 'live' => $flow['status'] === 'live'],
            'doc' => json_col($variant['doc']) + ['blocks' => [], 'meta' => []],
            'schema' => Blocks::schema(),
            'tones' => Blocks::TONES,
            'steps' => array_map(fn($s) => ['id' => (int) $s['id'], 'name' => $s['name'], 'kind' => $s['kind'], 'label' => Flow::kindLabel($s['kind'])], $steps),
            'products' => array_map(fn($p) => ['id' => (int) $p['id'], 'name' => $p['name'], 'price' => money($p['price_minor'], $store['currency'])], Products::forStore((int) $store['id'])),
            'theme' => Theme::merge($store['theme']),
            'presets' => Theme::PRESETS,
            'pages' => Theme::PAGES,
            'fonts' => array_map(fn($f) => [$f[0], $f[1]], Theme::FONTS),
            'headings' => array_map(fn($h) => $h[0], Theme::HEADINGS),
            // A new Chat block starts with answers to the questions buyers ask most, in the store's language.
            'chat' => ['starter' => \Venturi\Chat::starter($store), 'first' => \Venturi\Lang::t('Hi! I can tell you all about {product}. Ask me anything, or tap a question below.', $store),
                'order' => \Venturi\Lang::t('Order now', $store), 'miss' => \Venturi\Lang::t('Sorry, I don\'t have an answer for that yet. Try other words, or tap a question below.', $store)],
            'urls' => ['render' => studio_url('render'), 'save' => studio_url('variants/' . $variant['id'] . '/doc'), 'publish' => studio_url('variants/' . $variant['id'] . '/publish'),
                'media' => studio_url('media'), 'theme' => studio_url('theme'), 'flow' => studio_url('flows/' . $flow['id']), 'preview' => studio_url('variants/' . $variant['id'] . '/preview')],
        ];
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-store');
        header('X-Frame-Options: SAMEORIGIN');
        echo render('layout/editor', ['title' => $step['name'] . ' · ' . $flow['name'], 'boot' => $boot, 'variants' => $variants, 'step' => $step, 'flow' => $flow, 'variant' => $variant]);
    }

    public function load(string $id): void
    {
        $v = Flows::variant((int) $id);
        json_out(['doc' => json_col($v['doc'])]);
    }

    public function save(string $id): void
    {
        $v = Flows::variant((int) $id);
        $doc = self::clean(input('doc', []));
        $json = json_encode($doc, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (strlen($json) > 2_000_000) {
            json_out(['error' => 'too_big', 'message' => 'This page is too big to save. Split it into two pages.'], 413);
        }
        Db::update('variants', ['doc' => $json, 'updated_at' => now()], 'id = ?', [$v['id']]);
        Db::update('flows', ['updated_at' => now()], 'id = (SELECT flow_id FROM steps WHERE id = ?)', [$v['step_id']]);
        json_out(['ok' => true, 'saved_at' => now(), 'changed' => $json !== $v['published_doc']]);
    }

    /** The preview: the page as it would look, from the doc being edited (not saved yet). */
    public function render(): void
    {
        $v = Flows::variant(input_int('variant'));
        $step = Flows::step((int) $v['step_id']);
        $doc = self::clean(input('doc', []));
        $ctx = Publisher::context($step, $v, true);
        if (is_array(input('theme', null))) {
            $ctx['store']['theme'] = Theme::merge(input('theme'));
        }
        [$html] = Publisher::html($doc, $ctx);
        json_out(['html' => $html]);
    }

    /** Publish just this page (the flow must be live; otherwise publishing the flow does it). */
    public function publish(string $id): void
    {
        $v = Flows::variant((int) $id);
        $step = Flows::step((int) $v['step_id']);
        $flow = Flows::find((int) $step['flow_id']);
        Db::update('variants', ['published_doc' => $v['doc'], 'published_at' => now()], 'id = ?', [$v['id']]);
        if ($flow['status'] === 'live') {
            Publisher::store((int) $step['store_id']);
            \Venturi\Core::activity('page.published', $step['name']);
            json_out(['ok' => true, 'message' => 'Published. The live page has your changes.']);
        }
        json_out(['ok' => true, 'message' => 'Saved as ready. It goes live when you publish the flow.']);
    }

    /** A full-page preview (new tab, and the thumbnails on the flow map). */
    public function preview(string $id): void
    {
        $v = Flows::variant((int) $id);
        $step = Flows::step((int) $v['step_id']);
        $ctx = Publisher::context($step, $v, true);
        [$html, $csp] = Publisher::html(json_col($v['doc']), $ctx);
        if (input('thumb')) {
            $html = str_replace('</head>', '<style>html,body{overflow:hidden}*{animation:none!important}</style></head>', $html);
            // Thumbnails show what a new visitor sees: a per-visitor countdown at its full time.
            $html = str_replace('data-countdown data-mode', 'data-countdown data-on="1" data-mode', $html);
        }
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-store');
        header('X-Robots-Tag: noindex');
        header('Content-Security-Policy: ' . $csp);
        echo $html;
    }

    /** The store's look (from the editor's Page & look tab): accent, font, heading width, corners, page background. */
    public function theme(): void
    {
        $store = current_store();
        $bg = Theme::hex((string) input('bg', '#ffffff'));
        if ($bg !== null && !Theme::lightEnough($bg)) {
            json_out(['error' => 'too_dark', 'message' => 'That background is too dark for dark text. Pick a lighter one, or turn on Dark pages.'], 422);
        }
        $t = Theme::merge(['accent' => input('accent'), 'font' => input('font'), 'headings' => input('headings', 'normal'), 'radius' => input_int('radius', 14), 'bg' => input('bg', '#ffffff'), 'dark' => input_bool('dark')]);
        Db::update('stores', ['theme' => $t, 'updated_at' => now()], 'id = ?', [$store['id']]);
        \Venturi\Jobs::push('publish', ['store_id' => (int) $store['id']]);
        json_out(['ok' => true, 'theme' => $t, 'message' => 'The look is saved for every page of ' . $store['name'] . '.']);
    }

    /** Keep only what a page doc may hold: known shapes, text, no markup. */
    public static function clean(mixed $doc): array
    {
        $doc = is_array($doc) ? $doc : [];
        $out = ['blocks' => [], 'meta' => []];
        $schema = Blocks::schema();
        foreach (array_slice((array) ($doc['blocks'] ?? []), 0, 120) as $b) {
            if (!is_array($b) || !isset($schema[$b['t'] ?? ''])) {
                continue;
            }
            $out['blocks'][] = [
                't' => $b['t'],
                'id' => preg_replace('/[^a-z0-9]/', '', (string) ($b['id'] ?? '')) ?: Blocks::newId(),
                'tone' => isset(Blocks::TONES[$b['tone'] ?? '']) ? $b['tone'] : 'plain',
                'anchor' => substr(preg_replace('/[^a-z0-9_-]/i', '', (string) ($b['anchor'] ?? '')), 0, 40),
                'cls' => Blocks::classes((string) ($b['cls'] ?? '')),
                'd' => self::fields((array) ($b['d'] ?? []), $schema[$b['t']]['fields']),
            ];
        }
        $m = (array) ($doc['meta'] ?? []);
        $out['meta'] = ['title' => mb_substr((string) ($m['title'] ?? ''), 0, 160), 'description' => mb_substr((string) ($m['description'] ?? ''), 0, 300),
            'image' => self::path((string) ($m['image'] ?? '')), 'noindex' => !empty($m['noindex']),
            // This page's own code (only owners and admins open the editor).
            'css' => mb_substr((string) ($m['css'] ?? ''), 0, 100000), 'head' => mb_substr((string) ($m['head'] ?? ''), 0, 100000),
            'end' => mb_substr((string) ($m['end'] ?? ''), 0, 100000)];
        return $out;
    }

    private static function fields(array $d, array $fields): array
    {
        $out = [];
        foreach ($fields as $f) {
            $k = $f['k'];
            $v = $d[$k] ?? null;
            $out[$k] = match ($f['t']) {
                'list' => array_values(array_map(fn($item) => self::fields(is_array($item) ? $item : [], $f['sub']), array_slice(is_array($v) ? $v : [], 0, 40))),
                'image' => self::path((string) $v),
                'toggle' => !empty($v),
                'number' => is_numeric($v) ? max(0, min(100000, (int) $v)) : null,
                'product' => is_numeric($v) ? (int) $v : null,
                'seg', 'select' => isset($f['o'][(string) $v]) ? (string) $v : array_key_first($f['o']),
                'link' => self::link((string) $v),
                'code' => mb_substr((string) ($v ?? ''), 0, 100000),
                default => mb_substr((string) ($v ?? ''), 0, $f['t'] === 'rich' || $f['t'] === 'textarea' ? 8000 : 400),
            };
        }
        return $out;
    }

    private static function path(string $p): string
    {
        return preg_match('#^\d+/[a-z0-9._-]+$#', $p) || preg_match('#^https://[^\s"<>]+$#', $p) ? $p : '';
    }

    private static function link(string $to): string
    {
        $to = trim($to);
        return $to === '' || $to === 'next' || preg_match('/^(step:\d+|#[\w-]{1,40}|https?:\/\/[^\s"<>]{1,500}|mailto:[^\s"<>]{1,200}|tel:[\d+ ()-]{3,30})$/i', $to) ? $to : '';
    }
}
