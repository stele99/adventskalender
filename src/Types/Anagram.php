<?php
declare(strict_types=1);

namespace Advent\Types;

use Advent\Http\HttpError;
use Advent\Rng;

/**
 * Anagramm-Rennen: 5 verwürfelte Weihnachtswörter (vom kurzen zum langen), beide dieselben.
 * Buchstaben antippen statt tippen; Überspringen kostet 15 Sekunden.
 */
final class Anagram extends DoorType
{
    public const KEY = 'anagram';
    public const SKIP_MS = 15000;
    public const WORDS = [
        5 => ['KERZE', 'ENGEL', 'TANNE', 'STERN', 'KRANZ', 'FROST', 'KUGEL', 'KAMIN', 'SOCKE', 'MARKT', 'KAKAO'],
        6 => ['SCHNEE', 'ADVENT', 'KRIPPE', 'MANDEL', 'PUNSCH', 'MISTEL', 'WINTER', 'ORANGE', 'ZUCKER', 'FLOCKE', 'GLOCKE'],
        7 => ['RENTIER', 'WICHTEL', 'LAMETTA', 'STOLLEN', 'LICHTER', 'VANILLE', 'KRIPPEN', 'GEBAECK'],
        8 => ['GESCHENK', 'NIKOLAUS', 'ROTKEHLE', 'KEKSDOSE', 'MARZIPAN', 'SCHNEIEN'],
        9 => ['LEBKUCHEN', 'SCHLITTEN', 'ZIMTSTERN', 'GLUEHWEIN', 'EISZAPFEN'],
    ];

    public function meta(): array
    {
        return ['label' => 'Anagramm-Rennen', 'group' => 'Duell', 'mode' => 'live', 'icon' => 'puzzle', 'mvp' => true,
            'input' => 'nichts', 'about' => '5 verwürfelte Weihnachtswörter – wer setzt sie schneller zusammen? Überspringen kostet 15 Sekunden.',
            'ideas' => ['Geht immer, auch ohne Vorbereitung']];
    }

    /** @return list<array{word:string,letters:list<string>}> */
    private function puzzles(Ctx $c): array
    {
        $rng = new Rng($c->cal['seed'] . ':anagram:' . $c->doorId() . ':' . ($c->roomData()['round'] ?? 0));
        $out = [];
        foreach (self::WORDS as $words) {
            $word = $rng->pick($words);
            $letters = str_split($word);
            do {
                $letters = $rng->shuffle($letters);
            } while (implode('', $letters) === $word);
            $out[] = ['word' => $word, 'letters' => $letters];
        }
        return $out;
    }

    /** Prüfsumme, damit der Browser ohne Klartext-Lösung sofort „richtig“ zeigen kann (FNV-1a). */
    public static function check(string $word, string $salt): string
    {
        $h = 0x811c9dc5;
        foreach (str_split($salt . ':' . $word) as $ch) {
            $h ^= ord($ch);
            $h = ($h * 0x01000193) & 0xffffffff;
        }
        return dechex($h);
    }

    public function view(Ctx $c): array
    {
        $salt = substr(hash('sha256', $c->cal['seed'] . ':' . $c->doorId()), 0, 8);
        $results = [];
        foreach ($this->players($c) as $uid) {
            if ($c->finished($uid)) {
                $results[] = ['uid' => $uid, 'name' => $c->firstName($uid)] + $c->state($uid);
            }
        }
        $done = $c->done();
        return [
            'puzzles' => array_map(fn($p) => ['letters' => $p['letters'], 'check' => self::check($p['word'], $salt)] + ($done || $c->finished($c->uid) ? ['word' => $p['word']] : []), $this->puzzles($c)),
            'salt' => $salt,
            'skipMs' => self::SKIP_MS,
            'mine' => $c->finished($c->uid) ? $c->state() : null,
            'results' => $results,
        ];
    }

    public function act(Ctx $c, string $action, array $body): void
    {
        if ($action !== 'result') {
            parent::act($c, $action, $body);
        }
        if (!in_array($c->uid, $this->players($c), true) || !$c->started($c->uid)) {
            throw HttpError::invalid('Das Spiel läuft für dich gerade nicht.');
        }
        if ($c->finished($c->uid)) {
            return;
        }
        $answers = array_values((array) ($body['answers'] ?? []));
        $ms = max(2000, min(900000, (int) ($body['ms'] ?? 0)));
        $skipped = 0;
        foreach ($this->puzzles($c) as $i => $p) {
            if (strtoupper((string) ($answers[$i] ?? '')) !== $p['word']) {
                $skipped++;
            }
        }
        $c->savePlay($c->uid, ['ms' => $ms, 'skipped' => $skipped, 'total' => $ms + $skipped * self::SKIP_MS], true);
        $players = $this->players($c);
        if ($c->allFinished($players)) {
            $totals = [];
            foreach ($players as $uid) {
                $totals[$uid] = $c->state($uid)['total'];
            }
            $c->finish(self::duelPoints($totals, true), 'duel');
        }
    }
}
