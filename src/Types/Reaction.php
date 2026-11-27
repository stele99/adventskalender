<?php
declare(strict_types=1);

namespace Advent\Types;

use Advent\Http\HttpError;
use Advent\Rng;

/**
 * Reaktions-Duell: 5 Runden, nach einer zufälligen Pause erscheint „Jetzt!“. Jedes Handy misst die
 * eigene Zeit lokal (performance.now()) und schickt nur das Ergebnis; Netzwerk-Latenz zählt nicht.
 */
final class Reaction extends DoorType
{
    public const KEY = 'reaction';
    public const ROUNDS = 5;
    public const FALSE_START_MS = 1000;
    public const MAX_MS = 2000;

    public function meta(): array
    {
        return ['label' => 'Reaktions-Duell', 'group' => 'Duell', 'mode' => 'live', 'icon' => 'zap', 'mvp' => true,
            'input' => 'nichts', 'about' => '5 Runden: Wer tippt schneller, sobald „Jetzt!“ erscheint? Zu früh getippt kostet 1 Sekunde.',
            'ideas' => ['Perfekt für den ersten Morgen', 'Geht immer, auch ohne Vorbereitung']];
    }

    public function view(Ctx $c): array
    {
        $rng = new Rng($c->cal['seed'] . ':reaction:' . $c->doorId() . ':' . ($c->roomData()['round'] ?? 0));
        $delays = [];
        for ($i = 0; $i < self::ROUNDS; $i++) {
            $delays[] = $rng->int(1200, 4200);
        }
        $results = [];
        foreach ($this->players($c) as $uid) {
            if ($c->finished($uid)) {
                $s = $c->state($uid);
                $results[] = ['uid' => $uid, 'name' => $c->firstName($uid), 'times' => $s['times'], 'total' => $s['total']];
            }
        }
        return ['rounds' => self::ROUNDS, 'delays' => $delays, 'falseStartMs' => self::FALSE_START_MS, 'maxMs' => self::MAX_MS,
            'mine' => $c->finished($c->uid) ? $c->state() : null, 'results' => $results];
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
        $times = array_values((array) ($body['times'] ?? []));
        if (count($times) !== self::ROUNDS) {
            throw HttpError::invalid('Es fehlen Runden.');
        }
        $times = array_map(function ($t) {
            $t = (int) round((float) $t);
            // zu früh (Client meldet -1) oder unplausibel schnell = Fehlstart
            return ($t < 90) ? self::FALSE_START_MS : min($t, self::MAX_MS);
        }, $times);
        $c->savePlay($c->uid, ['times' => $times, 'total' => array_sum($times)], true);
        $players = $this->players($c);
        if ($c->allFinished($players)) {
            $totals = [];
            foreach ($players as $uid) {
                $totals[$uid] = $c->state($uid)['total'];
            }
            $c->finish(self::duelPoints($totals, true), 'duel');
        }
    }
}
