<?php
declare(strict_types=1);

namespace Advent;

/**
 * Zeitgesteuertes, jede Minute: leere Türchen auffüllen, Benachrichtigungen, Push-Versand, Aufräumen,
 * nächtliche Sicherung. Läuft über /cron?token=CRON_TOKEN, `php tools/console.php cron` und zusätzlich
 * nach normalen Anfragen (höchstens einmal pro Minute), damit es auch ohne externen Cron geht.
 */
final class Cron
{
    public const BACKUP_KEEP = 14;
    /** Fenster, in dem eine Benachrichtigung noch verschickt wird (danach wäre sie zu spät). */
    private const WINDOW = 3 * 3600;

    public static function due(): bool
    {
        return Clock::now() - (int) Db::kvGet('cron_at') >= 60;
    }

    public static function run(bool $force = false): array
    {
        $now = Clock::now();
        // einfache Sperre: wer den Zeitstempel zuerst setzt, läuft
        $claimed = Db::transaction(function () use ($now, $force) {
            $last = (int) Db::kvGet('cron_at');
            if (!$force && $now - $last < 50) {
                return false;
            }
            Db::kvSet('cron_at', (string) $now);
            return true;
        });
        if (!$claimed) {
            return ['skipped' => true];
        }
        $out = [];
        foreach ([
            'bonus' => fn() => Bonus::syncAll(),
            'autofill' => fn() => Doors::autofill(),
            'notify' => fn() => self::notifications(),
            'push' => fn() => Push::flush(),
            'cleanup' => fn() => self::cleanup(),
            'backup' => fn() => self::backup(),
        ] as $name => $task) {
            try {
                $out[$name] = $task();
            } catch (\Throwable $e) {
                error_log("[advent] cron $name: " . $e);
                $out[$name] = 'Fehler: ' . $e->getMessage();
            }
        }
        return $out;
    }

    /** @return int Anzahl neuer Benachrichtigungen */
    public static function notifications(): int
    {
        $now = Clock::now();
        $n = 0;
        foreach (Db::all('SELECT * FROM calendars WHERE year = ?', [(int) Clock::date()->format('Y')]) as $cal) {
            $members = Calendars::members((int) $cal['id']);
            $today = Schedule::dayOf($cal, $now);
            $doors = Db::all("SELECT * FROM doors WHERE calendar_id = ? AND kind != 'practice'", [$cal['id']]);

            // „Türchen 7 ist offen“ zur eigenen Uhrzeit
            if ($today >= 1 && $today <= 24) {
                foreach ($members as $role => $m) {
                    $at = Schedule::at((int) $cal['year'], $today, (string) $m['notify_time']);
                    if ($now < $at || $now > $at + self::WINDOW || $now < Schedule::openAt($cal, $today)) {
                        continue;
                    }
                    $mine = array_filter($doors, fn($d) => (int) $d['day'] === $today && $d['kind'] === 'regular' && $d['author_role'] !== $role && $d['status'] !== 'empty');
                    $own = array_filter($doors, fn($d) => (int) $d['day'] === $today && $d['kind'] === 'regular' && $d['author_role'] === $role && $d['status'] !== 'empty');
                    $special = array_filter($doors, fn($d) => (int) $d['day'] === $today && $d['kind'] !== 'regular');
                    if (!$mine && !$special && !array_filter($doors, fn($d) => (int) $d['day'] === $today)) {
                        continue;
                    }
                    if (!Db::once("open:{$cal['id']}:$today:{$m['id']}")) {
                        continue;
                    }
                    [$title, $body] = match (true) {
                        $today === 24 => ['Heute ist das Finale!', 'Lösungswort, Gesamtwertung und Rückblick warten. Am besten zusammen öffnen.'],
                        default => ['Türchen ' . $today . ' ist offen', self::openText($mine, $special, $cal, $own, self::otherName($members, $role))],
                    };
                    Push::queue((int) $m['id'], $title, $body, '/#/c/' . $cal['id'], 'open');
                    $n++;
                }
            }

            // Befüllen: täglich um 18 Uhr eine Sammelnachricht, wenn in den nächsten 2 Tagen eigene Türchen
            // leer sind; sonst alle 3 Tage ein Überblick über die kommende Woche.
            $n += self::fillReminders($cal, $members, $doors, $now);

            // „Was ich an dir schätze“: 3 Tage vorher und am Vorabend; bei „Überraschung“ ohne Datum
            $appr = array_values(array_filter($doors, fn($d) => $d['kind'] === 'appreciation'))[0] ?? null;
            if ($appr && $appr['status'] !== 'done' && count($members) === 2) {
                $day = (int) $cal['appreciation_day'];
                $points = $cal['appreciation_surprise'] ? [1, 4, 7] : [$day - 3, $day - 1];
                foreach ($members as $m) {
                    if (Appreciations::count((int) $cal['id'], (int) $m['id']) >= Appreciations::COUNT) {
                        continue;
                    }
                    foreach ($points as $p) {
                        $at = Schedule::at((int) $cal['year'], $p, '18:00');
                        if ($now >= $at && $now <= $at + self::WINDOW && Db::once("appr:{$cal['id']}:{$m['id']}:$p")) {
                            $body = $cal['appreciation_surprise'] ? 'Trag deine 3 Dinge ein, bevor der Tag kommt.' : ($p === $day - 1 ? 'Morgen werden die Karten aufgedeckt. Bis 22 Uhr kannst du noch eintragen.' : 'In 3 Tagen werden die Karten aufgedeckt.');
                            Push::queue((int) $m['id'], '3 Dinge, die ich an dir schätze', $body, '/#/c/' . $cal['id'] . '/appreciation', 'appr');
                            $n++;
                        }
                    }
                }
            }
        }
        return $n;
    }

