<?php
declare(strict_types=1);

namespace Advent\Tests;

use Advent\Clock;
use Advent\Db;
use Advent\Doors;
use Advent\Files;
use Advent\Http\HttpError;
use Advent\Types\Registry;
use Advent\Types\TimeCapsule;

/** Die Typen, die nach dem MVP dazukamen. */
final class MoreTypesTest extends TestCase
{
    /** Türchen am Tag $day vom Ersteller (ungerade) bzw. Partner (gerade) befüllen und öffnen. */
    private function filled(array $cal, array $author, int $day, string $type, ?array $data = null): int
    {
        $door = $this->door($cal, $day);
        [$c] = $this->ctx((int) $door['id'], $author);
        Doors::fill($c, $type, $data ?? Registry::get($type)->sample(), null);
        Clock::set(sprintf('2026-12-%02d 07:00', $day));
        return (int) $door['id'];
    }

    private function photo(array $cal, array $user): string
    {
        $file = $this->dataDir . '/p.png';
        $img = imagecreatetruecolor(40, 30);
        imagepng($img, $file);
        return Files::store((int) $cal['id'], (int) $user['id'], $file);
    }

    public function testAllConceptTypesAreAvailable(): void
    {
        $this->assertSame([], Registry::PLANNED);
        $this->assertCount(25, Registry::selectable());   // 23 aus dem Konzept + Plätzchen-Tausch + Vier in einer Reihe
        foreach (Registry::selectable() as $key => $t) {
            $this->assertNotSame('', $t->meta()['label'], $key);
        }
    }

    public function testEstimateFromCatalog(): void
    {
        [$cal, $a, $b] = $this->couple(['bonus_count' => 0]);
        $id = Doors::practice($cal, 'owner', 'estimate', (int) $a['id']);
        $this->startTogether($id, $a, $b);
        $g = $this->view($id, $a)['game'];
        $this->assertArrayNotHasKey('answer', $g['rounds'][0]);
        $this->act($id, $a, 'estimate', ['index' => 0, 'value' => '100']);
        $this->assertArrayHasKey('answer', $this->view($id, $a)['game']['rounds'][0]);
        $this->assertArrayNotHasKey('answer', $this->view($id, $b)['game']['rounds'][0]);   // B hat noch nicht geschätzt
        $this->act($id, $a, 'estimate', ['index' => 1, 'value' => '1']);
        $this->act($id, $a, 'estimate', ['index' => 2, 'value' => '1']);
        // A hat alles geschätzt und sieht alle Lösungen; B schätzt genau richtig
        $answers = array_column($this->view($id, $a)['game']['rounds'], 'answer');
        foreach ($answers as $i => $answer) {
            $this->act($id, $b, 'estimate', ['index' => $i, 'value' => (string) $answer]);
        }
        $this->assertSame('done', $this->view($id, $b)['door']['status']);
        $wins = $this->view($id, $b)['game']['wins'];
        $this->assertSame(3, $wins[(int) $b['id']]);
    }

    public function testEstimateRejectsText(): void
    {
        [$cal, $a, $b] = $this->couple(['bonus_count' => 0]);
        $id = Doors::practice($cal, 'owner', 'estimate', (int) $a['id']);
        $this->startTogether($id, $a, $b);
        $this->expectException(HttpError::class);
        $this->act($id, $a, 'estimate', ['index' => 0, 'value' => 'viele']);
    }

    public function testThisOrThat(): void
    {
        [$cal, $a, $b] = $this->couple(['bonus_count' => 0]);
        $id = $this->filled($cal, $b, 2, 'thisorthat');
        $this->startTogether($id, $a, $b);
        $n = 12;
        $this->act($id, $a, 'answers', ['own' => array_fill(0, $n, 'a'), 'guess' => array_fill(0, $n, 'b')]);
        $this->assertArrayNotHasKey('theirs', $this->view($id, $a)['game']);
        $this->act($id, $b, 'answers', ['own' => array_fill(0, $n, 'b'), 'guess' => array_merge(array_fill(0, 4, 'a'), array_fill(0, 8, 'b'))]);
        // A tippt 12× richtig (B wählt immer b), B tippt 4× richtig
        $this->assertSame([(int) $a['id'] => 3, (int) $b['id'] => 1], $this->points($id));
    }

