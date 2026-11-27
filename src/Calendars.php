<?php
declare(strict_types=1);

namespace Advent;

use Advent\Http\HttpError;

/** Kalender anlegen, einladen, beitreten, Einstellungen, Lösungswort und Punktestand. */
final class Calendars
{
    public const MAX_WORD = 23;
    public const INVITE_DAYS = 7;
    public const DISTRIBUTIONS = ['alternating', 'both'];

    public static function find(int $id): ?array
    {
        return Db::one('SELECT * FROM calendars WHERE id = ?', [$id]);
    }

    /** @return list<array> Kalender des Nutzers mit seiner Rolle */
    public static function forUser(int $uid): array
    {
        return Db::all('SELECT c.*, m.role FROM calendars c JOIN members m ON m.calendar_id = c.id WHERE m.user_id = ? ORDER BY c.year DESC, c.id DESC', [$uid]);
    }

    /** @return array<string,array> role => Nutzer (mit notify_time) */
    public static function members(int $calId): array
    {
        $out = [];
        foreach (Db::all('SELECT u.id, u.name, u.email, u.avatar_url, u.last_seen, m.role, m.notify_time, m.notify_online, m.joined_at FROM members m JOIN users u ON u.id = m.user_id WHERE m.calendar_id = ?', [$calId]) as $m) {
            $out[$m['role']] = $m;
        }
        return $out;
    }

    public static function role(int $calId, int $uid): ?string
    {
        $r = Db::value('SELECT role FROM members WHERE calendar_id = ? AND user_id = ?', [$calId, $uid]);
        return $r === null ? null : (string) $r;
    }

    /** @return array{0:array,1:string} Kalender und Rolle, sonst 404/403 */
    public static function requireMember(int $calId, int $uid): array
    {
        $cal = self::find($calId) ?? throw HttpError::notFound('Kalender nicht gefunden.');
        $role = self::role($calId, $uid) ?? throw HttpError::forbidden('Das ist nicht dein Kalender.');
        return [$cal, $role];
    }

