<?php
declare(strict_types=1);

namespace Advent\Types;

use Advent\Http\HttpError;

/**
 * Plätzchen-Tausch: weihnachtliches Drei-in-einer-Reihe. Beide bekommen dasselbe Startfeld und
 * denselben Nachschub (Seed), gespielt wird 60 Sekunden lokal; wer mehr Punkte hat, gewinnt.
 */
final class Match3 extends DoorType
{
    public const KEY = 'match3';
    public const SECONDS = 60;
    public const MAX_SCORE = 60000;

    public function meta(): array
    {
        return ['label' => 'Plätzchen-Tausch', 'group' => 'Duell', 'mode' => 'live', 'icon' => 'cookie', 'mvp' => true,
            'input' => 'nichts', 'about' => 'Tausche benachbarte Plätzchen, sodass drei oder mehr gleiche in einer Reihe liegen. 60 Sekunden, beide mit demselben Feld – mehr Punkte gewinnt.',
            'ideas' => ['Geht immer, auch ohne Vorbereitung']];
    }

    public function view(Ctx $c): array
    {
        $results = [];
        foreach ($this->players($c) as $uid) {
            if ($c->finished($uid)) {
                $results[] = ['uid' => $uid, 'name' => $c->firstName($uid)] + $c->state($uid);
            }
        }
        return ['seed' => substr(hash('sha256', $c->cal['seed'] . ':match3:' . $c->doorId() . ':' . ($c->roomData()['round'] ?? 0)), 0, 16),
            'seconds' => self::SECONDS, 'mine' => $c->finished($c->uid) ? $c->state() : null, 'results' => $results];
    }

    public function act(Ctx $c, string $action, array $body): void
    {
        if ($action !== 'result') {
            parent::act($c, $action, $body);
        }
        if (!in_array($c->uid, $this->players($c), true) || !$c->started($c->uid)) {
            throw HttpError::invalid('Das Spiel läuft für dich gerade nicht.');
        }
        if ($c->finished($c->uid)) {
            return;
        }
        $score = max(0, min(self::MAX_SCORE, (int) ($body['score'] ?? 0)));
        $moves = max(0, min(500, (int) ($body['moves'] ?? 0)));
        $c->savePlay($c->uid, ['score' => $score, 'moves' => $moves], true);
        $players = $this->players($c);
        if ($c->allFinished($players)) {
            $scores = [];
            foreach ($players as $uid) {
                $scores[$uid] = $c->state($uid)['score'];
            }
            $c->finish(self::duelPoints($scores, false), 'duel');
        }
    }
}
