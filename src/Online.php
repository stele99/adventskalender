<?php
declare(strict_types=1);

namespace Advent;

/**
 * „Steffen ist gerade online“: Kommt jemand nach mindestens 15 Minuten Pause in die App, bekommt das
 * Gegenüber eine Push-Nachricht – nur vom 1. bis 24. Dezember, höchstens alle 3 Stunden, nicht nachts
 * und nicht, wenn es selbst gerade in der App ist. Abschaltbar je Kalender (members.notify_online).
 */
final class Online
{
    public const GAP = 15 * 60;
    public const THROTTLE = 3 * 3600;
    public const OTHER_ACTIVE = 5 * 60;
    public const QUIET_FROM = '22:30';
    public const QUIET_UNTIL = '06:00';

    public static function touch(array $user): void
    {
        $now = Clock::now();
        $last = (int) ($user['last_seen'] ?? 0);
        if ($now - $last < 60) {
            return;   // höchstens einmal pro Minute schreiben
        }
        Db::run('UPDATE users SET last_seen = ? WHERE id = ?', [$now, $user['id']]);
        if ($now - $last >= self::GAP) {
            self::announce($user, $now);
        }
    }

    public static function quiet(int $now): bool
    {
        $t = (new \DateTimeImmutable('@' . $now))->setTimezone(Schedule::tz())->format('H:i');
        return $t >= self::QUIET_FROM || $t < self::QUIET_UNTIL;
    }

    private static function announce(array $user, int $now): void
    {
        if (self::quiet($now)) {
            return;
        }
        foreach (Calendars::forUser((int) $user['id']) as $cal) {
            $day = Schedule::dayOf($cal, $now);
            if ($day < 1 || $day > 24) {
                continue;
            }
            $members = Calendars::members((int) $cal['id']);
            $other = $members[$cal['role'] === 'owner' ? 'partner' : 'owner'] ?? null;
            if (!$other || !(int) $other['notify_online'] || $now - (int) $other['last_seen'] < self::OTHER_ACTIVE) {
                continue;
            }
            if (!Db::once('online:' . $cal['id'] . ':' . $other['id'] . ':' . intdiv($now, self::THROTTLE))) {
                continue;
            }
            $first = explode(' ', (string) $user['name'])[0];
            $body = $day === 24 ? 'Heute ist das Finale – vielleicht jetzt zusammen?'
                : ($now >= Schedule::openAt($cal, $day) ? 'Türchen ' . $day . ' ist offen – vielleicht jetzt zusammen?' : 'Schau doch auch kurz rein.');
            Push::queue((int) $other['id'], $first . ' ist gerade online 🎄', $body, '/#/c/' . $cal['id'], 'online');
        }
    }
}
