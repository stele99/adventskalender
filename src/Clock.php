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
        if (Config::isDev()) {
            static $offset = null;
            $offset ??= self::devOffset();
            return microtime(true) + $offset;
        }
        return microtime(true);
    }

    /**
     * Nur Entwicklung: Zeitreise. FAKE_NOW aus der Umgebung oder per „Zeitreise“ in der App gesetzt;
     * die Zeit läuft ab dem Setzen weiter (Anker in <DATA_DIR>/fake-now.json).
     */
    private static function devOffset(): float
    {
        $file = Config::dataDir() . '/fake-now.json';
        $anchor = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        $env = Config::get('FAKE_NOW');
        if ($env && ($anchor['fake'] ?? null) !== $env && empty($anchor['manual'])) {
            $anchor = ['fake' => $env, 'real' => microtime(true)];
            @mkdir(dirname($file), 0775, true);
            file_put_contents($file, json_encode($anchor));
        }
        if (empty($anchor['fake'])) {
            return 0.0;
        }
        return (new \DateTimeImmutable($anchor['fake'], new \DateTimeZone('Europe/Berlin')))->getTimestamp() - (float) $anchor['real'];
    }

    /** Nur Entwicklung: Zeitreise setzen (null = echte Zeit). */
    public static function travel(?string $to): void
    {
        $file = Config::dataDir() . '/fake-now.json';
        @mkdir(dirname($file), 0775, true);
        file_put_contents($file, json_encode($to === null ? ['manual' => true] : ['fake' => $to, 'real' => microtime(true), 'manual' => true]));
    }
}
