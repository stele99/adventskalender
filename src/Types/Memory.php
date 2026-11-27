<?php
declare(strict_types=1);

namespace Advent\Types;

use Advent\Http\HttpError;
use Advent\Rng;

/** Memory-Duell: beide bekommen dasselbe gemischte Feld (8 Paare). Zeit plus 1 Sekunde je Fehlversuch. */
final class Memory extends DoorType
{
    public const KEY = 'memory';
    public const SYMBOLS = ['🎄', '⭐', '🎁', '🔔', '❄️', '🕯️', '🦌', '🍪', '☕', '🧦', '⛄', '🎅', '🍊', '🧣', '🌰', '🛷'];
    public const PAIRS = 8;
    public const MISS_MS = 1000;

    public function meta(): array
    {
        return ['label' => 'Memory-Duell', 'group' => 'Duell', 'mode' => 'live', 'icon' => 'copy', 'mvp' => true,
            'input' => 'nichts', 'about' => '8 Paare finden, beide mit demselben Feld. Jeder Fehlversuch kostet 1 Sekunde.',
            'ideas' => ['Geht immer, auch ohne Vorbereitung']];
    }

    /** @return list<string> 16 Karten */
    public function cards(Ctx $c): array
    {
        $rng = new Rng($c->cal['seed'] . ':memory:' . $c->doorId() . ':' . ($c->roomData()['round'] ?? 0));
        $symbols = array_slice($rng->shuffle(self::SYMBOLS), 0, self::PAIRS);
        return $rng->shuffle([...$symbols, ...$symbols]);
    }

    public function view(Ctx $c): array
    {
        $results = [];
        foreach ($this->players($c) as $uid) {
            if ($c->finished($uid)) {
                $results[] = ['uid' => $uid, 'name' => $c->firstName($uid)] + $c->state($uid);
            }
        }
        return ['cards' => $this->cards($c), 'missMs' => self::MISS_MS, 'mine' => $c->finished($c->uid) ? $c->state() : null, 'results' => $results];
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
        $moves = max(self::PAIRS, min(500, (int) ($body['moves'] ?? 0)));
        $ms = max(3000, min(900000, (int) ($body['ms'] ?? 0)));
        $misses = $moves - self::PAIRS;
        $c->savePlay($c->uid, ['ms' => $ms, 'misses' => $misses, 'total' => $ms + $misses * self::MISS_MS], true);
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
