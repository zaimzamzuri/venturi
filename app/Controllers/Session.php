<?php
// Signing in and out of the Studio.

declare(strict_types=1);

namespace Venturi\Controllers;

use Venturi\Auth;

final class Session
{
    public function form(): void
    {
        if (Auth::user()) {
            redirect('studio');
        }
        echo render('layout/gate', ['title' => 'Sign in · Venturi', 'content' => render('studio/login', ['error' => null])]);
    }

    public function login(): void
    {
        $u = Auth::attempt((string) input('email'), (string) ($_POST['password'] ?? ''));
        if (!$u) {
            keep_old();
            echo render('layout/gate', ['title' => 'Sign in · Venturi', 'content' => render('studio/login', ['error' => 'That email and password don\'t match an account.'])]);
            return;
        }
        Auth::login($u);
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
