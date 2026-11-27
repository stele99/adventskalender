<?php
declare(strict_types=1);

namespace Advent;

use Advent\Types\Registry;

/**
 * Bonus-Duelle: Die App setzt an zufälligen Tagen zusätzlich zum normalen Türchen ein inhaltsfreies
 * Live-Duell ein. Es bleibt bis zum Öffnen geheim, zählt für die Punkte, aber nicht fürs Lösungswort.
 *
 * Die Tage kommen aus einer festen Reihenfolge je Kalender (Seed): Mehr Bonus-Duelle verlängern die
 * Liste, weniger kürzen sie. Angepasst werden nur Türchen, die noch nicht offen sind.
 */
final class Bonus
{
    public const CHOICES = [0, 6, 12];
    public const MAX = 22;

    /** @return list<int> alle möglichen Tage in fester, zufälliger Reihenfolge */
    public static function order(array $cal): array
    {
        $days = range(2, 23);
        if (!$cal['appreciation_surprise']) {
            $days = array_values(array_diff($days, [(int) $cal['appreciation_day']]));
        }
        return (new Rng($cal['seed'] . ':bonus'))->shuffle($days);
    }

    public static function sync(array $cal): int
    {
        $want = array_slice(self::order($cal), 0, max(0, min(self::MAX, (int) $cal['bonus_count'])));
        $have = [];
        foreach (Db::all('SELECT id, day FROM doors WHERE calendar_id = ? AND bonus = 1', [$cal['id']]) as $d) {
            $have[(int) $d['day']] = (int) $d['id'];
        }
        $now = Clock::now();
        $changed = 0;
        foreach ($have as $day => $id) {
            if (!in_array($day, $want, true) && $now < Schedule::openAt($cal, $day)) {
                $changed += Db::run('DELETE FROM doors WHERE id = ?', [$id]);
            }
        }
        foreach ($want as $day) {
            if (isset($have[$day]) || $now >= Schedule::openAt($cal, $day)) {
                continue;
            }
            // möglichst ein anderes Spiel als das normale Türchen an diesem Tag
            $taken = array_column(Db::all("SELECT type FROM doors WHERE calendar_id = ? AND day = ? AND type IS NOT NULL", [$cal['id'], $day]), 'type');
            $pool = array_values(array_diff(Registry::AUTOFILL, $taken)) ?: Registry::AUTOFILL;
            $type = (new Rng($cal['seed'] . ':bonus-type:' . $day))->pick($pool);
            Db::run("INSERT INTO doors (calendar_id, day, author_role, kind, type, content_json, solution_json, status, auto, bonus, updated_at)
                VALUES (?, ?, NULL, 'regular', ?, '{}', '{}', 'filled', 1, 1, ?)", [$cal['id'], $day, $type, $now]);
            $changed++;
        }
        return $changed;
    }

    public static function syncAll(): int
    {
        $n = 0;
        foreach (Db::all('SELECT * FROM calendars WHERE year >= ?', [(int) Clock::date()->format('Y')]) as $cal) {
            $n += self::sync($cal);
        }
        return $n;
    }
}
