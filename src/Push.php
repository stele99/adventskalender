<?php
declare(strict_types=1);

namespace Advent;

use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\VAPID;
use Minishlink\WebPush\WebPush;

/**
 * Web Push mit VAPID. Schlüssel aus VAPID_PUBLIC_KEY/VAPID_PRIVATE_KEY oder einmal erzeugt und in der
 * Datenbank gespeichert (bleiben beim Deploy erhalten). Nachrichten gehen erst in push_queue und werden
 * nach der Antwort bzw. vom Cron verschickt. iOS: nur, wenn die App auf dem Home-Bildschirm liegt.
 */
final class Push
{
    /** Für Tests: Versand abschalten. */
    public static bool $enabled = true;

    /** @return array{publicKey:string,privateKey:string} */
    public static function keys(): array
    {
        $pub = Config::get('VAPID_PUBLIC_KEY');
        $priv = Config::get('VAPID_PRIVATE_KEY');
        if ($pub && $priv) {
            return ['publicKey' => $pub, 'privateKey' => $priv];
        }
        $stored = Db::kvGet('vapid');
        if ($stored && ($k = json_decode($stored, true))) {
            return $k;
        }
        $k = VAPID::createVapidKeys();
        Db::run('INSERT OR IGNORE INTO kv (key, value) VALUES (?, ?)', ['vapid', json_encode($k)]);
        return json_decode((string) Db::kvGet('vapid'), true);
    }

    public static function publicKey(): ?string
    {
        try {
            return self::keys()['publicKey'];
        } catch (\Throwable $e) {
            error_log('[advent] vapid: ' . $e->getMessage());
            return null;
        }
    }

    public static function subscribe(int $uid, array $sub): void
    {
        $endpoint = (string) ($sub['endpoint'] ?? '');
        $keys = (array) ($sub['keys'] ?? []);
        if (!preg_match('#^https://#', $endpoint) || empty($keys['p256dh']) || empty($keys['auth'])) {
            throw new Http\HttpError('Ungültiges Push-Abo.', 422);
        }
        Db::run('INSERT INTO push_subscriptions (user_id, endpoint, keys_json, created_at) VALUES (?, ?, ?, ?)
            ON CONFLICT(endpoint) DO UPDATE SET user_id = excluded.user_id, keys_json = excluded.keys_json',
            [$uid, $endpoint, json_encode(['p256dh' => $keys['p256dh'], 'auth' => $keys['auth']]), Clock::now()]);
    }

    public static function unsubscribe(int $uid, string $endpoint): void
    {
        Db::run('DELETE FROM push_subscriptions WHERE user_id = ? AND endpoint = ?', [$uid, $endpoint]);
    }

    public static function hasSubscription(int $uid): bool
    {
        return (bool) Db::value('SELECT 1 FROM push_subscriptions WHERE user_id = ?', [$uid]);
    }

    public static function queue(int $uid, string $title, string $body, string $url = '/', ?string $tag = null): void
    {
        Db::run('INSERT INTO push_queue (user_id, title, body, url, tag, created_at) VALUES (?, ?, ?, ?, ?, ?)', [$uid, $title, $body, $url, $tag, Clock::now()]);
    }

    public static function pending(): bool
    {
        return (bool) Db::value('SELECT 1 FROM push_queue WHERE sent_at IS NULL LIMIT 1');
    }

    /** Verschickt wartende Nachrichten. @return int Anzahl verschickter Nachrichten */
    public static function flush(int $limit = 50): int
    {
        $rows = Db::all('SELECT * FROM push_queue WHERE sent_at IS NULL ORDER BY id LIMIT ' . $limit);
        if (!$rows) {
            return 0;
        }
        Db::run('UPDATE push_queue SET sent_at = ? WHERE id IN (' . implode(',', array_map(fn($r) => (int) $r['id'], $rows)) . ')', [Clock::now()]);
        if (!self::$enabled) {
            return 0;
        }
        $keys = self::keys();
        // Die Bibliothek meldet ohne GMP/BCMath bei jedem Versand eine Notice – das ist nur ein Tempo-Hinweis
        set_error_handler(fn(int $no, string $msg) => $no === E_USER_NOTICE && str_contains($msg, 'GMP or BCMath'), E_USER_NOTICE);
        try {
            $webPush = new WebPush(['VAPID' => ['subject' => self::subject(), 'publicKey' => $keys['publicKey'], 'privateKey' => $keys['privateKey']]], ['TTL' => 6 * 3600], 10);
        } finally {
            restore_error_handler();
        }
        $n = 0;
        foreach ($rows as $r) {
            foreach (Db::all('SELECT * FROM push_subscriptions WHERE user_id = ?', [$r['user_id']]) as $s) {
                $k = json_decode($s['keys_json'], true);
                // aes128gcm: die einzige Kodierung, die Apples Push-Dienst annimmt
                $sub = Subscription::create(['endpoint' => $s['endpoint'], 'publicKey' => $k['p256dh'], 'authToken' => $k['auth'], 'contentEncoding' => 'aes128gcm']);
                $webPush->queueNotification($sub, json_encode(['title' => $r['title'], 'body' => $r['body'], 'url' => $r['url'], 'tag' => $r['tag'] ?: 'advent-' . $r['id']], JSON_UNESCAPED_UNICODE));
                $n++;
            }
        }
        foreach ($webPush->flush() as $report) {
            if (!$report->isSuccess()) {
                $endpoint = $report->getEndpoint();
                if ($report->isSubscriptionExpired()) {
                    Db::run('DELETE FROM push_subscriptions WHERE endpoint = ?', [$endpoint]);
                } else {
                    error_log('[advent] push: ' . $report->getReason());
                }
            }
        }
        return $n;
    }

    /** Apple verlangt mailto: oder eine https-Adresse. */
    private static function subject(): string
    {
        $s = Config::get('VAPID_SUBJECT') ?: Db::kvGet('app_url') ?: Config::appUrl();
        return str_starts_with($s, 'https://') || str_starts_with($s, 'mailto:') ? $s : 'https://advent.861app.de';
    }
}
