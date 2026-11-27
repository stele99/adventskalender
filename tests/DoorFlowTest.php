<?php
declare(strict_types=1);

namespace Advent\Tests;

use Advent\Clock;
use Advent\Db;
use Advent\Doors;
use Advent\Http\HttpError;
use Advent\Types\Registry;

final class DoorFlowTest extends TestCase
{
    private function fillQuiz(array $cal, array $author, int $day): int
    {
        $door = $this->door($cal, $day);
        [$c] = $this->ctx((int) $door['id'], $author);
        Doors::fill($c, 'quiz', Registry::get('quiz')->sample(), null);
        return (int) $door['id'];
    }

    public function testRecipientSeesNothingBeforeOpening(): void
    {
        [$cal, $a, $b] = $this->couple();
        $id = $this->fillQuiz($cal, $a, 1);
        $v = $this->view($id, $b);
        $this->assertFalse($v['door']['open']);
        $this->assertNull($v['door']['type']);
        $this->assertArrayNotHasKey('game', $v);
        $this->assertArrayNotHasKey('edit', $v);
        $this->assertStringNotContainsString('Rudolph', json_encode($v));
        // der Ersteller bekommt seinen Inhalt zum Bearbeiten
        $this->assertSame('Rudolph; Rudolf', $this->view($id, $a)['edit']['data']['questions'][1]['answer']);
    }

    public function testSolutionsNeverReachTheRecipient(): void
    {
        [$cal, $a, $b] = $this->couple();
        $id = $this->fillQuiz($cal, $a, 1);
        Clock::set('2026-12-01 07:00');
        $this->startTogether($id, $a, $b);
        $v = $this->view($id, $b, true);
        $this->assertSame('running', $v['room']['state']);
        $this->assertSame('Wie viele Türchen hat ein Adventskalender meistens?', $v['game']['current']['text']);
        $this->assertStringNotContainsString('Rudolph', json_encode($v));
        $this->assertArrayNotHasKey('all', $v['game']);
        // der Spielleiter sieht alles
        $this->assertCount(5, $this->view($id, $a)['game']['all']);
    }

    public function testQuizScoring(): void
    {
        [$cal, $a, $b] = $this->couple();
        $id = $this->fillQuiz($cal, $a, 1);
        Clock::set('2026-12-01 07:00');
        $this->startTogether($id, $a, $b);
        foreach (['24', 'Rudolf', 'Kanada', 'zimt', '4'] as $i => $answer) {
            $this->act($id, $b, 'answer', ['index' => $i, 'answer' => $answer, 'ms' => 3000]);
        }
        $v = $this->view($id, $b);
        $this->assertSame('done', $v['door']['status']);
        $this->assertSame(4, $v['game']['correct']);
        $this->assertSame([(int) $b['id'] => 3], $this->points($id));
        $this->assertSame('S', $v['letter']['letter']);
    }

    public function testAuthorCannotEditAfterOpening(): void
    {
        [$cal, $a] = $this->couple();
        $id = $this->fillQuiz($cal, $a, 1);
        Clock::set('2026-12-01 06:00');
        $this->expectException(HttpError::class);
        $this->fillQuiz($cal, $a, 1);
    }

    public function testOnlyAuthorFills(): void
    {
        [$cal, , $b] = $this->couple();
        $this->expectException(HttpError::class);
        $this->fillQuiz($cal, $b, 1);   // Tag 1 befüllt der Ersteller
    }

    public function testReactionDuelAndLatePlay(): void
    {
        [$cal, $a, $b] = $this->couple();
        $d1 = (int) $this->door($cal, 1)['id'];
        $d3 = (int) $this->door($cal, 3)['id'];
        Clock::set('2026-11-30 22:01');
        $this->assertGreaterThanOrEqual(1, Doors::autofill());
        foreach ([$d1, $d3] as $id) {
            Db::run("UPDATE doors SET type = 'reaction', status = 'filled', auto = 1 WHERE id = ?", [$id]);
        }
        Clock::set('2026-12-01 07:00');
        $this->startTogether($d1, $a, $b);
        $this->act($d1, $a, 'result', ['times' => [300, 310, 320, 330, -1]]);
        $this->act($d1, $b, 'result', ['times' => [250, 260, 270, 280, 290]]);
        $this->assertSame([(int) $a['id'] => 1, (int) $b['id'] => 3], $this->points($d1));
        $this->assertSame(1260 + 1000, $this->view($d1, $a)['game']['results'][0]['total']);

        // Türchen 3 erst am 4.12. gespielt: nachgeholt, keine Punkte
        Clock::set('2026-12-04 08:00');
        $this->startTogether($d3, $a, $b);
        $this->act($d3, $a, 'result', ['times' => [300, 300, 300, 300, 300]]);
        $this->act($d3, $b, 'result', ['times' => [400, 400, 400, 400, 400]]);
        $this->assertSame([(int) $a['id'] => 0, (int) $b['id'] => 0], $this->points($d3));
    }

