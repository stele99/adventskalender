<?php
declare(strict_types=1);

namespace Advent\Types;

use Advent\Clock;
use Advent\Http\HttpError;
use Advent\Text;

/**
 * Zoom-Bild: Ein Foto startet stark vergrößert und zoomt in 45 Sekunden heraus. Je früher erraten,
 * desto mehr Punkte (bis 15 s: 3, bis 30 s: 2, sonst 1). Wer befüllt hat, leitet an.
 */
final class ZoomImage extends DoorType
{
    public const KEY = 'zoom';
    public const SECONDS = 45;

    public function meta(): array
    {
        return ['label' => 'Zoom-Bild', 'group' => 'Duell', 'mode' => 'live', 'icon' => 'eye', 'mvp' => true,
            'input' => '1 Foto',
            'about' => 'Ein Foto startet ganz nah und zoomt langsam heraus. Je früher dein Gegenüber errät, was es ist, desto mehr Punkte (bis 15 s: 3, bis 30 s: 2, sonst 1).',
            'ideas' => ['Ein Gegenstand aus deiner Küche', 'Ein Detail aus eurem Wohnzimmer', 'Die Lieblingstasse des anderen']];
    }

    public function fields(): array
    {
        return [
            ['name' => 'photo', 'kind' => 'photo', 'label' => 'Foto', 'required' => true],
            ['name' => 'hint', 'kind' => 'text', 'label' => 'Kategorie (optional)', 'maxlength' => 60, 'placeholder' => 'Gegenstand aus der Küche'],
            ['name' => 'answer', 'kind' => 'text', 'label' => 'Was ist zu sehen?', 'required' => true, 'secret' => true, 'maxlength' => 100, 'help' => 'Mehrere richtige Antworten mit ; trennen'],
        ];
    }

    public function players(Ctx $c): array
    {
        return array_values(array_filter([$c->recipientId()]));
    }

    public function preview(array $content): string
    {
        return $content['hint'] ?? 'Foto';
    }

    public function view(Ctx $c): array
    {
        $rid = $c->recipientId();
        $s = $rid ? $c->state($rid) : [];
        $show = $c->isAuthor() || $c->done();
        return [
            'photo' => $c->content['photo'] ?? null,
            'hint' => $c->content['hint'] ?? '',
            'seconds' => self::SECONDS,
            'attempts' => $s['attempts'] ?? [],
            'solvedAt' => $s['solvedAt'] ?? null,
            'gaveUp' => (bool) ($s['gaveUp'] ?? false),
            'solution' => $show ? ($c->solution['answer'] ?? '') : null,
            'isLeader' => $c->isAuthor(),
            'player' => $c->firstName($rid),
            'done' => $c->done(),
        ];
    }

    public function act(Ctx $c, string $action, array $body): void
    {
        $rid = $c->recipientId();
        if ($action === 'accept' && $c->isAuthor() && $rid) {
            // Spielleiter lässt die letzte Antwort gelten
            $s = $c->state($rid);
            $last = array_key_last($s['attempts'] ?? []);
            if ($last === null || $c->done()) {
                return;
            }
            $s['attempts'][$last]['correct'] = true;
            $s['solvedAt'] = $s['attempts'][$last]['ms'];
            $c->savePlay($rid, $s, true);
            $c->finish([$rid => self::pointsFor((int) $s['solvedAt'])], 'duel');
            return;
        }
        if ($rid !== $c->uid || !$c->started($c->uid) || $c->done()) {
            throw HttpError::invalid('Raten darf hier ' . $c->firstName($rid) . '.');
        }
        $s = $c->state();
        if ($action === 'guess') {
            $given = Text::clean($body['answer'] ?? '', 100);
            if ($given === '') {
                return;
            }
            $ms = max(0, (int) ($body['ms'] ?? 0));
            $ok = Text::matches($given, (string) ($c->solution['answer'] ?? ''));
            $s['attempts'][] = ['given' => $given, 'correct' => $ok, 'ms' => $ms, 'at' => Clock::ms()];
            if ($ok) {
                $s['solvedAt'] = $ms;
                $c->savePlay($c->uid, $s, true);
                $c->finish([$c->uid => self::pointsFor($ms)], 'duel');
                return;
            }
            $c->savePlay($c->uid, $s);
            return;
        }
        if ($action === 'giveup') {
            $s['gaveUp'] = true;
            $c->savePlay($c->uid, $s, true);
            $c->finish([$c->uid => 0], 'duel');
            return;
        }
        parent::act($c, $action, $body);
    }

    public static function pointsFor(int $ms): int
    {
        return $ms <= 15000 ? 3 : ($ms <= 30000 ? 2 : 1);
    }
}
