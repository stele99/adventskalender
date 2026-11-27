<?php
declare(strict_types=1);

namespace Advent\Types;

use Advent\Clock;
use Advent\Http\HttpError;
use Advent\Text;

/**
 * Geteilte Hinweise (kooperativ): Beide sehen das Rätsel. Der Empfänger hat Hinweis A, der Ersteller
 * hält Hinweis B in der Hand und gibt ihn im Call weiter, wenn es klemmt. Gelöst = 2 Punkte für beide.
 */
final class SharedHints extends DoorType
{
    public const KEY = 'hints';

    public function meta(): array
    {
        return ['label' => 'Geteilte Hinweise', 'group' => 'Kooperativ', 'mode' => 'live', 'icon' => 'puzzle', 'mvp' => true,
            'input' => 'Rätsel, Hinweise A und B, Lösung',
            'about' => 'Gemeinsam lösen: Dein Gegenüber sieht Hinweis A, du hast Hinweis B und gibst ihn im Call weiter, wenn es nicht weitergeht. Gelöst gibt es für beide 2 Punkte.',
            'ideas' => ['Wo verstecke ich das nächste Geschenk?', 'Welches Restaurant reserviere ich für uns?', 'Ein Bilderrätsel zu einem gemeinsamen Erlebnis']];
    }

    public function fields(): array
    {
        return [
            ['name' => 'riddle', 'kind' => 'textarea', 'label' => 'Rätsel', 'required' => true, 'maxlength' => 600],
            ['name' => 'hintA', 'kind' => 'textarea', 'label' => 'Hinweis A (sieht dein Gegenüber)', 'required' => true, 'maxlength' => 300],
            ['name' => 'hintB', 'kind' => 'textarea', 'label' => 'Hinweis B (siehst nur du)', 'required' => true, 'secret' => true, 'maxlength' => 300],
            ['name' => 'photo', 'kind' => 'photo', 'label' => 'Bild zum Rätsel (optional)'],
            ['name' => 'answer', 'kind' => 'text', 'label' => 'Lösung', 'required' => true, 'secret' => true, 'maxlength' => 100, 'help' => 'Mehrere richtige Antworten mit ; trennen'],
        ];
    }

    public function sample(): array
    {
        return ['riddle' => 'Ich habe Nadeln, aber nähe nicht. Ich trage Kugeln, aber spiele nicht. Was bin ich?',
            'hintA' => 'Im Dezember stehe ich im Wohnzimmer.', 'hintB' => 'Am 24. liegen die Geschenke unter mir.', 'answer' => 'Weihnachtsbaum; Tannenbaum; Christbaum; Tanne'];
    }

    public function players(Ctx $c): array
    {
        return array_values(array_filter([$c->recipientId()]));
    }

    public function preview(array $content): string
    {
        return mb_strimwidth((string) ($content['riddle'] ?? ''), 0, 60, '…');
    }

    public function view(Ctx $c): array
    {
        $rid = $c->recipientId();
        $s = $rid ? $c->state($rid) : [];
        $done = $c->done();
        $out = [
            'riddle' => $c->content['riddle'] ?? '',
            'photo' => $c->content['photo'] ?? null,
            'hintA' => $c->content['hintA'] ?? '',
            'isHelper' => $c->isAuthor(),
            'helper' => $c->firstName($c->authorId()),
            'solver' => $c->firstName($rid),
            'attempts' => $s['attempts'] ?? [],
            'solved' => (bool) ($s['solved'] ?? false),
            'gaveUp' => (bool) ($s['gaveUp'] ?? false),
            'done' => $done,
        ];
        if ($c->isAuthor() || $done) {
            $out['hintB'] = $c->solution['hintB'] ?? '';
            $out['solution'] = $c->solution['answer'] ?? '';
        }
        return $out;
    }

    public function act(Ctx $c, string $action, array $body): void
    {
        if ($c->recipientId() !== $c->uid || $c->done()) {
            throw HttpError::invalid('Lösen darf hier ' . $c->firstName($c->recipientId()) . '.');
        }
        if (!$c->started($c->uid)) {
            throw HttpError::invalid('Das Rätsel startet erst nach dem Countdown.');
        }
        $s = $c->state();
        if ($action === 'guess') {
            $given = Text::clean($body['answer'] ?? '', 200);
            if ($given === '') {
                return;
            }
            $ok = Text::matches($given, (string) ($c->solution['answer'] ?? ''));
            $s['attempts'][] = ['given' => $given, 'correct' => $ok, 'at' => Clock::ms()];
            if ($ok) {
                $s['solved'] = true;
                $c->savePlay($c->uid, $s, true);
                $c->finish(array_fill_keys($c->memberIds(), 2), 'coop');
                return;
            }
            $c->savePlay($c->uid, $s);
            return;
        }
        if ($action === 'giveup') {
            $s['gaveUp'] = true;
            $c->savePlay($c->uid, $s, true);
            $c->finish(array_fill_keys($c->memberIds(), 0), 'coop');
            return;
        }
        parent::act($c, $action, $body);
    }
}
