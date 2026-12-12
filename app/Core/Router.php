<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Routes are declared in routes/modules/*.php. Each file returns
 * `function (Router $r): void { ... }`.
 *
 * Handlers: [Controller::class, 'method'] or a closure. Controllers receive
 * (Request $req) and return a Response, a string (HTML) or an array (JSON).
 * Patterns: /orders/{id} (segment), /files/{path+} (rest of path).
 * Middleware names: 'auth', 'admin', 'guest', 'csrf' (applied to POST by default),
 * 'nocsrf' (opt out, e.g. provider webhooks and API-key endpoints).
 */
final class Router
{
    /** @var array<int,array{method:string,regex:string,handler:mixed,mw:array,name:?string}> */
    private array $routes = [];
    private array $names = [];
    private array $globalMiddleware = [];

    public function before(string $middleware): void
    {
        $this->globalMiddleware[] = $middleware;
    }
    private string $prefix = '';
    private array $groupMw = [];

    public function group(string $prefix, array $middleware, callable $fn): void
    {
        $prevPrefix = $this->prefix;
        $prevMw = $this->groupMw;
        $this->prefix .= $prefix;
        $this->groupMw = array_merge($this->groupMw, $middleware);
        $fn($this);
        $this->prefix = $prevPrefix;
        $this->groupMw = $prevMw;
    }

    public function get(string $pattern, mixed $handler, array $mw = [], ?string $name = null): void
    {
        $this->add(['GET', 'HEAD'], $pattern, $handler, $mw, $name);
    }

    public function post(string $pattern, mixed $handler, array $mw = [], ?string $name = null): void
    {
        $this->add(['POST'], $pattern, $handler, $mw, $name);
    }

    public function any(string $pattern, mixed $handler, array $mw = [], ?string $name = null): void
    {
        $this->add(['GET', 'HEAD', 'POST'], $pattern, $handler, $mw, $name);
    }

    public function add(array $methods, string $pattern, mixed $handler, array $mw = [], ?string $name = null): void
    {
        $full = rtrim($this->prefix . $pattern, '/');
        $full = $full === '' ? '/' : $full;
        $regex = preg_replace_callback('/\{(\w+)(\+)?\}/', function ($m) {
            return !empty($m[2]) ? '(?P<' . $m[1] . '>.+)' : '(?P<' . $m[1] . '>[^/]+)';
        }, $full);
        foreach ($methods as $method) {
            $this->routes[] = [
                'method' => $method,
                'regex' => '#^' . $regex . '$#',
                'handler' => $handler,
                'mw' => array_merge($this->groupMw, $mw),
                'name' => $name,
            ];
        }
        if ($name !== null) {
            $this->names[$name] = $full;
        }
    }

    public function url(string $name, array $params = []): string
    {
        $pattern = $this->names[$name] ?? throw new \InvalidArgumentException("Unknown route: $name");
        $url = preg_replace_callback('/\{(\w+)\+?\}/', fn($m) => rawurlencode((string) ($params[$m[1]] ?? '')), $pattern);
        return $url;
    }

    public function dispatch(Request $req): Response
    {
        $pipeline = array_reduce(array_reverse(array_unique($this->globalMiddleware)),
            fn($next, $name) => fn(Request $r) => Middleware::run($name, $r, $next),
            fn(Request $r) => $this->dispatchRoute($r));
        return $pipeline($req);
    }

    private function dispatchRoute(Request $req): Response
    {
        $methodMatched = false;
        foreach ($this->routes as $route) {
            if (!preg_match($route['regex'], $req->path, $m)) {
                continue;
            }
            $methodMatched = true;
            if ($route['method'] !== $req->method) {
                continue;
            }
            $req->params = array_filter($m, 'is_string', ARRAY_FILTER_USE_KEY);
            return $this->run($route, $req);
        }
        if ($methodMatched) {
            return Response::text('Method Not Allowed', 405);
        }
        return App::notFound($req);
    }

    private function run(array $route, Request $req): Response
    {
        $mw = $route['mw'];
        if ($req->method === 'POST' && !in_array('nocsrf', $mw, true)) {
            $mw[] = 'csrf';
        }
        $core = fn(Request $r) => self::toResponse($this->invoke($route['handler'], $r));
        $pipeline = array_reduce(
            array_reverse(array_unique($mw)),
            fn($next, $name) => fn(Request $r) => Middleware::run($name, $r, $next),
            $core
        );
        return $pipeline($req);
    }

    private function invoke(mixed $handler, Request $req): mixed
    {
        if (is_array($handler)) {
            [$class, $method] = $handler;
            return (new $class())->$method($req);
        }
        return $handler($req);
    }

    public static function toResponse(mixed $result): Response
    {
        return match (true) {
            $result instanceof Response => $result,
            is_array($result) => Response::json($result),
            default => Response::html((string) $result),
        };
    }
}
