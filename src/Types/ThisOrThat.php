<?php
declare(strict_types=1);

namespace Advent\Types;

use Advent\Http\HttpError;

/**
 * Dies oder das: Zu jedem Paar wählt jeder für sich und tippt, was der andere wählt.
 * Ausgewertet wird automatisch: Wer öfter richtig tippt, gewinnt.
 */
final class ThisOrThat extends DoorType
{
    public const KEY = 'thisorthat';

    public function meta(): array
    {
        return ['label' => 'Dies oder das', 'group' => 'Kennen', 'mode' => 'live', 'icon' => 'arrow-left-right', 'mvp' => true,
            'input' => '10–15 Paare',
            'about' => 'Glühwein oder Punsch? Jeder wählt für sich und tippt, was der andere wählt. Wer öfter richtig liegt, gewinnt.',
            'ideas' => ['Glühwein oder Kinderpunsch', 'Plätzchen backen oder kaufen', 'Weihnachtsmarkt oder Sofa']];
    }

    public function fields(): array
    {
        return [[
            'name' => 'pairs', 'kind' => 'list', 'label' => 'Paare', 'min' => 10, 'max' => 15, 'itemLabel' => 'Paar',
            'fields' => [
                ['name' => 'a', 'kind' => 'text', 'label' => 'Dies', 'required' => true, 'maxlength' => 60],
                ['name' => 'b', 'kind' => 'text', 'label' => 'oder das', 'required' => true, 'maxlength' => 60],
            ],
        ]];
    }

    public function sample(): array
    {
        $pairs = [['Glühwein', 'Kinderpunsch'], ['Plätzchen backen', 'Plätzchen kaufen'], ['Weihnachtsmarkt', 'Sofa'], ['Schnee', 'Sonne'],
            ['Kerzenlicht', 'Lichterkette'], ['Echter Baum', 'Künstlicher Baum'], ['Geschenke auspacken', 'Geschenke verpacken'],
            ['Lebkuchen', 'Spekulatius'], ['Weihnachtsfilm', 'Weihnachtslieder'], ['Früh aufstehen', 'Ausschlafen'], ['Gans', 'Raclette'], ['Skifahren', 'Sauna']];
        return ['pairs' => array_map(fn($p) => ['a' => $p[0], 'b' => $p[1]], $pairs)];
    }

    public function preview(array $content): string
    {
        return count($content['pairs'] ?? []) . ' Paare';
    }

    public function view(Ctx $c): array
    {
        $other = $c->otherId();
        $mine = $c->state();
        $theirs = $other ? $c->state($other) : [];
        $both = isset($mine['own'], $theirs['own']);
        $out = ['pairs' => $c->content['pairs'] ?? [], 'other' => $c->firstName($other), 'submitted' => isset($mine['own']), 'otherSubmitted' => isset($theirs['own'])];
        if ($both) {
            $out['mine'] = $mine;
            $out['theirs'] = $theirs;
            $out['hitsMe'] = self::hits($mine['guess'], $theirs['own']);
            $out['hitsOther'] = self::hits($theirs['guess'], $mine['own']);
        }
        return $out;
    }

    private static function hits(array $guess, array $own): int
    {
        $n = 0;
        foreach ($own as $i => $o) {
            $n += (($guess[$i] ?? null) === $o) ? 1 : 0;
        }
        return $n;
    }

    public function act(Ctx $c, string $action, array $body): void
    {
        if ($action !== 'answers') {
            parent::act($c, $action, $body);
        }
        if (!in_array($c->uid, $this->players($c), true) || !$c->started($c->uid) || $c->done() || isset($c->state()['own'])) {
            return;
        }
        $n = count($c->content['pairs'] ?? []);
        $clean = fn($list) => array_map(fn($v) => $v === 'a' || $v === 'b' ? $v : null, array_slice(array_values((array) $list), 0, $n));
        $own = $clean($body['own'] ?? []);
        $guess = $clean($body['guess'] ?? []);
        if (count(array_filter($own)) < $n || count(array_filter($guess)) < $n) {
            throw HttpError::invalid('Bitte bei jedem Paar wählen und tippen.');
        }
        $c->savePlay($c->uid, ['own' => $own, 'guess' => $guess], true);
        $players = $this->players($c);
        if ($c->allFinished($players)) {
            [$a, $b] = $players;
            $hits = [$a => self::hits($c->state($a)['guess'], $c->state($b)['own']), $b => self::hits($c->state($b)['guess'], $c->state($a)['own'])];
            $c->finish(self::duelPoints($hits, false), 'duel');
        }
    }
}
