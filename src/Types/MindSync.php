<?php
declare(strict_types=1);

namespace Advent\Types;

use Advent\Http\HttpError;
use Advent\Text;

/**
 * Gedanken-Sync (kooperativ): Zu jedem Stichwort schreiben beide das erste Wort, das ihnen einfällt.
 * Gleiche Wörter zählen; knapp daneben dürfen beide per „Zählt!“ gelten lassen. Ab 2 Treffern gelöst.
 */
final class MindSync extends DoorType
{
    public const KEY = 'sync';
    public const NEEDED = 2;

    public function meta(): array
    {
        return ['label' => 'Gedanken-Sync', 'group' => 'Kooperativ', 'mode' => 'live', 'icon' => 'brain', 'mvp' => true,
            'input' => '5 Stichwörter',
            'about' => 'Zu jedem Stichwort schreibt ihr beide das erste Wort, das euch einfällt. Gleiche Wörter zählen. Ab 2 Treffern gibt es für beide 2 Punkte.',
            'ideas' => ['Winter', 'Urlaub', 'Sonntagmorgen', 'Unser erstes Date', 'Oma']];
    }

    public function fields(): array
    {
        return [[
            'name' => 'words', 'kind' => 'list', 'label' => 'Stichwörter', 'min' => 5, 'max' => 5, 'itemLabel' => 'Stichwort',
            'fields' => [['name' => 'w', 'kind' => 'text', 'label' => 'Stichwort', 'required' => true, 'maxlength' => 60]],
        ]];
    }

    public function sample(): array
    {
        return ['words' => array_map(fn($w) => ['w' => $w], ['Winter', 'Frühstück', 'Urlaub', 'Weihnachtsmarkt', 'Sonntag'])];
    }

    public function preview(array $content): string
    {
        return implode(', ', array_map(fn($w) => $w['w'], $content['words'] ?? []));
    }

    private function words(Ctx $c): array
    {
        return array_map(fn($w) => $w['w'], $c->content['words'] ?? []);
    }

    /** @return array{0:list<?bool>,1:int} Treffer je Runde (null = noch offen) und Summe */
    private function matches(Ctx $c): array
    {
        [$a, $b] = array_pad($this->players($c), 2, null);
        $sa = $a ? $c->state($a)['answers'] ?? [] : [];
        $sb = $b ? $c->state($b)['answers'] ?? [] : [];
        $over = $c->roomData()['override'] ?? [];
        $out = [];
        foreach ($this->words($c) as $i => $_) {
            if (!isset($sa[$i], $sb[$i])) {
                $out[] = null;
                continue;
            }
            $na = Text::normalize($sa[$i]);
            $nb = Text::normalize($sb[$i]);
            $out[] = !empty($over[$i]) || ($na !== '' && ($na === $nb || Text::matches($sa[$i], $sb[$i])));
        }
        return [$out, count(array_filter($out))];
    }

    public function view(Ctx $c): array
    {
        $other = $c->otherId();
        $mine = $c->state()['answers'] ?? [];
        $theirs = $other ? $c->state($other)['answers'] ?? [] : [];
        [$match, $hits] = $this->matches($c);
        $rounds = [];
        foreach ($this->words($c) as $i => $w) {
            $row = ['word' => $w, 'mine' => $mine[$i] ?? null];
            if (isset($mine[$i], $theirs[$i])) {
                $row['theirs'] = $theirs[$i];
                $row['match'] = $match[$i];
            }
            $rounds[] = $row;
        }
        return ['rounds' => $rounds, 'index' => count($mine), 'other' => $c->firstName($other), 'hits' => $hits, 'needed' => self::NEEDED, 'done' => $c->done()];
    }

    public function act(Ctx $c, string $action, array $body): void
    {
        if (!in_array($c->uid, $this->players($c), true) || !$c->started($c->uid) || $c->done()) {
            throw HttpError::invalid('Das Spiel läuft für dich gerade nicht.');
        }
        $words = $this->words($c);
        if ($action === 'word') {
            $s = $c->state();
            $answers = $s['answers'] ?? [];
            $i = (int) ($body['index'] ?? -1);
            $w = Text::clean($body['word'] ?? '', 60);
            if ($i !== count($answers) || $i >= count($words) || $w === '') {
                return;
            }
            $answers[] = $w;
            $c->savePlay($c->uid, ['answers' => $answers], count($answers) >= count($words));
        } elseif ($action === 'override') {
            $i = (int) ($body['index'] ?? -1);
            $data = $c->roomData();
            $data['override'][$i] = true;
            $c->setRoomData($data);
        } elseif ($action !== 'finish') {
            parent::act($c, $action, $body);
        }
        if ($c->allFinished($this->players($c))) {
            [, $hits] = $this->matches($c);
            // nach der letzten Runde kurz Zeit für „Zählt!“: abgeschlossen wird erst mit „fertig“
            if ($action === 'finish' || $hits >= count($words)) {
                $c->finish(array_fill_keys($c->memberIds(), $hits >= self::NEEDED ? 2 : 0), 'coop');
            }
        }
    }
}
