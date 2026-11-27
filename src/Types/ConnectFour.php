<?php
declare(strict_types=1);

namespace Advent\Types;

use Advent\Http\HttpError;
use Advent\Rng;

/**
 * Vier in einer Reihe: abwechselnd Kugeln in 7 Spalten werfen, wer zuerst vier in einer Reihe hat
 * (waagrecht, senkrecht, diagonal), gewinnt. Nur live zu zweit, der Server prüft jeden Zug.
 */
final class ConnectFour extends DoorType
{
    public const KEY = 'connect4';
    public const COLS = 7;
    public const ROWS = 6;

    public function meta(): array
    {
        return ['label' => 'Vier in einer Reihe', 'group' => 'Duell', 'mode' => 'live', 'icon' => 'grid-3x3', 'mvp' => true,
            'input' => 'nichts', 'about' => 'Abwechselnd eine Kugel in eine Spalte werfen. Wer zuerst vier in einer Reihe hat – waagrecht, senkrecht oder schräg – gewinnt. Nur gemeinsam spielbar.',
            'ideas' => ['Geht immer, auch ohne Vorbereitung'], 'solo' => false];
    }

    public function soloAllowed(): bool
    {
        return false;
    }

    private function game(Ctx $c): array
    {
        $d = $c->roomData();
        if (!isset($d['board'])) {
            $ids = $c->memberIds();
            $first = $ids ? (new Rng($c->cal['seed'] . ':c4:' . $c->doorId() . ':' . ($d['round'] ?? 0)))->pick($ids) : null;
            $d += ['board' => array_fill(0, self::COLS * self::ROWS, 0), 'turn' => $first, 'starter' => $first, 'winner' => null, 'line' => [], 'moves' => 0, 'last' => null];
        }
        return $d;
    }

    /** Spielerfarbe: 1 = Ersteller (rote Kugel), 2 = Partner (goldener Stern). */
    private function mark(Ctx $c, int $uid): int
    {
        return $uid === $c->idOf('owner') ? 1 : 2;
    }

    public function view(Ctx $c): array
    {
        $g = $this->game($c);
        return ['board' => $g['board'], 'cols' => self::COLS, 'rows' => self::ROWS, 'turn' => $g['turn'], 'winner' => $g['winner'],
            'line' => $g['line'], 'last' => $g['last'], 'moves' => $g['moves'], 'myMark' => $this->mark($c, $c->uid),
            'turnName' => $g['turn'] ? $c->firstName($g['turn']) : null, 'other' => $c->firstName($c->otherId()), 'done' => $c->done()];
    }

    public function act(Ctx $c, string $action, array $body): void
    {
        if (!$c->started($c->uid) || $c->done()) {
            throw HttpError::invalid('Das Spiel läuft gerade nicht.');
        }
        $g = $this->game($c);
        if ($action === 'giveup') {
            $other = $c->otherId();
            $g['winner'] = $other;
            $c->setRoomData($g);
            $this->end($c, $g);
            return;
        }
        if ($action !== 'drop') {
            parent::act($c, $action, $body);
        }
        if ($g['turn'] !== $c->uid) {
            throw HttpError::invalid($c->firstName($g['turn']) . ' ist dran.');
        }
        $col = (int) ($body['col'] ?? -1);
        if ($col < 0 || $col >= self::COLS) {
            return;
        }
        $row = null;
        for ($r = self::ROWS - 1; $r >= 0; $r--) {
            if ($g['board'][$r * self::COLS + $col] === 0) {
                $row = $r;
                break;
            }
        }
        if ($row === null) {
            throw HttpError::invalid('Diese Spalte ist voll.');
        }
        $mark = $this->mark($c, $c->uid);
        $g['board'][$row * self::COLS + $col] = $mark;
        $g['moves']++;
        $g['last'] = $row * self::COLS + $col;
        $line = self::winLine($g['board'], $row, $col, $mark);
        if ($line) {
            $g['winner'] = $c->uid;
            $g['line'] = $line;
        } elseif ($g['moves'] >= self::COLS * self::ROWS) {
            $g['winner'] = 0;   // unentschieden
        } else {
            $g['turn'] = $c->otherId();
        }
        $c->setRoomData($g);
        if ($g['winner'] !== null) {
            $this->end($c, $g);
        }
    }

    private function end(Ctx $c, array $g): void
    {
        $ids = $c->memberIds();
        foreach ($ids as $uid) {
            $c->savePlay($uid, ['done' => true], true);
        }
        $points = $g['winner'] === 0 ? array_fill_keys($ids, 2) : array_combine($ids, array_map(fn($u) => $u === $g['winner'] ? 3 : 1, $ids));
        $c->finish($points, 'duel');
    }

    /** @return list<int> die Felder der Viererreihe durch (row, col), sonst leer */
    public static function winLine(array $board, int $row, int $col, int $mark): array
    {
        foreach ([[0, 1], [1, 0], [1, 1], [1, -1]] as [$dr, $dc]) {
            $cells = [$row * self::COLS + $col];
            foreach ([1, -1] as $dir) {
                for ($k = 1; $k < 4; $k++) {
                    $r = $row + $dr * $k * $dir;
                    $cl = $col + $dc * $k * $dir;
                    if ($r < 0 || $r >= self::ROWS || $cl < 0 || $cl >= self::COLS || $board[$r * self::COLS + $cl] !== $mark) {
                        break;
                    }
                    $cells[] = $r * self::COLS + $cl;
                }
            }
            if (count($cells) >= 4) {
                sort($cells);
                return $cells;
            }
        }
        return [];
    }
}
