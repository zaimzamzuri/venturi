<?php
// Today: the first page after signing in. Plus the store switcher and the search behind ⌘K.

declare(strict_types=1);

namespace Venturi\Controllers;

use Venturi\Auth;
use Venturi\Db;
use Venturi\Hooks;
use Venturi\Packages;
use Venturi\Stats;

final class Home
{
    public function index(): void
    {
        if (!Auth::can('admin')) {
            redirect('studio/orders');
        }
        $store = current_store();
        if (!$store) {
            redirect('studio/settings');
        }
        $range = in_array(input('range'), ['1', '7', '30'], true) ? (int) input('range') : 1;
        $sid = (int) $store['id'];
        $setup = self::setup($store);
        $flows = Db::all("SELECT f.*, (SELECT COUNT(*) FROM steps s WHERE s.flow_id = f.id AND s.deleted_at IS NULL) steps
                          FROM flows f WHERE f.store_id = ? AND f.deleted_at IS NULL ORDER BY f.status = 'live' DESC, f.updated_at DESC LIMIT 4", [$sid]);
        $flowStats = [];
        $flowSales = [];
        [$from, $to] = Stats::bounds($store, $range);
        foreach ($flows as $f) {
            $flowStats[$f['id']] = Stats::flow($store, (int) $f['id'], $range);
            $flowSales[$f['id']] = (int) Db::value('SELECT COUNT(*) FROM orders WHERE flow_id = ? AND status IN ' . Stats::SOLD . ' AND created_at >= ? AND created_at < ?',
                [$f['id'], $from, $to]);
        }
        studio_page('studio/today', [
            'title' => 'Today', 'nav' => 'today', 'store' => $store, 'range' => $range,
            'cards' => (string) Hooks::filter('studio.today', '', $store, $range),
            'summary' => Stats::summary($store, $range),
            'days' => Stats::salesByDay($store, 14),
            'flows' => $flows,
            'flowStats' => $flowStats,
            'flowSales' => $flowSales,
            'flowSteps' => self::stepsOf(array_column($flows, 'id')),
            'orders' => Db::all('SELECT * FROM orders WHERE store_id = ? AND status <> ? ORDER BY id DESC LIMIT 6', [$sid, 'pending']),
            'setup' => $setup,
            'mailTrouble' => \Venturi\Mailer::trouble(),
            'hasOrders' => (bool) Db::value('SELECT 1 FROM orders WHERE store_id = ? LIMIT 1', [$sid]),
        ]);
    }

    public function switchStore(): void
    {
        $id = input_int('id');
        if (Db::value('SELECT id FROM stores WHERE id = ? AND deleted_at IS NULL', [$id])) {
            $_SESSION['store_id'] = $id;
        }
        back();
    }

    public function dismissSetup(): void
    {
        \Venturi\Settings::set('setup_hidden_' . store_id(), '1');
        json_out(['ok' => true]);
    }

    /** ⌘K: flows, products, orders, contacts and Studio pages matching what was typed. */
    public function search(): void
    {
        $q = trim((string) input('q'));
        $sid = store_id();
        $groups = [];
        $like = '%' . addcslashes($q, '%_\\') . '%';
        $admin = Auth::can('admin');
        $pages = array_filter([
            ['Today', 'studio', 'today', true], ['Flows', 'studio/flows', 'flows', $admin], ['Products', 'studio/products', 'products', $admin],
            ['Orders', 'studio/orders', 'orders', true], ['Contacts', 'studio/contacts', 'contacts', true],
            ['Payments', 'studio/payments', 'payments', $admin], ['Make a payment method with AI', 'studio/payments/ai', 'sparkle', $admin],
            ['Modules', 'studio/modules', 'modules', $admin], ['Store settings', 'studio/settings', 'settings', $admin],
            ['Team', 'studio/settings/team', 'user', Auth::can('owner')], ['Email', 'studio/settings/email', 'mail', $admin],
            ['System and logs', 'studio/settings/system', 'info', $admin], ['Your account', 'studio/account', 'user', true],
            ['New flow', 'studio/flows#new', 'plus', $admin], ['New product', 'studio/products/new', 'plus', $admin],
        ], fn($p) => $p[3] && ($q === '' || stripos($p[0], $q) !== false));
        $groups[] = ['Go to', array_map(fn($p) => [$p[0], url($p[1]), $p[2], ''], array_slice(array_values($pages), 0, $q === '' ? 8 : 6))];

        if ($q !== '') {
            if ($admin) {
                $rows = Db::all('SELECT id, name, status FROM flows WHERE store_id = ? AND deleted_at IS NULL AND name LIKE ? ORDER BY updated_at DESC LIMIT 5', [$sid, $like]);
                $groups[] = ['Flows', array_map(fn($r) => [$r['name'], studio_url('flows/' . $r['id']), 'flows', $r['status']], $rows)];
                $rows = Db::all('SELECT id, name, price_minor FROM products WHERE store_id = ? AND deleted_at IS NULL AND (name LIKE ? OR sku LIKE ?) LIMIT 5', [$sid, $like, $like]);
                $cur = current_store()['currency'];
                $groups[] = ['Products', array_map(fn($r) => [$r['name'], studio_url('products/' . $r['id']), 'products', money($r['price_minor'], $cur)], $rows)];
            }
            $num = ltrim($q, '#');
            $rows = Db::all('SELECT id, number, name, email, total_minor, currency FROM orders WHERE store_id = ? AND (number = ? OR email LIKE ? OR name LIKE ? OR phone LIKE ?) ORDER BY id DESC LIMIT 5',
                [$sid, ctype_digit($num) ? (int) $num : -1, $like, $like, $like]);
            $groups[] = ['Orders', array_map(fn($r) => ['#' . $r['number'] . ' · ' . ($r['name'] ?: $r['email']), studio_url('orders/' . $r['id']), 'orders', money($r['total_minor'], $r['currency'])], $rows)];
            $rows = Db::all('SELECT id, name, email FROM customers WHERE store_id = ? AND (email LIKE ? OR name LIKE ? OR phone LIKE ?) ORDER BY id DESC LIMIT 5', [$sid, $like, $like, $like]);
            $groups[] = ['Contacts', array_map(fn($r) => [$r['name'] ?: $r['email'], studio_url('contacts/' . $r['id']), 'contacts', $r['name'] ? $r['email'] : ''], $rows)];
        }
        json_out(['groups' => array_values(array_filter($groups, fn($g) => $g[1]))]);
    }

    /** The first-run checklist, or null once it's done or hidden. */
    public static function setup(array $store): ?array
    {
        if (\Venturi\Settings::get('setup_hidden_' . $store['id']) === '1') {
            return null;
        }
        $sid = (int) $store['id'];
        $hasPay = false;
        foreach (Packages::ofType('payment') as $p) {
            if ($p['enabled']) {
                $hasPay = true;
                break;
            }
        }
        $steps = [
            ['Add a product', 'What you sell, its price and picture.', 'studio/products/new', (bool) Db::value('SELECT 1 FROM products WHERE store_id = ? AND deleted_at IS NULL LIMIT 1', [$sid])],
            ['Turn on a payment method', 'Cards, wallets, online banking, COD or bank transfer.', 'studio/payments', $hasPay],
            ['Build your first flow', 'Pick a template: pages, checkout and upsells, linked.', 'studio/flows#new', (bool) Db::value('SELECT 1 FROM flows WHERE store_id = ? AND deleted_at IS NULL LIMIT 1', [$sid])],
            ['Publish it', 'Your pages go live, ready for your ads.', 'studio/flows', (bool) Db::value("SELECT 1 FROM flows WHERE store_id = ? AND status = 'live' AND deleted_at IS NULL LIMIT 1", [$sid])],
        ];
        $done = count(array_filter($steps, fn($s) => $s[3]));
        return $done === count($steps) ? null : ['steps' => $steps, 'done' => $done];
    }

    /** Steps of several flows, for their little streams. */
    public static function stepsOf(array $flowIds): array
    {
        if (!$flowIds) {
            return [];
        }
        $out = [];
        foreach (Db::all('SELECT id, flow_id, kind, name, slug, position FROM steps WHERE flow_id IN (' . Db::marks(count($flowIds)) . ') AND deleted_at IS NULL ORDER BY position', array_values($flowIds)) as $s) {
            $out[(int) $s['flow_id']][] = $s;
        }
        return $out;
    }
}
