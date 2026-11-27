<?php
declare(strict_types=1);

namespace Advent;

/**
 * Überblick für Admins (ADMIN_EMAILS): Kalender, wer mitspielt, Fortschritt. Bewusst nur Zahlen –
 * keine Türchen-Inhalte, Lösungen oder „Was ich an dir schätze“-Texte.
 */
final class Admin
{
    public static function overview(): array
    {
        $now = Clock::now();
        $calendars = [];
        foreach (Db::all('SELECT * FROM calendars ORDER BY created_at DESC') as $cal) {
            $id = (int) $cal['id'];
            $totals = Calendars::totals($id);
            $members = [];
            foreach (Calendars::members($id) as $role => $m) {
                $uid = (int) $m['id'];
                $own = Db::one("SELECT COUNT(*) AS total, SUM(status != 'empty') AS filled, SUM(auto = 1 AND status != 'empty') AS auto
                    FROM doors WHERE calendar_id = ? AND kind = 'regular' AND bonus = 0 AND author_role = ?", [$id, $role]);
                $members[] = [
                    'name' => $m['name'], 'email' => $m['email'], 'role' => $role, 'joinedAt' => (int) $m['joined_at'],
                    'lastSeen' => $m['last_seen'] !== null ? (int) $m['last_seen'] : null, 'points' => $totals[$uid] ?? 0,
                    'filled' => (int) $own['filled'], 'total' => (int) $own['total'], 'auto' => (int) $own['auto'],
                    'appreciation' => Appreciations::count($id, $uid), 'push' => Push::hasSubscription($uid),
                ];
            }
            $doors = Db::one("SELECT COUNT(*) AS total, SUM(status = 'done') AS done FROM doors WHERE calendar_id = ? AND kind IN ('regular', 'appreciation', 'finale') AND bonus = 0", [$id]);
            $calendars[] = [
                'id' => $id, 'title' => $cal['title'], 'year' => (int) $cal['year'], 'createdAt' => (int) $cal['created_at'],
                'distribution' => $cal['distribution'], 'today' => Schedule::currentDay($cal), 'members' => $members,
                'doorsTotal' => (int) $doors['total'], 'doorsDone' => (int) $doors['done'], 'letters' => count(array_filter(Calendars::letters($cal), fn($l) => $l['letter'] !== null)),
                'wordLength' => mb_strlen((string) $cal['final_word']), 'inviteOpen' => Calendars::activeInvite($id) !== null,
            ];
        }
        $cron = (int) Db::kvGet('cron_at');
        return [
            'now' => $now,
            'users' => (int) Db::value('SELECT COUNT(*) FROM users'),
            'calendars' => $calendars,
            'activeToday' => (int) Db::value('SELECT COUNT(*) FROM users WHERE last_seen >= ?', [$now - 86400]),
            'pushDevices' => (int) Db::value('SELECT COUNT(*) FROM push_subscriptions'),
            'pushPending' => (int) Db::value('SELECT COUNT(*) FROM push_queue WHERE sent_at IS NULL'),
            'cronAt' => $cron ?: null,
            'webcron' => Config::get('CRON_TOKEN') !== null,
        ];
    }
}
