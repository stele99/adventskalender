<?php
declare(strict_types=1);

namespace Advent\Types;

use Advent\Http\HttpError;
use Advent\Rng;

/**
 * Schätz-Duell: 3 Schätzfragen, beide schätzen, näher dran gewinnt die Runde (relative Abweichung).
 * Eigene Fragen sind möglich; sonst nimmt die App welche aus dem Katalog. Mit eigenen Fragen kennt
 * der Ersteller die Antworten, deshalb schätzt dann nur der Empfänger – gegen eine 25-%-Marke.
 */
final class Estimate extends DoorType
{
    public const KEY = 'estimate';
    public const ROUNDS = 3;

    /** [Frage, Antwort, Einheit] – Werte gerundet, wie man sie nachschlagen kann. */
    public const BANK = [
        ['Wie viele Tasten hat ein Klavier?', 88, 'Tasten'],
        ['Wie hoch ist der Kölner Dom?', 157, 'Meter'],
        ['Wie lang ist ein Marathon?', 42195, 'Meter'],
        ['Wie viele Knochen hat ein erwachsener Mensch?', 206, 'Knochen'],
        ['Wie hoch ist die Zugspitze?', 2962, 'Meter'],
        ['Wie hoch ist der Mount Everest?', 8849, 'Meter'],
        ['Wie viele Minuten hat ein Tag?', 1440, 'Minuten'],
        ['Wie weit ist der Mond im Mittel von der Erde entfernt?', 384400, 'km'],
        ['In welchem Jahr wurde „Stille Nacht“ zum ersten Mal gesungen?', 1818, ''],
        ['In welchem Jahr fiel die Berliner Mauer?', 1989, ''],
        ['In welchem Jahr kam das erste iPhone auf den Markt?', 2007, ''],
        ['Wie viele Zähne hat ein Erwachsener mit Weisheitszähnen?', 32, 'Zähne'],
        ['Wie viele Felder hat ein Schachbrett?', 64, 'Felder'],
        ['Bei wie viel Grad Fahrenheit kocht Wasser?', 212, '°F'],
        ['Wie viele Herzen hat ein Oktopus?', 3, 'Herzen'],
        ['Wie viele Staaten gehören zur EU?', 27, 'Staaten'],
        ['Wie viele Einwohner hat Deutschland (in Millionen)?', 84, 'Mio.'],
        ['Wie lang ist die Chinesische Mauer laut Vermessung von 2012?', 21196, 'km'],
        ['Wie weit ist es von Berlin nach München (Luftlinie)?', 504, 'km'],
        ['Wie alt wurde Johann Wolfgang von Goethe?', 82, 'Jahre'],
        ['Wie viele Liter Blut hat ein erwachsener Mensch ungefähr?', 5, 'Liter'],
        ['Wie viele Sekunden hat eine Stunde?', 3600, 'Sekunden'],
        ['Wie viele Kerzen brennen insgesamt, wenn man an den 4 Adventssonntagen jeweils alle bisherigen Kerzen anzündet?', 10, 'Kerzen'],
        ['Wie viele Tage hat ein Schaltjahr?', 366, 'Tage'],
        ['Wie viele Beine hat ein Hummer?', 10, 'Beine'],
        ['Wie viele Kilometer misst der Äquator ungefähr?', 40075, 'km'],
        ['Wie hoch ist der Berliner Fernsehturm?', 368, 'Meter'],
        ['In welchem Jahr landeten Menschen zum ersten Mal auf dem Mond?', 1969, ''],
        ['Wie viele Saiten hat eine normale Gitarre?', 6, 'Saiten'],
        ['Wie viele Zacken hat eine Schneeflocke?', 6, 'Zacken'],
    ];

    public function meta(): array
    {
        return ['label' => 'Schätz-Duell', 'group' => 'Duell', 'mode' => 'live', 'icon' => 'target', 'mvp' => true,
            'input' => 'nichts oder 3 Fragen mit Zahl',
            'about' => '3 Schätzfragen, beide schätzen gleichzeitig. Wer näher dran ist, gewinnt die Runde. Ohne eigene Fragen nimmt die App welche aus ihrem Katalog.',
            'ideas' => ['Wie viele Kilometer sind wir dieses Jahr zusammen gereist?', 'Wie viele Fotos sind auf meinem Handy?', 'Wie viele Tassen Kaffee trinke ich pro Woche?']];
    }

    public function fields(): array
    {
        return [[
            'name' => 'questions', 'kind' => 'list', 'label' => 'Eigene Fragen (optional)', 'min' => 0, 'max' => 3, 'itemLabel' => 'Frage',
            'fields' => [
                ['name' => 'q', 'kind' => 'text', 'label' => 'Frage', 'required' => true, 'maxlength' => 200],
                ['name' => 'unit', 'kind' => 'text', 'label' => 'Einheit (optional)', 'maxlength' => 20, 'placeholder' => 'km'],
                ['name' => 'answer', 'kind' => 'number', 'label' => 'Richtige Zahl', 'required' => true, 'secret' => true],
            ],
        ]];
    }

