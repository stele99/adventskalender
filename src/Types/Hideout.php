<?php
declare(strict_types=1);

namespace Advent\Types;

use Advent\Clock;
use Advent\Files;
use Advent\Http\HttpError;
use Advent\Push;
use Advent\Text;

/**
 * Versteck oder Post: Ein echtes Geschenk ist versteckt oder per Post unterwegs, das Türchen gibt den
 * Hinweis. „Gefunden!“ (gern mit Foto) schließt es ab; im Notfall verrät die App das Versteck.
 */
final class Hideout extends DoorType
{
    public const KEY = 'hideout';

    public function meta(): array
    {
        return ['label' => 'Versteck oder Post', 'group' => 'Überraschung', 'mode' => 'async', 'icon' => 'mail', 'mvp' => true,
            'input' => 'Hinweistext',
            'about' => 'Ein echtes Geschenk ist versteckt oder kommt per Post. Das Türchen gibt den Hinweis, im Notfall verrät es das Versteck. Gibt den Buchstaben, keine Punkte.',
            'ideas' => ['Schau mal dort, wo es morgens am besten duftet', 'Heute kommt Post – geh zum Briefkasten', 'Unter etwas, das dich wärmt']];
    }

    public function fields(): array
    {
        return [
            ['name' => 'hint', 'kind' => 'textarea', 'label' => 'Hinweis', 'required' => true, 'maxlength' => 600],
            ['name' => 'photo', 'kind' => 'photo', 'label' => 'Bild zum Hinweis (optional)'],
            ['name' => 'place', 'kind' => 'text', 'label' => 'Wo genau? (nur für den Notfall)', 'secret' => true, 'maxlength' => 200],
        ];
    }

    public function sample(): array
    {
        return ['hint' => 'Schau mal dort, wo es morgens am besten duftet.', 'place' => 'Im Küchenschrank hinter dem Kaffee'];
    }

    public function preview(array $content): string
    {
        return mb_strimwidth((string) ($content['hint'] ?? ''), 0, 60, '…');
    }

    public function view(Ctx $c): array
    {
        $rid = $c->recipientId();
        $s = $rid ? $c->state($rid) : [];
        $showPlace = $c->isAuthor() || !empty($s['revealed']) || $c->done();
        return ['hint' => $c->content['hint'] ?? '', 'photo' => $c->content['photo'] ?? null, 'hasPlace' => ($c->solution['place'] ?? '') !== '',
            'place' => $showPlace ? ($c->solution['place'] ?? '') : null, 'found' => $s['found'] ?? null,
            'isAuthor' => $c->isAuthor(), 'from' => $c->firstName($c->authorId()), 'to' => $c->firstName($rid), 'done' => $c->done()];
    }

    public function act(Ctx $c, string $action, array $body): void
    {
        if ($c->recipientId() !== $c->uid || $c->done()) {
            throw HttpError::invalid('Das sucht ' . $c->firstName($c->recipientId()) . '.');
        }
        $s = $c->state();
        if ($action === 'reveal') {
            $s['revealed'] = true;
            $c->savePlay($c->uid, $s);
            return;
        }
        if ($action === 'found') {
            $photo = !empty($body['photo']) ? Files::requireOwn((string) $body['photo'], (int) $c->cal['id'], $c->uid) : null;
            if ($photo) {
                Files::attach($photo, 'proof:door' . $c->doorId());
            }
            $s['found'] = ['at' => Clock::now(), 'text' => Text::clean($body['text'] ?? '', 500), 'photo' => $photo];
            $c->savePlay($c->uid, $s, true);
            $c->finish([], 'none');
            if ($a = $c->authorId()) {
                Push::queue($a, 'Gefunden! 🎁', $c->firstName($c->uid) . ' hat dein Geschenk aus Türchen ' . $c->door['day'] . ' gefunden.', '/#/d/' . $c->doorId());
            }
            return;
        }
        parent::act($c, $action, $body);
    }
}
