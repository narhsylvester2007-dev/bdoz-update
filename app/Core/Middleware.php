<?php
declare(strict_types=1);

namespace App\Core;

final class Middleware
{
    /** @var array<string,callable> */
    private static array $custom = [];

    public static function register(string $name, callable $fn): void
    {
        self::$custom[$name] = $fn;
    }

    public static function run(string $name, Request $req, callable $next): Response
    {
        if (isset(self::$custom[$name])) {
            return Router::toResponse((self::$custom[$name])($req, $next));
        }
        switch ($name) {
            case 'csrf':
                if (!Session::checkCsrf($req)) {
                    if ($req->wantsJson()) {
                        return Response::json(['success' => false, 'message' => 'Invalid CSRF token'], 400);
                    }
                    Session::flash('danger', 'Your session expired. Please try again.');
                    return Response::redirect($req->server['HTTP_REFERER'] ?? '/');
                }
                return $next($req);
            case 'auth':
                if (!Auth::check()) {
                    return Response::redirect('/landing');
                }
                return $next($req);
            case 'admin':
                if (!Auth::check()) {
                    return Response::redirect('/login');
                }
                if (!Auth::isAdmin()) {
                    return App::forbidden($req);
                }
                return $next($req);
            case 'guest':
                if (Auth::check()) {
                    return Response::redirect('/');
                }
                return $next($req);
            case 'nocsrf':
                return $next($req);
        }
        throw new \InvalidArgumentException("Unknown middleware: $name");
    }
}
