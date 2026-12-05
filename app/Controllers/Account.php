<?php
// Buyers' own pages: signing in by email link, "Your account" (subscriptions, members-only pages,
// orders and downloads) and the private page of one subscription (pay now, cancel, resume).

declare(strict_types=1);

namespace Venturi\Controllers;

use Venturi\Db;
use Venturi\Members;
use Venturi\Orders;
use Venturi\Publisher;
use Venturi\Subscriptions;
use Venturi\Throttle;

final class Account
{
    /** "Your account" when signed in, else the form that emails a sign-in link. */
    public function show(): void
    {
        $store = self::store();
        $c = Members::current((int) $store['id']);
        $next = Members::safeNext((string) ($_GET['next'] ?? ''));
        if ($c && $next !== '') {
            self::go($next);
        }
        self::headers();
        if (!$c) {
            echo render('page/account', ['store' => $store, 'mode' => 'signin', 'next' => $next, 'sent' => isset($_GET['sent']), 'error' => (string) ($_GET['e'] ?? ''),
                'action' => Members::accountUrl($store, $next)]);
            exit;
        }
        $subs = Db::all('SELECT * FROM subscriptions WHERE customer_id = ? ORDER BY FIELD(status, \'past_due\', \'trial\', \'active\', \'completed\', \'cancelled\', \'ended\'), id DESC', [$c['id']]);
        $orders = [];
        foreach (Db::all("SELECT * FROM orders WHERE customer_id = ? AND status IN ('awaiting', 'paid', 'fulfilled', 'refunded', 'returned') ORDER BY id DESC LIMIT 50", [$c['id']]) as $o) {
            $orders[] = Orders::view($o);
        }
        echo render('page/account', ['store' => $store, 'mode' => 'account', 'customer' => $c, 'subs' => $subs, 'orders' => $orders, 'pages' => Members::pages($c, $store),
            'out' => site_path('_v/account/out') . '?s=' . (int) $store['id']]);
        exit;
    }

