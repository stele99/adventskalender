<?php
declare(strict_types=1);

namespace Advent\Types;

use Advent\Http\HttpError;
use Advent\Text;

/**
 * Wer kennt wen besser: Zu jeder Frage schreibt jeder die eigene Antwort und tippt die des anderen.
 * Danach bewertet jeder die Tipps über sich selbst (stimmt / stimmt nicht). Mehr Treffer gewinnt.
 */
final class KnowEachOther extends DoorType
{
    public const KEY = 'know';

    public function meta(): array
    {
        return ['label' => 'Wer kennt wen besser', 'group' => 'Kennen', 'mode' => 'live', 'icon' => 'heart-handshake', 'mvp' => true,
            'input' => '5 Fragen',
            'about' => 'Jeder beantwortet die Fragen für sich und tippt, was der andere antwortet. Danach bewertet jeder die Tipps über sich. Wer mehr Treffer hat, gewinnt.',
            'ideas' => ['Was ist mein liebstes Weihnachtsessen?', 'Welches Geschenk war mein schönstes?', 'Was würde ich mit 1000 € heute machen?']];
    }

    public function fields(): array
    {
        return [[
            'name' => 'questions', 'kind' => 'list', 'label' => 'Fragen', 'min' => 5, 'max' => 5, 'itemLabel' => 'Frage',
            'fields' => [['name' => 'q', 'kind' => 'text', 'label' => 'Frage', 'required' => true, 'maxlength' => 160]],
        ]];
    }

    public function sample(): array
    {
        return ['questions' => [['q' => 'Mein liebstes Weihnachtsessen?'], ['q' => 'Mein Lieblings-Weihnachtsfilm?'], ['q' => 'Was nervt mich im Advent am meisten?'],
            ['q' => 'Wohin würde ich über Silvester am liebsten reisen?'], ['q' => 'Welches Plätzchen esse ich am liebsten?']]];
    }

    public function preview(array $content): string
    {
        return count($content['questions'] ?? []) . ' Fragen';
    }

    private function phase(Ctx $c, int $uid, ?int $other): string
    {
        $mine = $c->state($uid);
        $theirs = $other ? $c->state($other) : [];
        return match (true) {
            $c->done() => 'done',
            !isset($mine['own']) => 'answer',
            !isset($theirs['own']) => 'waitAnswers',
            !isset($mine['marks']) => 'judge',
            default => 'waitJudge',
        };
    }

    public function view(Ctx $c): array
    {
        $other = $c->otherId();
        $questions = array_map(fn($q) => $q['q'], $c->content['questions'] ?? []);
        $phase = $this->phase($c, $c->uid, $other);
        $mine = $c->state();
        $theirs = $other ? $c->state($other) : [];
        $out = ['questions' => $questions, 'phase' => $phase, 'other' => $c->firstName($other), 'me' => $c->firstName($c->uid)];
        if (in_array($phase, ['judge', 'waitJudge', 'done'], true)) {
            // beide haben geantwortet: Tipps über mich neben meinen eigenen Antworten
            $out['aboutMe'] = array_map(fn($i) => ['own' => $mine['own'][$i] ?? '', 'guess' => $theirs['guess'][$i] ?? ''], array_keys($questions));
        }
        if ($phase === 'done') {
            $out['aboutOther'] = array_map(fn($i) => ['own' => $theirs['own'][$i] ?? '', 'guess' => $mine['guess'][$i] ?? '', 'right' => (bool) ($theirs['marks'][$i] ?? false)], array_keys($questions));
            $out['marksMe'] = $mine['marks'] ?? [];
            $out['hitsMe'] = count(array_filter($theirs['marks'] ?? []));
            $out['hitsOther'] = count(array_filter($mine['marks'] ?? []));
        }
        return $out;
    }

    public function act(Ctx $c, string $action, array $body): void
    {
        if (!in_array($c->uid, $this->players($c), true) || !$c->started($c->uid) || $c->done()) {
            throw HttpError::invalid('Das Spiel läuft für dich gerade nicht.');
        }
        $n = count($c->content['questions'] ?? []);
        $s = $c->state();
        if ($action === 'answers') {
            if (isset($s['own'])) {
                return;
            }
            $own = array_map(fn($v) => Text::clean($v, 160), array_slice(array_values((array) ($body['own'] ?? [])), 0, $n));
            $guess = array_map(fn($v) => Text::clean($v, 160), array_slice(array_values((array) ($body['guess'] ?? [])), 0, $n));
            if (count(array_filter($own, fn($v) => $v !== '')) < $n || count(array_filter($guess, fn($v) => $v !== '')) < $n) {
                throw HttpError::invalid('Bitte alle Fragen beantworten und überall einen Tipp abgeben.');
            }
            $c->savePlay($c->uid, ['own' => $own, 'guess' => $guess]);
            return;
        }
        if ($action === 'judge') {
            $other = $c->otherId();
            if (!isset($s['own']) || !$other || !isset($c->state($other)['own']) || isset($s['marks'])) {
                return;
            }
            $marks = array_map(fn($v) => (bool) $v, array_slice(array_values((array) ($body['marks'] ?? [])), 0, $n));
            $marks = array_pad($marks, $n, false);
            $s['marks'] = $marks;
            $c->savePlay($c->uid, $s, true);
            $players = $this->players($c);
            if ($c->allFinished($players)) {
                $hits = [];
                foreach ($players as $uid) {
                    // Treffer von $uid = wie oft der andere seinen Tipp als richtig markiert hat
                    $o = $uid === $players[0] ? $players[1] : $players[0];
                    $hits[$uid] = count(array_filter($c->state($o)['marks'] ?? []));
                }
                $c->finish(self::duelPoints($hits, false), 'duel');
            }
            return;
        }
        parent::act($c, $action, $body);
    }
}