    private function own(Ctx $c): bool
    {
        return count($c->content['questions'] ?? []) > 0;
    }

    /** @return list<array{q:string,unit:string,answer:float}> */
    private function rounds(Ctx $c): array
    {
        if ($this->own($c)) {
            return array_map(fn($q, $i) => ['q' => $q['q'], 'unit' => $q['unit'] ?? '', 'answer' => (float) ($c->solution['questions'][$i]['answer'] ?? 0)],
                $c->content['questions'], array_keys($c->content['questions']));
        }
        $rng = new Rng($c->cal['seed'] . ':estimate:' . $c->doorId() . ':' . ($c->roomData()['round'] ?? 0));
        return array_map(fn($b) => ['q' => $b[0], 'unit' => $b[2], 'answer' => (float) $b[1]], array_slice($rng->shuffle(self::BANK), 0, self::ROUNDS));
    }

    public function players(Ctx $c): array
    {
        return $this->own($c) ? array_values(array_filter([$c->recipientId()])) : $c->memberIds();
    }

    public function preview(array $content): string
    {
        return count($content['questions'] ?? []) ? count($content['questions']) . ' eigene Fragen' : 'Fragen aus dem Katalog';
    }

    public static function error(float $guess, float $answer): float
    {
        return abs($guess - $answer) / max(abs($answer), 1e-9);
    }

    public function view(Ctx $c): array
    {
        $rounds = $this->rounds($c);
        $players = $this->players($c);
        $mine = $c->state()['guesses'] ?? [];
        $out = [];
        foreach ($rounds as $i => $r) {
            $row = ['q' => $r['q'], 'unit' => $r['unit']];
            // Lösung und fremde Schätzungen erst, wenn ich selbst geschätzt habe (oder Spielleiter bin)
            if (array_key_exists($i, $mine) || $c->done() || ($this->own($c) && $c->isAuthor())) {
                $row['answer'] = $r['answer'];
                $row['guesses'] = [];
                foreach ($players as $uid) {
                    $g = $c->state($uid)['guesses'][$i] ?? null;
                    $row['guesses'][] = ['uid' => $uid, 'name' => $c->firstName($uid), 'value' => $g, 'error' => $g === null ? null : self::error((float) $g, $r['answer'])];
                }
            }
            $out[] = $row;
        }
        return ['rounds' => $out, 'index' => count($mine), 'players' => $players, 'own' => $this->own($c), 'isLeader' => $this->own($c) && $c->isAuthor(),
            'wins' => $this->wins($c, $rounds), 'done' => $c->done()];
    }

    /** @return array<int,int> Rundensiege je Spieler (nur Runden, die alle geschätzt haben) */
    private function wins(Ctx $c, array $rounds): array
    {
        $players = $this->players($c);
        $wins = array_fill_keys($players, 0);
        foreach ($rounds as $i => $r) {
            $errs = [];
            foreach ($players as $uid) {
                $g = $c->state($uid)['guesses'][$i] ?? null;
                if ($g === null) {
                    continue 2;
                }
                $errs[$uid] = self::error((float) $g, $r['answer']);
            }
            if (count($players) === 1) {
                $wins[$players[0]] += $errs[$players[0]] <= 0.25 ? 1 : 0;
                continue;
            }
            $best = min($errs);
            foreach ($errs as $uid => $e) {
                if ($e === $best) {
                    $wins[$uid]++;
                }
            }
        }
        return $wins;
    }

    public function act(Ctx $c, string $action, array $body): void
    {
        if ($action !== 'estimate') {
            parent::act($c, $action, $body);
        }
        if (!in_array($c->uid, $this->players($c), true) || !$c->started($c->uid) || $c->done()) {
            throw HttpError::invalid('Das Spiel läuft für dich gerade nicht.');
        }
        $rounds = $this->rounds($c);
        $s = $c->state();
        $guesses = $s['guesses'] ?? [];
        $i = (int) ($body['index'] ?? -1);
        if ($i !== count($guesses) || $i >= count($rounds)) {
            return;
        }
        $v = str_replace([' ', '.', ','], ['', '', '.'], (string) ($body['value'] ?? ''));
        if (!is_numeric($v)) {
            throw HttpError::invalid('Bitte eine Zahl eingeben.');
        }
        $guesses[] = (float) $v;
        $s['guesses'] = $guesses;
        $c->savePlay($c->uid, $s, count($guesses) >= count($rounds));
        $players = $this->players($c);
        if ($c->allFinished($players)) {
            $wins = $this->wins($c, $rounds);
            if (count($players) === 1) {
                $w = $wins[$players[0]];
                $c->finish([$players[0] => $w >= 3 ? 3 : ($w === 2 ? 2 : ($w === 1 ? 1 : 0))], 'duel');
            } else {
                $c->finish(self::duelPoints($wins, false), 'duel');
            }
        }
    }
}