    /** Email a sign-in link. The answer is the same whether or not the email bought here. */
    public function sendLink(): void
    {
        self::sameSite();
        $store = self::store();
        $next = Members::safeNext((string) ($_GET['next'] ?? $_POST['next'] ?? ''));
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $back = Members::accountUrl($store, $next);
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            self::go($back . '&e=email');
        }
        if (Throttle::check('member-link:' . client_ip(), 8, 900) || Throttle::check('member-link:' . hash('sha256', $email), 4, 900)) {
            self::go($back . '&e=busy');
        }
        Members::sendLink($store, $email, $next);
        self::go($back . '&sent=1');
    }

    /** A sign-in link from the email: a button, so link checkers in mail apps don't use it up. */
    public function linkPage(string $token): void
    {
        $store = self::store();
        self::headers();
        $next = Members::safeNext((string) ($_GET['next'] ?? ''));
        echo render('page/account', ['store' => $store, 'mode' => Members::linkGood($token) ? 'link' : 'expired', 'next' => $next,
            'action' => site_path('_v/account/in/' . $token) . '?s=' . (int) $store['id'] . ($next !== '' ? '&next=' . rawurlencode($next) : ''),
            'again' => Members::accountUrl($store, $next)]);
        exit;
    }

    public function signIn(string $token): void
    {
        self::sameSite();
        if (Throttle::check('member-in:' . client_ip(), 20, 900)) {
            abort(429);
        }
        $c = Members::redeem($token);
        if (!$c) {
            $this->linkPage($token);
        }
        Members::signIn($c);
        $store = Publisher::loadStore((int) $c['store_id']);
        $next = Members::safeNext((string) ($_GET['next'] ?? ''));
        self::go($next !== '' ? $next : Members::accountUrl($store));
    }

    public function signOut(): void
    {
        self::sameSite();
        $store = self::store();
        Members::signOut();
        self::go(Members::accountUrl($store));
    }

    /** The private page of one subscription, from its emails and receipts. Opening it signs the buyer in. */
    public function subscription(string $token): void
    {
        [$s, $store] = self::sub($token);
        $c = Db::one('SELECT * FROM customers WHERE id = ?', [$s['customer_id']]);
        if ($c && !Members::current((int) $store['id'])) {
            Members::signIn($c);
        }
        self::headers();
        $renewal = $s['renewal_order_id'] ? Orders::find((int) $s['renewal_order_id']) : null;
        $set = Subscriptions::settings($store);
        $payments = Db::all("SELECT id, number, status, total_minor, currency, paid_at, created_at FROM orders WHERE (id = ? OR subscription_id = ?) AND status IN ('awaiting', 'paid', 'fulfilled', 'refunded') ORDER BY id DESC LIMIT 36",
            [$s['order_id'], $s['id']]);
        echo render('page/subscription', ['store' => $store, 's' => $s, 'action' => site_path('_v/subscription/' . $s['token']),
            'pay' => $renewal && in_array($renewal['status'], Orders::UNFINISHED, true) ? Orders::finishUrl($renewal, $store) : '',
            'canCancel' => $set['buyer_cancel'] && (int) $s['payments_total'] === 0 && in_array($s['status'], Subscriptions::LIVE, true) && !$s['cancel_at'],
            'card' => Subscriptions::card($s), 'amount' => Subscriptions::nextAmount($s, $store), 'grace' => $set['grace'], 'payments' => $payments,
            'done' => (string) ($_GET['done'] ?? ''), 'account' => Members::accountUrl($store)]);
        exit;
    }

    /** Cancel (at the end of what's paid for) or resume, from the subscription page. */
    public function subscriptionAction(string $token): void
    {
        self::sameSite();
        [$s, $store] = self::sub($token);
        $here = site_path('_v/subscription/' . $s['token']);
        $what = (string) ($_POST['do'] ?? '');
        if ($what === 'cancel' && Subscriptions::settings($store)['buyer_cancel'] && (int) $s['payments_total'] === 0) {
            Subscriptions::cancel($s, true, 'buyer');
            self::go($here . '?done=cancelled');
        }
        if ($what === 'resume' && Subscriptions::resume($s)) {
            self::go($here . '?done=resumed');
        }
        if ($what === 'pay') {
            $o = in_array($s['status'], Subscriptions::LIVE, true) ? Subscriptions::renewalOrder($s, $store) : null;
            if ($o && in_array($o['status'], Orders::UNFINISHED, true)) {
                self::go(Orders::finishUrl($o, $store));
            }
        }
        self::go($here);
    }

    // ---- Pieces ----------------------------------------------------------------------------------

    /** The store a page is for: ?s=, else the one this address belongs to. */
    private static function store(): array
    {
        $id = (int) ($_GET['s'] ?? $_POST['s'] ?? 0);
        $store = $id > 0 ? Publisher::loadStore($id) : null;
        if (!$store || !empty($store['deleted_at'])) {
            $store = Pages::resolve('/')[0];
        }
        if (!$store) {
            abort(404);
        }
        return $store;
    }

    private static function sub(string $token): array
    {
        $s = Subscriptions::byToken($token);
        $store = $s ? Publisher::loadStore((int) $s['store_id']) : null;
        if (!$s || !$store) {
            abort(404);
        }
        return [$s, $store];
    }

    private static function headers(): void
    {
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-store, private');
        header('Referrer-Policy: no-referrer');
        header('X-Robots-Tag: noindex');
    }

    /** Buttons on these pages only work from this site (another site can't press them for a buyer). */
    private static function sameSite(): void
    {
        $from = (string) ($_SERVER['HTTP_ORIGIN'] ?? '') ?: (string) ($_SERVER['HTTP_REFERER'] ?? '');
        if ($from === '' || $from === 'null') {
            return;
        }
        if (strtolower((string) parse_url($from, PHP_URL_HOST)) !== (string) preg_replace('/:\d+$/', '', host())) {
            abort(403);
        }
    }

    private static function go(string $path): never
    {
        header('Location: ' . $path, true, 303);
        header('Cache-Control: no-store');
        exit;
    }
}
