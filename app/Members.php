<?php
// Buyers' own side: they sign in with a link emailed to the address they bought with (no password
// to make or forget), see what they bought, manage their subscriptions and open members-only pages.
//
// A sign-in link works once, for 30 minutes; only its hash is kept. Opening it shows a button
// (link checkers in mail apps open links too, and mustn't use it up). Signed in, the browser keeps
// a cookie signed with the site's key for 30 days: customer, store, until when.

declare(strict_types=1);

namespace Venturi;

final class Members
{
    public const COOKIE = '_vm';
    public const DAYS = 30;
    public const LINK_MINUTES = 30;

    // ---- Signing in ------------------------------------------------------------------------------

    /**
     * Email a sign-in link when $email is a buyer of this store. The page says "check your email"
     * either way, so nobody learns who bought. $next: a path on this site to go to once signed in.
     */
    public static function sendLink(array $store, string $email, string $next = ''): bool
    {
        $email = strtolower(trim($email));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return false;
        }
        $c = Db::one('SELECT * FROM customers WHERE store_id = ? AND email = ?', [$store['id'], $email]);
        if (!$c) {
            return false;
        }
        $token = Orders::token();
        Db::update('customers', ['login_hash' => Crypto::hash($token, 'member-login'), 'login_until' => gmdate('Y-m-d H:i:s', time() + self::LINK_MINUTES * 60)], 'id = ?', [$c['id']]);
        $next = self::safeNext($next);
        $url = Publisher::origin($store, true) . site_path('_v/account/in/' . $token) . ($next !== '' ? '?next=' . rawurlencode($next) : '');
        $vars = ['name' => (string) $c['name'], 'store' => $store['name']];
        $title = Words::get($store, 'email.login.subject', $vars);
        $body = '<p style="margin:0 0 22px;">' . e(Words::get($store, 'email.login.text', $vars)) . '</p>' . Mailer::button($store, Words::get($store, 'email.login.button', $vars), $url)
            . '<p style="margin:0;color:#55585f;">' . e(Words::get($store, 'email.login.ignore', $vars)) . '</p>';
        Mailer::queue($email, $title, Mailer::layout($store, $title, $body), ['name' => $store['name'], 'reply_to' => $store['email']]);
        return true;
    }

    /** The buyer a sign-in link names, used up now; null when it's wrong, used or over 30 minutes old. */
    public static function redeem(string $token): ?array
    {
        if (!preg_match('/^[A-Za-z0-9_-]{43}$/', $token)) {
            return null;
        }
        $hash = Crypto::hash($token, 'member-login');
        $c = Db::one('SELECT * FROM customers WHERE login_hash = ? AND login_until > ?', [$hash, now()]);
        if (!$c || Db::run('UPDATE customers SET login_hash = NULL, login_until = NULL WHERE id = ? AND login_hash = ?', [$c['id'], $hash])->rowCount() !== 1) {
            return null;
        }
        return $c;
    }

    /** True while a sign-in link is still good (to show its button, without using it up). */
    public static function linkGood(string $token): bool
    {
        return preg_match('/^[A-Za-z0-9_-]{43}$/', $token)
            && Db::value('SELECT id FROM customers WHERE login_hash = ? AND login_until > ?', [Crypto::hash($token, 'member-login'), now()]);
    }

    /** Keep the buyer signed in on this browser. */
    public static function signIn(array $customer): void
    {
        $until = time() + self::DAYS * 86400;
        $payload = (int) $customer['id'] . '.' . (int) $customer['store_id'] . '.' . $until;
        $value = $payload . '.' . substr(Crypto::hash($payload, 'member'), 0, 32);
        $_COOKIE[self::COOKIE] = $value;
        if (!headers_sent()) {
            setcookie(self::COOKIE, $value, ['expires' => $until, 'path' => base_path() . '/', 'secure' => is_https(), 'httponly' => true, 'samesite' => 'Lax']);
        }
    }

    public static function signOut(): void
    {
        unset($_COOKIE[self::COOKIE]);
        if (!headers_sent()) {
            setcookie(self::COOKIE, '', ['expires' => time() - 3600, 'path' => base_path() . '/', 'secure' => is_https(), 'httponly' => true, 'samesite' => 'Lax']);
        }
    }

    /** The buyer signed in on this browser (in $storeId), or null. */
    public static function current(int $storeId): ?array
    {
        $id = self::read((string) ($_COOKIE[self::COOKIE] ?? ''));
        if (!$id || $id[1] !== $storeId) {
            return null;
        }
        return Db::one('SELECT * FROM customers WHERE id = ? AND store_id = ?', [$id[0], $storeId]) ?: null;
    }

    /** [customer id, store id] from a cookie value, or null when it's forged or old. */
    public static function read(string $value): ?array
    {
        if (!preg_match('/^(\d+)\.(\d+)\.(\d+)\.([a-f0-9]{32})$/', $value, $m)) {
            return null;
        }
        $payload = $m[1] . '.' . $m[2] . '.' . $m[3];
        if (!hash_equals(substr(Crypto::hash($payload, 'member'), 0, 32), $m[4]) || (int) $m[3] < time()) {
            return null;
        }
        return [(int) $m[1], (int) $m[2]];
    }

    /** A path on this site to go to after signing in, or '' (never another site). */
    public static function safeNext(string $next): string
    {
        return preg_match('#^/(?!/)[\w\-./?=&%]*$#', $next) && !str_contains($next, '\\') ? mb_substr($next, 0, 300) : '';
    }

    /** The sign-in page of a store (?s= says which store, for sites with several). */
    public static function accountUrl(array $store, string $next = ''): string
    {
        $next = self::safeNext($next);
        return site_path('_v/account') . '?s=' . (int) $store['id'] . ($next !== '' ? '&next=' . rawurlencode($next) : '');
    }

    // ---- What a buyer may open --------------------------------------------------------------------

    /**
     * Whether a buyer may open a page for buyers of $productIds: a subscription to one that's running
     * (or a paid-off plan), or a paid order of one bought outright. With $dripDays, it opens that many
     * days after they first got it. ['ok' => bool, 'since' => ?int, 'opens' => ?int (timestamps)].
     */
    public static function access(int $customerId, array $productIds, int $dripDays = 0): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $productIds))));
        if (!$ids || $customerId < 1) {
            return ['ok' => false, 'since' => null, 'opens' => null];
        }
        $in = implode(',', array_fill(0, count($ids), '?'));
        $sub = Db::value("SELECT MIN(started_at) FROM subscriptions WHERE customer_id = ? AND product_id IN ($in) AND status IN ('trial', 'active', 'past_due', 'completed')", array_merge([$customerId], $ids));
        // Bought outright: a paid order, not a renewal, whose item didn't start a subscription.
        $once = Db::value("SELECT MIN(COALESCE(o.paid_at, o.created_at)) FROM order_items i JOIN orders o ON o.id = i.order_id
            WHERE o.customer_id = ? AND i.product_id IN ($in) AND o.status IN ('paid', 'fulfilled') AND o.subscription_id IS NULL
            AND NOT EXISTS (SELECT 1 FROM subscriptions s WHERE s.order_item_id = i.id)", array_merge([$customerId], $ids));
        $times = array_filter([$sub ? strtotime($sub . ' UTC') : null, $once ? strtotime($once . ' UTC') : null]);
        if (!$times) {
            return ['ok' => false, 'since' => null, 'opens' => null];
        }
        $since = min($times);
        $opens = $since + max(0, $dripDays) * 86400;
        return ['ok' => time() >= $opens, 'since' => $since, 'opens' => $opens];
    }

    /** A step's members-only settings: ['products' => ids (none: open to everyone), 'drip' => days]. */
    public static function rule(array $step): array
    {
        $s = json_col($step['settings'] ?? null);
        return ['products' => array_values(array_filter(array_map('intval', (array) ($s['members'] ?? [])))), 'drip' => max(0, min(3650, (int) ($s['drip_days'] ?? 0)))];
    }

    public static function isMembersPage(array $step): bool
    {
        return in_array($step['kind'] ?? '', self::KINDS, true) && self::rule($step)['products'] !== [];
    }

    /** The kinds of page that can be for members only. */
    public const KINDS = ['page', 'sales', 'landing'];

    /** The members-only pages of a store a buyer can open now, or that open later: [['name', 'url', 'opens' => ?int]]. */
    public static function pages(array $customer, array $store): array
    {
        $out = [];
        $steps = Db::all("SELECT s.* FROM steps s JOIN flows f ON f.id = s.flow_id WHERE s.store_id = ? AND s.deleted_at IS NULL AND f.deleted_at IS NULL AND f.status = 'live'
            AND s.kind IN ('page', 'sales', 'landing') AND s.settings LIKE '%\"members\"%' ORDER BY f.id, s.position", [$store['id']]);
        foreach ($steps as $st) {
            $r = self::rule($st);
            if (!$r['products']) {
                continue;
            }
            $a = self::access((int) $customer['id'], $r['products'], $r['drip']);
            if ($a['since'] !== null) {
                $out[] = ['name' => (string) $st['name'], 'url' => Publisher::path($store, $st['slug']), 'opens' => $a['ok'] ? null : $a['opens']];
            }
        }
        return $out;
    }
}
