<?php
// Signing in and out of the Studio.

declare(strict_types=1);

namespace Venturi\Controllers;

use Venturi\Auth;
use Venturi\Demo;
use Venturi\Throttle;
use Venturi\TwoStep;

final class Session
{
    public function form(): void
    {
        if (Auth::user()) {
            redirect('studio');
        }
        echo render('layout/gate', ['title' => Demo::on() ? 'Try Venturi Studio' : 'Sign in · Venturi', 'content' => render('studio/login', ['error' => null])]);
    }

    /** The public demo: "Open my demo store" makes the visitor a store of their own and signs them in. */
    public function demo(): void
    {
        if (!Demo::on()) {
            abort(404);
        }
        try {
            Demo::start();
        } catch (\RuntimeException $e) {
            flash('error', $e->getMessage());
            redirect('studio/login');
        }
        flash('ok', 'Your demo store is ready. It\'s yours alone for the next ' . Demo::minutes() . ' minutes: change anything.');
        redirect('studio');
    }

    public function login(): void
    {
        $u = Auth::attempt((string) input('email'), (string) ($_POST['password'] ?? ''));
        if (!$u) {
            keep_old();
            echo render('layout/gate', ['title' => 'Sign in · Venturi', 'content' => render('studio/login', ['error' => 'That email and password don\'t match an account.'])]);
            return;
        }
        if (TwoStep::enabled($u)) {
            $after = (string) ($_SESSION['after_login'] ?? '');
            Auth::awaitCode($u);
            $_SESSION['after_login'] = $after;
            redirect('studio/login/code');
        }
        Auth::login($u);
        self::onward();
    }

    /** "Enter the code from your app": the second step of signing in. */
    public function codeForm(): void
    {
        if (Auth::user()) {
            redirect('studio');
        }
        if (!Auth::awaiting()) {
            redirect('studio/login');
        }
        echo render('layout/gate', ['title' => 'Two-step sign-in · Venturi', 'content' => render('studio/two-step', ['error' => null])]);
    }

    public function code(): void
    {
        $u = Auth::awaiting();
        if (!$u) {
            flash('error', 'That took more than 10 minutes. Sign in again.');
            redirect('studio/login');
        }
        foreach (['2s:u:' . $u['id'] => 8, '2s:ip:' . client_ip() => 20] as $k => $max) {
            if (Throttle::tooMany($k, $max, 900)) {
                abort(429);
            }
        }
        $code = (string) input('code');
        if (!TwoStep::check($u, $code)) {
            Throttle::hit('2s:u:' . $u['id'], 900);
            Throttle::hit('2s:ip:' . client_ip(), 900);
            echo render('layout/gate', ['title' => 'Two-step sign-in · Venturi', 'content' => render('studio/two-step',
                ['error' => 'That code didn\'t work. Codes change every 30 seconds: type the one your app shows now, or a recovery code.'])]);
            return;
        }
        Throttle::clear('2s:u:' . $u['id']);
        $after = (string) ($_SESSION['after_login'] ?? '');
        $fresh = \Venturi\Db::one('SELECT * FROM users WHERE id = ?', [$u['id']]);
        Auth::login($fresh);
        if (!preg_match('/^\d{6}$/', (string) preg_replace('/[\s-]/', '', $code))) {
            $left = TwoStep::recoveryLeft($fresh);
            flash($left <= 3 ? 'error' : 'ok', 'Signed in with a recovery code. ' . ($left === 0 ? 'That was the last one: make new ones in Your account.' : $left . ' left. Make new ones in Your account any time.'));
        }
        $_SESSION['after_login'] = $after;
        self::onward();
    }

    public function cancelCode(): void
    {
        Auth::logout();
        redirect('studio/login');
    }

    /** On to the page they wanted before signing in, or Today. */
    private static function onward(): never
    {
        $to = (string) ($_SESSION['after_login'] ?? '');
        unset($_SESSION['after_login']);
        $base = base_path() . '/studio';
        redirect(str_starts_with($to, $base) ? url(substr($to, strlen(base_path()))) : 'studio');
    }

    public function logout(): void
    {
        Auth::logout();
        redirect('studio/login');
    }
}
