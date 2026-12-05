<?php
// Routes: an address pattern, a handler and its guards. Patterns use {name} for a part of the path
// ({id} only matches digits). The first match wins. Guards:
//   'auth'          signed in to the Studio
//   'csrf'          a form with this session's token (added to every Studio POST on its own)
//   'role:owner'    only the owner (or 'role:admin' for owner and admins)

declare(strict_types=1);

namespace Venturi;

final class Router
{
    private static array $routes = [];

    public static function get(string $pattern, callable|array $handler, array $guards = []): void
    {
        self::add('GET', $pattern, $handler, $guards);
    }

    public static function post(string $pattern, callable|array $handler, array $guards = []): void
    {
        self::add('POST', $pattern, $handler, $guards);
    }

    public static function add(string $method, string $pattern, callable|array $handler, array $guards = []): void
    {
        $regex = preg_replace_callback('/\{(\w+)\}/', fn($m) => $m[1] === 'id' || str_ends_with($m[1], '_id')
            ? '(?P<' . $m[1] . '>\d+)' : '(?P<' . $m[1] . '>[^/]+)', rtrim($pattern, '/') ?: '/');
        self::$routes[] = [$method, '#^' . $regex . '/?$#', $handler, $guards];
    }

    public static function dispatch(string $method, string $path): void
    {
        $allowed = false;
        foreach (self::$routes as [$m, $regex, $handler, $guards]) {
            if (!preg_match($regex, $path, $match)) {
                continue;
            }
            if ($m !== $method && !($m === 'GET' && $method === 'HEAD')) {
                $allowed = true;
                continue;
            }
            $params = array_filter($match, 'is_string', ARRAY_FILTER_USE_KEY);
            if ($method === 'POST' && str_starts_with($path, '/studio/') && Demo::on()) {
                Demo::check($path); // the public demo: refuse what it doesn't take
            }
            foreach ($guards as $g) {
                self::guard($g, $method);
            }
            if (is_array($handler) && is_string($handler[0])) {
                $handler = [new $handler[0](), $handler[1]];
            }
            $handler(...array_values($params));
            return;
        }
        if (!$allowed && self::$fallback && in_array($method, ['GET', 'HEAD'], true)) {
            (self::$fallback)($path);
            return;
        }
        abort($allowed ? 405 : 404);
    }

    private static $fallback = null;

    /** What answers a GET no route matched (published and dynamic pages). */
    public static function fallback(callable $fn): void
    {
        self::$fallback = $fn;
    }

    private static function guard(string $guard, string $method): void
    {
        if ($guard === 'auth') {
            if (!Auth::user()) {
                if (wants_json()) {
                    json_out(['error' => 'signed_out', 'message' => 'Sign in again.'], 401);
                }
                session_start_once();
                $_SESSION['after_login'] = $_SERVER['REQUEST_URI'] ?? '';
                redirect('studio/login');
            }
            if ($method === 'POST' && !csrf_ok()) {
                self::badToken();
            }
            // The owner asks everyone to use two-step sign-in: until it's on, only Your account opens.
            if (TwoStep::required() && !TwoStep::enabled(Auth::user()) && !preg_match('#^/studio/(account|logout)#', path())) {
                if (wants_json()) {
                    json_out(['error' => 'two_step', 'message' => 'Turn on two-step sign-in in Your account first.'], 403);
                }
                flash('error', 'Your team uses two-step sign-in. Turn it on to carry on: it takes a minute.');
                redirect('studio/account/two-step');
            }
            return;
        }
        if ($guard === 'csrf') {
            if ($method === 'POST' && !csrf_ok()) {
                self::badToken();
            }
            return;
        }
        if (str_starts_with($guard, 'role:')) {
            if (!Auth::can(substr($guard, 5))) {
                abort(403);
            }
        }
    }

    /** A form without its token. One bigger than PHP takes arrives empty, token and all: say that, not "page expired". */
    private static function badToken(): never
    {
        $limit = (string) ini_get('post_max_size');
        $max = (int) $limit * (['k' => 1024, 'm' => 1048576, 'g' => 1073741824][strtolower(substr(trim($limit), -1))] ?? 1);
        if (!$_POST && $max > 0 && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > $max) {
            abort(413, 'That file is too big','What you sent is bigger than this server takes (' . $limit . '). Send a smaller file, or ask your host to raise post_max_size and upload_max_filesize.');
        }
        abort(419);
    }
}
