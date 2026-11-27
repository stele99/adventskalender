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
                    $special = array_filter($doors, fn($d) => (int) $d['day'] === $today && $d['kind'] !== 'regular');
                    if (!$mine && !$special && !array_filter($doors, fn($d) => (int) $d['day'] === $today)) {
                        continue;
                    }
                    if (!Db::once("open:{$cal['id']}:$today:{$m['id']}")) {
                        continue;
                    }
                    [$title, $body] = match (true) {
                        $today === 24 => ['Heute ist das Finale!', 'Lösungswort, Gesamtwertung und Rückblick warten. Am besten zusammen öffnen.'],
                        default => ['Türchen ' . $today . ' ist offen', self::openText($mine, $special, $cal)],
                    };
                    Push::queue((int) $m['id'], $title, $body, '/#/c/' . $cal['id'], 'open');
                    $n++;
                }
            }

            // „Du musst Türchen 9 noch befüllen“: 2 Tage vorher und am Vorabend um 18 Uhr
            foreach ($doors as $d) {
                if ($d['kind'] !== 'regular' || $d['status'] !== 'empty' || !isset($members[$d['author_role']])) {
                    continue;
                }
                foreach ([2, 1] as $before) {
                    $at = Schedule::at((int) $cal['year'], (int) $d['day'] - $before, '18:00');
                    if ($now >= $at && $now <= $at + self::WINDOW && Db::once("fill:{$d['id']}:$before")) {
                        $body = (int) $cal['autofill'] ? 'Sonst setzt die App um 22 Uhr am Vorabend ein Duell ein.' : 'Es öffnet ' . ($before === 1 ? 'morgen früh' : 'übermorgen') . '.';
                        Push::queue((int) $members[$d['author_role']]['id'], 'Du musst Türchen ' . $d['day'] . ' noch befüllen', $body, '/#/c/' . $cal['id'] . '/fill', 'fill');
                        $n++;
                    }
                }
            }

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

    private static function openText(array $mine, array $special, array $cal): string
    {
        foreach ($special as $d) {
            if ($d['kind'] === 'appreciation' && Appreciations::complete($cal)) {
                return 'Heute: „Was ich an dir schätze“. Zusammen aufdecken!';
            }
        }
        foreach ($mine as $d) {
            $t = Types\Registry::find((string) $d['type']);
            if ($t && $t->live()) {
                return 'Ein Live-Türchen – am besten zusammen beim Frühstück öffnen.';
            }
        }
        return 'Für heute wartet etwas auf dich.';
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
