<?php
declare(strict_types=1);

namespace Advent\Types;

use Advent\Clock;
use Advent\Http\HttpError;
use Advent\Text;

/**
 * Quiz mit Spielleiter: Wer das Türchen befüllt hat, kennt die Antworten und leitet live an
 * (sieht Fragen, Lösungen und jede Antwort sofort). Der Empfänger antwortet, der Server prüft.
 * Punkte für den Empfänger: ab 80 % richtig 3, ab 50 % 2, sonst 1 (mit mind. einer richtigen).
 */
abstract class QuizBase extends DoorType
{
    abstract protected function limitSeconds(): int;

    protected function itemsKey(): string
    {
        return 'questions';
    }

    public function players(Ctx $c): array
    {
        return array_values(array_filter([$c->recipientId()]));
    }

    public function preview(array $content): string
    {
        return count($content[$this->itemsKey()] ?? []) . ' Fragen';
    }

    protected function question(array $item): array
    {
        return $item;
    }

    public function view(Ctx $c): array
    {
        $key = $this->itemsKey();
        $items = $c->content[$key] ?? [];
        $sol = $c->solution[$key] ?? [];
        $rid = $c->recipientId();
        $s = $rid ? $c->state($rid) : [];
        $answered = $s['answers'] ?? [];
        $i = count($answered);
        $done = $c->done() || ($rid && $c->finished($rid));
        $isLeader = $c->isAuthor();
        $out = [
            'count' => count($items),
            'limit' => $this->limitSeconds(),
            'leader' => $c->firstName($c->authorId()),
            'player' => $c->firstName($rid),
            'isLeader' => $isLeader,
            'index' => $i,
            'answers' => array_map(fn($a, $k) => $a + ['question' => $this->question($items[$k] ?? []), 'solution' => $sol[$k]['answer'] ?? ''], $answered, array_keys($answered)),
            'done' => $done,
            'correct' => count(array_filter($answered, fn($a) => $a['correct'])),
        ];
        if ($isLeader) {
            // der Spielleiter hat das Türchen geschrieben und darf alles sehen
            $out['all'] = array_map(fn($q, $k) => $this->question($q) + ['solution' => $sol[$k]['answer'] ?? ''], $items, array_keys($items));
        } elseif (!$done && $i < count($items) && $rid === $c->uid && $c->started($c->uid)) {
            $out['current'] = $this->question($items[$i]);
        }
        return $out;
    }

    /** Punkte für den Empfänger nach Anteil richtiger Antworten. */
    public static function quizPoints(array $answers, int $n): int
    {
        $right = count(array_filter($answers, fn($a) => $a['correct']));
        $ratio = $n ? $right / $n : 0;
        return $ratio >= 0.8 ? 3 : ($ratio >= 0.5 ? 2 : ($right > 0 ? 1 : 0));
    }

    public function act(Ctx $c, string $action, array $body): void
    {
        if ($action === 'override') {
            // Spielleiter wertet eine Antwort um („Zählt doch“ / „Zählt nicht“), auch nachträglich
            if (!$c->isAuthor() || !($rid = $c->recipientId())) {
                throw HttpError::forbidden('Umwerten kann nur der Spielleiter.');
            }
            $s = $c->state($rid);
            $i = (int) ($body['index'] ?? -1);
            if (!isset($s['answers'][$i])) {
                return;
            }
            $s['answers'][$i]['correct'] = !$s['answers'][$i]['correct'];
            $s['answers'][$i]['override'] = true;
            $c->savePlay($rid, $s, $c->finished($rid));
            if ($c->done() && !$c->practice()) {
                $old = \Advent\Db::one('SELECT * FROM scores WHERE door_id = ? AND user_id = ?', [$c->doorId(), $rid]);
                if ($old && $old['note'] !== 'nachgeholt') {
                    $bonus = str_starts_with((string) $old['note'], 'Aufholbonus') ? 1 : 0;
                    \Advent\Db::run('UPDATE scores SET points = ? WHERE door_id = ? AND user_id = ?',
                        [self::quizPoints($s['answers'], count($c->content[$this->itemsKey()] ?? [])) + $bonus, $c->doorId(), $rid]);
                }
            }
            return;
        }
        if ($action !== 'answer') {
            parent::act($c, $action, $body);
        }
        if ($c->recipientId() !== $c->uid || !$c->started($c->uid) || $c->finished($c->uid)) {
            throw HttpError::invalid('Du bist gerade nicht dran.');
        }
        $key = $this->itemsKey();
        $items = $c->content[$key] ?? [];
        $s = $c->state();
        $answers = $s['answers'] ?? [];
        $i = count($answers);
        if ((int) ($body['index'] ?? -1) !== $i || $i >= count($items)) {
            return;   // doppelt gesendet
        }
        $ms = max(0, (int) ($body['ms'] ?? 0));
        $given = Text::clean($body['answer'] ?? '', 200);
        $timeout = $ms > ($this->limitSeconds() + 2) * 1000;
        $correct = !$timeout && Text::matches($given, (string) ($c->solution[$key][$i]['answer'] ?? ''));
        $answers[] = ['given' => $given, 'correct' => $correct, 'ms' => $ms, 'timeout' => $timeout, 'at' => Clock::ms()];
        $finished = count($answers) >= count($items);
        $c->savePlay($c->uid, ['answers' => $answers], $finished);
        if ($finished) {
            $c->finish([$c->uid => self::quizPoints($answers, count($items))], 'duel');
        }
    }
}
