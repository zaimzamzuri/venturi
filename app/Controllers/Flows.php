<?php
// Flows: a store's pages in order (landing, checkout, upsell, thank you), their split tests, and
// publishing them.

declare(strict_types=1);

namespace Venturi\Controllers;

use Venturi\Core;
use Venturi\Db;
use Venturi\Flow;
use Venturi\Jobs;
use Venturi\Publisher;
use Venturi\Stats;

final class Flows
{
    public function index(): void
    {
        $store = current_store();
        $range = in_array(input('range'), ['7', '30', '90'], true) ? (int) input('range') : 30;
        $flows = Db::all('SELECT * FROM flows WHERE store_id = ? AND deleted_at IS NULL ORDER BY FIELD(status, "live", "paused", "draft"), updated_at DESC', [$store['id']]);
        $steps = Home::stepsOf(array_column($flows, 'id'));
        $stats = [];
        $sales = [];
        foreach ($flows as $f) {
            $stats[$f['id']] = Stats::flow($store, (int) $f['id'], $range);
            [$from, $to] = Stats::bounds($store, $range);
            $sales[$f['id']] = Db::one('SELECT COUNT(*) n, COALESCE(SUM(total_minor), 0) s FROM orders WHERE flow_id = ? AND status IN ' . Stats::SOLD . ' AND created_at >= ? AND created_at < ?', [$f['id'], $from, $to]);
        }
        studio_page('studio/flows/index', ['title' => 'Flows', 'nav' => 'flows', 'store' => $store, 'flows' => $flows, 'steps' => $steps, 'stats' => $stats,
            'sales' => $sales, 'range' => $range, 'products' => Products::forStore((int) $store['id'])]);
    }

    public function create(): void
    {
        $store = current_store();
        $name = mb_substr(trim((string) input('name')), 0, 120) ?: 'New flow';
        $product = input_int('product') ? Db::one('SELECT * FROM products WHERE id = ? AND store_id = ? AND deleted_at IS NULL', [input_int('product'), $store['id']]) : null;
        $id = Flow::create($store, $name, (string) input('template'), $product);
        Core::activity('flow.created', $name);
        redirect('studio/flows/' . $id);
    }

    public function show(string $id): void
    {
        $store = current_store();
        $flow = self::find((int) $id);
        $range = in_array(input('range'), ['1', '7', '30', '90'], true) ? (int) input('range') : 30;
        $steps = Db::all('SELECT * FROM steps WHERE flow_id = ? AND deleted_at IS NULL ORDER BY position', [$flow['id']]);
        $variants = [];
        foreach (Db::all('SELECT id, step_id, name, weight, active, published_at, updated_at, (doc <> published_doc OR published_doc IS NULL) changed FROM variants WHERE step_id IN (' . Db::marks(count($steps)) . ') ORDER BY id', array_column($steps, 'id') ?: [0]) as $v) {
            $variants[(int) $v['step_id']][] = $v;
        }
        $vstats = [];
        foreach ($steps as $s) {
            if (count($variants[$s['id']] ?? []) > 1) {
                $vstats[$s['id']] = Stats::variants($store, (int) $s['id'], $range);
            }
        }
        [$from, $to] = Stats::bounds($store, $range);
        studio_page('studio/flows/show', [
            'title' => $flow['name'], 'nav' => 'flows', 'store' => $store, 'flow' => $flow, 'steps' => $steps, 'variants' => $variants, 'range' => $range,
            'stats' => Stats::flow($store, (int) $flow['id'], $range), 'vstats' => $vstats,
            'sales' => Db::one('SELECT COUNT(*) n, COALESCE(SUM(total_minor), 0) s FROM orders WHERE flow_id = ? AND status IN ' . Stats::SOLD . ' AND created_at >= ? AND created_at < ?', [$flow['id'], $from, $to]),
            'products' => Products::forStore((int) $store['id']),
            'gateways' => \Venturi\Packages::ofType('payment'),
        ]);
    }

    public function update(string $id): void
    {
        $flow = self::find((int) $id);
        $name = mb_substr(trim((string) input('name')), 0, 120);
        if ($name !== '') {
            Db::update('flows', ['name' => $name, 'updated_at' => now()], 'id = ?', [$flow['id']]);
        }
        json_out(['ok' => true, 'message' => 'Saved.']);
    }

    /** Go live: every page's latest version is published and the flow's addresses start answering. */
    public function publish(string $id): void
    {
        $flow = self::find((int) $id);
        $warnings = self::check($flow);
        Db::run('UPDATE variants v JOIN steps s ON s.id = v.step_id SET v.published_doc = v.doc, v.published_at = ? WHERE s.flow_id = ? AND s.deleted_at IS NULL', [now(), $flow['id']]);
        Db::update('flows', ['status' => 'live', 'updated_at' => now()], 'id = ?', [$flow['id']]);
        $n = Publisher::store((int) $flow['store_id']);
        Core::activity('flow.published', $flow['name']);
        flash('ok', $flow['name'] . ' is live.' . ($warnings ? ' Check: ' . implode(' ', $warnings) : ''));
        redirect('studio/flows/' . $flow['id']);
    }

