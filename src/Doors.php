<?php
declare(strict_types=1);

namespace Advent;

use Advent\Http\HttpError;
use Advent\Types\Ctx;
use Advent\Types\DoorType;
use Advent\Types\Registry;

/**
 * Türchen: Sichtbarkeit, Befüllen, Live-Raum und Aktionen.
 *
 * Inhalte des Gegenübers liefert der Server erst ab Öffnungszeit aus (Serverzeit, Europe/Berlin).
 * Live-Raum: Sind beide da, setzt der Server einen gemeinsamen Start 3,5 s in der Zukunft
 * (Zeitstempel vom Server). Gemessen wird danach lokal auf jedem Handy.
 */
final class Doors
{
    /** So lange gilt jemand nach dem letzten Abruf als „im Raum“. */
    public const PRESENCE_MS = 4000;
    public const COUNTDOWN_MS = 3500;

    public static function find(int $id): ?array
    {
        return Db::one('SELECT * FROM doors WHERE id = ?', [$id]);
    }

    /** @return array{0:Ctx,1:DoorType} */
    public static function load(int $doorId, int $uid): array
    {
        $door = self::find($doorId) ?? throw HttpError::notFound('Türchen nicht gefunden.');
        [$cal, $role] = Calendars::requireMember((int) $door['calendar_id'], $uid);
        $ctx = new Ctx($door, $cal, Calendars::members((int) $cal['id']), $uid, $role);
        $type = $door['type'] ? Registry::find($door['type']) : null;
        return [$ctx, $type];
    }

    public static function opensAt(array $cal, array $door): int
    {
        return $door['kind'] === 'practice' ? 0 : Schedule::openAt($cal, (int) $door['day']);
    }

    /** Offen = Öffnungszeit erreicht; das Schätzen-Türchen zusätzlich erst, wenn beide fertig eingetragen haben. */
    public static function isOpen(array $cal, array $door): bool
    {
        if ($door['kind'] === 'practice') {
            return true;
        }
        if (Clock::now() < self::opensAt($cal, $door)) {
            return false;
        }
        if ($door['kind'] === 'appreciation' && $door['status'] !== 'done') {
            return Appreciations::complete($cal);
        }
        return true;
    }

    /** Darf dieser Nutzer den Inhalt sehen? Der Ersteller immer, alle anderen erst ab Öffnung. */
    public static function contentVisible(Ctx $c): bool
    {
        return $c->isAuthor() || self::isOpen($c->cal, $c->door);
    }

    // ---------------------------------------------------------------- Befüllen

    public static function fill(Ctx $c, string $typeKey, array $data, ?string $deadline): void
    {
        if ($c->door['kind'] !== 'regular' || !$c->isAuthor()) {
            throw HttpError::forbidden('Dieses Türchen befüllt jemand anderes.');
        }
        if (Clock::now() >= self::opensAt($c->cal, $c->door)) {
            throw HttpError::invalid('Das Türchen ist schon offen und lässt sich nicht mehr ändern.');
        }
        $type = Registry::get($typeKey);
        if (!empty($type->meta()['special'])) {
            throw HttpError::invalid('Diesen Typ setzt die App selbst ein.');
        }
        [$content, $solution] = $type->normalize($data, (int) $c->cal['id'], $c->uid);
        $dl = null;
        if ($type->hasDeadline()) {
            $dl = $deadline && Schedule::validTime($deadline) ? $deadline : Schedule::EVE;
            if ($dl <= $c->cal['open_time']) {
                throw HttpError::invalid('Die Frist muss nach der Öffnungszeit (' . $c->cal['open_time'] . ' Uhr) liegen.');
            }
        }
        Db::transaction(function () use ($c, $typeKey, $content, $solution, $dl, $type) {
            Db::run("UPDATE doors SET type = ?, content_json = ?, solution_json = ?, deadline = ?, status = 'filled', auto = 0, updated_at = ? WHERE id = ?", [
                $typeKey, json_encode($content, JSON_UNESCAPED_UNICODE), json_encode($solution, JSON_UNESCAPED_UNICODE), $dl, Clock::now(), $c->doorId(),
            ]);
            foreach ($type->photos($content) as $fileId) {
                Files::attach($fileId, 'door:' . $c->doorId());
            }
        });
    }

    public static function clear(Ctx $c): void
    {
        if ($c->door['kind'] !== 'regular' || !$c->isAuthor()) {
            throw HttpError::forbidden('Dieses Türchen befüllt jemand anderes.');
        }
        if (Clock::now() >= self::opensAt($c->cal, $c->door)) {
            throw HttpError::invalid('Das Türchen ist schon offen.');
        }
        Db::run("UPDATE doors SET type = NULL, content_json = NULL, solution_json = NULL, deadline = NULL, status = 'empty', auto = 0, updated_at = ? WHERE id = ?", [Clock::now(), $c->doorId()]);
    }

