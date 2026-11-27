<?php
declare(strict_types=1);

namespace Advent;

use Advent\Http\HttpError;

/**
 * Anmeldung nur über Google (OpenID Connect, Authorization Code mit PKCE, Scopes openid email profile).
 * Das id_token kommt direkt vom Token-Endpunkt (TLS) und wird auf Aussteller, Empfänger, Ablauf und
 * Nonce geprüft. Danach läuft eine eigene Sitzung (Cookie HttpOnly, Secure, SameSite=Lax) mit CSRF-Token.
 * Mit APP_ENV=dev gibt es zusätzlich einen Login nur mit Namen.
 */
final class Auth
{
    public const COOKIE = 'adv_session';
    private const OAUTH_COOKIE = 'adv_oauth';
    private const SESSION_DAYS = 120;
    private const AUTH_URL = 'https://accounts.google.com/o/oauth2/v2/auth';
    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    /** Für Tests: fn(string $url, array $form): array (JSON-Antwort des Token-Endpunkts). */
    public static ?\Closure $http = null;

    private static ?array $current = null;

    /** @return ?array{user:array,session:array} */
    public static function current(): ?array
    {
        if (self::$current !== null) {
            return self::$current ?: null;
        }
        self::$current = [];
        $sid = (string) ($_COOKIE[self::COOKIE] ?? '');
        if ($sid === '') {
            return null;
        }
        $session = Db::one('SELECT * FROM sessions WHERE id = ? AND expires_at > ?', [hash('sha256', $sid), Clock::now()]);
        $user = $session ? Db::one('SELECT * FROM users WHERE id = ?', [$session['user_id']]) : null;
        if (!$user) {
            return null;
        }
        // Sitzung verlängert sich bei Nutzung (höchstens einmal am Tag schreiben)
        if ((int) $session['expires_at'] - Clock::now() < (self::SESSION_DAYS - 1) * 86400) {
            $exp = Clock::now() + self::SESSION_DAYS * 86400;
            Db::run('UPDATE sessions SET expires_at = ? WHERE id = ?', [$exp, $session['id']]);
            self::setCookie(self::COOKIE, $sid, $exp);
        }
        self::$current = ['user' => $user, 'session' => $session];
        return self::$current;
    }

    public static function user(): ?array
    {
        return self::current()['user'] ?? null;
    }

    public static function csrf(): ?string
    {
        return self::current()['session']['csrf'] ?? null;
    }

    public static function reset(): void
    {
        self::$current = null;
    }

    public static function login(int $userId): void
    {
        $sid = bin2hex(random_bytes(32));
        $now = Clock::now();
        $exp = $now + self::SESSION_DAYS * 86400;
        Db::run('INSERT INTO sessions (id, user_id, csrf, created_at, expires_at) VALUES (?, ?, ?, ?, ?)',
            [hash('sha256', $sid), $userId, bin2hex(random_bytes(16)), $now, $exp]);
        Db::run('UPDATE users SET last_login = ? WHERE id = ?', [$now, $userId]);
        self::setCookie(self::COOKIE, $sid, $exp);
        self::$current = null;
    }

    public static function logout(): void
    {
        if ($sid = (string) ($_COOKIE[self::COOKIE] ?? '')) {
            Db::run('DELETE FROM sessions WHERE id = ?', [hash('sha256', $sid)]);
        }
        self::setCookie(self::COOKIE, '', 1);
        self::$current = null;
    }

    // ---------------------------------------------------------------- Google

    public static function googleConfigured(): bool
    {
        return Config::googleClientId() !== null && Config::googleClientSecret() !== null;
    }

    public static function redirectUri(): string
    {
        return Config::appUrl() . '/auth/callback';
    }

    public static function googleRedirectUrl(string $next): string
    {
        if (!self::googleConfigured()) {
            throw new HttpError('Google-Login ist nicht eingerichtet (GOOGLE_CLIENT_ID / GOOGLE_CLIENT_KEY fehlen).', 503);
        }
        $state = self::b64(random_bytes(24));
        $nonce = self::b64(random_bytes(24));
        $verifier = self::b64(random_bytes(48));
        $payload = json_encode(['state' => $state, 'nonce' => $nonce, 'verifier' => $verifier, 'next' => self::safeNext($next), 'exp' => Clock::now() + 900]);
        self::setCookie(self::OAUTH_COOKIE, self::sign((string) $payload), Clock::now() + 900);
        return self::AUTH_URL . '?' . http_build_query([
            'client_id' => Config::googleClientId(),
            'redirect_uri' => self::redirectUri(),
            'response_type' => 'code',
            'scope' => 'openid email profile',
            'state' => $state,
            'nonce' => $nonce,
            'code_challenge' => self::b64(hash('sha256', $verifier, true)),
            'code_challenge_method' => 'S256',
            'prompt' => 'select_account',
        ]);
    }

    /** @return string wohin es nach der Anmeldung geht */
    public static function googleCallback(string $code, string $state): string
    {
        $payload = self::verify((string) ($_COOKIE[self::OAUTH_COOKIE] ?? ''));
        self::setCookie(self::OAUTH_COOKIE, '', 1);
        $data = $payload ? json_decode($payload, true) : null;
        if (!is_array($data) || $state === '' || !hash_equals((string) $data['state'], $state) || $data['exp'] < Clock::now()) {
            throw new HttpError('Die Anmeldung ist abgelaufen oder ungültig. Bitte noch einmal versuchen.', 400);
        }
        $token = self::post(self::TOKEN_URL, [
            'code' => $code,
            'client_id' => Config::googleClientId(),
            'client_secret' => Config::googleClientSecret(),
            'redirect_uri' => self::redirectUri(),
            'grant_type' => 'authorization_code',
            'code_verifier' => $data['verifier'],
        ]);
        $claims = self::checkIdToken((string) ($token['id_token'] ?? ''), (string) $data['nonce']);
        $userId = self::upsertUser('google:' . $claims['sub'], (string) $claims['email'], (string) ($claims['name'] ?? $claims['email']), $claims['picture'] ?? null);
        self::login($userId);
        return (string) $data['next'];
    }

