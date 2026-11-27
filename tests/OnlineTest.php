<?php
declare(strict_types=1);

namespace Advent\Tests;

use Advent\Calendars;
use Advent\Clock;
use Advent\Db;
use Advent\Online;

final class OnlineTest extends TestCase
{
    private function pushes(array $to): array
    {
        return array_column(Db::all("SELECT title FROM push_queue WHERE user_id = ? AND tag = 'online'", [$to['id']]), 'title');
    }

    private function come(array $user): void
    {
        Online::touch(Db::one('SELECT * FROM users WHERE id = ?', [$user['id']]));
    }

    public function testOnlyInAdventAndThrottled(): void
    {
        [$cal, $a, $b] = $this->couple();
        Clock::set('2026-11-30 10:00');
        $this->come($a);
        $this->assertSame([], $this->pushes($b));   // vor dem 1.12.

        Clock::set('2026-12-03 07:10');
        $this->come($a);
        $this->assertSame(['Steffen ist gerade online 🎄'], $this->pushes($b));

        // 20 Minuten weg, wieder da: im selben 3-Stunden-Fenster keine zweite Nachricht
        Clock::set('2026-12-03 07:40');
        $this->come($a);
        $this->assertCount(1, $this->pushes($b));

        Clock::set('2026-12-03 10:30');
        $this->come($a);
        $this->assertCount(2, $this->pushes($b));

        Clock::set('2026-12-25 10:30');
        $this->come($a);
        $this->assertCount(2, $this->pushes($b));   // nach dem 24.12.
    }

    public function testNotWhenOtherIsActiveAtNightOrSwitchedOff(): void
    {
        [$cal, $a, $b] = $this->couple();
        Clock::set('2026-12-05 08:00');
        $this->come($b);                       // B ist gerade selbst da
        Clock::set('2026-12-05 08:02');
        $this->come($a);
        $this->assertSame([], $this->pushes($b));
        $this->assertCount(1, $this->pushes($a));   // A bekam die Meldung, als B kam

        Clock::set('2026-12-06 23:15');
        $this->come($a);
        $this->assertSame([], $this->pushes($b));   // Nachtruhe

        Calendars::setNotifyOnline((int) $cal['id'], (int) $b['id'], false);
        Clock::set('2026-12-07 12:00');
        $this->come($a);
        $this->assertSame([], $this->pushes($b));
    }
}
