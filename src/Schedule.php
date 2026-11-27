<?php
declare(strict_types=1);

namespace Advent;

/**
 * Zeitplan eines Kalenders, immer in Europe/Berlin und nach Serverzeit (nie nach der Uhr des Handys).
 * Ein Türchen öffnet am Tag X um open_time (Standard 6:00) und bleibt danach offen.
 */
final class Schedule
{
    public const EVE = '22:00';

    public static function tz(): \DateTimeZone
    {
        return new \DateTimeZone('Europe/Berlin');
    }

    public static function at(int $year, int $day, string $hhmm): int
    {
        [$h, $m] = array_map('intval', explode(':', $hhmm) + [1 => '0']);
        $d = (new \DateTimeImmutable('now', self::tz()))->setDate($year, 12, 1)->setTime($h, $m)->modify('+' . ($day - 1) . ' days');
        return $d->getTimestamp();
    }

    public static function openAt(array $cal, int $day): int
    {
        return self::at((int) $cal['year'], max(1, $day), (string) $cal['open_time']);
    }

    /** Vorabend 22:00 (für Türchen 1 der 30.11.): danach Auto-Befüllen und Einträge fest. */
    public static function eveCutoff(array $cal, int $day): int
    {
        return self::at((int) $cal['year'], $day - 1, self::EVE);
    }

    /** Frist eines asynchronen Türchens am Öffnungstag (Standard 22:00). */
    public static function deadlineAt(array $cal, int $day, ?string $hhmm): int
    {
        return self::at((int) $cal['year'], $day, $hhmm ?: self::EVE);
    }

    /** Dezember-Tag (1–31) eines Zeitpunkts im Kalenderjahr, sonst 0 (davor) bzw. 99 (danach). */
    public static function dayOf(array $cal, int $ts): int
    {
        $d = (new \DateTimeImmutable('@' . $ts))->setTimezone(self::tz());
        $y = (int) $d->format('Y');
        $m = (int) $d->format('n');
        if ($y < (int) $cal['year'] || ($y === (int) $cal['year'] && $m < 12)) {
            return 0;
        }
        if ($y > (int) $cal['year']) {
            return 99;
        }
        return (int) $d->format('j');
    }

    /** Höchstes Türchen, das schon offen ist (0 = noch keins). */
    public static function currentDay(array $cal): int
    {
        $now = Clock::now();
        for ($day = 24; $day >= 1; $day--) {
            if ($now >= self::openAt($cal, $day)) {
                return $day;
            }
        }
        return 0;
    }

    public static function validTime(string $hhmm): bool
    {
        return (bool) preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $hhmm);
    }

    /** Jahr für einen neuen Kalender: ab dem 25.12. das nächste. */
    public static function yearForNew(): int
    {
        $d = Clock::date();
        $y = (int) $d->format('Y');
        return ((int) $d->format('n') === 12 && (int) $d->format('j') >= 25) ? $y + 1 : $y;
    }
}