    public function pause(string $id): void
    {
        $flow = self::find((int) $id);
        Db::update('flows', ['status' => 'paused', 'updated_at' => now()], 'id = ?', [$flow['id']]);
        Publisher::store((int) $flow['store_id']);
        Core::activity('flow.paused', $flow['name']);
        flash('ok', $flow['name'] . ' is paused. Its pages say it\'s not available right now.');
        redirect('studio/flows/' . $flow['id']);
    }

    public function duplicate(string $id): void
    {
        $flow = self::find((int) $id);
        $newId = Db::tx(function () use ($flow) {
            $fid = Db::insert('flows', ['store_id' => $flow['store_id'], 'name' => mb_substr($flow['name'] . ' (copy)', 0, 120), 'status' => 'draft',
                'settings' => $flow['settings'], 'created_at' => now(), 'updated_at' => now()]);
            $map = [];
            foreach (Db::all('SELECT * FROM steps WHERE flow_id = ? AND deleted_at IS NULL ORDER BY position', [$flow['id']]) as $s) {
                $sid = Db::insert('steps', ['flow_id' => $fid, 'store_id' => $s['store_id'], 'kind' => $s['kind'], 'name' => $s['name'],
                    'slug' => Flow::freeSlug((int) $s['store_id'], $s['slug'] . '-copy'), 'position' => $s['position'], 'settings' => $s['settings'], 'created_at' => now(), 'updated_at' => now()]);
                $map[(int) $s['id']] = $sid;
                foreach (Db::all('SELECT * FROM variants WHERE step_id = ?', [$s['id']]) as $v) {
                    Db::insert('variants', ['step_id' => $sid, 'name' => $v['name'], 'weight' => $v['weight'], 'active' => $v['active'], 'doc' => $v['doc'], 'created_at' => now(), 'updated_at' => now()]);
                }
            }
            // Links between steps point at the copies.
            foreach ($map as $old => $new) {
                foreach (Db::all('SELECT id, doc FROM variants WHERE step_id = ?', [$new]) as $v) {
                    $doc = preg_replace_callback('/"step:(\d+)"/', fn($m) => '"step:' . ($map[(int) $m[1]] ?? $m[1]) . '"', (string) $v['doc']);
                    Db::update('variants', ['doc' => $doc], 'id = ?', [$v['id']]);
                }
            }
            return $fid;
        });
        flash('ok', 'Copied. The copy is a draft with its own addresses.');
        redirect('studio/flows/' . $newId);
    }

    public function delete(string $id): void
    {
        $flow = self::find((int) $id);
        Db::update('flows', ['deleted_at' => now(), 'status' => 'draft'], 'id = ?', [$flow['id']]);
        Db::update('steps', ['deleted_at' => now()], 'flow_id = ?', [$flow['id']]);
        Publisher::store((int) $flow['store_id']);
        Core::activity('flow.deleted', $flow['name']);
        flash('ok', $flow['name'] . ' was deleted. Its orders stay in Orders.');
        redirect('studio/flows');
    }

    // ---- Steps ---------------------------------------------------------------------------------

    public function addStep(string $id): void
    {
        $flow = self::find((int) $id);
        $sid = Flow::addStep($flow, (string) input('kind'), max(0, input_int('position')), current_store());
        Db::update('flows', ['updated_at' => now()], 'id = ?', [$flow['id']]);
        if (input('then') === 'edit') {
            redirect('studio/steps/' . $sid . '/edit');
        }
        flash('ok', 'Step added.');
        redirect('studio/flows/' . $flow['id'] . '#step-' . $sid);
    }

