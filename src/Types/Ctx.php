<?php
declare(strict_types=1);

namespace Advent\Types;

use Advent\Calendars;
use Advent\Clock;
use Advent\Db;
use Advent\Schedule;

/** Alles, was ein Türchen-Typ über „sein“ Türchen und den aktuellen Nutzer wissen darf. */
final class Ctx
{
    /** Wer mehr als so viele Punkte hinten liegt, bekommt bei Duellen +1. */
    public const CATCH_UP_GAP = 10;

    public readonly array $content;
    public readonly array $solution;
    private ?array $plays = null;

    public function __construct(
        public array $door,
        public readonly array $cal,
        public readonly array $members,
        public readonly int $uid,
        public readonly string $role,
    ) {
        $this->content = json_decode((string) ($door['content_json'] ?? ''), true) ?: [];
        $this->solution = json_decode((string) ($door['solution_json'] ?? ''), true) ?: [];
    }

    public function doorId(): int
    {
        return (int) $this->door['id'];
    }

    public function practice(): bool
    {
        return $this->door['kind'] === 'practice';
    }

    /** @return list<int> */
    public function memberIds(): array
    {
        return array_values(array_map(fn($m) => (int) $m['id'], array_filter([$this->members['owner'] ?? null, $this->members['partner'] ?? null])));
    }

    public function idOf(?string $role): ?int
    {
        return $role !== null && isset($this->members[$role]) ? (int) $this->members[$role]['id'] : null;
    }

    public function authorId(): ?int
    {
        return $this->idOf($this->door['author_role']);
    }

    public function recipientId(): ?int
    {
        $a = $this->door['author_role'];
        return $a === null ? null : $this->idOf($a === 'owner' ? 'partner' : 'owner');
    }

    public function otherId(): ?int
    {
        return $this->idOf($this->role === 'owner' ? 'partner' : 'owner');
    }

    public function isAuthor(): bool
    {
        return $this->authorId() === $this->uid;
    }

    public function isRecipient(): bool
    {
        return $this->recipientId() === $this->uid;
    }

    public function name(?int $uid): string
    {
        foreach ($this->members as $m) {
            if ((int) $m['id'] === $uid) {
                return (string) $m['name'];
            }
        }
        return '?';
    }

    public function firstName(?int $uid): string
    {
        return explode(' ', $this->name($uid))[0];
    }

    public function deadline(): int
    {
        return Schedule::deadlineAt($this->cal, max(1, (int) $this->door['day']), $this->door['deadline']);
    }

    public function done(): bool
    {
        return $this->door['status'] === 'done';
    }

    // ---------------------------------------------------------------- Spielstände

    /** @return array<int,array{started_at:?int,solo:bool,finished:bool,state:array}> */
    public function plays(): array
    {
        if ($this->plays === null) {
            $this->plays = [];
            foreach (Db::all('SELECT * FROM plays WHERE door_id = ?', [$this->doorId()]) as $p) {
                $this->plays[(int) $p['user_id']] = [
                    'started_at' => $p['started_at'] !== null ? (int) $p['started_at'] : null,
                    'solo' => (bool) $p['solo'],
                    'finished' => $p['finished_at'] !== null,
                    'state' => json_decode((string) $p['state_json'], true) ?: [],
                ];
            }
        }
        return $this->plays;
    }

    public function state(?int $uid = null): array
    {
        return $this->plays()[$uid ?? $this->uid]['state'] ?? [];
    }

    public function finished(int $uid): bool
    {
        return $this->plays()[$uid]['finished'] ?? false;
    }

    public function started(int $uid): bool
    {
        $p = $this->plays()[$uid] ?? null;
        return $p !== null && $p['started_at'] !== null && $p['started_at'] <= Clock::ms() + 500;
    }

    public function savePlay(int $uid, array $state, bool $finished = false): void
    {
        Db::run('INSERT INTO plays (door_id, user_id, state_json, finished_at) VALUES (?, ?, ?, ?)
            ON CONFLICT(door_id, user_id) DO UPDATE SET state_json = excluded.state_json, finished_at = COALESCE(plays.finished_at, excluded.finished_at)',
            [$this->doorId(), $uid, json_encode($state, JSON_UNESCAPED_UNICODE), $finished ? Clock::now() : null]);
        $this->plays = null;
    }

