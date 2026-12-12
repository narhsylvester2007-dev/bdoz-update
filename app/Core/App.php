<?php
declare(strict_types=1);

namespace App\Core;

final class App
{
    public static Router $router;

    public static function boot(): void
    {
        Env::load(BASE_PATH . '/.env');
        date_default_timezone_set('UTC');
        $debug = Env::bool('APP_DEBUG', false);
        ini_set('display_errors', $debug ? '1' : '0');
        error_reporting(E_ALL);
        set_exception_handler([self::class, 'handleException']);
        set_error_handler(function (int $no, string $str, string $file, int $line): bool {
            if (!(error_reporting() & $no)) {
                return false;
            }
            throw new \ErrorException($str, 0, $no, $file, $line);
        });
        require_once BASE_PATH . '/app/helpers.php';
        Session::start();
        self::$router = new Router();
        $routes = glob(BASE_PATH . '/routes/modules/*.php') ?: [];
        sort($routes);
        foreach ($routes as $file) {
            $register = require $file;
            if (is_callable($register)) {
                $register(self::$router);
            }
        }
    }

    public static function run(): void
    {
        self::boot();
        $req = Request::capture();
        try {
            $res = self::$router->dispatch($req);
        } catch (\Throwable $e) {
            $res = self::errorResponse($e, $req);
        }
        $res->send();
    }

    public static function notFound(Request $req): Response
    {
        if ($req->wantsJson()) {
            return Response::json(['success' => false, 'message' => 'Not found'], 404);
        }
        return Response::html(View::render('errors/404', [], 'layouts/base'), 404);
    }

    public static function forbidden(Request $req): Response
    {
        if ($req->wantsJson()) {
            return Response::json(['success' => false, 'message' => 'Forbidden'], 403);
        }
        return Response::html(View::render('errors/403', [], 'layouts/base'), 403);
    }

    public static function handleException(\Throwable $e): void
    {
        self::errorResponse($e, Request::capture())->send();
    }

    private static function errorResponse(\Throwable $e, Request $req): Response
    {
        $line = sprintf("[%s] %s: %s in %s:%d\n%s\n", gmdate('c'), get_class($e), $e->getMessage(), $e->getFile(), $e->getLine(), $e->getTraceAsString());
        @file_put_contents(BASE_PATH . '/storage/logs/error.log', $line, FILE_APPEND);
        if ($req->wantsJson()) {
            return Response::json(['success' => false, 'message' => Env::bool('APP_DEBUG') ? $e->getMessage() : 'Server error'], 500);
        }
        try {
            $html = View::render('errors/500', ['debug' => Env::bool('APP_DEBUG') ? $line : null], 'layouts/base');
        } catch (\Throwable) {
            $html = '<h1>Server error</h1>';
        }
        return Response::html($html, 500);
    }
}