    /** The step's settings dialog: name, address, products, fields, where buttons lead. */
    public function updateStep(string $id): void
    {
        $step = self::step((int) $id);
        $s = json_col($step['settings']);
        $row = ['updated_at' => now()];
        if (($name = mb_substr(trim((string) input('name')), 0, 120)) !== '') {
            $row['name'] = $name;
        }
        if (input('slug') !== '') {
            $want = slugify((string) input('slug'), 80);
            $row['slug'] = Flow::freeSlug((int) $step['store_id'], $want, (int) $step['id']);
        }
        $ids = fn($v) => array_values(array_unique(array_filter(array_map('intval', (array) $v))));
        $own = array_column(Products::forStore((int) $step['store_id']), 'id');
        $own = array_map('intval', $own);
        $only = fn(array $list) => array_values(array_intersect($list, $own));
        switch ($step['kind']) {
            case 'checkout':
                $s['products'] = $only($ids($_POST['products'] ?? []));
                $s['bump'] = in_array(input_int('bump'), $own, true) ? input_int('bump') : null;
                $s['bump_text'] = mb_substr((string) input('bump_text'), 0, 300);
                foreach (['phone', 'email'] as $k) {
                    $s[$k] = in_array(input($k), ['required', 'optional', 'off'], true) ? input($k) : 'required';
                }
                if ($s['phone'] === 'off' && $s['email'] === 'off') {
                    $s['email'] = 'required';
                }
                $s['address'] = in_array(input('address'), ['auto', 'required', 'off'], true) ? input('address') : 'auto';
                $s['coupons'] = input_bool('coupons');
                $s['methods'] = array_values(array_filter((array) ($_POST['methods'] ?? []), fn($m) => is_string($m) && preg_match(\Venturi\Packages::ID_RULE, $m)));
                break;
            case 'upsell':
            case 'downsell':
                $s['product'] = in_array(input_int('product'), $own, true) ? input_int('product') : null;
                break;
            case 'optin':
            case 'landing':
            case 'sales':
            case 'page':
                // The sign-up form: on a sign-up step, or a sign-up block placed on another page.
                $s['phone'] = in_array(input('phone'), ['required', 'optional', 'off'], true) ? input('phone') : 'off';
                $s['tags'] = mb_substr(preg_replace('/[^\p{L}\p{N}, _-]/u', '', (string) input('tags')), 0, 200);
                $s['email_text'] = mb_substr(str_replace("\r\n", "\n", (string) input('email_text')), 0, 4000);
                if ($step['kind'] !== 'optin') {
                    // Members only: buyers of these products, signed in; drip_days after they bought.
                    $s['members'] = $only($ids($_POST['members'] ?? []));
                    $s['drip_days'] = $s['members'] ? max(0, min(3650, input_int('drip_days'))) : 0;
                }
                break;
        }
        foreach (['next_to', 'accept_to', 'decline_to'] as $k) {
            if (array_key_exists($k, $_POST)) {
                $v = (string) input($k);
                $s[$k] = ctype_digit($v) && Db::value('SELECT id FROM steps WHERE id = ? AND flow_id = ? AND deleted_at IS NULL', [(int) $v, $step['flow_id']]) ? (int) $v : null;
            }
        }
        $row['settings'] = $s;
        Db::update('steps', $row, 'id = ?', [$step['id']]);
        self::touched($step);
        if (wants_json()) {
            json_out(['ok' => true, 'message' => 'Saved.', 'slug' => $row['slug'] ?? $step['slug']]);
        }
        flash('ok', 'Step saved.');
        redirect('studio/flows/' . $step['flow_id'] . '#step-' . $step['id']);
    }

    public function deleteStep(string $id): void
    {
        $step = self::step((int) $id);
        Db::update('steps', ['deleted_at' => now()], 'id = ?', [$step['id']]);
        Flow::renumber((int) $step['flow_id']);
        self::touched($step);
        flash('ok', $step['name'] . ' was removed.');
        redirect('studio/flows/' . $step['flow_id']);
    }

    public function moveStep(string $id): void
    {
        $step = self::step((int) $id);
        $dir = input('dir') === 'left' ? -1 : 1;
        $other = Db::one('SELECT * FROM steps WHERE flow_id = ? AND deleted_at IS NULL AND position ' . ($dir < 0 ? '<' : '>') . ' ? ORDER BY position ' . ($dir < 0 ? 'DESC' : 'ASC') . ' LIMIT 1', [$step['flow_id'], $step['position']]);
        if ($other) {
            Db::update('steps', ['position' => $other['position']], 'id = ?', [$step['id']]);
            Db::update('steps', ['position' => $step['position']], 'id = ?', [$other['id']]);
            self::touched($step);
        }
        redirect('studio/flows/' . $step['flow_id'] . '#step-' . $step['id']);
    }

    // ---- Split tests ---------------------------------------------------------------------------

    public function addVariant(string $id): void
    {
        $step = self::step((int) $id);
        $count = (int) Db::value('SELECT COUNT(*) FROM variants WHERE step_id = ?', [$step['id']]);
        if ($count >= 4) {
            flash('error', 'Four versions is the most a page can test at once.');
            redirect('studio/flows/' . $step['flow_id']);
        }
        $from = Db::one('SELECT * FROM variants WHERE step_id = ? AND active = 1 ORDER BY id LIMIT 1', [$step['id']]);
        $vid = Db::insert('variants', ['step_id' => $step['id'], 'name' => chr(65 + $count), 'weight' => 100, 'active' => 1, 'doc' => $from['doc'] ?? '{"blocks":[]}', 'created_at' => now(), 'updated_at' => now()]);
        Db::run('UPDATE variants SET weight = 100 WHERE step_id = ?', [$step['id']]);
        flash('ok', 'Version ' . chr(65 + $count) . ' is a copy of ' . ($from['name'] ?? 'A') . '. Change it, then publish: visitors are split evenly.');
        redirect('studio/steps/' . $step['id'] . '/edit?v=' . $vid);
    }

