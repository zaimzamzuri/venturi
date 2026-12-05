<?php
// Studio accounts. Roles: owner (everything, including code packages and the team), admin
// (everything but the team and code uploads), staff (orders and contacts only).
// A session remembers the account and a stamp of its password and two-step sign-in: changing either
// signs out every other session. With two-step sign-in on, the password alone signs in nobody: the
// session waits (10 minutes at most) for a code from the authenticator app.

declare(strict_types=1);

namespace Venturi;

final class Auth
{
    private static array|null|false $user = false;

    public const ROLES = ['owner' => 'Owner', 'admin' => 'Admin', 'staff' => 'Staff'];

    public static function user(): ?array
    {
        if (self::$user !== false) {
            return self::$user;
        }
        self::$user = null;
        if (!INSTALLED || !isset($_COOKIE['vtsid'])) {
            return null;
        }
        session_start_once();
        $id = (int) ($_SESSION['uid'] ?? 0);
        if ($id) {
            $u = Db::one('SELECT * FROM users WHERE id = ? AND disabled_at IS NULL', [$id]);
            if ($u && hash_equals(self::stamp($u), (string) ($_SESSION['stamp'] ?? ''))) {
                self::$user = $u;
                // The public demo: the demo account is signed in only while the visitor's demo store runs.
                if (Demo::on() && Demo::isDemoUser($u) && !Demo::alive((int) ($_SESSION['demo_store'] ?? 0))) {
                    self::$user = null;
                    unset($_SESSION['uid']);
                    $_SESSION['demo_over'] = 1;
                }
            }
        }
        return self::$user;
    }

    /** Check an email and password. Returns the account, or null. Tries are limited per address and IP. */
    public static function attempt(string $email, string $password): ?array
    {
        $email = strtolower(trim($email));
        $keys = ['login:ip:' . client_ip(), 'login:em:' . sha1($email)];
        foreach ($keys as $k) {
            if (Throttle::tooMany($k, 10, 900)) {
                abort(429);
            }
        }
        $u = Db::one('SELECT * FROM users WHERE email = ? AND disabled_at IS NULL', [$email]);
        // Hash anyway when there's no account, so the time taken doesn't reveal which emails exist.
        $ok = password_verify($password, $u['password'] ?? '$2y$12$abcdefghijklmnopqrstuuJ0Lr3W6oX5O7b1yqJbFZg4wq0cA0d8e');
        if (!$u || !$ok) {
            foreach ($keys as $k) {
                Throttle::hit($k, 900);
            }
            return null;
        }
        if (password_needs_rehash($u['password'], PASSWORD_DEFAULT)) {
            Db::update('users', ['password' => password_hash($password, PASSWORD_DEFAULT)], 'id = ?', [$u['id']]);
            $u = Db::one('SELECT * FROM users WHERE id = ?', [$u['id']]);
        }
        Throttle::clear($keys[1]);
        return $u;
    }

    public static function login(array $u): void
    {
        session_start_once();
        session_regenerate_id(true);
        unset($_SESSION['two_step']);
        $_SESSION['uid'] = (int) $u['id'];
        $_SESSION['stamp'] = self::stamp($u);
        $_SESSION['_csrf'] = token(32);
        Db::update('users', ['last_login_at' => now()], 'id = ?', [$u['id']]);
        self::$user = $u;
    }

    /** The password was right and two-step sign-in is on: wait for the code (TwoStep), signed in to nothing yet. */
    public static function awaitCode(array $u): void
    {
        session_start_once();
        session_regenerate_id(true);
        unset($_SESSION['uid'], $_SESSION['stamp']);
        $_SESSION['two_step'] = ['uid' => (int) $u['id'], 'stamp' => self::stamp($u), 'until' => time() + 600];
        self::$user = null;
    }

    /** The account a sign-in is waiting on a code for, or null (none, too late, or it changed meanwhile). */
    public static function awaiting(): ?array
    {
        if (!INSTALLED || !isset($_COOKIE['vtsid'])) {
            return null;
        }
        session_start_once();
        $w = $_SESSION['two_step'] ?? null;
        if (!is_array($w) || (int) ($w['until'] ?? 0) < time()) {
            return null;
        }
        $u = Db::one('SELECT * FROM users WHERE id = ? AND disabled_at IS NULL', [(int) $w['uid']]);
        return $u && hash_equals(self::stamp($u), (string) $w['stamp']) ? $u : null;
    }

    public static function logout(): void
    {
        session_start_once();
        $_SESSION = [];
        session_regenerate_id(true);
        self::$user = null;
    }

    /** Owner > admin > staff. can('admin') is true for owners and admins. */
    public static function can(string $role): bool
    {
        $u = self::user();
        if (!$u) {
            return false;
        }
        $rank = ['staff' => 1, 'admin' => 2, 'owner' => 3];
        return ($rank[$u['role']] ?? 0) >= ($rank[$role] ?? 99);
    }

    private static function stamp(array $u): string
    {
        // Two-step sign-in turned on or off changes the stamp (and only then: sessions from before it existed stay signed in).
        $twoStep = !empty($u['totp_enabled_at']) ? '|2s:' . $u['totp_enabled_at'] : '';
        return substr(hash_hmac('sha256', (string) $u['password'] . $twoStep, (string) APP_KEY), 0, 32);
    }
}
