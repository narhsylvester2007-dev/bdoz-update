<?php
declare(strict_types=1);

$path = rawurldecode((string) (parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/'));
$file = realpath(__DIR__ . $path);
$root = realpath(__DIR__);
if ($file !== false && $root !== false && is_file($file)
    && str_starts_with($file, $root . DIRECTORY_SEPARATOR)) {
    return false;
}
require __DIR__ . '/index.php';