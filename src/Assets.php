<?php
declare(strict_types=1);

namespace Advent;

/**
 * Versionierte Adressen für JS/CSS: Cloudflare speichert statische Dateien stundenlang, daher lädt
 * die App sie unter /v/<version>/… (Version = Prüfsumme über Datum und Größe aller Dateien).
 * Jeder Deploy ändert die Adresse; unter einer Version darf alles dauerhaft gecacht werden.
 * Relative Imports der ES-Module erben den Präfix automatisch.
 */
final class Assets
{
    private static ?string $version = null;

    public static function version(): string
    {
        if (self::$version !== null) {
            return self::$version;
        }
        $root = dirname(__DIR__) . '/public';
        $files = array_merge(glob($root . '/js/*.js') ?: [], glob($root . '/js/*/*.js') ?: [], glob($root . '/css/*.css') ?: [], [$root . '/icons.svg']);
        sort($files);
        $sig = '';
        foreach ($files as $f) {
            $sig .= $f . ':' . @filemtime($f) . ':' . @filesize($f) . ';';
        }
        return self::$version = substr(hash('sha256', $sig), 0, 12);
    }

    /** Liefert eine Datei unter /v/<version>/…; null, wenn der Pfad nicht passt. */
    public static function serve(string $path): ?array
    {
        if (!preg_match('#^/v/([a-f0-9]{12})/((?:js|css)/[A-Za-z0-9_/-]+\.(js|css)|icons\.svg)$#', $path, $m) || str_contains($m[2], '..')) {
            return null;
        }
        $file = dirname(__DIR__) . '/public/' . $m[2];
        if (!is_file($file)) {
            return ['status' => 404];
        }
        $type = ['js' => 'text/javascript; charset=utf-8', 'css' => 'text/css; charset=utf-8'][$m[3] ?? ''] ?? 'image/svg+xml';
        // passende Version: dauerhaft cachen; alte Version (Seite von vor dem Deploy): aktuelle Datei, aber nicht speichern
        $cache = $m[1] === self::version() ? 'public, max-age=31536000, immutable' : 'no-store';
        return ['status' => 200, 'file' => $file, 'type' => $type, 'cache' => $cache];
    }
}
