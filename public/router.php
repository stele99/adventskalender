<?php
// Router für PHPs eingebauten Server: Dateien direkt, alles andere über index.php.
// In Produktion (FrankenPHP) ist das nur eine fehlende Seite.
if (PHP_SAPI !== 'cli-server') {
    http_response_code(404);
    return;
}
$path = (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($path !== '/' && is_file(__DIR__ . $path) && !str_ends_with($path, '.php')) {
    return false;
}
require __DIR__ . '/index.php';