    /** Inhalt zurück in Formularform (nur für den Ersteller). */
    public static function editData(DoorType $type, array $content, array $solution): array
    {
        $out = [];
        foreach ($type->fields() as $f) {
            $n = $f['name'];
            if ($f['kind'] === 'list') {
                $items = [];
                foreach (($content[$n] ?? []) as $i => $item) {
                    $items[] = $item + ($solution[$n][$i] ?? []);
                }
                $out[$n] = $items;
            } else {
                $out[$n] = $content[$n] ?? $solution[$n] ?? '';
            }
        }
        return $out;
    }

    // ---------------------------------------------------------------- Ansicht

    public static function view(Ctx $c, ?DoorType $type, bool $poll = false): array
    {
        $open = self::isOpen($c->cal, $c->door);
        if ($poll && $open && $type && $type->live() && !$c->done()) {
            self::tick($c, $type);
        }
        $meta = $type?->meta();
        $visible = self::contentVisible($c);
        $out = [
            'door' => [
                'id' => $c->doorId(),
                'calendarId' => (int) $c->cal['id'],
                'day' => (int) $c->door['day'],
                'kind' => $c->door['kind'],
                'bonus' => (bool) ($c->door['bonus'] ?? false),
                'status' => $c->door['status'],
                'type' => $visible ? $c->door['type'] : null,
                'label' => $visible ? ($meta['label'] ?? null) : null,
                'group' => $visible ? ($meta['group'] ?? null) : null,
                'mode' => $visible ? ($meta['mode'] ?? null) : null,
                'icon' => $visible ? ($meta['icon'] ?? null) : null,
                'about' => $visible ? ($meta['about'] ?? null) : null,
                'auto' => (bool) $c->door['auto'],
                'opensAt' => self::opensAt($c->cal, $c->door),
                'open' => $open,
                'isAuthor' => $c->isAuthor(),
                'isRecipient' => $c->isRecipient(),
                'author' => $c->door['author_role'] ? $c->firstName($c->authorId()) : null,
                'recipient' => $c->door['author_role'] ? $c->firstName($c->recipientId()) : null,
                'deadline' => ($type && $type->hasDeadline() && $c->door['day'] > 0) ? $c->deadline() : null,
                'late' => $type && $type->live() && $c->door['kind'] !== 'practice' && $c->door['day'] > 0 && Schedule::dayOf($c->cal, Clock::now()) !== (int) $c->door['day'] && $c->door['first_start'] === null,
            ],
            'me' => $c->uid,
            'serverMs' => Clock::ms(),
        ];
        if (!$open) {
            if ($c->door['kind'] === 'appreciation') {
                $out['game'] = $type?->view($c);   // zeigt nur Zählstände
            }
            if ($c->isAuthor() && $type && $c->door['kind'] === 'regular') {
                $out['edit'] = ['type' => $c->door['type'], 'deadline' => $c->door['deadline'], 'data' => self::editData($type, $c->content, $c->solution)];
            }
            return $out;
        }
        if (!$type) {
            return $out;   // leer geblieben (Auto-Befüllen aus)
        }
        if ($type->live()) {
            $out['room'] = self::room($c, $type);
        }
        $out['game'] = $type->view($c);
        if ($c->done()) {
            $out['scores'] = $c->scores();
            $out['letter'] = self::letterFor($c);
        }
        return $out;
    }

    private static function letterFor(Ctx $c): ?array
    {
        foreach (Calendars::letters($c->cal) as $i => $l) {
            if ($l['day'] === (int) $c->door['day'] && $l['letter'] !== null) {
                return ['index' => $i, 'letter' => $l['letter'], 'length' => mb_strlen((string) $c->cal['final_word'])];
            }
        }
        return null;
    }

    private static function room(Ctx $c, DoorType $type): array
    {
        $room = Db::one('SELECT * FROM rooms WHERE door_id = ?', [$c->doorId()]) ?? ['state' => 'waiting', 'start_at' => null];
        $present = array_map('intval', array_column(Db::all('SELECT user_id FROM presence WHERE door_id = ? AND seen_at >= ?', [$c->doorId(), Clock::ms() - self::PRESENCE_MS]), 'user_id'));
        $plays = $c->plays();
        $players = $type->players($c);
        return [
            'state' => $c->done() ? 'done' : $room['state'],
            'startAt' => $room['start_at'] !== null ? (int) $room['start_at'] : null,
            'myStart' => $plays[$c->uid]['started_at'] ?? null,
            'present' => $present,
            'players' => $players,
            'started' => array_map(fn($u) => isset($plays[$u]) && $plays[$u]['started_at'] !== null, array_combine($players, $players) ?: []),
            'finished' => array_map(fn($u) => $c->finished($u), array_combine($players, $players) ?: []),
            'solo' => $c->anySolo(),
            'soloAllowed' => $type->soloAllowed(),
            'members' => array_values(array_map(fn($m) => ['id' => (int) $m['id'], 'name' => $m['name'], 'firstName' => explode(' ', $m['name'])[0], 'avatar' => $m['avatar_url']], $c->members)),
        ];
    }

