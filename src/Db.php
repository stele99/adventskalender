<?php
declare(strict_types=1);

namespace Advent;

use PDO;

/**
 * SQLite im WAL-Modus, eine Datei für alle Kalender. Das Schema steht als nummerierte Liste in
 * MIGRATIONS (Stand in PRAGMA user_version) und wird beim Verbinden nachgezogen.
 * Nur neue Einträge anhängen, bestehende nie ändern.
 */
final class Db
{
    private static ?PDO $pdo = null;

    private const MIGRATIONS = [
        1 => <<<'SQL'
            CREATE TABLE users (
                id INTEGER PRIMARY KEY,
                google_sub TEXT NOT NULL UNIQUE,
                email TEXT NOT NULL,
                name TEXT NOT NULL,
                avatar_url TEXT,
                created_at INTEGER NOT NULL,
                last_login INTEGER
            );
            CREATE TABLE sessions (
                id TEXT PRIMARY KEY,
                user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
                csrf TEXT NOT NULL,
                created_at INTEGER NOT NULL,
                expires_at INTEGER NOT NULL
            );
            CREATE INDEX sessions_user ON sessions(user_id);
            CREATE TABLE login_tokens (
                token TEXT PRIMARY KEY,
                user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
                expires_at INTEGER NOT NULL,
                used_at INTEGER
            );
            CREATE TABLE calendars (
                id INTEGER PRIMARY KEY,
                title TEXT NOT NULL,
                owner_id INTEGER NOT NULL REFERENCES users(id),
                year INTEGER NOT NULL,
                distribution TEXT NOT NULL DEFAULT 'alternating',
                appreciation_day INTEGER NOT NULL,
                appreciation_surprise INTEGER NOT NULL DEFAULT 0,
                final_word TEXT NOT NULL DEFAULT '',
                open_time TEXT NOT NULL DEFAULT '06:00',
                autofill INTEGER NOT NULL DEFAULT 1,
                seed TEXT NOT NULL,
                created_at INTEGER NOT NULL
            );
            CREATE TABLE members (
                calendar_id INTEGER NOT NULL REFERENCES calendars(id) ON DELETE CASCADE,
                user_id INTEGER NOT NULL REFERENCES users(id),
                role TEXT NOT NULL CHECK (role IN ('owner', 'partner')),
                notify_time TEXT NOT NULL DEFAULT '06:30',
                joined_at INTEGER NOT NULL,
                PRIMARY KEY (calendar_id, user_id),
                UNIQUE (calendar_id, role)
            );
            CREATE INDEX members_user ON members(user_id);
            CREATE TABLE invites (
                id INTEGER PRIMARY KEY,
                calendar_id INTEGER NOT NULL REFERENCES calendars(id) ON DELETE CASCADE,
                token_hash TEXT NOT NULL UNIQUE,
                created_at INTEGER NOT NULL,
                expires_at INTEGER NOT NULL,
                used_at INTEGER,
                used_by INTEGER,
                revoked_at INTEGER
            );
            CREATE TABLE doors (
                id INTEGER PRIMARY KEY,
                calendar_id INTEGER NOT NULL REFERENCES calendars(id) ON DELETE CASCADE,
                day INTEGER NOT NULL,
                author_role TEXT CHECK (author_role IN ('owner', 'partner')),
                kind TEXT NOT NULL DEFAULT 'regular' CHECK (kind IN ('regular', 'appreciation', 'finale', 'practice')),
                type TEXT,
                content_json TEXT,
                solution_json TEXT,
                deadline TEXT,
                status TEXT NOT NULL DEFAULT 'empty' CHECK (status IN ('empty', 'filled', 'done')),
                auto INTEGER NOT NULL DEFAULT 0,
                first_start INTEGER,
                done_at INTEGER,
                updated_at INTEGER NOT NULL
            );
            CREATE INDEX doors_calendar ON doors(calendar_id, day);
            CREATE TABLE rooms (
                door_id INTEGER PRIMARY KEY REFERENCES doors(id) ON DELETE CASCADE,
                state TEXT NOT NULL DEFAULT 'waiting',
                start_at INTEGER,
                data_json TEXT NOT NULL DEFAULT '{}',
                updated_at INTEGER NOT NULL
            );
            CREATE TABLE presence (
                door_id INTEGER NOT NULL REFERENCES doors(id) ON DELETE CASCADE,
                user_id INTEGER NOT NULL,
                seen_at INTEGER NOT NULL,
                PRIMARY KEY (door_id, user_id)
            );
            CREATE TABLE plays (
                door_id INTEGER NOT NULL REFERENCES doors(id) ON DELETE CASCADE,
                user_id INTEGER NOT NULL,
                started_at INTEGER,
                solo INTEGER NOT NULL DEFAULT 0,
                state_json TEXT NOT NULL DEFAULT '{}',
                finished_at INTEGER,
                PRIMARY KEY (door_id, user_id)
            );
            CREATE TABLE scores (
                door_id INTEGER NOT NULL REFERENCES doors(id) ON DELETE CASCADE,
                user_id INTEGER NOT NULL,
                points INTEGER NOT NULL,
                note TEXT,
                created_at INTEGER NOT NULL,
                PRIMARY KEY (door_id, user_id)
            );
            CREATE TABLE appreciations (
                calendar_id INTEGER NOT NULL REFERENCES calendars(id) ON DELETE CASCADE,
                author_id INTEGER NOT NULL,
                position INTEGER NOT NULL CHECK (position BETWEEN 1 AND 3),
                text TEXT NOT NULL,
                photo TEXT,
                updated_at INTEGER NOT NULL,
                PRIMARY KEY (calendar_id, author_id, position)
            );
            CREATE TABLE proofs (
                id INTEGER PRIMARY KEY,
                door_id INTEGER NOT NULL REFERENCES doors(id) ON DELETE CASCADE,
                user_id INTEGER NOT NULL,
                kind TEXT NOT NULL CHECK (kind IN ('photo', 'text', 'done')),
                text TEXT,
                photo TEXT,
                submitted_at INTEGER NOT NULL,
                confirmed_at INTEGER,
                rejected_at INTEGER
            );
            CREATE INDEX proofs_door ON proofs(door_id);
            CREATE TABLE vouchers (
                id INTEGER PRIMARY KEY,
                door_id INTEGER NOT NULL UNIQUE REFERENCES doors(id) ON DELETE CASCADE,
                recipient_id INTEGER NOT NULL,
                text TEXT NOT NULL,
                photo TEXT,
                created_at INTEGER NOT NULL,
                redeemed_at INTEGER
            );
            CREATE TABLE files (
                id TEXT PRIMARY KEY,
                calendar_id INTEGER NOT NULL REFERENCES calendars(id) ON DELETE CASCADE,
                user_id INTEGER NOT NULL,
                scope TEXT,
                width INTEGER,
                height INTEGER,
                created_at INTEGER NOT NULL
            );
            CREATE TABLE push_subscriptions (
                id INTEGER PRIMARY KEY,
                user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
                endpoint TEXT NOT NULL UNIQUE,
                keys_json TEXT NOT NULL,
                created_at INTEGER NOT NULL
            );
            CREATE TABLE push_queue (
                id INTEGER PRIMARY KEY,
                user_id INTEGER NOT NULL,
                title TEXT NOT NULL,
                body TEXT NOT NULL,
                url TEXT NOT NULL DEFAULT '/',
                tag TEXT,
                created_at INTEGER NOT NULL,
                sent_at INTEGER
            );
            CREATE TABLE sent (
                key TEXT PRIMARY KEY,
                sent_at INTEGER NOT NULL
            );
            CREATE TABLE kv (
                key TEXT PRIMARY KEY,
                value TEXT NOT NULL
            );
            SQL,
        // Bonus-Duelle: zusätzliche Türchen, die die App an zufälligen Tagen einsetzt
        2 => <<<'SQL'
            ALTER TABLE doors ADD COLUMN bonus INTEGER NOT NULL DEFAULT 0;
            ALTER TABLE calendars ADD COLUMN bonus_count INTEGER NOT NULL DEFAULT 6;
            SQL,
        // „X ist online“: zuletzt gesehen und Abschalter je Kalender
        3 => <<<'SQL'
            ALTER TABLE users ADD COLUMN last_seen INTEGER;
            ALTER TABLE members ADD COLUMN notify_online INTEGER NOT NULL DEFAULT 1;
            SQL,
    ];

