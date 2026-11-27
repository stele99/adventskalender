<?php
declare(strict_types=1);

namespace Advent\Tests;

use Advent\Auth;
use Advent\Calendars;
use Advent\Clock;
use Advent\Db;
use Advent\Http\App;
use Advent\Types\Anagram;

final class BonusTest extends TestCase
{
    private function bonusDays(array $cal): array
    {
        return array_map('intval', array_column(Db::all('SELECT day FROM doors WHERE calendar_id = ? AND bonus = 1 ORDER BY day', [$cal['id']]), 'day'));
    }

    public function testCreatesHiddenBonusDuels(): void
    {
        [$cal, $a] = $this->couple();
        $days = $this->bonusDays($cal);
        $this->assertCount(6, $days);
        $this->assertNotContains(13, $days);   // Schätz-Tag
        $this->assertNotContains(24, $days);
        $this->assertNotContains(1, $days);
        // vor dem Öffnen nicht im Kalender sichtbar
        Auth::login((int) $a['id']);
        $view = (new App())->handle('GET', '/api/calendars/' . $cal['id'], [])->data();
        $this->assertSame([], array_filter(array_merge(...array_column($view['days'], 'doors')), fn($d) => $d['bonus']));
        Clock::set('2026-12-' . sprintf('%02d', $days[0]) . ' 07:00');
        Auth::reset();
        $view = (new App())->handle('GET', '/api/calendars/' . $cal['id'], [])->data();
        $this->assertCount(1, array_filter($view['days'][$days[0] - 1]['doors'], fn($d) => $d['bonus']));
    }

    public function testChangingCountKeepsDaysStable(): void
    {
        [$cal] = $this->couple();
        $six = $this->bonusDays($cal);
        Calendars::update($cal, 'owner', ['bonus_count' => 12]);
        $twelve = $this->bonusDays($cal);
        $this->assertCount(12, $twelve);
        $this->assertSame([], array_diff($six, $twelve));
        Calendars::update(Calendars::find((int) $cal['id']), 'owner', ['bonus_count' => 0]);
        $this->assertSame([], $this->bonusDays($cal));
    }

    public function testBonusScoresButGivesNoLetter(): void
    {
        [$cal, $a, $b] = $this->couple(['bonus_count' => 0]);
        Db::run("INSERT INTO doors (calendar_id, day, kind, type, content_json, solution_json, status, auto, bonus, updated_at) VALUES (?, 2, 'regular', 'memory', '{}', '{}', 'filled', 1, 1, 0)", [$cal['id']]);
        $id = (int) Db::get()->lastInsertId();
        Clock::set('2026-12-02 07:00');
        $this->startTogether($id, $a, $b);
        $this->act($id, $a, 'result', ['ms' => 20000, 'moves' => 8]);
        $this->act($id, $b, 'result', ['ms' => 18000, 'moves' => 12]);   // 4 Fehler = +4 s
        $this->assertSame([(int) $a['id'] => 3, (int) $b['id'] => 1], $this->points($id));
        $this->assertNull(Calendars::letters($cal)[1]['letter']);
    }

    public function testAnagram(): void
    {
        [$cal, $a, $b] = $this->couple(['bonus_count' => 0]);
        $id = \Advent\Doors::practice($cal, 'owner', 'anagram', (int) $a['id']);
        $this->startTogether($id, $a, $b);
        $g = $this->view($id, $a)['game'];
        $this->assertArrayNotHasKey('word', $g['puzzles'][0]);
        // ehrlich lösen: Wort aus der Prüfsumme über alle Wortlisten finden
        $words = [];
        foreach ($g['puzzles'] as $i => $p) {
            foreach (Anagram::WORDS[count($p['letters'])] as $w) {
                if (Anagram::check($w, $g['salt']) === $p['check']) {
                    $words[$i] = $w;
                }
            }
        }
        $this->assertCount(5, $words);
        $this->act($id, $a, 'result', ['answers' => $words, 'ms' => 30000]);
        $this->act($id, $b, 'result', ['answers' => [$words[0], null, null, null, null], 'ms' => 10000]);
        $v = $this->view($id, $b);
        $this->assertSame(10000 + 4 * Anagram::SKIP_MS, array_values(array_filter($v['game']['results'], fn($r) => $r['uid'] === (int) $b['id']))[0]['total']);
        $this->assertArrayHasKey('word', $v['game']['puzzles'][0]);
    }
}
