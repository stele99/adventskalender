<?php
declare(strict_types=1);

namespace Advent;

use Advent\Http\HttpError;

/**
 * „Was ich an dir schätze“: beide tragen verdeckt je 3 Dinge ein. Bis zum Vorabend 22:00 änderbar,
 * danach fest (leere Felder lassen sich noch füllen). Aufgedeckt wird gemeinsam, gemischt mit festem
 * Seed, nie mehr als 2 Karten in Folge von derselben Person.
 */
final class Appreciations
{
    public const COUNT = 3;
    public const MAX_TEXT = 280;

    public static function door(array $cal): ?array
    {
        return Db::one("SELECT * FROM doors WHERE calendar_id = ? AND kind = 'appreciation'", [$cal['id']]);
    }

    /**
     * Ab wann ausgefüllte Einträge fest sind: am Vorabend 22 Uhr. Bei „Überraschung“ erst mit dem
     * Aufdecken selbst – sonst verriete die Sperre am Vorabend den geheimen Tag.
     */
    public static function lockAt(array $cal): int
    {
        return $cal['appreciation_surprise']
            ? Schedule::openAt($cal, (int) $cal['appreciation_day'])
            : Schedule::eveCutoff($cal, (int) $cal['appreciation_day']);
    }

    public static function locked(array $cal): bool
    {
        return Clock::now() >= self::lockAt($cal);
    }

    /** @return array<int,array> position => Eintrag */
    public static function mine(int $calId, int $uid): array
    {
        $out = [];
        foreach (Db::all('SELECT position, text, photo FROM appreciations WHERE calendar_id = ? AND author_id = ? ORDER BY position', [$calId, $uid]) as $r) {
            $out[(int) $r['position']] = ['position' => (int) $r['position'], 'text' => $r['text'], 'photo' => $r['photo']];
        }
        return $out;
    }

    public static function count(int $calId, int $uid): int
    {
        return (int) Db::value("SELECT COUNT(*) FROM appreciations WHERE calendar_id = ? AND author_id = ? AND text != ''", [$calId, $uid]);
    }

    public static function complete(array $cal): bool
    {
        $members = Calendars::members((int) $cal['id']);
        if (count($members) < 2) {
            return false;
        }
        foreach ($members as $m) {
            if (self::count((int) $cal['id'], (int) $m['id']) < self::COUNT) {
                return false;
            }
        }
        return true;
    }

    /** @param list<array<string,mixed>> $items ungeprüfte Eingaben (position, text, photo) */
    public static function save(array $cal, int $uid, array $items): void
    {
        $locked = self::locked($cal);
        $existing = self::mine((int) $cal['id'], $uid);
        $door = self::door($cal);
        if ($door && $door['status'] === 'done') {
            throw HttpError::invalid('Die Karten sind schon aufgedeckt.');
        }
        Db::transaction(function () use ($items, $cal, $uid, $locked, $existing) {
            foreach ($items as $item) {
                $pos = (int) ($item['position'] ?? 0);
                if ($pos < 1 || $pos > self::COUNT) {
                    continue;
                }
                $text = Text::clean($item['text'] ?? '', self::MAX_TEXT);
                $photo = !empty($item['photo']) ? Files::requireOwn((string) $item['photo'], (int) $cal['id'], $uid) : null;
                $old = $existing[$pos] ?? null;
                if ($locked && $old && $old['text'] !== '') {
                    if ($old['text'] !== $text || $old['photo'] !== $photo) {
                        throw HttpError::invalid($cal['appreciation_surprise'] ? 'Die Einträge sind jetzt fest.' : 'Seit dem Vorabend um 22:00 Uhr sind die Einträge fest.');
                    }
                    continue;
                }
                if ($text === '') {
                    Db::run('DELETE FROM appreciations WHERE calendar_id = ? AND author_id = ? AND position = ?', [$cal['id'], $uid, $pos]);
                    continue;
                }
                Db::run('INSERT INTO appreciations (calendar_id, author_id, position, text, photo, updated_at) VALUES (?, ?, ?, ?, ?, ?)
                    ON CONFLICT(calendar_id, author_id, position) DO UPDATE SET text = excluded.text, photo = excluded.photo, updated_at = excluded.updated_at',
                    [$cal['id'], $uid, $pos, $text, $photo, Clock::now()]);
                if ($photo) {
                    Files::attach($photo, 'appr:' . $cal['id']);
                }
            }
        });
    }

    /**
     * Reihenfolge der 6 Karten: zufällig aus dem Seed des Kalenders, aber nie mehr als 2 in Folge von derselben Person.
     * @param list<int> $uids [Ersteller, Partner]
     * @return list<array{author:int,position:int}>
     */
    public static function deck(string $seed, array $uids): array
    {
        $cards = [];
        foreach ($uids as $u) {
            for ($p = 1; $p <= self::COUNT; $p++) {
                $cards[] = ['author' => $u, 'position' => $p];
            }
        }
        $rng = new Rng($seed . ':deck');
        for ($try = 0; $try < 200; $try++) {
            $deck = $rng->shuffle($cards);
            if (self::validDeck($deck)) {
                return $deck;
            }
        }
        // Rückfall (praktisch unerreichbar): streng abwechselnd
        $a = array_values(array_filter($cards, fn($c) => $c['author'] === $uids[0]));
        $b = array_values(array_filter($cards, fn($c) => $c['author'] !== $uids[0]));
        $out = [];
        for ($i = 0; $i < self::COUNT; $i++) {
            $out[] = $a[$i];
            $out[] = $b[$i];
        }
        return $out;
    }

    public static function validDeck(array $deck): bool
    {
        $run = 0;
        $last = null;
        foreach ($deck as $c) {
            $run = $c['author'] === $last ? $run + 1 : 1;
            $last = $c['author'];
            if ($run > 2) {
                return false;
            }
        }
        return true;
    }

    /** Aufgedeckte Karten in Reihenfolge (für Raum, Zusammenfassung und Finale). */
    public static function cards(array $cal, int $limit = 6): array
    {
        $members = Calendars::members((int) $cal['id']);
        if (!isset($members['owner'], $members['partner'])) {
            return [];
        }
        $byId = [];
        foreach ($members as $m) {
            $byId[(int) $m['id']] = $m;
        }
        $rows = [];
        foreach (Db::all('SELECT * FROM appreciations WHERE calendar_id = ?', [$cal['id']]) as $r) {
            $rows[$r['author_id'] . ':' . $r['position']] = $r;
        }
        $out = [];
        foreach (array_slice(self::deck((string) $cal['seed'], [(int) $members['owner']['id'], (int) $members['partner']['id']]), 0, $limit) as $card) {
            $r = $rows[$card['author'] . ':' . $card['position']] ?? null;
            $author = $byId[$card['author']];
            $about = $author['role'] === 'owner' ? $members['partner'] : $members['owner'];
            $out[] = ['author' => (int) $author['id'], 'authorName' => explode(' ', $author['name'])[0], 'aboutName' => explode(' ', $about['name'])[0],
                'text' => $r['text'] ?? '', 'photo' => $r['photo'] ?? null];
        }
        return $out;
    }
}