    /** Anwesenheit merken und den gemeinsamen Start auslösen, sobald beide da sind. */
    private static function tick(Ctx $c, DoorType $type): void
    {
        $now = Clock::ms();
        Db::run('INSERT INTO presence (door_id, user_id, seen_at) VALUES (?, ?, ?) ON CONFLICT(door_id, user_id) DO UPDATE SET seen_at = excluded.seen_at', [$c->doorId(), $c->uid, $now]);
        $room = Db::one('SELECT * FROM rooms WHERE door_id = ?', [$c->doorId()]);
        $state = $room['state'] ?? 'waiting';
        $members = $c->memberIds();
        $present = array_map('intval', array_column(Db::all('SELECT user_id FROM presence WHERE door_id = ? AND seen_at >= ?', [$c->doorId(), $now - self::PRESENCE_MS]), 'user_id'));
        if ($state === 'waiting') {
            if (count($members) === 2 && !array_diff($members, $present)) {
                Db::transaction(function () use ($c, $type, $now) {
                    $room = Db::one('SELECT state FROM rooms WHERE door_id = ?', [$c->doorId()]);
                    if (($room['state'] ?? 'waiting') !== 'waiting') {
                        return;   // die andere Anfrage war schneller
                    }
                    self::startRoom($c, $type, $type->players($c), $now + self::COUNTDOWN_MS, false);
                });
            } elseif (!$c->practice() && count($members) === 2 && $c->otherId()) {
                // einmal Bescheid geben, dass jemand im Raum wartet
                $other = $c->otherId();
                $seenOther = (int) Db::value('SELECT seen_at FROM presence WHERE door_id = ? AND user_id = ?', [$c->doorId(), $other]);
                if ($now - $seenOther > 60000 && Db::once('wait:' . $c->doorId() . ':' . $c->uid)) {
                    $what = match ($c->door['kind']) {
                        'finale' => 'beim Finale',
                        'appreciation' => 'bei „Was ich an dir schätze“',
                        default => 'bei Türchen ' . $c->door['day'],
                    };
                    Push::queue($other, $c->firstName($c->uid) . ' wartet', $c->firstName($c->uid) . ' wartet ' . $what . ' auf dich.', '/#/d/' . $c->doorId(), 'wait');
                }
            }
        } elseif ($state === 'running' && in_array($type::KEY, ['appreciation', 'finale'], true)) {
            // gemeinsame Ansicht: wer später kommt, steigt direkt ein
            if (!isset($c->plays()[$c->uid]) || $c->plays()[$c->uid]['started_at'] === null) {
                self::startRoom($c, $type, [$c->uid], $now, false);
            }
        }
    }