    /** Prüft die Claims des id_tokens (vom Token-Endpunkt über TLS, daher ohne Signaturprüfung, OIDC Core 3.1.3.7). */
    public static function checkIdToken(string $jwt, string $nonce): array
    {
        $parts = explode('.', $jwt);
        $claims = count($parts) === 3 ? json_decode((string) base64_decode(strtr($parts[1], '-_', '+/')), true) : null;
        $ok = is_array($claims)
            && in_array($claims['iss'] ?? '', ['https://accounts.google.com', 'accounts.google.com'], true)
            && ((is_array($claims['aud'] ?? null) && in_array(Config::googleClientId(), $claims['aud'], true)) || ($claims['aud'] ?? '') === Config::googleClientId())
            && (int) ($claims['exp'] ?? 0) > Clock::now() - 60
            && hash_equals($nonce, (string) ($claims['nonce'] ?? ''))
            && !empty($claims['sub']);
        if (!$ok) {
            throw new HttpError('Google hat kein gültiges Anmelde-Token geliefert.', 400);
        }
        if (empty($claims['email']) || empty($claims['email_verified'])) {
            throw new HttpError('Google hat keine bestätigte E-Mail-Adresse geliefert.', 400);
        }
        return $claims;
    }

    public static function upsertUser(string $sub, string $email, string $name, ?string $avatar): int
    {
        $name = mb_substr(trim($name) ?: $email, 0, 60);
        $existing = Db::one('SELECT id FROM users WHERE google_sub = ?', [$sub]);
        if ($existing) {
            Db::run('UPDATE users SET email = ?, name = ?, avatar_url = COALESCE(?, avatar_url) WHERE id = ?', [$email, $name, $avatar, $existing['id']]);
            return (int) $existing['id'];
        }
        return Db::insert('INSERT INTO users (google_sub, email, name, avatar_url, created_at) VALUES (?, ?, ?, ?, ?)',
            [$sub, $email, $name, $avatar, Clock::now()]);
    }

    public static function devLogin(string $name): void
    {
        if (!Config::isDev()) {
            throw HttpError::forbidden('Nur im Entwicklungsmodus.');
        }
        $name = mb_substr(trim(strip_tags($name)), 0, 30);
        if ($name === '') {
            throw HttpError::invalid('Bitte einen Namen angeben.');
        }
        $slug = trim(strtolower((string) preg_replace('/[^a-z0-9]+/i', '-', (string) iconv('UTF-8', 'ASCII//TRANSLIT', $name))), '-') ?: 'x';
        self::login(self::upsertUser("dev:$slug", "$slug@dev.local", $name, null));
    }

    /** Einmaliger Login-Link für den Notfall (Google gestört). */
    public static function createLoginToken(int $userId, int $validMinutes = 60): string
    {
        $token = bin2hex(random_bytes(24));
        Db::run('INSERT INTO login_tokens (token, user_id, expires_at) VALUES (?, ?, ?)', [hash('sha256', $token), $userId, Clock::now() + $validMinutes * 60]);
        return $token;
    }

    public static function consumeLoginToken(string $token): bool
    {
        $row = Db::one('SELECT * FROM login_tokens WHERE token = ? AND used_at IS NULL AND expires_at > ?', [hash('sha256', $token), Clock::now()]);
        if (!$row) {
            return false;
        }
        Db::run('UPDATE login_tokens SET used_at = ? WHERE token = ?', [Clock::now(), $row['token']]);
        self::login((int) $row['user_id']);
        return true;
    }

    // ---------------------------------------------------------------- Hilfen

    public static function safeNext(string $next): string
    {
        return preg_match('#^/(?![/\\\\])[^\s]*$#', $next) ? $next : '/';
    }

    private static function post(string $url, array $form): array
    {
        if (self::$http) {
            return (self::$http)($url, $form);
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query($form),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
        ]);
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $data = is_string($body) ? json_decode($body, true) : null;
        if ($status !== 200 || !is_array($data)) {
            error_log('[advent] google token: HTTP ' . $status . ' ' . (is_string($body) ? mb_substr($body, 0, 300) : curl_error($ch)));
            throw new HttpError('Google-Anmeldung fehlgeschlagen. Bitte noch einmal versuchen.', 502);
        }
        return $data;
    }

    private static function b64(string $bin): string
    {
        return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
    }

    private static function sign(string $payload): string
    {
        $b64 = self::b64($payload);
        return $b64 . '.' . hash_hmac('sha256', $b64, Config::secret());
    }

    private static function verify(string $value): ?string
    {
        if (!str_contains($value, '.')) {
            return null;
        }
        [$b64, $mac] = explode('.', $value, 2);
        if (!hash_equals(hash_hmac('sha256', $b64, Config::secret()), $mac)) {
            return null;
        }
        return (string) base64_decode(strtr($b64, '-_', '+/'));
    }

    private static function setCookie(string $name, string $value, int $expires): void
    {
        if (PHP_SAPI === 'cli') {
            $_COOKIE[$name] = $value;
            return;
        }
        setcookie($name, $value, [
            'expires' => $expires,
            'path' => '/',
            'secure' => str_starts_with(Config::appUrl(), 'https://'),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        $_COOKIE[$name] = $value;
    }
}