    public function testMindSyncWithOverride(): void
    {
        [$cal, $a, $b] = $this->couple(['bonus_count' => 0]);
        $id = $this->filled($cal, $a, 1, 'sync');
        $this->startTogether($id, $a, $b);
        foreach (['Schnee', 'Kaffee', 'Meer', 'Glühwein', 'Ausschlafen'] as $i => $w) {
            $this->act($id, $a, 'word', ['index' => $i, 'word' => $w]);
        }
        foreach (['schnee', 'Brötchen', 'Strand', 'Punsch', 'ausschlafen'] as $i => $w) {
            $this->act($id, $b, 'word', ['index' => $i, 'word' => $w]);
        }
        $g = $this->view($id, $a)['game'];
        $this->assertSame(2, $g['hits']);
        $this->assertSame('filled', $this->view($id, $a)['door']['status']);   // wartet auf „fertig“
        $this->act($id, $b, 'override', ['index' => 3]);
        $this->assertSame(3, $this->view($id, $a)['game']['hits']);
        $this->act($id, $a, 'finish');
        $this->assertSame([(int) $a['id'] => 2, (int) $b['id'] => 2], $this->points($id));
    }

    public function testPictionary(): void
    {
        [$cal, $a, $b] = $this->couple(['bonus_count' => 0]);
        $id = $this->filled($cal, $a, 1, 'draw');
        $this->startTogether($id, $a, $b);
        $this->assertArrayNotHasKey('term', $this->view($id, $b)['game']);
        $this->assertSame('Schneemann', $this->view($id, $a)['game']['term']);
        $this->act($id, $a, 'stroke', ['strokes' => [['p' => [10, 10, 500, 500, 900, 100], 'c' => 1, 'w' => 2]]]);
        $this->assertCount(1, $this->view($id, $b)['game']['strokes']);
        try {
            $this->act($id, $b, 'stroke', ['strokes' => [['p' => [1, 1, 2, 2]]]]);
            $this->fail('Ratende dürfen nicht zeichnen');
        } catch (HttpError) {
        }
        $this->act($id, $b, 'guess', ['answer' => 'schneemann']);
        $g = $this->view($id, $b)['game'];
        $this->assertSame(1, $g['index']);
        $this->assertSame([], $g['strokes']);
        $this->act($id, $a, 'skip');
        $this->act($id, $b, 'guess', ['answer' => 'Paket']);
        $this->assertSame([(int) $a['id'] => 2, (int) $b['id'] => 2], $this->points($id));
    }

    public function testEscapeRoom(): void
    {
        [$cal, $a, $b] = $this->couple(['bonus_count' => 0]);
        $id = $this->filled($cal, $a, 1, 'escape');
        $this->startTogether($id, $a, $b);
        $g = $this->view($id, $b)['game'];
        $this->assertCount(1, $g['stages']);
        $this->assertArrayNotHasKey('code', $g['stages'][0]);
        $this->assertArrayNotHasKey('hint', $g['stages'][0]);
        $this->act($id, $b, 'hint');
        $this->assertSame('Vier Kerzen …', $this->view($id, $b)['game']['stages'][0]['hint']);
        $this->act($id, $b, 'code', ['code' => '99']);
        $this->act($id, $b, 'code', ['code' => '100']);
        $this->act($id, $b, 'code', ['code' => 'rudolph']);
        $this->assertSame(2, $this->view($id, $b)['game']['stage']);
        $this->act($id, $b, 'code', ['code' => '24 12']);
        $this->assertSame([(int) $a['id'] => 2, (int) $b['id'] => 2], $this->points($id));
    }

    public function testCodeLock(): void
    {
        [$cal, $a, $b] = $this->couple(['bonus_count' => 0]);
        $id = $this->filled($cal, $a, 1, 'lock');
        $this->startTogether($id, $a, $b);
        $g = $this->view($id, $b)['game'];
        $this->assertSame(4, $g['length']);
        $this->assertArrayNotHasKey('riddleB', $g);
        $this->assertArrayNotHasKey('code', $g);
        $this->act($id, $b, 'try', ['code' => '1234']);
        $this->act($id, $b, 'try', ['code' => '2412']);
        $this->assertSame([(int) $a['id'] => 2, (int) $b['id'] => 2], $this->points($id));
    }

    public function testCodeLockNeedsDigits(): void
    {
        [$cal, $a] = $this->couple(['bonus_count' => 0]);
        $door = $this->door($cal, 1);
        [$c] = $this->ctx((int) $door['id'], $a);
        $this->expectException(HttpError::class);
        Doors::fill($c, 'lock', ['riddleA' => 'x', 'riddleB' => 'y', 'code' => 'ABC'], null);
    }

