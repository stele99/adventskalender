<?php
declare(strict_types=1);

namespace Advent\Types;

use Advent\Clock;
use Advent\Http\HttpError;
use Advent\Text;

/**
 * Montagsmaler (kooperativ): Wer befüllt hat, zeichnet, der andere rät. Striche gehen gebündelt alle
 * 200 ms an den Server, der Ratende sieht sie über das normale Polling. Ab 2 von 3 Begriffen gelöst.
 */
final class Pictionary extends DoorType
{
    public const KEY = 'draw';
    public const SECONDS = 90;
    public const MAX_POINTS = 30000;

    public function meta(): array
    {
        return ['label' => 'Montagsmaler', 'group' => 'Kooperativ', 'mode' => 'live', 'icon' => 'pencil', 'mvp' => true,
            'input' => '3 Begriffe',
            'about' => 'Du zeichnest, dein Gegenüber rät – je 90 Sekunden pro Begriff. Ab 2 von 3 erratenen Begriffen gibt es für beide 2 Punkte.',
            'ideas' => ['Rentier', 'Schneemann', 'Unser Lieblingscafé']];
    }

    public function fields(): array
    {
        return [[
            'name' => 'terms', 'kind' => 'list', 'label' => 'Begriffe', 'min' => 3, 'max' => 3, 'itemLabel' => 'Begriff',
            'fields' => [['name' => 'term', 'kind' => 'text', 'label' => 'Begriff', 'required' => true, 'secret' => true, 'maxlength' => 60,
                'help' => 'Mehrere richtige Antworten mit ; trennen']],
        ]];
    }

    public function sample(): array
    {
        return ['terms' => [['term' => 'Schneemann'], ['term' => 'Rentier; Elch'], ['term' => 'Geschenk; Paket']]];
    }

    public function preview(array $content): string
    {
        return '3 Begriffe';
    }

    private function terms(Ctx $c): array
    {
        return array_map(fn($t) => (string) $t['term'], $c->solution['terms'] ?? []);
    }

    public function view(Ctx $c): array
    {
        $d = $c->roomData();
        $terms = $this->terms($c);
        $i = (int) ($d['term'] ?? 0);
        $results = $d['results'] ?? [];
        $out = [
            'index' => $i, 'count' => count($terms), 'seconds' => self::SECONDS,
            'isDrawer' => $c->isAuthor(), 'drawer' => $c->firstName($c->authorId()), 'guesser' => $c->firstName($c->recipientId()),
            'strokes' => $d['strokes'] ?? [], 'clearId' => (int) ($d['clear'] ?? 0), 'termStart' => $d['termStart'] ?? null,
            'guesses' => $d['guesses'] ?? [],
            'results' => array_map(fn($r, $k) => $r + ['term' => Text::alternatives($terms[$k] ?? '')[0] ?? ''], $results, array_keys($results)),
            'done' => $c->done(),
        ];
        if ($c->isAuthor() && $i < count($terms)) {
            $out['term'] = Text::alternatives($terms[$i])[0] ?? '';
        } elseif ($i < count($terms)) {
            $out['letters'] = mb_strlen(Text::alternatives($terms[$i])[0] ?? '');
        }
        return $out;
    }

    public function act(Ctx $c, string $action, array $body): void
    {
        if ($c->done() || !$c->started($c->uid)) {
            throw HttpError::invalid('Das Spiel läuft gerade nicht.');
        }
        $d = $c->roomData();
        $terms = $this->terms($c);
        $i = (int) ($d['term'] ?? 0);
        if ($i >= count($terms)) {
            return;
        }
        $d['termStart'] ??= Clock::ms();
        switch ($action) {
            case 'stroke':
                if (!$c->isAuthor()) {
                    throw HttpError::forbidden('Zeichnen darf ' . $c->firstName($c->authorId()) . '.');
                }
                $total = array_sum(array_map(fn($s) => count($s['p'] ?? []), $d['strokes'] ?? []));
                foreach (array_slice((array) ($body['strokes'] ?? []), 0, 50) as $s) {
                    $pts = array_map(fn($v) => max(0, min(1000, (int) $v)), array_slice(array_values((array) ($s['p'] ?? [])), 0, 2000));
                    if (count($pts) < 2 || $total + count($pts) > self::MAX_POINTS) {
                        continue;
                    }
                    $total += count($pts);
                    $d['strokes'][] = ['p' => $pts, 'c' => max(0, min(5, (int) ($s['c'] ?? 0))), 'w' => max(1, min(4, (int) ($s['w'] ?? 2)))];
                }
                break;
            case 'clear':
                if (!$c->isAuthor()) {
                    return;
                }
                $d['strokes'] = [];
                $d['clear'] = (int) ($d['clear'] ?? 0) + 1;
                break;
            case 'guess':
                if ($c->recipientId() !== $c->uid) {
                    throw HttpError::forbidden('Raten darf ' . $c->firstName($c->recipientId()) . '.');
                }
                $given = Text::clean($body['answer'] ?? '', 60);
                if ($given === '') {
                    return;
                }
                $ok = Text::matches($given, $terms[$i]);
                $d['guesses'][] = ['given' => $given, 'correct' => $ok];
                if ($ok) {
                    $this->next($d, true);
                }
                break;
            case 'skip':
                $this->next($d, false);
                break;
            default:
                parent::act($c, $action, $body);
        }
        $c->setRoomData($d);
        if ((int) ($d['term'] ?? 0) >= count($terms)) {
            $hits = count(array_filter($d['results'] ?? [], fn($r) => $r['guessed']));
            foreach ($c->memberIds() as $uid) {
                $c->savePlay($uid, ['done' => true], true);
            }
            $c->finish(array_fill_keys($c->memberIds(), $hits >= 2 ? 2 : 0), 'coop');
        }
    }

    private function next(array &$d, bool $guessed): void
    {
        $d['results'][] = ['guessed' => $guessed, 'ms' => Clock::ms() - (int) ($d['termStart'] ?? Clock::ms())];
        $d['term'] = (int) ($d['term'] ?? 0) + 1;
        $d['strokes'] = [];
        $d['clear'] = (int) ($d['clear'] ?? 0) + 1;
        $d['guesses'] = [];
        $d['termStart'] = Clock::ms();
    }
}
