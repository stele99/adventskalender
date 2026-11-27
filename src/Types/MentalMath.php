<?php
declare(strict_types=1);

namespace Advent\Types;

use Advent\Http\HttpError;
use Advent\Rng;

/** Kopfrechnen-Sprint: 10 gleiche Aufgaben für beide, jede falsche Antwort kostet 5 Sekunden. */
final class MentalMath extends DoorType
{
    public const KEY = 'math';
    public const TASKS = 10;
    public const PENALTY_MS = 5000;

    public function meta(): array
    {
        return ['label' => 'Kopfrechnen-Sprint', 'group' => 'Duell', 'mode' => 'live', 'icon' => 'calculator', 'mvp' => true,
            'input' => 'nichts', 'about' => '10 Aufgaben so schnell wie möglich. Jeder Fehler kostet 5 Sekunden Strafe.',
            'ideas' => ['Wach werden vor dem ersten Kaffee', 'Kein Vorbereiten nötig']];
    }

    /** @return list<array{a:int,op:string,b:int}> */
    public function tasks(Ctx $c): array
    {
        $rng = new Rng($c->cal['seed'] . ':math:' . $c->doorId() . ':' . ($c->roomData()['round'] ?? 0));
        $out = [];
        for ($i = 0; $i < self::TASKS; $i++) {
            $op = $rng->pick(['+', '+', '−', '−', '×', '×', ':']);
            [$a, $b] = match ($op) {
                '+' => [$rng->int(12, 89), $rng->int(7, 79)],
                '−' => (function () use ($rng) { $a = $rng->int(30, 120); return [$a, $rng->int(6, $a - 5)]; })(),
                '×' => [$rng->int(3, 12), $rng->int(3, 15)],
                default => (function () use ($rng) { $b = $rng->int(3, 12); return [$b * $rng->int(3, 12), $b]; })(),   // Teilen
            };
            $out[] = ['a' => $a, 'op' => $op, 'b' => $b];
        }
        return $out;
    }

    public static function solve(array $t): int
    {
        return match ($t['op']) {
            '+' => $t['a'] + $t['b'],
            '−' => $t['a'] - $t['b'],
            '×' => $t['a'] * $t['b'],
            default => intdiv($t['a'], $t['b']),   // ':'
        };
    }

    public function view(Ctx $c): array
    {
        $results = [];
        foreach ($this->players($c) as $uid) {
            if ($c->finished($uid)) {
                $s = $c->state($uid);
                $results[] = ['uid' => $uid, 'name' => $c->firstName($uid)] + $s;
            }
        }
        return ['tasks' => $this->tasks($c), 'penaltyMs' => self::PENALTY_MS, 'mine' => $c->finished($c->uid) ? $c->state() : null, 'results' => $results];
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
        $answers = array_values((array) ($body['answers'] ?? []));
        $ms = max(1500, min(900000, (int) ($body['ms'] ?? 0)));
        $wrong = 0;
        foreach ($this->tasks($c) as $i => $t) {
            if (!isset($answers[$i]) || (string) (int) $answers[$i] !== (string) self::solve($t)) {
                $wrong++;
            }
        }
        $c->savePlay($c->uid, ['ms' => $ms, 'wrong' => $wrong, 'total' => $ms + $wrong * self::PENALTY_MS], true);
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
