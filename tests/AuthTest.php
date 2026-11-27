<?php
declare(strict_types=1);

namespace Advent\Tests;

use Advent\Auth;
use Advent\Clock;
use Advent\Db;
use Advent\Http\App;
use Advent\Http\HttpError;

final class AuthTest extends TestCase
{
    private function jwt(array $claims): string
    {
        $b = fn($d) => rtrim(strtr(base64_encode(json_encode($d)), '+/', '-_'), '=');
        return $b(['alg' => 'RS256']) . '.' . $b($claims) . '.sig';
    }

    public function testGoogleFlow(): void
    {
        $url = Auth::googleRedirectUrl('/#/join/abc');
        parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
        $this->assertSame('S256', $q['code_challenge_method']);
        $this->assertSame('openid email profile', $q['scope']);
        Auth::$http = function (string $u, array $form) use ($q) {
            $this->assertSame('geheim', $form['client_secret']);
            $this->assertNotEmpty($form['code_verifier']);
            return ['id_token' => $this->jwt(['iss' => 'https://accounts.google.com', 'aud' => 'client.apps.googleusercontent.com', 'exp' => Clock::now() + 3600,
                'nonce' => $q['nonce'], 'sub' => '123', 'email' => 'x@example.org', 'email_verified' => true, 'name' => 'Xaver Test'])];
        };
        $next = Auth::googleCallback('code', $q['state']);
        Auth::$http = null;
        $this->assertSame('/#/join/abc', $next);
        $this->assertSame('Xaver Test', Auth::user()['name']);
    }

    public function testWrongNonceRejected(): void
    {
        $this->expectException(HttpError::class);
        Auth::checkIdToken($this->jwt(['iss' => 'accounts.google.com', 'aud' => 'client.apps.googleusercontent.com', 'exp' => Clock::now() + 60, 'nonce' => 'a', 'sub' => '1', 'email' => 'x', 'email_verified' => true]), 'b');
    }

    public function testWrongAudienceRejected(): void
    {
        $this->expectException(HttpError::class);
        Auth::checkIdToken($this->jwt(['iss' => 'accounts.google.com', 'aud' => 'other', 'exp' => Clock::now() + 60, 'nonce' => 'a', 'sub' => '1', 'email' => 'x', 'email_verified' => true]), 'a');
    }

    public function testSafeNext(): void
    {
        $this->assertSame('/', Auth::safeNext('//evil.example'));
        $this->assertSame('/', Auth::safeNext('https://evil.example'));
        $this->assertSame('/#/c/1', Auth::safeNext('/#/c/1'));
    }

    public function testApiNeedsLoginAndCsrf(): void
    {
        $app = new App();
        $this->assertSame(401, $app->handle('GET', '/api/types', [])->status);
        $this->assertNull($app->handle('GET', '/api/me', [])->data()['user']);
        $u = $this->user('Anna');
        Auth::login((int) $u['id']);
        $_SERVER['HTTP_X_CSRF_TOKEN'] = 'falsch';
        $this->assertSame(403, $app->handle('POST', '/api/calendars', ['title' => 'X'])->status);
        $_SERVER['HTTP_X_CSRF_TOKEN'] = Auth::csrf();
        $r = $app->handle('POST', '/api/calendars', ['title' => 'Advent', 'appreciation_day' => 6]);
        $this->assertSame(200, $r->status);
        $id = $r->data()['id'];
        $view = $app->handle('GET', '/api/calendars/' . $id, [])->data();
        $this->assertCount(24, $view['days']);
        $this->assertFalse($view['partnerJoined']);
        unset($_SERVER['HTTP_X_CSRF_TOKEN']);
        // Fremde sehen den Kalender nicht
        $other = $this->user('Fremd');
        Auth::login((int) $other['id']);
        $this->assertSame(403, $app->handle('GET', '/api/calendars/' . $id, [])->status);
        $this->assertSame(1, (int) Db::value('SELECT COUNT(*) FROM calendars'));
    }
}
