<?php
// Products: what a store sells. A flow's checkout, bumps and upsells point at products, so a price
// changed here is the price everywhere (live pages are published again on their own).

declare(strict_types=1);

namespace Venturi\Controllers;

use Venturi\Db;
use Venturi\Jobs;
use Venturi\Media;
use Venturi\Money;

final class Products
{
    public function index(): void
    {
        $store = current_store();
        $q = trim((string) input('q'));
        $sql = 'SELECT p.*, (SELECT COUNT(*) FROM order_items oi JOIN orders o ON o.id = oi.order_id WHERE oi.product_id = p.id AND o.status IN ' . \Venturi\Stats::SOLD . ') sold
                FROM products p WHERE p.store_id = ? AND p.deleted_at IS NULL';
        $params = [$store['id']];
        if ($q !== '') {
            $sql .= ' AND (p.name LIKE ? OR p.sku LIKE ?)';
            $params[] = $params[] = '%' . addcslashes($q, '%_\\') . '%';
        }
        studio_page('studio/products/index', ['title' => 'Products', 'nav' => 'products', 'store' => $store, 'q' => $q,
            'products' => Db::all($sql . ' ORDER BY p.active DESC, p.updated_at DESC', $params)]);
    }

    public function form(?string $id = null): void
    {
        $store = current_store();
        $p = $id ? self::find((int) $id) : ['id' => null, 'name' => '', 'kind' => 'physical', 'price_minor' => 0, 'compare_minor' => null, 'sku' => '',
            'stock' => null, 'image' => '', 'description' => '', 'file' => '', 'weight_g' => null, 'active' => 1];
        $usedIn = $id ? Db::all("SELECT DISTINCT f.id, f.name FROM steps s JOIN flows f ON f.id = s.flow_id
            WHERE s.store_id = ? AND s.deleted_at IS NULL AND f.deleted_at IS NULL AND s.settings LIKE ?", [$store['id'], '%"' . (int) $id . '"%']) : [];
        studio_page('studio/products/form', ['title' => $p['id'] ? $p['name'] : 'New product', 'nav' => 'products', 'store' => $store, 'p' => $p, 'narrow' => false, 'usedIn' => $usedIn]);
    }

    public function save(?string $id = null): void
    {
        $store = current_store();
        $p = $id ? self::find((int) $id) : null;
        $cur = $store['currency'];
        $name = mb_substr(trim((string) input('name')), 0, 160);
        $price = Money::parse((string) input('price'), $cur);
        $compare = trim((string) input('compare')) === '' ? null : Money::parse((string) input('compare'), $cur);
        $errors = [];
        if ($name === '') {
            $errors['name'] = 'Give it a name.';
        }
        if ($price === null || $price < 0) {
            $errors['price'] = 'Enter a price, like ' . Money::major(4990, $cur) . '.';
        }
        if ($compare !== null && $price !== null && $compare <= $price) {
            $compare = null;
        }
        $kind = in_array(input('kind'), ['physical', 'digital', 'service'], true) ? input('kind') : 'physical';
        $row = [
            'name' => $name, 'kind' => $kind, 'price_minor' => (int) $price, 'compare_minor' => $compare,
            'sku' => mb_substr((string) input('sku'), 0, 64), 'description' => mb_substr((string) input('description'), 0, 5000),
            'stock' => input('track_stock') ? max(0, input_int('stock')) : null,
            'weight_g' => trim((string) input('weight')) === '' ? null : max(0, (int) round((float) input('weight'))),
            'active' => input_bool('active') ? 1 : 0, 'updated_at' => now(),
        ];
        // How it's paid: once, or again and again (a subscription, a payment plan), with free days or a different first payment.
        $row['billing'] = input('billing') === 'repeat' ? 'repeat' : 'once';
        if ($row['billing'] === 'repeat') {
            $row['every_n'] = max(1, min(99, input_int('every_n', 1)));
            $row['every_unit'] = in_array(input('every_unit'), ['day', 'week', 'month', 'year'], true) ? (string) input('every_unit') : 'month';
            $row['payments'] = input('plan') === 'set' ? input_int('payments') : 0;
            if (input('plan') === 'set' && ($row['payments'] < 2 || $row['payments'] > 120)) {
                $errors['payments'] = 'A payment plan has 2 to 120 payments.';
            }
            $row['trial_days'] = input('start') === 'trial' ? input_int('trial_days') : 0;
            if (input('start') === 'trial' && ($row['trial_days'] < 1 || $row['trial_days'] > 365)) {
                $errors['trial_days'] = 'Give 1 to 365 free days.';
            }
            $row['first_minor'] = null;
            if (input('start') === 'first') {
                $row['first_minor'] = Money::parse((string) input('first'), $cur);
                if ($row['first_minor'] === null || $row['first_minor'] < 0) {
                    $errors['first'] = 'Enter the first payment, like ' . Money::major(100, $cur) . '.';
                }
            }
        } else {
            $row += ['every_n' => 1, 'every_unit' => 'month', 'payments' => 0, 'trial_days' => 0, 'first_minor' => null];
        }
        // Tax: the store's rate (NULL), none (0) or its own. Left as it is when the form has no tax field.
        if (input('tax') !== null) {
            $own = \Venturi\Tax::parse((string) input('tax_rate'));
            if (input('tax') === 'own' && $own === null) {
                $errors['tax_rate'] = 'Give its tax rate as a percent, like 5.';
            }
            $row['tax_bp'] = match ((string) input('tax')) { 'none' => 0, 'own' => $own, default => null };
        }
        $image = (string) input('image');
        if ($image === '' || preg_match('#^\d+/[a-z0-9._-]+$#', $image)) {
            $row['image'] = $image;
        }
        try {
            if (!empty($_FILES['file']['name'])) {
                $row['file'] = Media::privateFile($_FILES['file']);
            } elseif (input('remove_file')) {
                $row['file'] = '';
            }
        } catch (\RuntimeException $e) {
            $errors['file'] = $e->getMessage();
        }
        if ($errors) {
            if (wants_json()) {
                json_out(['error' => 'invalid', 'message' => reset($errors), 'errors' => $errors], 422);
            }
            keep_old();
            flash('error', reset($errors));
            redirect($p ? 'studio/products/' . $p['id'] : 'studio/products/new');
        }
        if ($p) {
            Db::update('products', $row, 'id = ?', [$p['id']]);
            $pid = (int) $p['id'];
            Jobs::push('publish', ['store_id' => (int) $store['id']]);
            flash('ok', 'Saved. Live pages show the change in a moment.');
        } else {
            $pid = Db::insert('products', $row + ['store_id' => $store['id'], 'created_at' => now()]);
            flash('ok', 'Product added.');
        }
        \Venturi\Core::activity($p ? 'product.updated' : 'product.created', $name);
        redirect(input('then') === 'new' ? 'studio/products/new' : 'studio/products/' . $pid);
    }

    public function delete(string $id): void
    {
        $p = self::find((int) $id);
        Db::update('products', ['deleted_at' => now(), 'active' => 0], 'id = ?', [$p['id']]);
        \Venturi\Core::activity('product.deleted', $p['name']);
        Jobs::push('publish', ['store_id' => store_id()]);
        flash('ok', $p['name'] . ' was removed. Past orders keep their details.');
        redirect('studio/products');
    }

    /** For pickers in the flow builder: the store's products as JSON. */
    public static function forStore(int $storeId): array
    {
        return Db::all('SELECT id, name, kind, price_minor, compare_minor, image, active, billing, every_n, every_unit, payments, trial_days, first_minor FROM products WHERE store_id = ? AND deleted_at IS NULL ORDER BY name', [$storeId]);
    }

    private static function find(int $id): array
    {
        $p = Db::one('SELECT * FROM products WHERE id = ? AND store_id = ? AND deleted_at IS NULL', [$id, store_id()]);
        if (!$p) {
            abort(404);
        }
        return $p;
    }
}
