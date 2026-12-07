<?php
declare(strict_types=1);

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
if (is_string($path) && preg_match('~^/assets/[a-zA-Z0-9._/-]+$~', $path)) {
    $resolved = realpath(__DIR__ . $path);
    if ($resolved && str_starts_with($resolved, __DIR__ . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR) && is_file($resolved)) {
        return false;
    }
}
require __DIR__ . '/index.php';
