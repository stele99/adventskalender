<?php
declare(strict_types=1);

namespace Advent\Types;

final class EmojiRiddle extends QuizBase
{
    public const KEY = 'emoji';

    public function meta(): array
    {
        return ['label' => 'Emoji-Rätsel', 'group' => 'Duell', 'mode' => 'live', 'icon' => 'smile', 'mvp' => true,
            'input' => '5 Emoji-Folgen mit Lösung',
            'about' => 'Emoji-Folgen erraten: Filme, Lieder, Orte oder Erlebnisse von euch. Du leitest an, dein Gegenüber hat je 30 Sekunden.',
            'ideas' => ['🏠🔔🎄👦 = Kevin allein zu Haus', '❄️👸 = Die Eiskönigin', 'Euer letzter Urlaub in Emojis']];
    }

    protected function limitSeconds(): int
    {
        return 30;
    }

    protected function itemsKey(): string
    {
        return 'riddles';
    }

    public function preview(array $content): string
    {
        return count($content['riddles'] ?? []) . ' Emoji-Rätsel';
    }

    public function fields(): array
    {
        return [[
            'name' => 'riddles', 'kind' => 'list', 'label' => 'Emoji-Rätsel', 'min' => 5, 'max' => 8, 'itemLabel' => 'Rätsel',
            'fields' => [
                ['name' => 'emoji', 'kind' => 'text', 'label' => 'Emojis', 'required' => true, 'maxlength' => 60, 'placeholder' => '🏠🔔🎄👦'],
                ['name' => 'hint', 'kind' => 'text', 'label' => 'Kategorie (optional)', 'maxlength' => 40, 'placeholder' => 'Film'],
                ['name' => 'answer', 'kind' => 'text', 'label' => 'Lösung', 'required' => true, 'secret' => true, 'maxlength' => 100,
                    'help' => 'Mehrere richtige Antworten mit ; trennen'],
            ],
        ]];
    }

    public function sample(): array
    {
        return ['riddles' => [
            ['emoji' => '🏠🔔🎄👦', 'hint' => 'Film', 'answer' => 'Kevin allein zu Haus; Kevin'],
            ['emoji' => '❄️👸', 'hint' => 'Film', 'answer' => 'Die Eiskönigin; Frozen'],
            ['emoji' => '🔔🔔🔔', 'hint' => 'Lied', 'answer' => 'Jingle Bells; Kling Glöckchen'],
            ['emoji' => '👴🎅🦌🛷', 'hint' => 'Person', 'answer' => 'Weihnachtsmann; Santa Claus; Nikolaus'],
            ['emoji' => '🍷🔥🎪', 'hint' => 'Ort', 'answer' => 'Weihnachtsmarkt; Glühweinstand'],
        ]];
    }

    protected function question(array $item): array
    {
        return ['emoji' => $item['emoji'] ?? '', 'hint' => $item['hint'] ?? ''];
    }
}
