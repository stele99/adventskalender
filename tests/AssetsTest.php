<?php
declare(strict_types=1);

namespace Advent\Tests;

use Advent\Assets;
use Advent\Http\App;

final class AssetsTest extends TestCase
{
    public function testShellUsesVersionedUrls(): void
    {
        $html = (new App())->handle('GET', '/', [])->body;
        $v = Assets::version();
        $this->assertMatchesRegularExpression('/^[a-f0-9]{12}$/', $v);
        $this->assertStringContainsString('/v/' . $v . '/js/app.js', $html);
        $this->assertStringContainsString('/v/' . $v . '/css/app.css', $html);
        $this->assertStringNotContainsString('{{V}}', $html);
    }

    public function testServe(): void
    {
        $v = Assets::version();
        $ok = Assets::serve('/v/' . $v . '/js/games/quiz.js');
        $this->assertSame(200, $ok['status']);
        $this->assertStringContainsString('immutable', $ok['cache']);
        $this->assertSame('no-store', Assets::serve('/v/000000000000/css/app.css')['cache']);   // alte Version
        $this->assertSame(200, Assets::serve('/v/' . $v . '/icons.svg')['status']);
        $this->assertNull(Assets::serve('/v/' . $v . '/../src/Db.php'));
        $this->assertNull(Assets::serve('/v/' . $v . '/js/../../src/Db.php'));
        $this->assertNull(Assets::serve('/v/' . $v . '/index.php'));
        $this->assertSame(404, Assets::serve('/v/' . $v . '/js/gibtsnicht.js')['status']);
    }
}