    public function updateVariant(string $id): void
    {
        $v = self::variant((int) $id);
        Db::update('variants', ['weight' => max(1, min(1000, input_int('weight', 100))), 'active' => input_bool('active') ? 1 : 0, 'updated_at' => now()], 'id = ?', [$v['id']]);
        if (!Db::value('SELECT 1 FROM variants WHERE step_id = ? AND active = 1', [$v['step_id']])) {
            Db::update('variants', ['active' => 1], 'id = ?', [$v['id']]);
        }
        self::touched(self::step((int) $v['step_id']));
        json_out(['ok' => true, 'message' => 'Saved.']);
    }

    public function deleteVariant(string $id): void
    {
        $v = self::variant((int) $id);
        if ((int) Db::value('SELECT COUNT(*) FROM variants WHERE step_id = ?', [$v['step_id']]) <= 1) {
            flash('error', 'A page needs at least one version.');
        } else {
            Db::run('DELETE FROM variants WHERE id = ?', [$v['id']]);
            Db::update('variants', ['active' => 1], 'step_id = ? ORDER BY id LIMIT 1', [$v['step_id']]);
            self::touched(self::step((int) $v['step_id']));
            flash('ok', 'Version ' . $v['name'] . ' was removed.');
        }
        redirect('studio/flows/' . self::step((int) $v['step_id'])['flow_id']);
    }

    /** End a split test: keep one version, remove the others. */
    public function pickWinner(string $id): void
    {
        $v = self::variant((int) $id);
        Db::run('DELETE FROM variants WHERE step_id = ? AND id <> ?', [$v['step_id'], $v['id']]);
        Db::update('variants', ['active' => 1, 'weight' => 100], 'id = ?', [$v['id']]);
        self::touched(self::step((int) $v['step_id']));
        flash('ok', 'Version ' . $v['name'] . ' now gets every visitor.');
        redirect('studio/flows/' . self::step((int) $v['step_id'])['flow_id']);
    }

    // ---- Helpers -------------------------------------------------------------------------------

    /** Things to fix before publishing, as short sentences. */
    public static function check(array $flow): array
    {
        $out = [];
        foreach (Db::all('SELECT s.*, (SELECT GROUP_CONCAT(v.doc SEPARATOR "\n") FROM variants v WHERE v.step_id = s.id) docs FROM steps s WHERE s.flow_id = ? AND s.deleted_at IS NULL', [$flow['id']]) as $s) {
            $set = json_col($s['settings']);
            if ($s['kind'] === 'checkout' && empty($set['products'])) {
                $out[] = $s['name'] . ' has no product to sell.';
            }
            if (in_array($s['kind'], ['upsell', 'downsell'], true) && empty($set['product'])) {
                $out[] = $s['name'] . ' has no product to offer.';
            }
            if (str_contains((string) $s['docs'], 'Paste a real review') || str_contains((string) $s['docs'], '[the result]')) {
                $out[] = $s['name'] . ' still has example text.';
            }
        }
        return $out;
    }

    /** After a change: the flow is touched, and live pages are published again in the background. */
    private static function touched(array $step): void
    {
        Db::update('flows', ['updated_at' => now()], 'id = ?', [$step['flow_id']]);
        if (Db::value('SELECT status FROM flows WHERE id = ?', [$step['flow_id']]) === 'live') {
            Publisher::store((int) $step['store_id']);
        }
    }

    public static function find(int $id): array
    {
        $f = Db::one('SELECT * FROM flows WHERE id = ? AND store_id = ? AND deleted_at IS NULL', [$id, store_id()]);
        if (!$f) {
            abort(404);
        }
        return $f;
    }

    public static function step(int $id): array
    {
        $s = Db::one('SELECT * FROM steps WHERE id = ? AND store_id = ? AND deleted_at IS NULL', [$id, store_id()]);
        if (!$s) {
            abort(404);
        }
        return $s;
    }

    public static function variant(int $id): array
    {
        $v = Db::one('SELECT v.* FROM variants v JOIN steps s ON s.id = v.step_id WHERE v.id = ? AND s.store_id = ? AND s.deleted_at IS NULL', [$id, store_id()]);
        if (!$v) {
            abort(404);
        }
        return $v;
    }
}
