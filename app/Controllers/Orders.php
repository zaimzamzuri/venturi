<?php
// Studio > Orders: what came in, what's still to be paid or sent, and everything about one order.

declare(strict_types=1);

namespace Venturi\Controllers;

use Venturi\Core;
use Venturi\Countries;
use Venturi\Db;
use Venturi\Orders as O;
use Venturi\Packages;
use Venturi\Publisher;

final class Orders
{
    /** The lists: name => [label, SQL condition]. */
    public const VIEWS = [
        'all'        => ['All sales', "o.status IN ('awaiting','paid','fulfilled','refunded','cancelled','returned')"],
        'to-confirm' => ['To confirm', "o.status = 'awaiting' AND o.payment_method = 'cod' AND o.confirmed_at IS NULL AND o.fulfillment = 'unfulfilled'"],
        'to-pay'     => ['To be paid', "o.status = 'awaiting'"],
        'to-send'    => ['To send', "o.status IN ('awaiting','paid') AND o.fulfillment = 'unfulfilled'"],
        'sent'       => ['Sent', "o.fulfillment = 'fulfilled' AND o.status NOT IN ('cancelled','refunded')"],
        'unfinished' => ['Unfinished', "o.status IN ('pending','failed','abandoned')"],
        'returned'   => ['Returned', "o.status = 'returned'"],
    ];

    /** Lists shown only when something is in them (or they're open). */
    public const QUIET = ['to-confirm', 'returned'];

    private const PER_PAGE = 50;

