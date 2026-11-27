<?php
declare(strict_types=1);

namespace Advent;

/** Antworten vergleichen: tolerant bei Groß-/Kleinschreibung, Umlauten, Satzzeichen und kleinen Tippfehlern. */
final class Text
{
    public static function normalize(string $s): string
    {
        $s = mb_strtolower(trim($s));
        $s = strtr($s, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss', 'é' => 'e', 'è' => 'e', 'à' => 'a', 'á' => 'a', 'ç' => 'c', 'ñ' => 'n']);
        $s = (string) preg_replace('/[^a-z0-9]+/u', ' ', $s);
        $s = trim((string) preg_replace('/\s+/', ' ', $s));
        // Artikel am Anfang zählen nicht („der Weihnachtsmann“ = „Weihnachtsmann“)
        return (string) preg_replace('/^(der|die|das|ein|eine|the|a) /', '', $s);
    }

    /** @return list<string> Alternativen, getrennt durch ; oder | */
    public static function alternatives(string $solution): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/[;|]/', $solution) ?: []), fn($a) => $a !== ''));
    }

    public static function matches(string $answer, string $solution): bool
    {
        $a = self::normalize($answer);
        if ($a === '') {
            return false;
        }
        foreach (self::alternatives($solution) as $alt) {
            $b = self::normalize($alt);
            if ($b === '') {
                continue;
            }
            if ($a === $b || str_replace(' ', '', $a) === str_replace(' ', '', $b)) {
                return true;
            }
            if (preg_match('/\d/', $b)) {
                continue;   // Zahlen müssen genau stimmen
            }
            $len = strlen($b);
            $tolerance = $len >= 10 ? 2 : ($len >= 5 ? 1 : 0);
            if ($tolerance > 0 && levenshtein($a, $b) <= $tolerance) {
                return true;
            }
        }
        return false;
    }

    public static function clean(mixed $s, int $max): string
    {
        $s = trim(str_replace("\r", '', (string) $s));
        $s = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $s);
        return mb_substr($s, 0, $max);
    }
}
