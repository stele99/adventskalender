<?php
declare(strict_types=1);

namespace Advent\Types;

use Advent\Appreciations;
use Advent\Calendars;
use Advent\Http\HttpError;

/** Spezial-Türchen „Was ich an dir schätze“: 6 Karten, abwechselnd umgedreht, ohne Punkte. */
final class Appreciation extends DoorType
{
    public const KEY = 'appreciation';

    public function meta(): array
    {
        return ['label' => 'Was ich an dir schätze', 'group' => 'Spezial', 'mode' => 'live', 'icon' => 'sparkles', 'mvp' => true, 'special' => true,
            'input' => 'je 3 Dinge', 'about' => 'Beide tragen verdeckt 3 Dinge ein. Am Tag werden alle 6 gemischt nacheinander aufgedeckt, abwechselnd tippt einer. Zählt nicht zur Wertung.',
            'ideas' => []];
    }

    public function view(Ctx $c): array
    {
        $calId = (int) $c->cal['id'];
        $other = $c->otherId();
        $data = $c->roomData();
        $revealed = (int) ($data['revealed'] ?? 0);
        if ($c->done()) {
            $revealed = 6;
        }
        $started = $c->started($c->uid) || $c->done();
        $members = $c->members;
        $turn = null;
        if ($started && $revealed < 6) {
            $turn = $c->anySolo() ? $c->uid : ($revealed % 2 === 0 ? (int) $members['owner']['id'] : (int) $members['partner']['id']);
        }
        return [
            'complete' => Appreciations::complete($c->cal),
            'mineCount' => Appreciations::count($calId, $c->uid),
            'otherCount' => $other ? Appreciations::count($calId, $other) : 0,
            'other' => $c->firstName($other),
            'revealed' => $revealed,
            'cards' => $started ? Appreciations::cards($c->cal, $revealed) : [],
            'turn' => $turn,
            'turnName' => $turn ? $c->firstName($turn) : null,
            'done' => $c->done(),
        ];
    }

    public function act(Ctx $c, string $action, array $body): void
    {
        if ($action !== 'flip') {
            parent::act($c, $action, $body);
        }
        if (!$c->started($c->uid) || $c->done()) {
            throw HttpError::invalid('Der Stapel liegt noch nicht bereit.');
        }
        $data = $c->roomData();
        $revealed = (int) ($data['revealed'] ?? 0);
        if ((int) ($body['index'] ?? -1) !== $revealed) {
            return;   // schon umgedreht (doppelter Tipp oder der andere war schneller)
        }
        $turn = $c->anySolo() ? $c->uid : ($revealed % 2 === 0 ? (int) $c->members['owner']['id'] : (int) $c->members['partner']['id']);
        if ($turn !== $c->uid) {
            throw HttpError::invalid($c->firstName($turn) . ' ist mit Umdrehen dran.');
        }
        $data['revealed'] = $revealed + 1;
        $c->setRoomData($data);
        if ($data['revealed'] >= 6) {
            foreach ($c->memberIds() as $uid) {
                $c->savePlay($uid, ['done' => true], true);
            }
            $c->finish([], 'none');
        }
    }
}
