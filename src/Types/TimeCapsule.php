<?php
declare(strict_types=1);

namespace Advent\Types;

use Advent\Clock;
use Advent\Http\HttpError;
use Advent\Schedule;

/**
 * Zeitkapsel: eine Nachricht, die erst am 1. Dezember des nächsten Jahres aufgeht. Bis dahin liefert
 * der Server weder Text noch Bild aus. Entgegennehmen gibt den Buchstaben, keine Punkte.
 */
final class TimeCapsule extends DoorType
{
    public const KEY = 'capsule';

    public function meta(): array
    {
        return ['label' => 'Zeitkapsel', 'group' => 'Überraschung', 'mode' => 'async', 'icon' => 'hourglass', 'mvp' => true,
            'input' => 'Nachricht, öffnet am 1.12. nächstes Jahr',
            'about' => 'Eine Nachricht an euch in einem Jahr. Sie geht erst am 1. Dezember nächsten Jahres auf – bis dahin bleibt sie versiegelt.',
            'ideas' => ['Was ich mir für uns im nächsten Jahr wünsche', 'Drei Dinge, die wir bis dahin zusammen machen', 'Eine Wette: Wo feiern wir nächstes Weihnachten?']];
    }

    public function fields(): array
    {
        return [
            ['name' => 'message', 'kind' => 'textarea', 'label' => 'Nachricht', 'required' => true, 'maxlength' => 2000],
            ['name' => 'photo', 'kind' => 'photo', 'label' => 'Foto (optional)'],
        ];
    }

    public function preview(array $content): string
    {
        return 'öffnet am 1.12. nächstes Jahr';
    }

    public static function opensAt(array $cal): int
    {
        return Schedule::at((int) $cal['year'] + 1, 1, (string) $cal['open_time']);
    }

    public function view(Ctx $c): array
    {
        $opensAt = self::opensAt($c->cal);
        $unsealed = Clock::now() >= $opensAt;
        $show = $c->isAuthor() || $unsealed;
        return ['opensAt' => $opensAt, 'unsealed' => $unsealed, 'accepted' => $c->done(), 'message' => $show ? ($c->content['message'] ?? '') : null,
            'photo' => $show ? ($c->content['photo'] ?? null) : null, 'isAuthor' => $c->isAuthor(), 'from' => $c->firstName($c->authorId()), 'to' => $c->firstName($c->recipientId())];
    }

    public function act(Ctx $c, string $action, array $body): void
    {
        if ($action !== 'accept') {
            parent::act($c, $action, $body);
        }
        if ($c->recipientId() !== $c->uid) {
            throw HttpError::forbidden('Entgegennehmen darf ' . $c->firstName($c->recipientId()) . '.');
        }
        $c->finish([], 'none');
    }
}
