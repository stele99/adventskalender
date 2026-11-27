<?php
declare(strict_types=1);

namespace Advent\Types;

use Advent\Http\HttpError;

/** Alle Türchen-Typen. Neue Typen hier eintragen; „später“ steht nur in PLANNED und ist noch nicht wählbar. */
final class Registry
{
    private const TYPES = [
        Reaction::class, SpeedQuiz::class, EmojiRiddle::class, MentalMath::class, SharedHints::class, KnowEachOther::class,
        RiddleOfDay::class, PhotoChallenge::class, DoGood::class, Voucher::class, Appreciation::class, Finale::class,
    ];

    /** Nummer laut Konzept, Typ, Gruppe, Modus, Eingabe. */
    public const PLANNED = [
        [3, 'Anagramm-Rennen', 'Duell', 'live', '5 Wörter'],
        [5, 'Zoom-Bild', 'Duell', 'live', '1 Foto'],
        [6, 'Memory-Duell', 'Duell', 'live', 'nichts oder 8 Fotos'],
        [8, 'Schätz-Duell', 'Duell', 'live', '3 Fragen mit Zahl'],
        [10, 'Montagsmaler', 'Kooperativ', 'live', '3 Begriffe'],
        [11, 'Gedanken-Sync', 'Kooperativ', 'live', '5 Stichwörter'],
        [12, 'Mini-Escape-Room', 'Kooperativ', 'live', '3–4 Stufen mit Code'],
        [13, 'Gemeinsames Codeschloss', 'Kooperativ', 'live', '2 Teilrätsel, Code'],
        [15, 'Dies oder das', 'Kennen', 'live', '10–15 Paare'],
        [16, 'Erinnerungs-Quiz', 'Kennen', 'live', '3–5 Fotos mit Frage'],
        [20, 'Countdown-Aufgabe', 'Tag', 'async', 'Aufgabe, Uhrzeit'],
        [22, 'Versteck oder Post', 'Überraschung', 'async', 'Hinweistext'],
        [23, 'Zeitkapsel', 'Überraschung', 'async', 'Nachricht, öffnet am 1.12. nächstes Jahr'],
    ];

    /** Inhaltsfreie Live-Typen fürs Auto-Befüllen. */
    public const AUTOFILL = ['reaction', 'math'];

    /** @var array<string,DoorType>|null */
    private static ?array $all = null;

    /** @return array<string,DoorType> */
    public static function all(): array
    {
        if (self::$all === null) {
            self::$all = [];
            foreach (self::TYPES as $class) {
                self::$all[$class::KEY] = new $class();
            }
        }
        return self::$all;
    }

    public static function find(string $key): ?DoorType
    {
        return self::all()[$key] ?? null;
    }

    public static function get(string $key): DoorType
    {
        return self::find($key) ?? throw HttpError::invalid('Unbekannter Türchen-Typ.');
    }

    /** Typen, die man beim Befüllen auswählen kann (ohne Spezial-Türchen). */
    public static function selectable(): array
    {
        return array_filter(self::all(), fn(DoorType $t) => empty($t->meta()['special']));
    }

    /** Beschreibung aller Typen für den Browser (ohne Lösungen, die gibt es hier nicht). */
    public static function describe(): array
    {
        $out = [];
        foreach (self::selectable() as $key => $t) {
            $out[] = ['key' => $key, 'available' => true, 'deadline' => $t->hasDeadline(), 'fields' => $t->fields(), 'sample' => $t->sample()] + $t->meta();
        }
        foreach (self::PLANNED as [$n, $label, $group, $mode, $input]) {
            $out[] = ['key' => 'planned-' . $n, 'available' => false, 'label' => $label, 'group' => $group, 'mode' => $mode, 'input' => $input, 'icon' => 'clock', 'mvp' => false];
        }
        return $out;
    }
}
