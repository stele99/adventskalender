<?php
declare(strict_types=1);

namespace Advent\Types;

use Advent\Clock;
use Advent\Db;
use Advent\Http\HttpError;

/** Gutschein: wird ausgepackt und landet in „Meine Gutscheine“, einlösbar auch nach dem Advent. Gibt den Buchstaben, keine Punkte. */
final class Voucher extends DoorType
{
    public const KEY = 'voucher';

    public function meta(): array
    {
        return ['label' => 'Gutschein', 'group' => 'Überraschung', 'mode' => 'async', 'icon' => 'gift', 'mvp' => true,
            'input' => 'Text, optional Bild',
            'about' => 'Ein Gutschein zum Auspacken. Er landet in „Meine Gutscheine“ und wird mit „Einlösen“ abgehakt, auch nach dem Advent.',
            'ideas' => ['Einmal Frühstück ans Bett', 'Ein Abend, an dem du den Film aussuchst', 'Eine Massage, 20 Minuten']];
    }

    public function fields(): array
    {
        return [
            ['name' => 'text', 'kind' => 'textarea', 'label' => 'Gutschein für …', 'required' => true, 'maxlength' => 300],
            ['name' => 'photo', 'kind' => 'photo', 'label' => 'Bild (optional)'],
        ];
    }

    public function sample(): array
    {
        return ['text' => 'Einmal Frühstück ans Bett – mit allem Drum und Dran.'];
    }

    public function preview(array $content): string
    {
        return mb_strimwidth((string) ($content['text'] ?? ''), 0, 60, '…');
    }

    public function view(Ctx $c): array
    {
        $v = Db::one('SELECT * FROM vouchers WHERE door_id = ?', [$c->doorId()]);
        $unwrapped = $v !== null;
        $show = $unwrapped || $c->isAuthor();
        return [
            'unwrapped' => $unwrapped,
            'text' => $show ? ($c->content['text'] ?? '') : null,
            'photo' => $show ? ($c->content['photo'] ?? null) : null,
            'redeemed' => $v && $v['redeemed_at'] !== null,
            'voucherId' => $v ? (int) $v['id'] : null,
            'isAuthor' => $c->isAuthor(),
            'from' => $c->firstName($c->authorId()),
            'to' => $c->firstName($c->recipientId()),
        ];
    }

    public function act(Ctx $c, string $action, array $body): void
    {
        if ($action === 'unwrap') {
            if ($c->recipientId() !== $c->uid) {
                throw HttpError::forbidden('Auspacken darf ' . $c->firstName($c->recipientId()) . '.');
            }
            Db::run('INSERT OR IGNORE INTO vouchers (door_id, recipient_id, text, photo, created_at) VALUES (?, ?, ?, ?, ?)',
                [$c->doorId(), $c->uid, $c->content['text'] ?? '', $c->content['photo'] ?? null, Clock::now()]);
            $c->finish([], 'none');
            return;
        }
        if ($action === 'redeem') {
            if ($c->recipientId() !== $c->uid) {
                throw HttpError::forbidden('Einlösen kann nur, wer den Gutschein bekommen hat.');
            }
            Db::run('UPDATE vouchers SET redeemed_at = CASE WHEN redeemed_at IS NULL THEN ? ELSE NULL END WHERE door_id = ?', [Clock::now(), $c->doorId()]);
            return;
        }
        throw HttpError::invalid('Unbekannte Aktion.');
    }
}
