<?php
declare(strict_types=1);

namespace Advent;

/**
 * Uhr der App. Tests setzen sie mit Clock::set(); im Entwicklungsmodus (APP_ENV=dev) verschiebt
 * FAKE_NOW (z. B. "2026-12-07 06:05", ab dann laufend) die Zeit, um Türchen vor dem Advent auszuprobieren.
 */
final class Clock
{
    private static ?float $fixed = null;

    public static function set(int|float|string|null $time): void
    {
        self::$fixed = is_string($time) ? (float) (new \DateTimeImmutable($time))->getTimestamp() : ($time === null ? null : (float) $time);
    }

    /** Sekunden (Unix). */
    public static function now(): int
    {
        return (int) floor(self::nowFloat());
    }

    /** Millisekunden (Unix), für Countdown und Live-Raum. */
    public static function ms(): int
    {
        return (int) floor(self::nowFloat() * 1000);
    }

    public static function date(): \DateTimeImmutable
    {
        return (new \DateTimeImmutable('@' . self::now()))->setTimezone(new \DateTimeZone('Europe/Berlin'));
    }

    private static function nowFloat(): float
    {
        if (self::$fixed !== null) {
            return self::$fixed;
        }
        $fake = Config::isDev() ? Config::get('FAKE_NOW') : null;
        if ($fake) {
            // die gefälschte Zeit läuft ab dem ersten Aufruf weiter (Anker in einer Datei), damit Countdowns funktionieren
            static $offset = null;
            if ($offset === null) {
                $file = Config::dataDir() . '/fake-now.json';
                $anchor = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
                if (($anchor['fake'] ?? null) !== $fake) {
                    $anchor = ['fake' => $fake, 'real' => microtime(true)];
                    @mkdir(dirname($file), 0775, true);
                    file_put_contents($file, json_encode($anchor));
                }
                $offset = (new \DateTimeImmutable($fake, new \DateTimeZone('Europe/Berlin')))->getTimestamp() - $anchor['real'];
            }
            return microtime(true) + $offset;
        }
        return microtime(true);
    }
}
