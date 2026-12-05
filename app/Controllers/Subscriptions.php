<?php
// Studio > Subscriptions: what comes in every month, who's late, who left, and each subscription
// with its payments and the buttons a support person needs (cancel, keep, charge now, free days).

declare(strict_types=1);

namespace Venturi\Controllers;

use Venturi\Auth;
use Venturi\Core;
use Venturi\Db;
use Venturi\Subscriptions as Subs;

final class Subscriptions
{
    private const PER_PAGE = 50;

    public const FILTERS = ['live' => 'Running', 'late' => 'Payment late', 'trial' => 'Free days', 'cancelling' => 'Cancelling', 'ended' => 'Ended', 'all' => 'All'];

    public function index(): void
    {
        $store = current_store();
        $show = isset(self::FILTERS[(string) input('show')]) ? (string) input('show') : 'live';
        $q = trim((string) input('q'));
        $where = 's.store_id = ?';
        $params = [$store['id']];
        $where .= match ($show) {
            'live' => " AND s.status IN ('trial', 'active', 'past_due')",
            'late' => " AND s.status = 'past_due'",
            'trial' => " AND s.status = 'trial'",
            'cancelling' => " AND s.status IN ('trial', 'active', 'past_due') AND s.cancel_at IS NOT NULL",
            'ended' => " AND s.status IN ('completed', 'cancelled', 'ended')",
            default => '',
        };
        if ($q !== '') {
            $where .= ' AND (s.name LIKE ? OR c.name LIKE ? OR c.email LIKE ? OR c.phone LIKE ?)';
            $like = '%' . addcslashes($q, '%_\\') . '%';
            array_push($params, $like, $like, $like, $like);
        }
        $page = max(1, input_int('page', 1));
        $total = (int) Db::value("SELECT COUNT(*) FROM subscriptions s JOIN customers c ON c.id = s.customer_id WHERE $where", $params);
        $rows = Db::all("SELECT s.*, c.name buyer, c.email FROM subscriptions s JOIN customers c ON c.id = s.customer_id WHERE $where
            ORDER BY FIELD(s.status, 'past_due', 'trial', 'active', 'completed', 'cancelled', 'ended'), s.period_end, s.id DESC LIMIT " . self::PER_PAGE . ' OFFSET ' . (($page - 1) * self::PER_PAGE), $params);
        $counts = [];
        foreach (array_keys(self::FILTERS) as $k) {
            $counts[$k] = 0;
        }
        foreach (Db::all('SELECT status, cancel_at IS NOT NULL cancelling, COUNT(*) n FROM subscriptions WHERE store_id = ? GROUP BY status, cancelling', [$store['id']]) as $r) {
            $n = (int) $r['n'];
            $counts['all'] += $n;
            $live = in_array($r['status'], Subs::LIVE, true);
            $counts['live'] += $live ? $n : 0;
            $counts['late'] += $r['status'] === 'past_due' ? $n : 0;
            $counts['trial'] += $r['status'] === 'trial' ? $n : 0;
            $counts['cancelling'] += $live && (int) $r['cancelling'] ? $n : 0;
            $counts['ended'] += $live ? 0 : $n;
        }
        studio_page('studio/subscriptions/index', ['title' => 'Subscriptions', 'nav' => 'subscriptions', 'store' => $store, 'rows' => $rows, 'show' => $show, 'q' => $q,
            'counts' => $counts, 'stats' => Subs::stats((int) $store['id']), 'total' => $total, 'page' => $page, 'pages' => max(1, (int) ceil($total / self::PER_PAGE)),
            'hasRepeat' => (bool) Db::value("SELECT id FROM products WHERE store_id = ? AND billing = 'repeat' AND deleted_at IS NULL LIMIT 1", [$store['id']])]);
    }

    public function show(string $id): void
    {
        $store = current_store();
        $s = self::find((int) $id, (int) $store['id']);
        $c = Db::one('SELECT * FROM customers WHERE id = ?', [$s['customer_id']]);
        $orders = Db::all('SELECT id, number, status, total_minor, currency, payment_method, created_at, paid_at FROM orders WHERE id = ? OR subscription_id = ? ORDER BY id DESC LIMIT 100', [$s['order_id'], $s['id']]);
        studio_page('studio/subscriptions/show', ['title' => $s['name'], 'nav' => 'subscriptions', 'store' => $store, 's' => $s, 'c' => $c, 'orders' => $orders,
            'card' => Subs::card($s), 'next' => Subs::nextAmount($s, $store), 'set' => Subs::settings($store), 'link' => Subs::manageUrl($s, $store)]);
    }

    /** The buttons: cancel (now, or at the end of what's paid for), keep it, ask for the payment now, free days. */
    public function act(string $id): void
    {
        $store = current_store();
        $s = self::find((int) $id, (int) $store['id']);
        $by = (string) (Auth::user()['name'] ?? 'Team');
        $back = 'studio/subscriptions/' . $s['id'];
        switch ((string) input('do')) {
            case 'cancel_end':
            case 'cancel_now':
                $ok = Subs::cancel($s, input('do') === 'cancel_end', $by);
                flash($ok ? 'ok' : 'error', $ok ? (input('do') === 'cancel_end' ? 'Cancelled for the end of what\'s paid for. No more payments are taken.' : 'Cancelled. It has ended.') : 'It isn\'t running any more.');
                Core::activity('subscription.cancelled', $s['name'] . ' (' . $s['id'] . ')');
                break;
            case 'resume':
                $ok = Subs::resume($s);
                flash($ok ? 'ok' : 'error', $ok ? 'It goes on as before.' : 'There\'s no cancel to undo.');
                break;
            case 'collect':
                flash('ok', Subs::collect($s));
                break;
            case 'extend':
                $days = input_int('days');
                $ok = Subs::extend($s, $days);
                flash($ok ? 'ok' : 'error', $ok ? 'Added ' . $days . ' free ' . ($days === 1 ? 'day' : 'days') . '. The next payment moves with them.' : 'Give 1 to 3650 days, for one that\'s running.');
                break;
        }
        redirect($back);
    }

    private static function find(int $id, int $storeId): array
    {
        $s = Db::one('SELECT * FROM subscriptions WHERE id = ? AND store_id = ?', [$id, $storeId]);
        if (!$s) {
            abort(404, 'Subscription not found');
        }
        return $s;
    }
}
