<?php
declare(strict_types=1);

use App\Core\App;
use App\Core\Auth;
use App\Core\Session;
use App\Core\Settings;

function e(mixed $v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function url(string $path = '/'): string
{
    return '/' . ltrim($path, '/');
}

function route(string $name, array $params = []): string
{
    return App::$router->url($name, $params);
}

function asset(string $path): string
{
    return '/assets/' . ltrim($path, '/');
}

function csrf_token(): string
{
    return Session::csrfToken();
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(Session::csrfToken()) . '">';
}

function redirect(string $to, ?string $flashCategory = null, ?string $flashMessage = null): \App\Core\Response
{
    if ($flashCategory !== null && $flashMessage !== null) {
        Session::flash($flashCategory, $flashMessage);
    }
    return \App\Core\Response::redirect($to);
}

/** Render a page inside the default layout. */
function view(string $name, array $data = [], ?string $layout = 'layouts/base'): \App\Core\Response
{
    return \App\Core\Response::html(\App\Core\View::render($name, $data, $layout));
}

function current_user(): ?array
{
    return Auth::user();
}

function setting(string $key, string $default = ''): string
{
    return Settings::get($key, $default);
}

function money(mixed $amount): string
{
    return 'GH₵' . number_format((float) $amount, 2);
}

function old(array $data, string $key, string $default = ''): string
{
    return e($data[$key] ?? $default);
}

/** Naive UTC DB timestamp -> display string. */
function dt(?string $ts, string $format = 'd M Y, H:i'): string
{
    if (!$ts) {
        return '';
    }
    try {
        return (new DateTimeImmutable($ts, new DateTimeZone('UTC')))->format($format);
    } catch (Throwable) {
        return e($ts);
    }
}

/** Inline <style> carrying the admin-editable brand colours as CSS variables. */
function view_theme_style(): string
{
    return '<style>:root{'
        . '--c-primary:' . Settings::color('brand_primary') . ';'
        . '--c-accent:' . Settings::color('brand_accent') . ';'
        . '--c-bg:' . Settings::color('brand_bg') . ';'
        . '--c-surface:' . Settings::color('brand_surface') . ';'
        . '--c-text:' . Settings::color('brand_text') . ';'
        . '}</style>';
}

function json_response(array $data, int $status = 200): \App\Core\Response
{
    return \App\Core\Response::json($data, $status);
}

function random_token(int $bytes = 32): string
{
    return bin2hex(random_bytes($bytes));
}