    public function index(): void
    {
        $store = current_store();
        [$where, $params, $view, $q] = self::filter($store);
        $page = max(1, input_int('page', 1));
        $total = (int) Db::value("SELECT COUNT(*) FROM orders o WHERE $where", $params);
        $orders = Db::all("SELECT o.*, (SELECT GROUP_CONCAT(name ORDER BY id SEPARATOR ', ') FROM order_items WHERE order_id = o.id) items,
            (SELECT COUNT(*) FROM orders r WHERE o.phone_key <> '' AND r.phone_key = o.phone_key AND r.id <> o.id AND r.status = 'returned') returned_before
            FROM orders o WHERE $where ORDER BY o.id DESC LIMIT " . self::PER_PAGE . ' OFFSET ' . (($page - 1) * self::PER_PAGE), $params);
        $counts = [];
        foreach (self::VIEWS as $k => [, $cond]) {
            $counts[$k] = (int) Db::value("SELECT COUNT(*) FROM orders o WHERE o.store_id = ? AND $cond", [$store['id']]);
        }
        $methods = [];
        foreach (Packages::ofType('payment') as $id => $p) {
            $methods[$id] = $p['name'];
        }
        studio_page('studio/orders/index', ['title' => 'Orders', 'nav' => 'orders', 'store' => $store, 'orders' => $orders, 'view' => $view, 'q' => $q,
            'counts' => $counts, 'total' => $total, 'page' => $page, 'pages' => max(1, (int) ceil($total / self::PER_PAGE)), 'methods' => $methods + ['free' => 'Free'],
            'asksToConfirm' => self::asksToConfirm()]);
    }

    /** The orders in view as a spreadsheet (CSV), one line per order. */
    public function csv(): void
    {
        $store = current_store();
        [$where, $params, $view] = self::filter($store);
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $store['slug'] . '-orders-' . $view . '-' . gmdate('Y-m-d') . '.csv"');
        header('Cache-Control: no-store');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF"); // so spreadsheet apps read the accents right
        fputcsv($out, ['Order', 'Date', 'Status', 'Sent', 'Tracking', 'Name', 'Email', 'Phone', 'Address', 'Postcode', 'City', 'State', 'Country',
            'Items', 'Subtotal', 'Delivery', 'Discount', 'Code', 'Total', 'Paid', 'Currency', 'Payment', 'Source', 'Campaign', 'Notes'], ',', '"', '');
        $tz = new \DateTimeZone($store['timezone'] ?: 'UTC');
        $cur = $store['currency'];
        $m = fn($v) => \Venturi\Money::major((int) $v, $cur);
        $rows = Db::pdo()->prepare("SELECT o.*, (SELECT GROUP_CONCAT(CONCAT(qty, ' x ', name) ORDER BY id SEPARATOR '; ') FROM order_items WHERE order_id = o.id) items
            FROM orders o WHERE $where ORDER BY o.id DESC");
        $rows->execute($params);
        while ($o = $rows->fetch(\PDO::FETCH_ASSOC)) {
            $a = json_col($o['address']);
            $t = O::sourceNames(json_col($o['attribution']));
            $line = [$o['number'], (new \DateTimeImmutable($o['created_at'], new \DateTimeZone('UTC')))->setTimezone($tz)->format('Y-m-d H:i'),
                O::STATUSES[$o['status']][0] ?? $o['status'], $o['fulfillment'] === 'fulfilled' ? 'Yes' : 'No', $o['tracking'],
                $o['name'], $o['email'], $o['phone'], trim(($a['line1'] ?? '') . ' ' . ($a['line2'] ?? '')), $a['postcode'] ?? '', $a['city'] ?? '', $a['state'] ?? '',
                $a['country'] ?? '', $o['items'], $m($o['subtotal_minor']), $m($o['shipping_minor']), $m($o['discount_minor']), $o['coupon'],
                $m($o['total_minor']), $m($o['paid_minor']), $o['currency'], $o['payment_method'], $t['utm_source'] ?? '', $t['utm_campaign'] ?? '', (string) $o['notes']];
            // A cell starting with = + - @ would run as a formula in a spreadsheet: keep it text.
            fputcsv($out, array_map(fn($v) => preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'" . $v : (string) $v, $line), ',', '"', '');
        }
        fclose($out);
        exit;
    }

    public function show(string $id): void
    {
        $store = current_store();
        $o = self::find((int) $id);
        $payments = Db::all('SELECT * FROM payments WHERE order_id = ? ORDER BY id', [$o['id']]);
        $customer = $o['customer_id'] ? Db::one('SELECT * FROM customers WHERE id = ?', [$o['customer_id']]) : null;
        $flow = $o['flow_id'] ? Db::one('SELECT id, name FROM flows WHERE id = ?', [$o['flow_id']]) : null;
        $log = Db::all("SELECT a.*, u.name user_name FROM activity a LEFT JOIN users u ON u.id = a.user_id WHERE a.subject = ? ORDER BY a.id", ['order:' . $o['id']]);
        $g = Packages::gateway($o['payment_method']);
        $wa = Countries::intl((string) $o['phone'], (string) ($o['address']['country'] ?? $store['country']));
        studio_page('studio/orders/show', ['title' => 'Order #' . $o['number'], 'nav' => 'orders', 'store' => $store, 'o' => $o, 'payments' => $payments,
            'customer' => $customer, 'flow' => $flow, 'log' => $log, 'canRefund' => $g && !$g->isOffline() && $g->can('refund'), 'wa' => $wa,
            'history' => O::history((string) $o['phone'], (int) $o['id']), 'asksToConfirm' => self::asksToConfirm(),
            'others' => $customer ? Db::all('SELECT id, number, status, total_minor, created_at FROM orders WHERE customer_id = ? AND id <> ? ORDER BY id DESC LIMIT 5', [$customer['id'], $o['id']]) : []]);
    }

    /** The money came in (cash collected, transfer seen). */
    public function markPaid(string $id): void
    {
        $o = self::find((int) $id);
        if (!in_array($o['status'], ['awaiting', 'pending', 'failed', 'abandoned'], true)) {
            self::back($o, 'error', 'This order is already ' . strtolower(O::STATUSES[$o['status']][0]) . '.');
        }
        O::markPaidByHand($o);
        Core::activity('order.paid', 'order:' . $o['id'], ['by' => 'hand']);
        self::back($o, 'ok', 'Marked paid. The buyer gets their receipt' . ($o['email'] !== '' ? ' by email.' : '.'));
    }

    /** The buyer confirmed a cash-on-delivery order (on the phone, in a chat). */
    public function confirmed(string $id): void
    {
        $o = self::find((int) $id);
        if (!O::needsConfirming($o)) {
            self::back($o, 'error', 'Only cash-on-delivery orders that aren\'t sent or confirmed yet can be marked confirmed.');
        }
        O::confirm($o, (string) (user()['name'] ?? 'Studio'));
        Core::activity('order.confirmed', 'order:' . $o['id']);
        self::back($o, 'ok', 'Marked confirmed. It\'s ready to send.');
    }

    /** The parcel came back: the buyer didn't take it or pay. Its items go back in stock. */
    public function returned(string $id): void
    {
        $o = self::find((int) $id);
        if ($o['status'] !== 'awaiting' || (int) $o['paid_minor'] > 0) {
            self::back($o, 'error', 'Only orders to be paid on delivery, with nothing paid yet, can be marked returned. For a paid order, refund it.');
        }
        O::setStatus($o, 'returned');
        if ($o['customer_id']) {
            Db::run('UPDATE customers SET total_minor = GREATEST(total_minor - ?, 0), orders_count = GREATEST(orders_count - 1, 0) WHERE id = ?', [(int) $o['total_minor'], $o['customer_id']]);
        }
        Core::activity('order.returned', 'order:' . $o['id']);
        self::back($o, 'ok', 'Marked returned. Its items are back in stock, and new orders from this number will show a warning.');
    }

    /** Sent to the buyer, with an optional tracking number. */
    public function fulfil(string $id): void
    {
        $o = self::find((int) $id);
        $undo = input_bool('undo');
        $error = O::markSent($o, !$undo, (string) input('tracking'));
        self::back($o, $error ? 'error' : 'ok', $error ?? ($undo ? 'Marked not sent.' : 'Marked sent.'));
    }

    public function cancel(string $id): void
    {
        $o = self::find((int) $id);
        if ((int) $o['paid_minor'] > 0 && !in_array($o['status'], ['refunded'], true)) {
            self::back($o, 'error', 'This order has money paid on it: refund it instead.');
        }
        if (in_array($o['status'], ['cancelled', 'refunded'], true)) {
            self::back($o, 'error', 'This order is already ' . strtolower(O::STATUSES[$o['status']][0]) . '.');
        }
        O::cancel($o);
        Core::activity('order.cancelled', 'order:' . $o['id']);
        self::back($o, 'ok', in_array($o['status'], O::SOLD, true) ? 'Order cancelled. Its items are back in stock.' : 'Order cancelled.');
    }

    public function refund(string $id): void
    {
        $o = self::find((int) $id);
        if ((int) $o['paid_minor'] <= 0 || $o['status'] === 'refunded') {
            self::back($o, 'error', 'There is nothing paid on this order to refund.');
        }
        $err = O::refund($o);
        if ($err !== null) {
            self::back($o, 'error', $err);
        }
        Core::activity('order.refunded', 'order:' . $o['id'], ['amount' => (int) $o['paid_minor']]);
        self::back($o, 'ok', 'Refunded ' . money($o['paid_minor'], $o['currency']) . '.');
    }

    /** The private note on an order (only the team sees it). */
    public function note(string $id): void
    {
        $o = self::find((int) $id);
        $note = mb_substr(trim((string) input('notes')), 0, 5000);
        Db::update('orders', ['notes' => $note !== '' ? $note : null, 'updated_at' => now()], 'id = ?', [$o['id']]);
        if (wants_json()) {
            json_out(['message' => 'Note saved.']);
        }
        self::back($o, 'ok', 'Note saved.');
    }

    /** Send the buyer's receipt again (they lost it, or the address was fixed). */
    public function resend(string $id): void
    {
        $o = self::find((int) $id);
        $email = strtolower(trim((string) input('email', $o['email'])));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            self::back($o, 'error', 'That email address doesn\'t look right.');
        }
        if ($email !== $o['email']) {
            Db::update('orders', ['email' => $email, 'updated_at' => now()], 'id = ?', [$o['id']]);
            $o['email'] = $email;
        }
        O::emailReceipt($o, Publisher::loadStore((int) $o['store_id']));
        Core::activity('order.receipt', 'order:' . $o['id'], ['to' => $email]);
        self::back($o, 'ok', 'Receipt sent to ' . $email . '.');
    }

    // ---- Helpers -------------------------------------------------------------------------------

    /** [SQL where, params, view, search] for the list and the CSV. */
    private static function filter(array $store): array
    {
        $view = (string) input('view', 'all');
        if (!isset(self::VIEWS[$view])) {
            $view = 'all';
        }
        $q = trim((string) input('q'));
        $where = 'o.store_id = ? AND ' . self::VIEWS[$view][1];
        $params = [$store['id']];
        if ($q !== '') {
            $num = ltrim($q, '#');
            if (ctype_digit($num)) {
                $where .= ' AND (o.number = ? OR o.phone LIKE ?)';
                $params[] = (int) $num;
                $params[] = '%' . $num . '%';
            } else {
                $like = '%' . addcslashes($q, '%_\\') . '%';
                $where .= ' AND (o.name LIKE ? OR o.email LIKE ? OR o.phone LIKE ? OR o.tracking LIKE ? OR o.coupon LIKE ?)';
                array_push($params, $like, $like, $like, $like, $like);
            }
        }
        $flow = input_int('flow');
        if ($flow > 0) {
            $where .= ' AND o.flow_id = ?';
            $params[] = $flow;
        }
        return [$where, $params, $view, $q];
    }

    private static function find(int $id): array
    {
        $o = $id > 0 ? Db::one('SELECT * FROM orders WHERE id = ? AND store_id = ?', [$id, store_id()]) : null;
        if (!$o) {
            abort(404, 'Order not found', 'It may belong to another store: switch stores at the top left.');
        }
        return O::view($o);
    }

    private static function back(array $o, string $type, string $message): never
    {
        if (wants_json()) {
            json_out(['message' => $message], $type === 'ok' ? 200 : 422);
        }
        flash($type, $message);
        redirect(studio_url('orders/' . $o['id']));
    }

    /** True when Payments › Cash on delivery asks buyers to confirm before their order is sent. */
    private static function asksToConfirm(): bool
    {
        $cod = Packages::on('cod') ? Packages::gateway('cod') : null;
        return $cod && method_exists($cod, 'asksToConfirm') && $cod->asksToConfirm();
    }
}