    private static function fillReminders(array $cal, array $members, array $doors, int $now): int
    {
        $today = (new \DateTimeImmutable('@' . $now))->setTimezone(Schedule::tz());
        $at = $today->setTime(18, 0)->getTimestamp();
        if ($now < $at || $now > $at + self::WINDOW) {
            return 0;
        }
        $n = 0;
        $dayStart = $today->setTime(0, 0);
        foreach ($members as $role => $m) {
            $empty = [];
            foreach ($doors as $d) {
                if ($d['kind'] !== 'regular' || $d['author_role'] !== $role || $d['status'] !== 'empty') {
                    continue;
                }
                $open = Schedule::openAt($cal, (int) $d['day']);
                if ($open <= $now) {
                    continue;
                }
                $inDays = (int) $dayStart->diff((new \DateTimeImmutable('@' . $open))->setTimezone(Schedule::tz())->setTime(0, 0))->days;
                $empty[] = ['day' => (int) $d['day'], 'in' => $inDays, 'open' => $open];
            }
            usort($empty, fn($a, $b) => $a['day'] <=> $b['day']);
            $urgent = array_values(array_filter($empty, fn($e) => $e['in'] <= 2));
            $week = array_values(array_filter($empty, fn($e) => $e['in'] <= 7));
            $key = 'fill:' . $cal['id'] . ':' . $m['id'] . ':' . $today->format('Y-m-d');
            $auto = (int) $cal['autofill'] ? ' Sonst setzt die App am Vorabend um 22 Uhr ein Duell ein.' : '';
            if ($urgent) {
                if (!Db::once($key)) {
                    continue;
                }
                $when = fn($e) => 'Türchen ' . $e['day'] . ' (' . ($e['in'] <= 1 ? 'morgen' : 'übermorgen') . ')';
                $title = count($urgent) === 1 ? 'Du musst Türchen ' . $urgent[0]['day'] . ' noch befüllen' : 'Noch ' . count($urgent) . ' Türchen zu befüllen';
                Push::queue((int) $m['id'], $title, implode(', ', array_map($when, $urgent)) . ' – noch leer.' . $auto, '/#/c/' . $cal['id'] . '/fill', 'fill');
                $n++;
            } elseif ($week && (int) $today->format('z') % 3 === 0 && Db::once($key)) {
                Push::queue((int) $m['id'], 'Noch ' . count($week) . ' Türchen diese Woche leer',
                    'Das nächste öffnet ' . self::weekday($week[0]['open']) . '. Ein paar Minuten reichen – oder lass die App befüllen.', '/#/c/' . $cal['id'] . '/fill', 'fill');
                $n++;
            }
        }
        return $n;
    }

