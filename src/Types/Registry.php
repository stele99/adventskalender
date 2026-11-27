<?php
declare(strict_types=1);

namespace Advent\Types;

use Advent\Http\HttpError;

/** Alle Türchen-Typen. Neue Typen hier eintragen; „später“ steht nur in PLANNED und ist noch nicht wählbar. */
final class Registry
{
    private const TYPES = [
        Reaction::class, SpeedQuiz::class, EmojiRiddle::class, ZoomImage::class, MentalMath::class, Memory::class, Anagram::class, Estimate::class, Match3::class, ConnectFour::class,
        SharedHints::class, Pictionary::class, MindSync::class, EscapeRoom::class, CodeLock::class,
        KnowEachOther::class, ThisOrThat::class, MemoryQuiz::class,
        RiddleOfDay::class, PhotoChallenge::class, DoGood::class, CountdownTask::class,
        Voucher::class, Hideout::class, TimeCapsule::class,
        Appreciation::class, Finale::class,
    ];

    /** Typen, die noch kommen: [Nummer laut Konzept, Typ, Gruppe, Modus, Eingabe]. Zurzeit alle umgesetzt. */
    public const PLANNED = [];

    /** Inhaltsfreie Live-Duelle fürs Auto-Befüllen und für Bonus-Duelle. */
    public const AUTOFILL = ['reaction', 'math', 'memory', 'anagram', 'estimate', 'match3', 'connect4'];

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
            $out[] = ['key' => $key, 'available' => true, 'deadline' => $t->hasDeadline(), 'fields' => $t->fields(), 'sample' => $t->sample(),
                'practice' => $t->live() && self::practiceable($t)] + $t->meta();
        }
        foreach (self::PLANNED as [$n, $label, $group, $mode, $input]) {
            $out[] = ['key' => 'planned-' . $n, 'available' => false, 'label' => $label, 'group' => $group, 'mode' => $mode, 'input' => $input, 'icon' => 'clock', 'mvp' => false];
        }
        return $out;
    }

    /** Übungsraum geht, wenn der Beispielinhalt reicht (keine Pflichtfotos). */
    public static function practiceable(DoorType $t): bool
    {
        $required = false;
        foreach ($t->fields() as $f) {
            // Listenfelder zählen nur, wenn mindestens ein Eintrag Pflicht ist
            $subs = $f['kind'] === 'list' ? (($f['min'] ?? 0) > 0 ? $f['fields'] : []) : [$f];
            foreach ($subs as $sub) {
                if ($sub['kind'] === 'photo' && !empty($sub['required'])) {
                    return false;
                }
                $required = $required || !empty($sub['required']);
            }
        }
        return !$required || $t->sample() !== [];
    }
}