    /** @param list<int> $uids */
    public function allFinished(array $uids): bool
    {
        foreach ($uids as $u) {
            if (!$this->finished($u)) {
                return false;
            }
        }
        return $uids !== [];
    }

    public function roomData(): array
    {
        return json_decode((string) Db::value('SELECT data_json FROM rooms WHERE door_id = ?', [$this->doorId()]), true) ?: [];
    }

    public function setRoomData(array $data): void
    {
        Db::run('INSERT INTO rooms (door_id, data_json, updated_at) VALUES (?, ?, ?) ON CONFLICT(door_id) DO UPDATE SET data_json = excluded.data_json, updated_at = excluded.updated_at',
            [$this->doorId(), json_encode($data, JSON_UNESCAPED_UNICODE), Clock::ms()]);
    }

    public function anySolo(): bool
    {
        foreach ($this->plays() as $p) {
            if ($p['solo']) {
                return true;
            }
        }
        return false;
    }

    // ---------------------------------------------------------------- Abschluss

    /**
     * Türchen abschließen und Punkte vergeben.
     * $scoring: duel (Ausgleichsbonus), coop, async (nur innerhalb der Frist, prüft der Typ), none.
     * Live-Türchen bringen nur Punkte, wenn sie an ihrem Tag gestartet wurden (nachgeholt = 0).
     * @param array<int,int> $points
     */
    public function finish(array $points, string $scoring, ?string $note = null): void
    {
        if ($this->done()) {
            return;
        }
        $now = Clock::now();
        $live = in_array($scoring, ['duel', 'coop'], true) || ($this->door['type'] && Registry::get($this->door['type'])->live());
        if (!$this->practice() && $scoring !== 'none' && $live && (int) $this->door['day'] >= 1) {
            $start = (int) ($this->door['first_start'] ?? 0) ?: $now;
            if (Schedule::dayOf($this->cal, $start) !== (int) $this->door['day']) {
                $points = array_map(fn() => 0, $points);
                $note = 'nachgeholt';
            }
        }
        if ($scoring === 'duel' && !$this->practice() && $note !== 'nachgeholt') {
            $totals = Calendars::totals((int) $this->cal['id']);
            $ids = $this->memberIds();
            if (count($ids) === 2) {
                [$a, $b] = $ids;
                $ta = $totals[$a] ?? 0;
                $tb = $totals[$b] ?? 0;
                if ($tb - $ta > self::CATCH_UP_GAP && isset($points[$a])) {
                    $points[$a]++;
                    $note = 'Aufholbonus für ' . $this->firstName($a);
                } elseif ($ta - $tb > self::CATCH_UP_GAP && isset($points[$b])) {
                    $points[$b]++;
                    $note = 'Aufholbonus für ' . $this->firstName($b);
                }
            }
        }
        Db::transaction(function () use ($points, $now, $note, $scoring) {
            if (!$this->practice() && $scoring !== 'none') {
                foreach ($points as $uid => $p) {
                    Db::run('INSERT OR REPLACE INTO scores (door_id, user_id, points, note, created_at) VALUES (?, ?, ?, ?, ?)', [$this->doorId(), $uid, $p, $note, $now]);
                }
            }
            Db::run("UPDATE doors SET status = 'done', done_at = ?, updated_at = ? WHERE id = ?", [$now, $now, $this->doorId()]);
            Db::run("INSERT INTO rooms (door_id, state, updated_at) VALUES (?, 'done', ?) ON CONFLICT(door_id) DO UPDATE SET state = 'done', updated_at = excluded.updated_at", [$this->doorId(), Clock::ms()]);
        });
        $this->door['status'] = 'done';
        $this->door['done_at'] = $now;
    }

    /** @return list<array{uid:int,name:string,points:int,note:?string}> */
    public function scores(): array
    {
        return array_map(fn($r) => ['uid' => (int) $r['user_id'], 'name' => $this->firstName((int) $r['user_id']), 'points' => (int) $r['points'], 'note' => $r['note']],
            Db::all('SELECT * FROM scores WHERE door_id = ?', [$this->doorId()]));
    }
}
