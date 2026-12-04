<?php
// Studio > Modules: optional features that cost nothing until they are switched on (ad platform
// events, webhooks, the developer API, discount codes, WhatsApp...). Upload your own as a zip.

declare(strict_types=1);

namespace Venturi\Controllers;

use Venturi\Core;
use Venturi\PackageForm;
use Venturi\Packages;

final class Modules
{
    public function index(): void
    {
        $list = [];
        foreach (Packages::ofType('module') as $id => $p) {
            $m = $p['enabled'] ? Packages::module($id) : null;
            $p['ready'] = $p['enabled'] ? ($m ? $m->ready() : 'It could not be loaded.') : null;
            $p['icon'] = Packages::iconSvg($p);
            $p['group'] = (string) ($p['manifest']['group'] ?? 'More');
            $list[$id] = $p;
        }
        uasort($list, fn($a, $b) => [$b['enabled'], $a['name']] <=> [$a['enabled'], $b['name']]);
        studio_page('studio/modules/index', ['title' => 'Modules', 'nav' => 'modules', 'store' => current_store(), 'list' => $list,
            'problems' => array_filter(Packages::problems(), fn($k) => isset($list[$k]) || !Packages::get($k), ARRAY_FILTER_USE_KEY)]);
    }

    public function show(string $pkg): void
    {
        [$p, $m] = self::load($pkg);
        $panel = '';
        if ($p['enabled']) {
            try {
                $panel = $m->panel();
            } catch (\Throwable $e) {
                \Venturi\Log::error($e);
                $panel = '<div class="notice bad">' . icon('alert') . '<div>' . e($p['name'] . ' could not show this part: ' . $e->getMessage()) . '</div></div>';
            }
        }
        studio_page('studio/modules/show', ['title' => $p['name'], 'nav' => 'modules', 'store' => current_store(), 'p' => $p,
            'fields' => PackageForm::fields($p, $m), 'saved' => self::saved($p), 'perStore' => $m->perStore(), 'ready' => $p['enabled'] ? $m->ready() : null,
            'icon' => Packages::iconSvg($p), 'panel' => $panel,
            'readme' => is_file($p['dir'] . '/README.md') ? (string) file_get_contents($p['dir'] . '/README.md') : '']);
    }

    public function save(string $pkg): void
    {
        [$p, $m] = self::load($pkg);
        PackageForm::save($p, $m, $_POST, $m->perStore() ? (int) current_store()['id'] : null);
        Packages::forget();
        $m = Packages::module($p['id']);
        $ready = $m && $p['enabled'] ? $m->ready() : null;
        if ($p['enabled']) {
            PackageForm::republish();
        }
        Core::activity('module.settings', 'package:' . $p['id']);
        flash($ready === null ? 'ok' : 'error', $ready === null ? 'Saved.' . ($p['enabled'] ? '' : ' Turn it on to use it.') : 'Saved, but it isn\'t ready: ' . $ready);
        redirect(studio_url('modules/' . $p['id']));
    }

    /** The saved values the form shows: the current store's for a per-store module. */
    private static function saved(array $p): array
    {
        $all = Packages::settings($p['id']);
        return ($p['manifest']['scope'] ?? '') === 'store' ? (array) ($all['_stores'][(int) current_store()['id']] ?? []) : $all;
    }

    /** [manifest row, module object (loaded even when off, to read its fields)] or a 404. */
    private static function load(string $pkg): array
    {
        $p = Packages::get($pkg);
        if (!$p || $p['type'] !== 'module') {
            abort(404, 'No such module');
        }
        $m = Packages::module($pkg);
        if (!$m) {
            abort(500, $p['name'] . ' could not be loaded', (string) (Packages::problems()[$pkg] ?? ''));
        }
        return [$p, $m];
    }
}
