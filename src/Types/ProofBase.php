<?php
declare(strict_types=1);

namespace Advent\Types;

use Advent\Clock;
use Advent\Db;
use Advent\Files;
use Advent\Http\HttpError;
use Advent\Push;
use Advent\Text;

/**
 * Aufgabe mit Nachweis: Der Empfänger reicht Foto, Text oder „erledigt“ ein, der Ersteller bestätigt
 * mit einem Tipp. Erst dann gibt es Punkte (2, wenn vor der Frist eingereicht) und den Buchstaben.
 */
abstract class ProofBase extends DoorType
{
    /** @return list<string> erlaubte Nachweise */
    abstract protected function kinds(): array;

    public function preview(array $content): string
    {
        return mb_strimwidth((string) ($content['task'] ?? ''), 0, 60, '…');
    }

    public function view(Ctx $c): array
    {
        $proofs = array_map(fn($p) => [
            'id' => (int) $p['id'], 'kind' => $p['kind'], 'text' => $p['text'], 'photo' => $p['photo'],
            'submittedAt' => (int) $p['submitted_at'], 'confirmed' => $p['confirmed_at'] !== null, 'rejected' => $p['rejected_at'] !== null,
            'inTime' => (int) $p['submitted_at'] <= $c->deadline(),
        ], Db::all('SELECT * FROM proofs WHERE door_id = ? ORDER BY id', [$c->doorId()]));
        $open = array_values(array_filter($proofs, fn($p) => !$p['confirmed'] && !$p['rejected']));
        return [
            'task' => $c->content['task'] ?? '',
            'photo' => $c->content['photo'] ?? null,
            'kinds' => $this->kinds(),
            'proofs' => $proofs,
            'pending' => $open !== [],
            'isAuthor' => $c->isAuthor(),
            'author' => $c->firstName($c->authorId()),
            'doer' => $c->firstName($c->recipientId()),
            'deadline' => $c->deadline(),
            'done' => $c->done(),
        ];
    }

    public function act(Ctx $c, string $action, array $body): void
    {
        if ($c->done()) {
            throw HttpError::invalid('Dieses Türchen ist schon erledigt.');
        }
        if ($action === 'proof') {
            if ($c->recipientId() !== $c->uid) {
                throw HttpError::forbidden('Den Nachweis reicht ' . $c->firstName($c->recipientId()) . ' ein.');
            }
            if (Db::value('SELECT 1 FROM proofs WHERE door_id = ? AND confirmed_at IS NULL AND rejected_at IS NULL', [$c->doorId()])) {
                throw HttpError::invalid('Dein Nachweis wartet schon auf Bestätigung.');
            }
            $kind = (string) ($body['kind'] ?? '');
            if (!in_array($kind, $this->kinds(), true)) {
                throw HttpError::invalid('Diese Art Nachweis passt hier nicht.');
            }
            $text = Text::clean($body['text'] ?? '', 1000);
            $photo = !empty($body['photo']) ? Files::requireOwn((string) $body['photo'], (int) $c->cal['id'], $c->uid) : null;
            if ($kind === 'photo' && !$photo) {
                throw HttpError::invalid('Bitte ein Foto hochladen.');
            }
            if ($kind === 'text' && $text === '') {
                throw HttpError::invalid('Bitte kurz beschreiben, was du gemacht hast.');
            }
            $id = Db::insert('INSERT INTO proofs (door_id, user_id, kind, text, photo, submitted_at) VALUES (?, ?, ?, ?, ?, ?)',
                [$c->doorId(), $c->uid, $kind, $text ?: null, $photo, Clock::now()]);
            if ($photo) {
                Files::attach($photo, 'proof:' . $id);
            }
            if ($a = $c->authorId()) {
                Push::queue($a, 'Nachweis für Türchen ' . $c->door['day'], $c->firstName($c->uid) . ' hat die Aufgabe erledigt. Jetzt bestätigen?', '/#/d/' . $c->doorId());
            }
            return;
        }
        if ($action === 'confirm' || $action === 'reject') {
            if (!$c->isAuthor()) {
                throw HttpError::forbidden('Bestätigen kann nur ' . $c->firstName($c->authorId()) . '.');
            }
            $proof = Db::one('SELECT * FROM proofs WHERE id = ? AND door_id = ? AND confirmed_at IS NULL AND rejected_at IS NULL', [(int) ($body['proof'] ?? 0), $c->doorId()])
                ?? throw HttpError::invalid('Kein offener Nachweis.');
            $rid = (int) $proof['user_id'];
            if ($action === 'reject') {
                Db::run('UPDATE proofs SET rejected_at = ? WHERE id = ?', [Clock::now(), $proof['id']]);
                Push::queue($rid, 'Türchen ' . $c->door['day'] . ': noch nicht ganz', $c->firstName($c->uid) . ' möchte einen neuen Nachweis sehen.', '/#/d/' . $c->doorId());
                return;
            }
            Db::run('UPDATE proofs SET confirmed_at = ? WHERE id = ?', [Clock::now(), $proof['id']]);
            $inTime = (int) $proof['submitted_at'] <= $c->deadline();
            $c->finish([$rid => $inTime ? 2 : 0], 'async', $inTime ? null : 'nach der Frist');
            Push::queue($rid, 'Türchen ' . $c->door['day'] . ' bestätigt', $inTime ? 'Dafür gibt es 2 Punkte und einen Buchstaben.' : 'Nach der Frist: keine Punkte, aber der Buchstabe ist frei.', '/#/d/' . $c->doorId());
            return;
        }
        parent::act($c, $action, $body);
    }
}
