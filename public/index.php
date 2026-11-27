<?php
declare(strict_types=1);

/*
 * Front-Controller. Im Container liefert FrankenPHP (Caddy) vorhandene Dateien unter public/ selbst aus
 * und schickt alle anderen Pfade hierher (keine .htaccess):
 *   /health  ohne Login: 200, wenn die Datenbank antwortet, sonst 503
 *   /cron    Webcron mit CRON_TOKEN (Header X-Cron-Token oder ?token=)
 *   sonst    Advent\Http\App
 */

require dirname(__DIR__) . '/vendor/autoload.php';

use Advent\Config;
use Advent\Cron;
use Advent\Db;
use Advent\Push;

// hinter Cloudflare / dem Proxy der Plattform: echte Besucher-IP und HTTPS (nur von vertrauten Proxys)
Advent\Http\Proxy::apply($_SERVER);

$path = '/' . trim((string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH), '/');

if ($path === '/health') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    try {
        Db::get()->query('SELECT 1')->fetchColumn();
        echo '{"status":"ok"}';
    } catch (Throwable $e) {
        error_log('[advent] health: ' . $e->getMessage());
        http_response_code(503);
        echo '{"status":"error"}';
    }
    return;
}

// versionierte JS/CSS-Dateien (siehe Advent\Assets) und der Service Worker – nie aus einem alten Cache
if (str_starts_with($path, '/v/') && ($asset = Advent\Assets::serve($path))) {
    http_response_code($asset['status']);
    if ($asset['status'] === 200) {
        header('Content-Type: ' . $asset['type']);
        header('Cache-Control: ' . $asset['cache']);
        header('X-Content-Type-Options: nosniff');
        readfile($asset['file']);
    }
    return;
}
if ($path === '/sw.js') {
    header('Content-Type: text/javascript; charset=utf-8');
    header('Cache-Control: no-store');
    header('Service-Worker-Allowed: /');
    readfile(dirname(__DIR__) . '/assets/sw.js');
    return;
}

if ($path === '/cron') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    $token = (string) ($_SERVER['HTTP_X_CRON_TOKEN'] ?? $_GET['token'] ?? '');
    $expected = (string) Config::get('CRON_TOKEN', '');
    if (strlen($expected) < 16 || !hash_equals($expected, $token)) {
        http_response_code(403);
        echo '{"error":"forbidden"}';
        return;
    }
    set_time_limit(55);
    echo json_encode(Cron::run(), JSON_UNESCAPED_UNICODE);
    return;
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$body = [];
if ($method === 'POST') {
    $type = (string) ($_SERVER['CONTENT_TYPE'] ?? '');
    $body = str_contains($type, 'application/json') ? (json_decode((string) file_get_contents('php://input'), true) ?: []) : $_POST;
}
$response = (new Advent\Http\App())->handle($method, (string) ($_SERVER['REQUEST_URI'] ?? '/'), $body, $_FILES);

// Adresse für den Push-Absender merken (Apple verlangt eine https-Adresse)
if ($path === '/api/me' && str_starts_with(Config::appUrl(), 'https://')) {
    try {
        if (Db::kvGet('app_url') !== Config::appUrl()) {
            Db::kvSet('app_url', Config::appUrl());
        }
    } catch (Throwable) {
    }
}

$after = false;
try {
    $after = Push::pending() || Cron::due();
} catch (Throwable) {
}
if (!$after) {
    $response->send();
    return;
}
// erst antworten, dann Push verschicken bzw. den Minuten-Cron mitlaufen lassen
ignore_user_abort(true);
$response->send();
if (function_exists('fastcgi_finish_request')) {
    fastcgi_finish_request();   // gibt es auch in FrankenPHP
} else {
    @ob_end_flush();
    flush();
}
try {
    Cron::due() ? Cron::run() : Push::flush();
} catch (Throwable $e) {
    error_log('[advent] nach der Antwort: ' . $e);
}
