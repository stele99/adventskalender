<?php
declare(strict_types=1);

namespace Advent\Types;

/** Countdown-Aufgabe: Aufgabe mit fester Uhrzeit, großer Countdown. Nachweis und Bestätigung wie bei „Gutes tun“. */
final class CountdownTask extends ProofBase
{
    public const KEY = 'countdown';

    public function meta(): array
    {
        return ['label' => 'Countdown-Aufgabe', 'group' => 'Tag', 'mode' => 'async', 'icon' => 'alarm-clock', 'mvp' => true,
            'input' => 'Aufgabe, Uhrzeit',
            'about' => 'Eine Aufgabe mit fester Uhrzeit und großem Countdown („Schick mir bis 12 Uhr ein Foto von deinem Mittagessen“). Rechtzeitig erledigt: 2 Punkte.',
            'ideas' => ['Bis 12 Uhr: Foto von deinem Mittagessen', 'Bis 18 Uhr: Sprachnachricht mit einem Weihnachtslied', 'Bis 9 Uhr: 20 Kniebeugen, Beweisvideo optional']];
    }

    protected function kinds(): array
    {
        return ['done', 'text', 'photo'];
    }

    public function fields(): array
    {
        return [['name' => 'task', 'kind' => 'textarea', 'label' => 'Aufgabe', 'required' => true, 'maxlength' => 500]];
    }

    public function sample(): array
    {
        return ['task' => 'Schick mir bis 12 Uhr ein Foto von deinem Mittagessen.'];
    }

    public function view(Ctx $c): array
    {
        return parent::view($c) + ['countdown' => true];
    }
}
