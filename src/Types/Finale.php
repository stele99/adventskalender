<?php
declare(strict_types=1);

namespace Advent\Types;

use Advent\Appreciations;
use Advent\Calendars;
use Advent\Db;
use Advent\Http\HttpError;
use Advent\Text;

/** Finale am 24.12.: Lösungswort raten, Gesamtwertung, Rückblick aller Türchen. */
final class Finale extends DoorType
{
    public const KEY = 'finale';

    public function meta(): array
    {
        return ['label' => 'Finale', 'group' => 'Spezial', 'mode' => 'live', 'icon' => 'star', 'mvp' => true, 'special' => true,
            'input' => 'nichts, wird erzeugt', 'about' => 'Lichterkette, Lösungswort, Gesamtpunkte und der Rückblick auf alle Türchen.', 'ideas' => []];
    }

    public function view(Ctx $c): array
    {
        $data = $c->roomData();
        $finished = $c->done() || !empty($data['solved']) || !empty($data['revealed']);
        $word = (string) $c->cal['final_word'];
        $totals = Calendars::totals((int) $c->cal['id']);
        $players = [];
        foreach ($c->memberIds() as $uid) {
            $players[] = ['uid' => $uid, 'name' => $c->firstName($uid), 'points' => $totals[$uid] ?? 0];
        }
        $out = [
            'letters' => Calendars::letters($c->cal, $finished),
            'hasWord' => $word !== '',
            'solved' => !empty($data['solved']),
            'guesses' => $data['guesses'] ?? [],
            'finished' => $finished,
            'started' => $c->started($c->uid) || $c->done(),
        ];
        if ($finished) {
            $out['word'] = $word;
            $out['players'] = $players;
            $out['review'] = $this->review($c);
            $ad = Appreciations::door($c->cal);
            $out['appreciation'] = ($ad && $ad['status'] === 'done') ? Appreciations::cards($c->cal) : [];
        }
        return $out;
    }

    private function review(Ctx $c): array
    {
        $scores = [];
        foreach (Db::all('SELECT s.* FROM scores s JOIN doors d ON d.id = s.door_id WHERE d.calendar_id = ?', [$c->cal['id']]) as $s) {
            $scores[(int) $s['door_id']][] = ['name' => $c->firstName((int) $s['user_id']), 'points' => (int) $s['points']];
        }
        $out = [];
        foreach (Db::all("SELECT * FROM doors WHERE calendar_id = ? AND kind IN ('regular', 'appreciation') ORDER BY day, id", [$c->cal['id']]) as $d) {
            $type = $d['type'] ? Registry::find($d['type']) : null;
            $out[] = ['day' => (int) $d['day'], 'type' => ($d['bonus'] ? 'Bonus: ' : '') . ($type?->meta()['label'] ?? 'leer'), 'icon' => $type?->meta()['icon'] ?? 'circle',
                'author' => $d['auto'] && !$d['bonus'] ? 'der App' : ($d['author_role'] ? $c->firstName($c->idOf($d['author_role'])) : null), 'status' => $d['status'], 'scores' => $scores[(int) $d['id']] ?? []];
        }
        return $out;
    }

    public function act(Ctx $c, string $action, array $body): void
    {
        if (!$c->started($c->uid) || $c->done()) {
            throw HttpError::invalid('Das Finale beginnt nach dem Countdown.');
        }
        $data = $c->roomData();
        if ($action === 'guess') {
            $given = Text::clean($body['word'] ?? '', 40);
            if ($given === '') {
                return;
            }
            $ok = Text::matches($given, (string) $c->cal['final_word']);
            $data['guesses'][] = ['name' => $c->firstName($c->uid), 'given' => $given, 'correct' => $ok];
            if ($ok) {
                $data['solved'] = true;
            }
            $c->setRoomData($data);
        } elseif ($action === 'reveal') {
            $data['revealed'] = true;
            $c->setRoomData($data);
        } else {
            parent::act($c, $action, $body);
        }
        if (!empty($data['solved']) || !empty($data['revealed'])) {
            foreach ($c->memberIds() as $uid) {
                $c->savePlay($uid, ['done' => true], true);
            }
            $c->finish([], 'none');
        }
    }
}
