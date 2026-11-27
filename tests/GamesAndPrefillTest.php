<?php
declare(strict_types=1);

namespace Advent\Tests;

use Advent\Calendars;
use Advent\Db;
use Advent\Doors;
use Advent\Http\HttpError;
use Advent\Types\ConnectFour;

final class GamesAndPrefillTest extends TestCase
{
    public function testPrefillHalfAndDayOne(): void
    {
        [$cal] = $this->couple(['prefill' => 'half']);
        foreach (['owner', 'partner'] as $role) {
            $total = (int) Db::value("SELECT COUNT(*) FROM doors WHERE calendar_id = ? AND kind = 'regular' AND bonus = 0 AND author_role = ?", [$cal['id'], $role]);
            $filled = (int) Db::value("SELECT COUNT(*) FROM doors WHERE calendar_id = ? AND kind = 'regular' AND bonus = 0 AND author_role = ? AND status = 'filled' AND auto = 1", [$cal['id'], $role]);
            $this->assertSame((int) round($total / 2), $filled, $role);
        }
        $this->assertSame('reaction', $this->door($cal, 1)['type']);
        // Inhalte sind gültig (Lösungen getrennt gespeichert)
        foreach (Db::all("SELECT * FROM doors WHERE calendar_id = ? AND type = 'riddle'", [$cal['id']]) as $d) {
            $this->assertArrayHasKey('answer', json_decode($d['solution_json'], true));
            $this->assertArrayNotHasKey('answer', json_decode($d['content_json'], true));
        }
    }

    public function testPrefillAllAndRest(): void
    {
        [$cal, $a] = $this->couple(['prefill' => 'none']);
        $this->assertSame(0, (int) Db::value("SELECT COUNT(*) FROM doors WHERE calendar_id = ? AND kind = 'regular' AND bonus = 0 AND status = 'filled'", [$cal['id']]));
        $n = \Advent\Prefill::run($cal, 'all', ['owner']);
        $this->assertSame(11, $n);   // Tag 13 ist der Schätz-Tag
        $this->assertSame(0, (int) Db::value("SELECT COUNT(*) FROM doors WHERE calendar_id = ? AND author_role = 'owner' AND status = 'empty'", [$cal['id']]));
        $this->assertGreaterThan(0, (int) Db::value("SELECT COUNT(*) FROM doors WHERE calendar_id = ? AND author_role = 'partner' AND status = 'empty'", [$cal['id']]));
    }

    public function testConnectFour(): void
    {
        [$cal, $a, $b] = $this->couple();
        $id = Doors::practice($cal, 'owner', 'connect4', (int) $a['id']);
        try {
            $this->act($id, $a, 'solo');
            $this->fail('allein spielen darf nicht gehen');
        } catch (HttpError) {
        }
        $this->startTogether($id, $a, $b);
        $g = $this->view($id, $a)['game'];
        [$first, $second] = $g['turn'] === (int) $a['id'] ? [$a, $b] : [$b, $a];
        try {
            $this->act($id, $second, 'drop', ['col' => 0]);
            $this->fail('nicht am Zug');
        } catch (HttpError) {
        }
        // Erster gewinnt senkrecht in Spalte 3
        foreach ([3, 0, 3, 0, 3, 0] as $k => $col) {
            $this->act($id, $k % 2 ? $second : $first, 'drop', ['col' => $col]);
        }
        $this->act($id, $first, 'drop', ['col' => 3]);
        $g = $this->view($id, $a)['game'];
        $this->assertSame((int) $first['id'], $g['winner']);
        $this->assertCount(4, $g['line']);
        $this->assertSame('done', $this->view($id, $a)['door']['status']);
    }

    public function testWinLineDiagonal(): void
    {
        $b = array_fill(0, 42, 0);
        foreach ([[5, 0], [4, 1], [3, 2], [2, 3]] as [$r, $c]) {
            $b[$r * 7 + $c] = 1;
        }
        $this->assertCount(4, ConnectFour::winLine($b, 3, 2, 1));
        $this->assertSame([], ConnectFour::winLine($b, 3, 2, 2));
    }

    public function testMatch3HigherScoreWins(): void
    {
        [$cal, $a, $b] = $this->couple();
        Db::run("UPDATE doors SET type = 'match3', status = 'filled' WHERE calendar_id = ? AND day = 2 AND kind = 'regular'", [$cal['id']]);
        $id = (int) $this->door($cal, 2)['id'];
        \Advent\Clock::set('2026-12-02 07:00');
        $this->startTogether($id, $a, $b);
        $this->assertSame(16, strlen($this->view($id, $a)['game']['seed']));
        $this->act($id, $a, 'result', ['score' => 1200, 'moves' => 20]);
        $this->act($id, $b, 'result', ['score' => 900, 'moves' => 25]);
        $this->assertSame([(int) $a['id'] => 3, (int) $b['id'] => 1], $this->points($id));
        $this->assertNotNull(Calendars::find((int) $cal['id']));
    }
}
