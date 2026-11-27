<?php
declare(strict_types=1);

namespace Advent\Types;

final class PhotoChallenge extends ProofBase
{
    public const KEY = 'photo';

    public function meta(): array
    {
        return ['label' => 'Foto-Challenge', 'group' => 'Tag', 'mode' => 'async', 'icon' => 'camera', 'mvp' => true,
            'input' => 'Aufgabe, Frist',
            'about' => 'Eine Foto-Aufgabe für den Tag. Dein Gegenüber lädt das Foto hoch, du bestätigst. Vor der Frist gibt es 2 Punkte.',
            'ideas' => ['Fotografiere etwas, das dich heute an mich erinnert', 'Das weihnachtlichste Schaufenster auf deinem Weg', 'Ein Selfie mit einem Schneemann (oder etwas Ähnlichem)']];
    }

    protected function kinds(): array
    {
        return ['photo'];
    }

    public function fields(): array
    {
        return [['name' => 'task', 'kind' => 'textarea', 'label' => 'Aufgabe', 'required' => true, 'maxlength' => 500]];
    }

    public function sample(): array
    {
        return ['task' => 'Fotografiere etwas, das dich heute an mich erinnert.'];
    }
}