    public function testZoomPointsByTime(): void
    {
        [$cal, $a, $b] = $this->couple(['bonus_count' => 0]);
        $photo = $this->photo($cal, $a);
        $id = $this->filled($cal, $a, 1, 'zoom', ['photo' => $photo, 'answer' => 'Tasse; Becher']);
        $this->startTogether($id, $a, $b);
        $this->assertNull($this->view($id, $b)['game']['solution']);
        $this->act($id, $b, 'guess', ['answer' => 'Glas', 'ms' => 9000]);
        $this->act($id, $b, 'guess', ['answer' => 'Becher', 'ms' => 21000]);
        $this->assertSame([(int) $b['id'] => 2], $this->points($id));
        // Foto erst ab Öffnung für den Empfänger abrufbar
        $this->assertTrue(Files::canView(Files::find($photo), (int) $b['id']));
    }

    public function testMemoryQuizOverride(): void
    {
        [$cal, $a, $b] = $this->couple(['bonus_count' => 0]);
        $items = [];
        foreach (['Gardasee', 'Paris', 'Oma'] as $answer) {
            $items[] = ['photo' => $this->photo($cal, $a), 'q' => 'Wo war das?', 'answer' => $answer];
        }
        $id = $this->filled($cal, $a, 1, 'memories', ['photos' => $items]);
        $this->startTogether($id, $a, $b);
        foreach (['am Lago di Garda', 'Paris', 'bei Oma'] as $i => $given) {
            $this->act($id, $b, 'answer', ['index' => $i, 'answer' => $given, 'ms' => 5000]);
        }
        $this->assertSame([(int) $b['id'] => 1], $this->points($id));
        $this->act($id, $a, 'override', ['index' => 0]);
        $this->act($id, $a, 'override', ['index' => 2]);
        $this->assertSame([(int) $b['id'] => 3], $this->points($id));
    }

    public function testCountdownHideoutCapsule(): void
    {
        [$cal, $a, $b] = $this->couple(['bonus_count' => 0]);
        $d1 = $this->door($cal, 1);
        $d3 = $this->door($cal, 3);
        $d5 = $this->door($cal, 5);
        foreach ([[$d1, 'countdown', null], [$d3, 'hideout', null], [$d5, 'capsule', ['message' => 'Bis nächstes Jahr!']]] as [$d, $type, $data]) {
            [$c] = $this->ctx((int) $d['id'], $a);
            Doors::fill($c, $type, $data ?? Registry::get($type)->sample(), $type === 'countdown' ? '12:00' : null);
        }
        Clock::set('2026-12-05 08:00');
        // Countdown: nach 12 Uhr eingereicht → keine Punkte
        $this->act((int) $d1['id'], $b, 'proof', ['kind' => 'done']);
        $p = $this->view((int) $d1['id'], $a)['game']['proofs'][0];
        $this->act((int) $d1['id'], $a, 'confirm', ['proof' => $p['id']]);
        $this->assertSame([(int) $b['id'] => 0], $this->points((int) $d1['id']));
        // Versteck: Ort erst auf Wunsch
        $this->assertNull($this->view((int) $d3['id'], $b)['game']['place']);
        $this->act((int) $d3['id'], $b, 'reveal');
        $this->assertSame('Im Küchenschrank hinter dem Kaffee', $this->view((int) $d3['id'], $b)['game']['place']);
        $this->act((int) $d3['id'], $b, 'found', ['text' => 'Danke!']);
        $this->assertSame('done', $this->view((int) $d3['id'], $b)['door']['status']);
        // Zeitkapsel: versiegelt bis 1.12.2027
        $g = $this->view((int) $d5['id'], $b)['game'];
        $this->assertNull($g['message']);
        $this->assertStringNotContainsString('nächstes Jahr!', json_encode($this->view((int) $d5['id'], $b)));
        $this->act((int) $d5['id'], $b, 'accept');
        $this->assertSame('done', $this->view((int) $d5['id'], $b)['door']['status']);
        $this->assertSame(TimeCapsule::opensAt($cal), $g['opensAt']);
        Clock::set('2027-12-01 07:00');
        $this->assertSame('Bis nächstes Jahr!', $this->view((int) $d5['id'], $b)['game']['message']);
        $this->assertSame(1, (int) Db::value("SELECT COUNT(*) FROM doors WHERE type = 'capsule' AND status = 'done'"));
    }
}