    public static function get(): PDO
    {
        if (self::$pdo === null) {
            self::$pdo = self::connect(Config::dbPath());
        }
        return self::$pdo;
    }

    public static function connect(string $path): PDO
    {
        if ($path !== ':memory:' && !is_dir(dirname($path))) {
            mkdir(dirname($path), 0775, true);
        }
        $pdo = new PDO("sqlite:$path", null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        if ($path !== ':memory:') {
            $pdo->exec('PRAGMA journal_mode = WAL');
        }
        $pdo->exec('PRAGMA foreign_keys = ON');
        $pdo->exec('PRAGMA busy_timeout = 5000');
        self::migrate($pdo);
        return $pdo;
    }

    /** Für Tests. */
    public static function use(PDO $pdo): void
    {
        self::$pdo = $pdo;
    }

    public static function migrate(PDO $pdo): int
    {
        $version = (int) $pdo->query('PRAGMA user_version')->fetchColumn();
        foreach (self::MIGRATIONS as $n => $sql) {
            if ($n <= $version) {
                continue;
            }
            $pdo->exec('BEGIN IMMEDIATE');
            try {
                // eine andere Anfrage kann die Migration inzwischen erledigt haben
                if ((int) $pdo->query('PRAGMA user_version')->fetchColumn() < $n) {
                    $pdo->exec($sql);
                    $pdo->exec('PRAGMA user_version = ' . $n);
                }
                $pdo->exec('COMMIT');
            } catch (\Throwable $e) {
                $pdo->exec('ROLLBACK');
                throw $e;
            }
            $version = $n;
        }
        return $version;
    }

    /** $fn in BEGIN IMMEDIATE, damit gleichzeitige Anfragen sich an der Schreibsperre anstellen. */
    public static function transaction(callable $fn): mixed
    {
        $pdo = self::get();
        if ($pdo->inTransaction()) {
            return $fn($pdo);
        }
        $pdo->exec('BEGIN IMMEDIATE');
        try {
            $result = $fn($pdo);
            $pdo->exec('COMMIT');
            return $result;
        } catch (\Throwable $e) {
            $pdo->exec('ROLLBACK');
            throw $e;
        }
    }

    public static function one(string $sql, array $params = []): ?array
    {
        $st = self::get()->prepare($sql);
        $st->execute($params);
        $row = $st->fetch();
        return $row === false ? null : $row;
    }

    public static function all(string $sql, array $params = []): array
    {
        $st = self::get()->prepare($sql);
        $st->execute($params);
        return $st->fetchAll();
    }

    public static function value(string $sql, array $params = []): mixed
    {
        $st = self::get()->prepare($sql);
        $st->execute($params);
        $v = $st->fetchColumn();
        return $v === false ? null : $v;
    }

    public static function run(string $sql, array $params = []): int
    {
        $st = self::get()->prepare($sql);
        $st->execute($params);
        return $st->rowCount();
    }

    public static function insert(string $sql, array $params = []): int
    {
        self::run($sql, $params);
        return (int) self::get()->lastInsertId();
    }

    public static function kvGet(string $key): ?string
    {
        $v = self::value('SELECT value FROM kv WHERE key = ?', [$key]);
        return $v === null ? null : (string) $v;
    }

    public static function kvSet(string $key, string $value): void
    {
        self::run('INSERT INTO kv (key, value) VALUES (?, ?) ON CONFLICT(key) DO UPDATE SET value = excluded.value', [$key, $value]);
    }

    /** Einmal-Merker (z. B. für Benachrichtigungen): true nur beim ersten Aufruf mit diesem Schlüssel. */
    public static function once(string $key): bool
    {
        return self::run('INSERT OR IGNORE INTO sent (key, sent_at) VALUES (?, ?)', [$key, Clock::now()]) === 1;
    }
}
