<?php
declare(strict_types=1);

namespace Advent\Tests;

use Advent\Appreciations;
use Advent\Clock;
use Advent\Http\HttpError;

final class AppreciationTest extends TestCase
{
    public function testDeckNeverThreeInARow(): void
    {
        for ($i = 0; $i < 300; $i++) {
            $deck = Appreciations::deck('seed' . $i, [1, 2]);
            $this->assertCount(6, $deck);
            $this->assertTrue(Appreciations::validDeck($deck));
        }
        $this->assertSame(Appreciations::deck('x', [1, 2]), Appreciations::deck('x', [1, 2]));
    }

    private function fill(array $cal, array $user, string $prefix): void
    {
        Appreciations::save($cal, (int) $user['id'], [
            ['position' => 1, 'text' => "$prefix 1"], ['position' => 2, 'text' => "$prefix 2"], ['position' => 3, 'text' => "$prefix 3"],
        ]);
    }

    public function testLockAndPostpone(): void
    {
        [$cal, $a, $b] = $this->couple(['appreciation_day' => 6]);
        $door = Appreciations::door($cal);
        $this->fill($cal, $a, 'A');
        Clock::set('2026-12-05 22:30');
        try {
            Appreciations::save($cal, (int) $a['id'], [['position' => 1, 'text' => 'geändert']]);
            $this->fail('Einträge müssten fest sein');
        } catch (HttpError) {
        }
        Clock::set('2026-12-06 07:00');
        $v = $this->view((int) $door['id'], $a, true);
        $this->assertFalse($v['door']['open']);   // B fehlt noch: verschoben
        $this->fill($cal, $b, 'B');   // leere Felder dürfen noch gefüllt werden
        $v = $this->view((int) $door['id'], $a, true);
        $this->assertTrue($v['door']['open']);
    }

    public function testRevealAlternates(): void
    {
        [$cal, $a, $b] = $this->couple(['appreciation_day' => 6]);
        $this->fill($cal, $a, 'A');
        $this->fill($cal, $b, 'B');
        $id = (int) Appreciations::door($cal)['id'];
        Clock::set('2026-12-06 07:00');
        $this->assertSame([], $this->view($id, $b)['game']['cards']);
        $this->startTogether($id, $a, $b);
        for ($i = 0; $i < 6; $i++) {
            $who = $i % 2 === 0 ? $a : $b;
            $this->act($id, $who, 'flip', ['index' => $i]);
        }
        $v = $this->view($id, $a);
        $this->assertSame('done', $v['door']['status']);
        $this->assertCount(6, $v['game']['cards']);
        $this->assertNotSame('', $v['game']['cards'][5]['text']);
    }

    public function testWrongTurn(): void
    {
        [$cal, $a, $b] = $this->couple(['appreciation_day' => 6]);
        $this->fill($cal, $a, 'A');
        $this->fill($cal, $b, 'B');
        $id = (int) Appreciations::door($cal)['id'];
        Clock::set('2026-12-06 07:00');
        $this->startTogether($id, $a, $b);
        $this->expectException(HttpError::class);
        $this->act($id, $b, 'flip', ['index' => 0]);
    }
}