    public static function create(array $user, array $in): array
    {
        $title = Text::clean($in['title'] ?? '', 80);
        if ($title === '') {
            throw HttpError::invalid('Bitte gib dem Kalender einen Titel.');
        }
        $distribution = in_array($in['distribution'] ?? '', self::DISTRIBUTIONS, true) ? $in['distribution'] : 'alternating';
        $word = self::cleanWord((string) ($in['final_word'] ?? ''));
        $seed = bin2hex(random_bytes(16));
        $surprise = ($in['appreciation_day'] ?? '') === 'surprise';
        if ($surprise) {
            $day = (new Rng($seed . ':appreciation'))->int(8, 20);
        } else {
            $day = (int) ($in['appreciation_day'] ?? 13);
            if ($day < 2 || $day > 23) {
                throw HttpError::invalid('Der Tag für „Was ich an dir schätze“ muss zwischen dem 2. und 23. Dezember liegen.');
            }
        }
        $openTime = Schedule::validTime((string) ($in['open_time'] ?? '')) ? $in['open_time'] : '06:00';
        $autofill = array_key_exists('autofill', $in) ? (!empty($in['autofill']) ? 1 : 0) : 1;
        $bonus = array_key_exists('bonus_count', $in) ? max(0, min(Bonus::MAX, (int) $in['bonus_count'])) : 6;
        $prefill = isset(Prefill::MODES[$in['prefill'] ?? '']) ? $in['prefill'] : 'half';
        $year = Schedule::yearForNew();

        return Db::transaction(function () use ($user, $title, $distribution, $word, $seed, $day, $surprise, $openTime, $year, $autofill, $bonus, $prefill) {
            $now = Clock::now();
            $id = Db::insert('INSERT INTO calendars (title, owner_id, year, distribution, appreciation_day, appreciation_surprise, final_word, open_time, autofill, bonus_count, seed, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [$title, $user['id'], $year, $distribution, $day, $surprise ? 1 : 0, $word, $openTime, $autofill, $bonus, $seed, $now]);
            Db::run('INSERT INTO members (calendar_id, user_id, role, joined_at) VALUES (?, ?, ?, ?)', [$id, $user['id'], 'owner', $now]);
            $door = fn(int $d, ?string $author, string $kind = 'regular', ?string $type = null, string $status = 'empty') =>
                Db::run('INSERT INTO doors (calendar_id, day, author_role, kind, type, status, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?)', [$id, $d, $author, $kind, $type, $status, $now]);
            for ($d = 1; $d <= 23; $d++) {
                if ($d === $day && !$surprise) {
                    $door($d, null, 'appreciation', 'appreciation', 'filled');
                    continue;
                }
                if ($distribution === 'both') {
                    $door($d, 'owner');
                    $door($d, 'partner');
                } else {
                    $door($d, $d % 2 === 1 ? 'owner' : 'partner');
                }
                if ($d === $day && $surprise) {
                    // bei „Überraschung“ zusätzlich, damit die Liste „Meine Türchen“ den Tag nicht verrät
                    $door($d, null, 'appreciation', 'appreciation', 'filled');
                }
            }
            $door(24, null, 'finale', 'finale', 'filled');
            $cal = self::find($id);
            Prefill::run($cal, $prefill);
            Bonus::sync($cal);
            return $cal;
        });
    }

    public static function cleanWord(string $word): string
    {
        $word = mb_strtoupper((string) preg_replace('/[^\p{L}\p{N}]/u', '', $word));
        if (mb_strlen($word) > self::MAX_WORD) {
            throw HttpError::invalid('Das Lösungswort darf höchstens ' . self::MAX_WORD . ' Buchstaben haben.');
        }
        return $word;
    }

    public static function update(array $cal, string $role, array $in): void
    {
        if ($role !== 'owner') {
            throw HttpError::forbidden('Einstellungen ändert nur, wer den Kalender angelegt hat.');
        }
        $title = array_key_exists('title', $in) ? Text::clean($in['title'], 80) : $cal['title'];
        if ($title === '') {
            throw HttpError::invalid('Der Titel darf nicht leer sein.');
        }
        $open = array_key_exists('open_time', $in) ? (string) $in['open_time'] : $cal['open_time'];
        if (!Schedule::validTime($open)) {
            throw HttpError::invalid('Bitte eine Uhrzeit wie 06:00 angeben.');
        }
        $autofill = array_key_exists('autofill', $in) ? (!empty($in['autofill']) ? 1 : 0) : (int) $cal['autofill'];
        $word = $cal['final_word'];
        if (array_key_exists('final_word', $in)) {
            if (Schedule::currentDay($cal) >= 1 && self::cleanWord((string) $in['final_word']) !== $cal['final_word']) {
                throw HttpError::invalid('Das Lösungswort lässt sich nach dem 1. Türchen nicht mehr ändern.');
            }
            $word = self::cleanWord((string) $in['final_word']);
        }
        $bonus = array_key_exists('bonus_count', $in) ? max(0, min(Bonus::MAX, (int) $in['bonus_count'])) : (int) $cal['bonus_count'];
        Db::run('UPDATE calendars SET title = ?, open_time = ?, autofill = ?, final_word = ?, bonus_count = ? WHERE id = ?', [$title, $open, $autofill, $word, $bonus, $cal['id']]);
        Bonus::sync(self::find((int) $cal['id']));
    }

    public static function delete(array $cal, string $role): void
    {
        if ($role !== 'owner') {
            throw HttpError::forbidden('Löschen darf nur, wer den Kalender angelegt hat.');
        }
        Db::transaction(function () use ($cal) {
            Db::run('DELETE FROM calendars WHERE id = ?', [$cal['id']]);
        });
        Files::deleteCalendar((int) $cal['id']);
    }

    public static function setNotifyOnline(int $calId, int $uid, bool $on): void
    {
        Db::run('UPDATE members SET notify_online = ? WHERE calendar_id = ? AND user_id = ?', [$on ? 1 : 0, $calId, $uid]);
    }

    public static function setNotifyTime(int $calId, int $uid, string $time): void
    {
        if (!Schedule::validTime($time)) {
            throw HttpError::invalid('Bitte eine Uhrzeit wie 06:30 angeben.');
        }
        Db::run('UPDATE members SET notify_time = ? WHERE calendar_id = ? AND user_id = ?', [$time, $calId, $uid]);
    }

    // ---------------------------------------------------------------- Einladung

    /** Neuer Link mit 32 Byte Zufall; gespeichert wird nur der Hash. Ein neuer Link macht den alten ungültig. */
    public static function createInvite(array $cal, string $role): string
    {
        if ($role !== 'owner') {
            throw HttpError::forbidden('Einladen kann nur, wer den Kalender angelegt hat.');
        }
        if (isset(self::members((int) $cal['id'])['partner'])) {
            throw HttpError::invalid('Der Kalender ist schon voll.');
        }
        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $now = Clock::now();
        Db::transaction(function () use ($cal, $token, $now) {
            Db::run('UPDATE invites SET revoked_at = ? WHERE calendar_id = ? AND used_at IS NULL AND revoked_at IS NULL', [$now, $cal['id']]);
            Db::run('INSERT INTO invites (calendar_id, token_hash, created_at, expires_at) VALUES (?, ?, ?, ?)',
                [$cal['id'], hash('sha256', $token), $now, $now + self::INVITE_DAYS * 86400]);
        });
        return $token;
    }

    public static function activeInvite(int $calId): ?array
    {
        return Db::one('SELECT * FROM invites WHERE calendar_id = ? AND used_at IS NULL AND revoked_at IS NULL AND expires_at > ? ORDER BY id DESC LIMIT 1', [$calId, Clock::now()]);
    }

    /** Was die Einladungsseite vor dem Beitritt zeigen darf. */
    public static function inviteInfo(string $token): array
    {
        $inv = Db::one('SELECT * FROM invites WHERE token_hash = ?', [hash('sha256', $token)]);
        $cal = $inv ? self::find((int) $inv['calendar_id']) : null;
        if (!$inv || !$cal) {
            return ['valid' => false, 'reason' => 'Diesen Einladungslink gibt es nicht.'];
        }
        $owner = self::members((int) $cal['id'])['owner'] ?? null;
        $base = ['title' => $cal['title'], 'owner' => $owner['name'] ?? '', 'calendarId' => (int) $cal['id']];
        $reason = match (true) {
            $inv['used_at'] !== null => 'Dieser Link wurde schon eingelöst.',
            $inv['revoked_at'] !== null => 'Dieser Link ist nicht mehr gültig, es gibt einen neueren.',
            (int) $inv['expires_at'] <= Clock::now() => 'Dieser Link ist abgelaufen (7 Tage). Bitte um einen neuen.',
            default => null,
        };
        return $base + ['valid' => $reason === null, 'reason' => $reason];
    }

    public static function join(string $token, array $user): array
    {
        return Db::transaction(function () use ($token, $user) {
            $inv = Db::one('SELECT * FROM invites WHERE token_hash = ?', [hash('sha256', $token)]) ?? throw HttpError::notFound('Diesen Einladungslink gibt es nicht.');
            $cal = self::find((int) $inv['calendar_id']) ?? throw HttpError::notFound('Kalender nicht gefunden.');
            $role = self::role((int) $cal['id'], (int) $user['id']);
            if ($role !== null) {
                return $cal;   // schon Mitglied (z. B. Link zweimal geöffnet)
            }
            $info = self::inviteInfo($token);
            if (!$info['valid']) {
                throw HttpError::invalid($info['reason']);
            }
            if (isset(self::members((int) $cal['id'])['partner'])) {
                throw HttpError::invalid('Der Kalender ist schon voll.');
            }
            $now = Clock::now();
            Db::run('INSERT INTO members (calendar_id, user_id, role, joined_at) VALUES (?, ?, ?, ?)', [$cal['id'], $user['id'], 'partner', $now]);
            Db::run('UPDATE invites SET used_at = ?, used_by = ? WHERE id = ?', [$now, $user['id'], $inv['id']]);
            $owner = self::members((int) $cal['id'])['owner'];
            Push::queue((int) $owner['id'], $user['name'] . ' ist dabei', 'Euer Adventskalender „' . $cal['title'] . '“ ist jetzt komplett.', '/#/c/' . $cal['id']);
            return $cal;
        });
    }

    // ---------------------------------------------------------------- Lösungswort und Punkte

    /** Türchen-Tag je Buchstabe: gleichmäßig über 1–23 verteilt (bei 23 Buchstaben einer pro Tag). */
    public static function letterDays(int $length): array
    {
        $days = [];
        for ($i = 0; $i < $length; $i++) {
            $days[] = 1 + intdiv($i * 23, max(1, $length));
        }
        return $days;
    }

    /** @return list<array{day:int,letter:?string}> nur freigespielte Buchstaben, der Rest null */
    public static function letters(array $cal, bool $all = false): array
    {
        $chars = mb_str_split((string) $cal['final_word']);
        $doneDays = array_map('intval', array_column(Db::all("SELECT DISTINCT day FROM doors WHERE calendar_id = ? AND status = 'done' AND kind IN ('regular', 'appreciation') AND bonus = 0", [$cal['id']]), 'day'));
        $out = [];
        foreach (self::letterDays(count($chars)) as $i => $day) {
            $out[] = ['day' => $day, 'letter' => ($all || in_array($day, $doneDays, true)) ? $chars[$i] : null];
        }
        return $out;
    }

    /** @return array<int,int> user_id => Punkte */
    public static function totals(int $calId): array
    {
        $out = [];
        foreach (Db::all("SELECT s.user_id, SUM(s.points) AS p FROM scores s JOIN doors d ON d.id = s.door_id WHERE d.calendar_id = ? AND d.kind != 'practice' GROUP BY s.user_id", [$calId]) as $r) {
            $out[(int) $r['user_id']] = (int) $r['p'];
        }
        return $out;
    }
}
