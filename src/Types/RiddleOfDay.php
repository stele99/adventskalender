<?php
declare(strict_types=1);

namespace Advent\Types;

use Advent\Clock;
use Advent\Http\HttpError;
use Advent\Push;
use Advent\Text;

/** Rätsel des Tages: lösen, wann man will, mit bis zu 2 Tipps. 2 Punkte, wenn innerhalb der Frist gelöst. */
final class RiddleOfDay extends DoorType
{
    public const KEY = 'riddle';

    public function meta(): array
    {
        return ['label' => 'Rätsel des Tages', 'group' => 'Tag', 'mode' => 'async', 'icon' => 'lightbulb', 'mvp' => true,
            'input' => 'Rätsel, Lösung, 2 Tipps',
            'about' => 'Ein Rätsel für den Tag. Bis zu 2 Tipps lassen sich aufdecken. Gelöst innerhalb der Frist gibt es 2 Punkte.',
            'ideas' => ['Ein Rebus aus Bildern', 'Welcher Ort ist gemeint? (mit Foto)', 'Ein Wortspiel um ein gemeinsames Erlebnis']];
    }

    public function fields(): array
    {
        return [
            ['name' => 'riddle', 'kind' => 'textarea', 'label' => 'Rätsel', 'required' => true, 'maxlength' => 800],
            ['name' => 'photo', 'kind' => 'photo', 'label' => 'Bild zum Rätsel (optional)'],
            ['name' => 'tip1', 'kind' => 'text', 'label' => 'Tipp 1', 'secret' => true, 'maxlength' => 200],
            ['name' => 'tip2', 'kind' => 'text', 'label' => 'Tipp 2', 'secret' => true, 'maxlength' => 200],
            ['name' => 'answer', 'kind' => 'text', 'label' => 'Lösung', 'required' => true, 'secret' => true, 'maxlength' => 100, 'help' => 'Mehrere richtige Antworten mit ; trennen'],
        ];
    }

    public function sample(): array
    {
        return ['riddle' => 'Je mehr man davon wegnimmt, desto größer wird es. Was ist es?', 'tip1' => 'Man findet es zum Beispiel im Schnee.', 'tip2' => 'Man kann es graben.', 'answer' => 'Loch; ein Loch'];
    }

    public function preview(array $content): string
    {
        return mb_strimwidth((string) ($content['riddle'] ?? ''), 0, 60, '…');
    }

    private function tips(Ctx $c): array
    {
        return array_values(array_filter([$c->solution['tip1'] ?? '', $c->solution['tip2'] ?? ''], fn($t) => $t !== ''));
    }

    public function view(Ctx $c): array
    {
        $rid = $c->recipientId();
        $s = $rid ? $c->state($rid) : [];
        $tips = $this->tips($c);
        $shown = (int) ($s['tips'] ?? 0);
        $full = $c->isAuthor() || $c->done();
        return [
            'riddle' => $c->content['riddle'] ?? '',
            'photo' => $c->content['photo'] ?? null,
            'tipCount' => count($tips),
            'tips' => $full ? $tips : array_slice($tips, 0, $shown),
            'tipsUsed' => $shown,
            'attempts' => $s['attempts'] ?? [],
            'solved' => (bool) ($s['solved'] ?? false),
            'gaveUp' => (bool) ($s['gaveUp'] ?? false),
            'solution' => $full ? ($c->solution['answer'] ?? '') : null,
            'isAuthor' => $c->isAuthor(),
            'solver' => $c->firstName($rid),
            'deadline' => $c->deadline(),
        ];
    }

    public function act(Ctx $c, string $action, array $body): void
    {
        if ($c->recipientId() !== $c->uid || $c->done()) {
            throw HttpError::invalid('Dieses Rätsel löst ' . $c->firstName($c->recipientId()) . '.');
        }
        $s = $c->state();
        switch ($action) {
            case 'tip':
                $s['tips'] = min(count($this->tips($c)), (int) ($s['tips'] ?? 0) + 1);
                $c->savePlay($c->uid, $s);
                return;
            case 'guess':
                $given = Text::clean($body['answer'] ?? '', 200);
                if ($given === '') {
                    return;
                }
                $ok = Text::matches($given, (string) ($c->solution['answer'] ?? ''));
                $s['attempts'][] = ['given' => $given, 'correct' => $ok, 'at' => Clock::now()];
                if ($ok) {
                    $s['solved'] = true;
                    $c->savePlay($c->uid, $s, true);
                    $inTime = Clock::now() <= $c->deadline();
                    $c->finish([$c->uid => $inTime ? 2 : 0], 'async', $inTime ? null : 'nach der Frist');
                    if ($a = $c->authorId()) {
                        Push::queue($a, 'Rätsel gelöst', $c->firstName($c->uid) . ' hat Türchen ' . $c->door['day'] . ' gelöst.', '/#/d/' . $c->doorId());
                    }
                    return;
                }
                $c->savePlay($c->uid, $s);
                return;
            case 'giveup':
                $s['gaveUp'] = true;
                $c->savePlay($c->uid, $s, true);
                $c->finish([$c->uid => 0], 'async', 'aufgegeben');
                return;
        }
        parent::act($c, $action, $body);
    }
}