    public function testSoloAndRestart(): void
    {
        [$cal, $a, $b] = $this->couple();
        $id = (int) $this->door($cal, 2)['id'];
        Db::run("UPDATE doors SET type = 'math', status = 'filled' WHERE id = ?", [$id]);
        Clock::set('2026-12-02 07:00');
        $this->view($id, $a, true);
        $this->act($id, $a, 'solo');
        Clock::set(Clock::now() + 4);
        $tasks = $this->view($id, $a)['game']['tasks'];
        $answers = array_map(fn($t) => \Advent\Types\MentalMath::solve($t), $tasks);
        $answers[0]++;
        $this->act($id, $a, 'result', ['answers' => $answers, 'ms' => 20000]);
        $v = $this->view($id, $b, true);
        $this->assertSame(25000, $v['game']['results'][0]['total']);
        $this->assertSame('filled', $v['door']['status']);
        // B spielt später am selben Tag gegen die gespeicherte Zeit
        $this->act($id, $b, 'solo');
        Clock::set(Clock::now() + 4);
        $this->act($id, $b, 'result', ['answers' => array_map(fn($t) => \Advent\Types\MentalMath::solve($t), $tasks), 'ms' => 30000]);
        $this->assertSame([(int) $a['id'] => 3, (int) $b['id'] => 1], $this->points($id));
    }

    public function testRestartGivesNewRound(): void
    {
        [$cal, $a, $b] = $this->couple();
        $id = (int) $this->door($cal, 2)['id'];
        Db::run("UPDATE doors SET type = 'reaction', status = 'filled' WHERE id = ?", [$id]);
        Clock::set('2026-12-02 07:00');
        $this->startTogether($id, $a, $b);
        $before = $this->view($id, $a)['game']['delays'];
        $this->act($id, $a, 'restart');
        $v = $this->view($id, $a);
        $this->assertSame('waiting', $v['room']['state']);
        $this->assertNotSame($before, $v['game']['delays']);
    }

    public function testKnowEachOther(): void
    {
        [$cal, $a, $b] = $this->couple();
        $door = $this->door($cal, 2);
        [$c] = $this->ctx((int) $door['id'], $b);
        Doors::fill($c, 'know', Registry::get('know')->sample(), null);
        $id = (int) $door['id'];
        Clock::set('2026-12-02 07:00');
        $this->startTogether($id, $a, $b);
        $five = fn($s) => array_fill(0, 5, $s);
        $this->act($id, $a, 'answers', ['own' => $five('a'), 'guess' => $five('b?')]);
        $this->assertSame('waitAnswers', $this->view($id, $a)['game']['phase']);
        $this->act($id, $b, 'answers', ['own' => $five('b'), 'guess' => $five('a?')]);
        $this->assertSame('judge', $this->view($id, $a)['game']['phase']);
        $this->act($id, $a, 'judge', ['marks' => [true, true, false, false, false]]);   // B hat 2 Treffer
        $this->act($id, $b, 'judge', ['marks' => [true, true, true, false, false]]);    // A hat 3 Treffer
        $this->assertSame([(int) $a['id'] => 3, (int) $b['id'] => 1], $this->points($id));
    }