    /** @param list<int> $uids */
    private static function startRoom(Ctx $c, DoorType $type, array $uids, int $startMs, bool $solo): void
    {
        $now = Clock::ms();
        Db::run("INSERT INTO rooms (door_id, state, start_at, updated_at) VALUES (?, 'running', ?, ?)
            ON CONFLICT(door_id) DO UPDATE SET state = 'running', start_at = COALESCE(rooms.start_at, excluded.start_at), updated_at = excluded.updated_at", [$c->doorId(), $startMs, $now]);
        foreach ($uids as $uid) {
            Db::run('INSERT INTO plays (door_id, user_id, started_at, solo) VALUES (?, ?, ?, ?)
                ON CONFLICT(door_id, user_id) DO UPDATE SET started_at = COALESCE(plays.started_at, excluded.started_at), solo = excluded.solo',
                [$c->doorId(), $uid, $startMs, $solo ? 1 : 0]);
        }
        if ($c->door['first_start'] === null) {
            Db::run('UPDATE doors SET first_start = ? WHERE id = ? AND first_start IS NULL', [intdiv($startMs, 1000), $c->doorId()]);
            $c->door['first_start'] = intdiv($startMs, 1000);
        }
    }

    // ---------------------------------------------------------------- Aktionen

    public static function act(Ctx $c, ?DoorType $type, string $action, array $body): void
    {
        if (!$type || !self::isOpen($c->cal, $c->door)) {
            throw HttpError::invalid('Dieses Türchen ist noch zu.');
        }
        if ($type->live() && in_array($action, ['solo', 'restart'], true)) {
            if ($c->done()) {
                throw HttpError::invalid('Dieses Türchen ist schon fertig gespielt.');
            }
            if ($action === 'solo') {
                if (!$type->soloAllowed()) {
                    throw HttpError::invalid('Dieses Spiel geht nur zu zweit – warte, bis ' . $c->firstName($c->otherId()) . ' da ist.');
                }
                $players = $type->players($c);
                $shared = in_array($type::KEY, ['appreciation', 'finale'], true);
                if (!$shared && !in_array($c->uid, $players, true)) {
                    throw HttpError::invalid('Bei diesem Türchen spielt ' . $c->firstName($players[0] ?? null) . '.');
                }
                if (isset($c->plays()[$c->uid]) && $c->plays()[$c->uid]['started_at'] !== null) {
                    return;
                }
                Db::transaction(fn() => self::startRoom($c, $type, [$c->uid], Clock::ms() + self::COUNTDOWN_MS, true));
                return;
            }
            // Neu starten: Spielstände weg, neue Runde (neue Verzögerungen bzw. Aufgaben)
            Db::transaction(function () use ($c) {
                $round = (int) ($c->roomData()['round'] ?? 0) + 1;
                Db::run('DELETE FROM plays WHERE door_id = ?', [$c->doorId()]);
                Db::run("INSERT INTO rooms (door_id, state, start_at, data_json, updated_at) VALUES (?, 'waiting', NULL, ?, ?)
                    ON CONFLICT(door_id) DO UPDATE SET state = 'waiting', start_at = NULL, data_json = excluded.data_json, updated_at = excluded.updated_at",
                    [$c->doorId(), json_encode(['round' => $round]), Clock::ms()]);
            });
            return;
        }
        Db::transaction(fn() => $type->act($c, $action, $body));
    }

    // ---------------------------------------------------------------- Üben und Auto-Befüllen

    /** Übungstürchen ohne Punkte, jederzeit spielbar (für den Test mit zwei Handys vor dem 1.12.). */
    public static function practice(array $cal, string $role, string $typeKey, int $uid): int
    {
        $type = Registry::get($typeKey);
        if (!$type->live() || !empty($type->meta()['special'])) {
            throw HttpError::invalid('Üben geht mit den Live-Türchen.');
        }
        if (!Registry::practiceable($type)) {
            throw HttpError::invalid('Dieser Typ braucht eigene Fotos und lässt sich nicht im Übungsraum spielen.');
        }
        $members = Calendars::members((int) $cal['id']);
        if (!isset($members['partner']) && !in_array($typeKey, Registry::AUTOFILL, true)) {
            throw HttpError::invalid('Dafür muss dein Gegenüber erst beitreten. Reaktion und Kopfrechnen gehen auch allein.');
        }
        [$content, $solution] = $type->normalize($type->sample(), (int) $cal['id'], $uid);
        return Db::transaction(function () use ($cal, $role, $typeKey, $content, $solution) {
            Db::run("DELETE FROM doors WHERE calendar_id = ? AND kind = 'practice'", [$cal['id']]);
            return Db::insert("INSERT INTO doors (calendar_id, day, author_role, kind, type, content_json, solution_json, status, updated_at) VALUES (?, 0, ?, 'practice', ?, ?, ?, 'filled', ?)",
                [$cal['id'], $role, $typeKey, json_encode($content, JSON_UNESCAPED_UNICODE), json_encode($solution, JSON_UNESCAPED_UNICODE), Clock::now()]);
        });
    }

    /** Leere Türchen ab dem Vorabend 22:00 mit einem inhaltsfreien Live-Duell befüllen. */
    public static function autofill(): int
    {
        $n = 0;
        foreach (Db::all("SELECT d.*, c.seed, c.year, c.open_time FROM doors d JOIN calendars c ON c.id = d.calendar_id WHERE d.kind = 'regular' AND d.status = 'empty' AND c.autofill = 1") as $d) {
            if (Clock::now() < Schedule::eveCutoff($d, (int) $d['day'])) {
                continue;
            }
            $type = (new Rng($d['seed'] . ':autofill:' . $d['id']))->pick(Registry::AUTOFILL);
            $n += Db::run("UPDATE doors SET type = ?, content_json = '{}', solution_json = '{}', status = 'filled', auto = 1, updated_at = ? WHERE id = ? AND status = 'empty'",
                [$type, Clock::now(), $d['id']]);
        }
        return $n;
    }
}
