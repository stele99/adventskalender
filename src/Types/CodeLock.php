<?php
declare(strict_types=1);

namespace Advent\Types;

use Advent\Http\HttpError;
use Advent\Text;

/**
 * Gemeinsames Codeschloss (kooperativ): Der Code besteht aus zwei Hälften. Teilrätsel A sieht der
 * Empfänger, Teilrätsel B liest der Ersteller im Call vor. Geknackt = 2 Punkte für beide.
 */
final class CodeLock extends DoorType
{
    public const KEY = 'lock';

    public function meta(): array
    {
        return ['label' => 'Gemeinsames Codeschloss', 'group' => 'Kooperativ', 'mode' => 'live', 'icon' => 'lock', 'mvp' => true,
            'input' => '2 Teilrätsel, Code',
            'about' => 'Ein Zahlenschloss mit zwei Teilrätseln: Rätsel A sieht dein Gegenüber, Rätsel B liest du im Call vor. Zusammen ergibt sich der Code.',
            'ideas' => ['Erste Hälfte: Hausnummer deiner Eltern', 'Zweite Hälfte: Jahr, in dem wir uns kennengelernt haben (die letzten zwei Ziffern)']];
    }

    public function fields(): array
    {
        return [
            ['name' => 'riddleA', 'kind' => 'textarea', 'label' => 'Teilrätsel A (sieht dein Gegenüber)', 'required' => true, 'maxlength' => 500],
            ['name' => 'riddleB', 'kind' => 'textarea', 'label' => 'Teilrätsel B (liest du vor)', 'required' => true, 'maxlength' => 500],
            ['name' => 'photo', 'kind' => 'photo', 'label' => 'Bild zu Rätsel A (optional)'],
            ['name' => 'code', 'kind' => 'text', 'label' => 'Code (3–8 Ziffern)', 'required' => true, 'secret' => true, 'maxlength' => 8, 'placeholder' => '2412'],
        ];
    }

    public function sample(): array
    {
        return ['riddleA' => 'Die ersten zwei Ziffern: An welchem Dezembertag ist Heiligabend?', 'riddleB' => 'Die letzten zwei Ziffern: der wievielte Monat ist der Dezember?', 'code' => '2412'];
    }

    public function normalize(array $in, int $calId, int $uid): array
    {
        [$content, $solution] = parent::normalize($in, $calId, $uid);
        if (!preg_match('/^\d{3,8}$/', (string) ($solution['code'] ?? ''))) {
            throw HttpError::invalid('Der Code muss aus 3 bis 8 Ziffern bestehen.');
        }
        $content['length'] = strlen($solution['code']);
        return [$content, $solution];
    }

    public function players(Ctx $c): array
    {
        return array_values(array_filter([$c->recipientId()]));
    }

    public function preview(array $content): string
    {
        return ($content['length'] ?? '?') . '-stelliger Code';
    }

    public function view(Ctx $c): array
    {
        $rid = $c->recipientId();
        $s = $rid ? $c->state($rid) : [];
        $out = ['riddleA' => $c->content['riddleA'] ?? '', 'photo' => $c->content['photo'] ?? null, 'length' => (int) ($c->content['length'] ?? 4),
            'attempts' => $s['attempts'] ?? [], 'solved' => (bool) ($s['solved'] ?? false), 'gaveUp' => (bool) ($s['gaveUp'] ?? false),
            'isHelper' => $c->isAuthor(), 'helper' => $c->firstName($c->authorId()), 'solver' => $c->firstName($rid), 'done' => $c->done()];
        if ($c->isAuthor() || $c->done()) {
            $out['riddleB'] = $c->content['riddleB'] ?? '';
            $out['code'] = $c->solution['code'] ?? '';
        }
        return $out;
    }

    public function act(Ctx $c, string $action, array $body): void
    {
        if ($c->recipientId() !== $c->uid || !$c->started($c->uid) || $c->done()) {
            throw HttpError::invalid('Das Schloss öffnet ' . $c->firstName($c->recipientId()) . '.');
        }
        $s = $c->state();
        if ($action === 'try') {
            $code = preg_replace('/\D/', '', (string) ($body['code'] ?? ''));
            if ($code === '') {
                return;
            }
            $ok = hash_equals((string) ($c->solution['code'] ?? ''), $code);
            $s['attempts'][] = ['given' => $code, 'correct' => $ok];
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