    public function testSharedHintsCoop(): void
    {
        [$cal, $a, $b] = $this->couple();
        $door = $this->door($cal, 1);
        [$c] = $this->ctx((int) $door['id'], $a);
        Doors::fill($c, 'hints', Registry::get('hints')->sample(), null);
        $id = (int) $door['id'];
        Clock::set('2026-12-01 07:00');
        $this->startTogether($id, $a, $b);
        $v = $this->view($id, $b);
        $this->assertArrayNotHasKey('hintB', $v['game']);
        $this->assertArrayHasKey('hintB', $this->view($id, $a)['game']);
        $this->act($id, $b, 'guess', ['answer' => 'Kerze']);
        $this->act($id, $b, 'guess', ['answer' => 'Christbaum']);
        $this->assertSame([(int) $a['id'] => 2, (int) $b['id'] => 2], $this->points($id));
    }

    public function testRiddleDeadline(): void
    {
        [$cal, $a, $b] = $this->couple();
        $door = $this->door($cal, 1);
        [$c] = $this->ctx((int) $door['id'], $a);
        Doors::fill($c, 'riddle', Registry::get('riddle')->sample(), '20:00');
        $id = (int) $door['id'];
        Clock::set('2026-12-01 21:00');
        $this->act($id, $b, 'tip');
        $this->assertCount(1, $this->view($id, $b)['game']['tips']);
        $this->assertNull($this->view($id, $b)['game']['solution']);
        $this->act($id, $b, 'guess', ['answer' => 'ein Loch']);
        $this->assertSame([(int) $b['id'] => 0], $this->points($id));   // nach 20 Uhr
    }

    public function testPhotoChallengeNeedsConfirmation(): void
    {
        [$cal, $a, $b] = $this->couple();
        $door = $this->door($cal, 2);
        [$c] = $this->ctx((int) $door['id'], $b);
        Doors::fill($c, 'good', Registry::get('good')->sample(), null);
        $id = (int) $door['id'];
        Clock::set('2026-12-02 12:00');
        $this->act($id, $a, 'proof', ['kind' => 'done']);
        $proof = $this->view($id, $b)['game']['proofs'][0];
        $this->assertTrue($this->view($id, $b)['game']['pending']);
        $this->assertSame('filled', $this->view($id, $b)['door']['status']);
        $this->act($id, $b, 'confirm', ['proof' => $proof['id']]);
        $this->assertSame([(int) $a['id'] => 2], $this->points($id));
    }

    public function testVoucherUnwrap(): void
    {
        [$cal, $a, $b] = $this->couple();
        $door = $this->door($cal, 1);
        [$c] = $this->ctx((int) $door['id'], $a);
        Doors::fill($c, 'voucher', ['text' => 'Frühstück ans Bett'], null);
        $id = (int) $door['id'];
        Clock::set('2026-12-01 08:00');
        $this->assertNull($this->view($id, $b)['game']['text']);
        $this->act($id, $b, 'unwrap');
        $v = $this->view($id, $b);
        $this->assertSame('Frühstück ans Bett', $v['game']['text']);
        $this->assertSame('done', $v['door']['status']);
        $this->act($id, $b, 'redeem');
        $this->assertTrue($this->view($id, $b)['game']['redeemed']);
    }

    public function testCatchUpBonus(): void
    {
        [$cal, $a, $b] = $this->couple();
        $d1 = (int) $this->door($cal, 1)['id'];
        Db::run('INSERT INTO scores (door_id, user_id, points, created_at) VALUES (?, ?, 12, 0)', [(int) $this->door($cal, 5)['id'], $b['id']]);
        Db::run("UPDATE doors SET type = 'reaction', status = 'filled' WHERE id = ?", [$d1]);
        Clock::set('2026-12-01 07:00');
        $this->startTogether($d1, $a, $b);
        $this->act($d1, $a, 'result', ['times' => [500, 500, 500, 500, 500]]);
        $this->act($d1, $b, 'result', ['times' => [200, 200, 200, 200, 200]]);
        $this->assertSame([(int) $a['id'] => 2, (int) $b['id'] => 3], $this->points($d1));
    }

    public function testPracticeHasNoPoints(): void
    {
        [$cal, $a, $b] = $this->couple();
        $id = Doors::practice($cal, 'owner', 'reaction', (int) $a['id']);
        $this->startTogether($id, $a, $b);
        $this->act($id, $a, 'result', ['times' => [300, 300, 300, 300, 300]]);
        $this->act($id, $b, 'result', ['times' => [400, 400, 400, 400, 400]]);
        $this->assertSame('done', $this->view($id, $a)['door']['status']);
        $this->assertSame([], $this->points($id));
    }
}
