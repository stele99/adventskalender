<?php
declare(strict_types=1);

namespace Advent\Types;

use Advent\Clock;
use Advent\Http\HttpError;
use Advent\Text;

/**
 * Mini-Escape-Room (kooperativ): 3–4 Stufen, jede mit Rätsel und Code. Der Empfänger knackt sie
 * nacheinander, der Ersteller hilft im Call (sieht Lösungen und Tipps). Alle Stufen = 2 Punkte für beide.
 */
final class EscapeRoom extends DoorType
{
    public const KEY = 'escape';

    public function meta(): array
    {
        return ['label' => 'Mini-Escape-Room', 'group' => 'Kooperativ', 'mode' => 'live', 'icon' => 'lock-open', 'mvp' => true,
            'input' => '3–4 Stufen mit Code',
            'about' => 'Mehrere Stufen, jede öffnet sich mit einem Code. Dein Gegenüber rätselt, du hilfst im Call. Wer alle Stufen schafft, bekommt mit dir je 2 Punkte.',
            'ideas' => ['Der Code steckt in einem Foto aus deiner Wohnung', 'Zahlen aus einem gemeinsamen Datum', 'Anfangsbuchstaben eines Liedes']];
    }

    public function fields(): array
    {
        return [[
            'name' => 'stages', 'kind' => 'list', 'label' => 'Stufen', 'min' => 3, 'max' => 4, 'itemLabel' => 'Stufe',
            'fields' => [
                ['name' => 'text', 'kind' => 'textarea', 'label' => 'Rätsel', 'required' => true, 'maxlength' => 600],
                ['name' => 'photo', 'kind' => 'photo', 'label' => 'Bild (optional)'],
                ['name' => 'hint', 'kind' => 'text', 'label' => 'Tipp (optional)', 'secret' => true, 'maxlength' => 200],
                ['name' => 'code', 'kind' => 'text', 'label' => 'Code', 'required' => true, 'secret' => true, 'maxlength' => 40, 'help' => 'Zahl oder Wort; Groß-/Kleinschreibung und Leerzeichen egal'],
            ],
        ]];
    }

    public function sample(): array
    {
        return ['stages' => [
            ['text' => 'Wie viele Kerzen hat ein Adventskranz – mal 25?', 'hint' => 'Vier Kerzen …', 'code' => '100'],
            ['text' => 'Ich bin rot, habe eine Nase, die leuchtet, und ziehe einen Schlitten. Mein Name ist der Code.', 'hint' => 'Rudolph', 'code' => 'Rudolph'],
            ['text' => 'Datum von Heiligabend als vier Ziffern (TTMM).', 'hint' => 'Der 24. Dezember', 'code' => '2412'],
        ]];
    }

    public function players(Ctx $c): array
    {
        return array_values(array_filter([$c->recipientId()]));
    }

    public function preview(array $content): string
    {
        return count($content['stages'] ?? []) . ' Stufen';
    }

    private static function norm(string $code): string
    {
        return str_replace(' ', '', Text::normalize($code));
    }

    public function view(Ctx $c): array
    {
        $rid = $c->recipientId();
        $s = $rid ? $c->state($rid) : [];
        $stage = (int) ($s['stage'] ?? 0);
        $stages = $c->content['stages'] ?? [];
        $sol = $c->solution['stages'] ?? [];
        $all = $c->isAuthor() || $c->done();
        $list = [];
        foreach ($stages as $i => $st) {
            if (!$all && $i > $stage) {
                break;
            }
            $row = ['text' => $st['text'], 'photo' => $st['photo'] ?? null, 'solved' => $i < $stage,
                'hasHint' => ($sol[$i]['hint'] ?? '') !== ''];
            if ($all || in_array($i, $s['hints'] ?? [], true)) {
                $row['hint'] = $sol[$i]['hint'] ?? '';
            }
            if ($all || $i < $stage) {
                $row['code'] = $sol[$i]['code'] ?? '';
            }
            $list[] = $row;
        }
        return ['stages' => $list, 'count' => count($stages), 'stage' => $stage, 'attempts' => $s['attempts'] ?? [], 'started' => $s['startedMs'] ?? null,
            'finishedMs' => $s['finishedMs'] ?? null, 'gaveUp' => (bool) ($s['gaveUp'] ?? false),
            'isHelper' => $c->isAuthor(), 'helper' => $c->firstName($c->authorId()), 'solver' => $c->firstName($rid), 'done' => $c->done()];
    }

    public function act(Ctx $c, string $action, array $body): void
    {
        if ($c->recipientId() !== $c->uid || !$c->started($c->uid) || $c->done()) {
            throw HttpError::invalid('Rätseln darf hier ' . $c->firstName($c->recipientId()) . '.');
        }
        $s = $c->state();
        $s['startedMs'] ??= Clock::ms();
        $stage = (int) ($s['stage'] ?? 0);
        $sol = $c->solution['stages'] ?? [];
        switch ($action) {
            case 'code':
                $given = Text::clean($body['code'] ?? '', 40);
                if ($given === '') {
                    return;
                }
                $ok = self::norm($given) === self::norm((string) ($sol[$stage]['code'] ?? ''));
                $s['attempts'][] = ['stage' => $stage, 'given' => $given, 'correct' => $ok];
                if ($ok) {
                    $s['stage'] = $stage + 1;
                    if ($s['stage'] >= count($sol)) {
                        $s['finishedMs'] = Clock::ms() - $s['startedMs'];
                        $c->savePlay($c->uid, $s, true);
                        $c->finish(array_fill_keys($c->memberIds(), 2), 'coop');
                        return;
                    }
                }
                $c->savePlay($c->uid, $s);
                return;
            case 'hint':
                $s['hints'] = array_values(array_unique([...($s['hints'] ?? []), $stage]));
                $c->savePlay($c->uid, $s);
                return;
            case 'giveup':
                $s['gaveUp'] = true;
                $c->savePlay($c->uid, $s, true);
                $c->finish(array_fill_keys($c->memberIds(), 0), 'coop');
                return;
        }
        parent::act($c, $action, $body);
    }
}
