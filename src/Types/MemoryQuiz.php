<?php
declare(strict_types=1);

namespace Advent\Types;

/** Erinnerungs-Quiz: Fotos von gemeinsamen Momenten mit einer Frage („Wo war das?“). Spielleiter wie beim Quiz. */
final class MemoryQuiz extends QuizBase
{
    public const KEY = 'memories';

    public function meta(): array
    {
        return ['label' => 'Erinnerungs-Quiz', 'group' => 'Kennen', 'mode' => 'live', 'icon' => 'image', 'mvp' => true,
            'input' => '3–5 Fotos mit Frage',
            'about' => 'Fotos von gemeinsamen Momenten, dazu eine Frage („Wo war das?“, „Was gab es zu essen?“). Du leitest an und kannst knappe Antworten als richtig werten.',
            'ideas' => ['Wo ist dieses Foto entstanden?', 'Was haben wir an diesem Tag gefeiert?', 'Wer hat dieses Foto gemacht?']];
    }

    protected function limitSeconds(): int
    {
        return 40;
    }

    protected function itemsKey(): string
    {
        return 'photos';
    }

    public function preview(array $content): string
    {
        return count($content['photos'] ?? []) . ' Fotos';
    }

    public function fields(): array
    {
        return [[
            'name' => 'photos', 'kind' => 'list', 'label' => 'Erinnerungen', 'min' => 3, 'max' => 5, 'itemLabel' => 'Foto',
            'fields' => [
                ['name' => 'photo', 'kind' => 'photo', 'label' => 'Foto', 'required' => true],
                ['name' => 'q', 'kind' => 'text', 'label' => 'Frage', 'required' => true, 'maxlength' => 160, 'placeholder' => 'Wo war das?'],
                ['name' => 'answer', 'kind' => 'text', 'label' => 'Antwort', 'required' => true, 'secret' => true, 'maxlength' => 100,
                    'help' => 'Mehrere richtige Antworten mit ; trennen. Im Spiel kannst du knappe Antworten trotzdem als richtig werten.'],
            ],
        ]];
    }

    protected function question(array $item): array
    {
        return ['text' => $item['q'] ?? '', 'photo' => $item['photo'] ?? null];
    }
}
