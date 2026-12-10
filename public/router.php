<?php
$requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$publicPath = realpath(__DIR__);
$requestedFile = is_string($requestPath) ? realpath(__DIR__ . $requestPath) : false;
$publicPrefix = $publicPath . DIRECTORY_SEPARATOR;

if (
    $requestPath !== '/'
    && $requestedFile !== false
    && is_file($requestedFile)
    && strncmp($requestedFile, $publicPrefix, strlen($publicPrefix)) === 0
) {
    return false;
}

require __DIR__ . '/index.php';
