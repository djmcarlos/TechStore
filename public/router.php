<?php

$uri = rawurldecode(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
$file = realpath(__DIR__.$uri);
$publicRoot = realpath(__DIR__);

if ($file && $publicRoot && str_starts_with($file, $publicRoot.DIRECTORY_SEPARATOR)
    && is_file($file) && strtolower(pathinfo($file, PATHINFO_EXTENSION)) !== 'php') {
    return false;
}

require __DIR__.'/index.php';
