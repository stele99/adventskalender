<?php
declare(strict_types=1);

namespace Advent\Types;

final class DoGood extends ProofBase
{
    public const KEY = 'good';

    public function meta(): array
    {
        return ['label' => 'Gutes tun', 'group' => 'Tag', 'mode' => 'async', 'icon' => 'heart', 'mvp' => true,
            'input' => 'Aufgabe',
            'about' => 'Eine kleine gute Tat für heute. Nachweis als Foto, kurzer Text oder einfach „erledigt“, du bestätigst.',
            'ideas' => ['Schreib jemandem, an den du lange nicht gedacht hast', 'Lass an der Kasse jemandem den Vortritt', 'Spende 5 € an eine Tafel']];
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
        return ['task' => 'Schreib heute jemandem eine Nachricht, an den du lange nicht gedacht hast.'];
    }
}