    private static function weekday(int $ts): string
    {
        $d = (new \DateTimeImmutable('@' . $ts))->setTimezone(Schedule::tz());
        return ['Sonntag', 'Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag'][(int) $d->format('w')] . ', ' . $d->format('j') . '.12.';
    }

    private static function otherName(array $members, string $role): string
    {
        $o = $members[$role === 'owner' ? 'partner' : 'owner'] ?? null;
        return $o ? explode(' ', (string) $o['name'])[0] : 'dein Gegenüber';
    }

    private static function openText(array $mine, array $special, array $cal, array $own = [], string $other = ''): string
    {
        foreach ($special as $d) {
            if ($d['kind'] === 'appreciation' && Appreciations::complete($cal)) {
                return 'Heute: „Was ich an dir schätze“. Zusammen aufdecken!';
            }
        }
        $bonus = array_filter($mine, fn($d) => (int) $d['bonus'] === 1) ? ' Und obendrauf ein Bonus-Duell!' : '';
        foreach ($mine as $d) {
            if ((int) $d['bonus'] === 1) {
                continue;
            }
            $t = Types\Registry::find((string) $d['type']);
            if ($t && $t->live()) {
                return 'Ein Live-Türchen – am besten zusammen beim Frühstück öffnen.' . $bonus;
            }
        }
        if (array_filter($mine, fn($d) => (int) $d['bonus'] === 0)) {
            return 'Für heute wartet etwas auf dich.' . $bonus;
        }
        // nur das eigene Türchen fürs Gegenüber (abwechselnde Verteilung)
        foreach ($own as $d) {
            $t = Types\Registry::find((string) $d['type']);
            if ($t && $t->live()) {
                return 'Heute ist dein Türchen für ' . $other . ' dran – ein Live-Türchen, also zusammen öffnen.' . $bonus;
            }
        }
        return $own ? 'Heute öffnet ' . $other . ' dein Türchen.' . $bonus : 'Schau mal rein.' . $bonus;
    }

    public static function cleanup(): int
    {
        $n = Db::run('DELETE FROM sessions WHERE expires_at < ?', [Clock::now()]);
        $n += Db::run('DELETE FROM presence WHERE seen_at < ?', [Clock::ms() - 3600 * 1000]);
        $n += Db::run('DELETE FROM push_queue WHERE sent_at IS NOT NULL AND sent_at < ?', [Clock::now() - 14 * 86400]);
        $n += Db::run('DELETE FROM login_tokens WHERE expires_at < ?', [Clock::now() - 86400]);
        // unbenutzte Uploads nach einem Tag entfernen
        foreach (Db::all('SELECT f.* FROM files f WHERE f.scope IS NULL AND f.created_at < ? AND NOT EXISTS (SELECT 1 FROM appreciations a WHERE a.photo = f.id)', [Clock::now() - 86400]) as $f) {
            @unlink(Files::path($f));
            Db::run('DELETE FROM files WHERE id = ?', [$f['id']]);
            $n++;
        }
        return $n;
    }

    /** Nachts eine konsistente Kopie per VACUUM INTO nach <DATA_DIR>/backups/. */
    public static function backup(bool $force = false): ?string
    {
        $d = Clock::date();
        if (!$force && ((int) $d->format('G') !== 3 || !Db::once('backup:' . $d->format('Y-m-d')))) {
            return null;
        }
        $dir = Config::dataDir() . '/backups';
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $file = $dir . '/advent-' . $d->format('Y-m-d-His') . '.sqlite';
        Db::get()->exec('VACUUM INTO ' . Db::get()->quote($file));
        $all = glob($dir . '/advent-*.sqlite') ?: [];
        sort($all);
        foreach (array_slice($all, 0, max(0, count($all) - self::BACKUP_KEEP)) as $old) {
            @unlink($old);
        }
        return basename($file);
    }
}
