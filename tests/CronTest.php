<?php
declare(strict_types=1);

namespace Advent\Tests;

use Advent\Clock;
use Advent\Cron;
use Advent\Db;

final class CronTest extends TestCase
{
    private function queued(array $user, ?string $tag = null): array
    {
        return array_column(Db::all('SELECT title, body FROM push_queue WHERE user_id = ?' . ($tag ? ' AND tag = ?' : ''), $tag ? [$user['id'], $tag] : [$user['id']]), 'title');
    }

    public function testMorningPushAtOwnTime(): void
    {
        [$cal, $a, $b] = $this->couple();
        Db::run("UPDATE doors SET type = 'reaction', status = 'filled' WHERE calendar_id = ? AND day = 7", [$cal['id']]);
        Clock::set('2026-12-07 06:20');
        Cron::notifications();
        $this->assertSame([], $this->queued($b, 'open'));
        Clock::set('2026-12-07 06:31');
        Cron::notifications();
        Cron::notifications();
        $this->assertSame(['Türchen 7 ist offen'], $this->queued($b, 'open'));
        $this->assertSame(['Türchen 7 ist offen'], $this->queued($a, 'open'));
        // A hat Türchen 7 für B befüllt: kein „wartet etwas auf dich“, sondern der Hinweis aufs eigene Live-Türchen
        $body = Db::value("SELECT body FROM push_queue WHERE user_id = ? AND tag = 'open'", [$a['id']]);
        $this->assertStringContainsString('dein Türchen für Anna', (string) $body);
        $this->assertStringContainsString('Live-Türchen', (string) Db::value("SELECT body FROM push_queue WHERE user_id = ? AND tag = 'open'", [$b['id']]));
    }

    public function testSurpriseDayIsNotRevealedByLock(): void
    {
        [$cal, $a] = $this->couple(['appreciation_day' => 'surprise']);
        $day = (int) $cal['appreciation_day'];
        \Advent\Appreciations::save($cal, (int) $a['id'], [['position' => 1, 'text' => 'Dein Lachen']]);
        Clock::set(sprintf('2026-12-%02d 22:30', $day - 1));   // Vorabend des geheimen Tages
        $this->assertFalse(\Advent\Appreciations::locked($cal));
        \Advent\Appreciations::save($cal, (int) $a['id'], [['position' => 1, 'text' => 'Dein Lachen am Morgen']]);
        Clock::set(sprintf('2026-12-%02d 07:00', $day));
        $this->assertTrue(\Advent\Appreciations::locked($cal));
    }

    public function testFillReminders(): void
    {
        [$cal, $a, $b] = $this->couple();
        // A (ungerade Tage) hat alles leer; am 29.11. um 18 Uhr: Türchen 1 öffnet übermorgen
        Clock::set('2026-11-29 18:05');
        Cron::notifications();
        $this->assertSame(['Du musst Türchen 1 noch befüllen'], $this->queued($a, 'fill'));
        Cron::notifications();
        $this->assertCount(1, $this->queued($a, 'fill'));   // einmal am Tag
        // am 2.12.: Türchen 3 (morgen) – nach dem Befüllen keine Erinnerung mehr
        Db::run("UPDATE doors SET status = 'filled', type = 'reaction' WHERE calendar_id = ? AND day = 3", [$cal['id']]);
        Clock::set('2026-12-02 18:10');
        Cron::notifications();
        $this->assertCount(1, $this->queued($a, 'fill'));
        Clock::set('2026-12-03 18:10');
        Cron::notifications();
        $this->assertSame('Du musst Türchen 5 noch befüllen', $this->queued($a, 'fill')[1]);
    }

    public function testCronEndpointNeedsToken(): void
    {
        $this->assertSame(['skipped' => true], (function () { Db::kvSet('cron_at', (string) Clock::now()); return Cron::run(); })());
        $out = Cron::run(true);
        $this->assertArrayHasKey('notify', $out);
        $this->assertArrayHasKey('push', $out);
    }
}
