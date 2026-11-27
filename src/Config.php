<?php
declare(strict_types=1);

namespace Advent;

/** Einstellungen aus der Umgebung, lokal mit .env als Rückfall. */
final class Config
{
    private static ?array $env = null;

    public static function get(string $key, ?string $default = null): ?string
    {
        $value = getenv($key);
        if ($value !== false && $value !== '') {
            return $value;
        }
        self::$env ??= self::readEnvFile(dirname(__DIR__) . '/.env');
        $value = self::$env[$key] ?? '';
        return $value !== '' ? $value : $default;
    }

    /** Erste gesetzte Variable aus einer Liste (Plattform-Namen und ältere Schreibweisen). */
    public static function first(array $keys, ?string $default = null): ?string
    {
        foreach ($keys as $key) {
            if (($v = self::get($key)) !== null) {
                return $v;
            }
        }
        return $default;
    }

    public static function isDev(): bool
    {
        return self::get('APP_ENV', 'prod') === 'dev';
    }

    /**
     * Alles, was die App schreibt: advent.sqlite, uploads/, backups/, app.key, vapid.json.
     * DATA_DIR (bzw. APP_DATA_DIR) im Container, sonst /data, falls vorhanden, sonst <projekt>/data.
     */
    public static function dataDir(): string
    {
        $dir = self::first(['DATA_DIR', 'APP_DATA_DIR']);
        if ($dir === null) {
            $dir = is_dir('/data') && is_writable('/data') ? '/data' : dirname(__DIR__) . '/data';
        }
        return rtrim($dir, '/');
    }

    public static function dbPath(): string
    {
        return self::get('DB_PATH', self::dataDir() . '/advent.sqlite');
    }

    /**
     * Öffentliche Adresse. Ohne APP_URL aus der Anfrage (Schema kommt nach Proxy::apply aus
     * X-Forwarded-Proto). Google prüft die Redirect-URI gegen die im Client eingetragene.
     */
    public static function appUrl(): string
    {
        if ($url = self::get('APP_URL')) {
            return rtrim($url, '/');
        }
        $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
        if ($host === '' || !preg_match('/^[A-Za-z0-9.\-]+(:\d+)?$/', $host)) {
            return 'http://localhost:8080';
        }
        // hinter Cloudflare immer https; nur der Testserver (APP_ENV=dev) läuft auch über http im LAN
        $https = ($_SERVER['HTTPS'] ?? '') === 'on' || (!self::isDev() && !preg_match('/^(localhost|127\.|\[::1\])/', $host));
        return ($https ? 'https://' : 'http://') . $host;
    }

    public static function googleClientId(): ?string
    {
        return self::get('GOOGLE_CLIENT_ID');
    }

    public static function googleClientSecret(): ?string
    {
        return self::first(['GOOGLE_CLIENT_KEY', 'GOOGLE_CLIENT_SECRET']);
    }

    /** Schlüssel für signierte Cookies: APP_SECRET oder eine einmal erzeugte Datei im Datenverzeichnis. */
    public static function secret(): string
    {
        if ($s = self::get('APP_SECRET')) {
            return $s;
        }
        static $file = null;
        if ($file !== null) {
            return $file;
        }
        $path = self::dataDir() . '/app.key';
        if (!is_file($path)) {
            if (!is_dir(dirname($path))) {
                mkdir(dirname($path), 0775, true);
            }
            @file_put_contents($path, bin2hex(random_bytes(32)), LOCK_EX);
            @chmod($path, 0600);
        }
        $file = trim((string) @file_get_contents($path));
        if ($file === '') {
            $file = hash('sha256', 'advent:' . self::googleClientSecret() . self::dbPath());
        }
        return $file;
    }

    /** Admins per E-Mail (ADMIN_EMAILS, mehrere mit Komma getrennt). */
    public static function adminEmails(): array
    {
        return array_values(array_filter(array_map(fn($e) => strtolower(trim($e)), explode(',', (string) self::get('ADMIN_EMAILS', '')))));
    }

    public static function isAdmin(?array $user): bool
    {
        return $user !== null && in_array(strtolower((string) $user['email']), self::adminEmails(), true);
    }

    /** Für Tests: Werte überschreiben, ohne die Umgebung anzufassen. */
    public static function override(array $values): void
    {
        self::$env = array_merge(self::$env ?? self::readEnvFile(dirname(__DIR__) . '/.env'), $values);
        foreach ($values as $k => $_) {
            putenv($k);
        }
    }

    private static function readEnvFile(string $file): array
    {
        if (!is_file($file)) {
            return [];
        }
        $out = [];
        foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            if (str_starts_with(ltrim($line), '#') || !str_contains($line, '=')) {
                continue;
            }
            [$k, $v] = explode('=', $line, 2);
            $out[trim($k)] = trim(trim($v), "\"'");
        }
        return $out;
    }
}
