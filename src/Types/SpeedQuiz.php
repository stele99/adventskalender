<?php
declare(strict_types=1);

namespace Advent\Types;

final class SpeedQuiz extends QuizBase
{
    public const KEY = 'quiz';

    public function meta(): array
    {
        return ['label' => 'Speed-Quiz', 'group' => 'Duell', 'mode' => 'live', 'icon' => 'timer', 'mvp' => true,
            'input' => '5–10 Fragen mit Antworten',
            'about' => 'Du stellst die Fragen und leitest live an, dein Gegenüber hat je 20 Sekunden. Der Server prüft die Antworten (Tippfehler und Groß-/Kleinschreibung egal).',
            'ideas' => ['Weihnachtswissen: Wie viele Rentiere hat der Weihnachtsmann?', 'Fragen zu eurem ersten Date', 'Welche Stadt hat den ältesten Weihnachtsmarkt?']];
    }

    protected function limitSeconds(): int
    {
        return 20;
    }

    public function fields(): array
    {
        return [[
            'name' => 'questions', 'kind' => 'list', 'label' => 'Fragen', 'min' => 5, 'max' => 10, 'itemLabel' => 'Frage',
            'fields' => [
                ['name' => 'q', 'kind' => 'text', 'label' => 'Frage', 'required' => true, 'maxlength' => 200],
                ['name' => 'answer', 'kind' => 'text', 'label' => 'Antwort', 'required' => true, 'secret' => true, 'maxlength' => 100,
                    'help' => 'Mehrere richtige Antworten mit ; trennen'],
            ],
        ]];
    }

    public function sample(): array
    {
        return ['questions' => [
            ['q' => 'Wie viele Türchen hat ein Adventskalender meistens?', 'answer' => '24'],
            ['q' => 'Wie heißt das Rentier mit der roten Nase?', 'answer' => 'Rudolph; Rudolf'],
            ['q' => 'In welchem Land steht der Original-Weihnachtsbaum vom Rockefeller Center?', 'answer' => 'USA; Amerika; Vereinigte Staaten'],
            ['q' => 'Welches Gewürz gibt Lebkuchen den typischen Geschmack? (eins reicht)', 'answer' => 'Zimt; Nelken; Anis; Kardamom; Ingwer; Muskat'],
            ['q' => 'Wie viele Kerzen hat ein Adventskranz?', 'answer' => '4'],
        ]];
    }

    protected function question(array $item): array
    {
        return ['text' => $item['q'] ?? ''];
    }
}
