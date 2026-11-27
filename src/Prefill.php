<?php
declare(strict_types=1);

namespace Advent;

use Advent\Types\Registry;

/**
 * Vorbefüllen: Damit niemand 12 Türchen vorbereiten muss, setzt die App beim Anlegen per Zufall fertige
 * Inhalte in einen Teil der Türchen (keine / Hälfte / alle). Türchen 1 ist immer ein Reaktions-Duell.
 * Vorbefüllte Türchen sind als `auto` markiert und lassen sich bis zur Öffnung frei ändern.
 */
final class Prefill
{
    public const MODES = ['none' => 0.0, 'half' => 0.5, 'all' => 1.0];

    public const GOOD = [
        'Schreib heute jemandem, an den du lange nicht gedacht hast.',
        'Lass heute jemandem an der Kasse den Vortritt.',
        'Bring heute jemandem in deiner Nachbarschaft etwas Süßes vorbei.',
        'Ruf heute jemanden aus deiner Familie an – einfach so.',
        'Spende heute 5 € an eine Tafel oder ein Tierheim.',
        'Mach heute jemandem ein ehrliches Kompliment.',
        'Schreib eine kleine Weihnachtskarte und schick sie ab.',
        'Hinterlass heute eine nette Notiz für jemanden in deinem Umfeld.',
    ];

    public const PHOTO = [
        'Fotografiere das weihnachtlichste Fenster auf deinem Weg.',
        'Ein Selfie mit etwas Rotem.',
        'Etwas, das dich heute an mich erinnert.',
        'Die schönste Lichterkette, die du heute siehst.',
        'Dein Lieblingsplatz zu Hause – so, wie er gerade aussieht.',
        'Etwas, das gerade glitzert.',
        'Der Himmel um 16 Uhr.',
        'Deine Tasse – wo auch immer du gerade bist.',
    ];

    /** [Rätsel, Tipp 1, Tipp 2, Lösung] */
    public const RIDDLES = [
        ['Was wird nasser, je mehr es trocknet?', 'Du brauchst es nach dem Duschen.', 'Es hängt oft im Bad.', 'Handtuch; ein Handtuch'],
        ['Was hat Hände, kann aber nicht klatschen?', 'Es hängt oft an der Wand.', 'Es tickt.', 'Uhr; eine Uhr; Wanduhr'],
        ['Ich habe Städte, aber keine Häuser, Wälder, aber keine Bäume, Wasser, aber keine Fische. Was bin ich?', 'Man faltet mich gern falsch zusammen.', 'Früher hatte man mich im Handschuhfach.', 'Landkarte; Karte; Straßenkarte'],
        ['Was gehört dir, wird aber von anderen viel öfter benutzt als von dir?', 'Du hast es seit deiner Geburt.', 'Andere rufen es.', 'Name; dein Name; mein Name'],
        ['Welcher Monat hat 28 Tage?', 'Es ist nicht nur der Februar.', 'Lies die Frage ganz genau.', 'Alle; jeder; alle Monate; jeder Monat'],
        ['Je mehr man davon wegnimmt, desto größer wird es. Was ist es?', 'Man findet es zum Beispiel im Schnee.', 'Man kann es graben.', 'Loch; ein Loch'],
        ['Es hat Zähne, beißt aber nicht. Was ist es?', 'Morgens im Bad.', 'Für die Haare.', 'Kamm; ein Kamm; Säge; Reißverschluss'],
    ];

    /** [Aufgabe, Uhrzeit] */
    public const COUNTDOWN = [
        ['Schick mir bis 12 Uhr ein Foto von deinem Mittagessen.', '12:00'],
        ['Schick mir bis 18 Uhr eine Sprachnachricht mit einem Weihnachtslied (eine Strophe reicht).', '18:00'],
        ['Trink bis 10 Uhr ein großes Glas Wasser und schick ein Beweisfoto.', '10:00'],
    ];

    /** Alle möglichen Inhalte als [Typ, Daten, Frist]. */
    public static function recipes(): array
    {
        $out = [];
        foreach (['reaction', 'math', 'memory', 'anagram', 'estimate', 'match3', 'connect4'] as $t) {
            $out[] = [$t, [], null];
        }
        foreach (['quiz', 'emoji', 'hints', 'know', 'thisorthat', 'sync', 'draw', 'escape', 'lock'] as $t) {
            $out[] = [$t, Registry::get($t)->sample(), null];
        }
        foreach (array_slice(self::GOOD, 0, 3) as $task) {
            $out[] = ['good', ['task' => $task], null];
        }
        foreach (array_slice(self::PHOTO, 0, 3) as $task) {
            $out[] = ['photo', ['task' => $task], null];
        }
        foreach (array_slice(self::RIDDLES, 0, 3) as [$r, $t1, $t2, $a]) {
            $out[] = ['riddle', ['riddle' => $r, 'tip1' => $t1, 'tip2' => $t2, 'answer' => $a], null];
        }
        foreach (self::COUNTDOWN as [$task, $time]) {
            $out[] = ['countdown', ['task' => $task], $time];
        }
        return $out;
    }

    /** @return int Anzahl vorbefüllter Türchen */
    public static function run(array $cal, string $mode, array $roles = ['owner', 'partner']): int
    {
        $ratio = self::MODES[$mode] ?? 0.5;
        if ($ratio <= 0) {
            return 0;
        }
        $filled = 0;
        $now = Clock::now();
        foreach ($roles as $role) {
            $doors = Db::all("SELECT * FROM doors WHERE calendar_id = ? AND kind = 'regular' AND bonus = 0 AND author_role = ? AND status = 'empty' ORDER BY day",
                [$cal['id'], $role]);
            $doors = array_values(array_filter($doors, fn($d) => $now < Schedule::openAt($cal, (int) $d['day'])));
            if (!$doors) {
                continue;
            }
            $rng = new Rng($cal['seed'] . ':prefill:' . $role);
            $want = (int) round(count($doors) * $ratio);
            // Türchen 1 zuerst (Start mit einem Reaktions-Duell), der Rest per Zufall
            $first = array_values(array_filter($doors, fn($d) => (int) $d['day'] === 1));
            $rest = $rng->shuffle(array_values(array_filter($doors, fn($d) => (int) $d['day'] !== 1)));
            $pick = array_slice([...$first, ...$rest], 0, max($want, $first ? 1 : 0));
            $recipes = $rng->shuffle(self::recipes());
            foreach ($pick as $i => $door) {
                [$type, $data, $deadline] = (int) $door['day'] === 1 ? ['reaction', [], null] : $recipes[$i % count($recipes)];
                [$content, $solution] = Registry::get($type)->normalize($data, (int) $cal['id'], 0);
                $filled += Db::run("UPDATE doors SET type = ?, content_json = ?, solution_json = ?, deadline = ?, status = 'filled', auto = 1, updated_at = ? WHERE id = ? AND status = 'empty'", [
                    $type, json_encode($content, JSON_UNESCAPED_UNICODE), json_encode($solution, JSON_UNESCAPED_UNICODE),
                    Registry::get($type)->hasDeadline() ? ($deadline ?? Schedule::EVE) : null, $now, $door['id'],
                ]);
            }
        }
        return $filled;
    }
}
