<?php
declare(strict_types=1);

namespace Advent\Tests;

use Advent\Auth;
use Advent\Config;
use Advent\Http\App;

final class AdminTest extends TestCase
{
    public function testOnlyAdminsSeeOverviewWithoutContents(): void
    {
        [$cal, $a, $b] = $this->couple(['prefill' => 'half']);
        $app = new App();
        Auth::login((int) $b['id']);
        $this->assertSame(403, $app->handle('GET', '/api/admin', [])->status);
        $this->assertFalse($app->handle('GET', '/api/me', [])->data()['admin']);

        Config::override(['ADMIN_EMAILS' => 'nobody@example.org, Anna@Example.org']);
        Auth::reset();
        $r = $app->handle('GET', '/api/admin', []);
        $this->assertSame(200, $r->status);
        $d = $r->data();
        $this->assertCount(1, $d['calendars']);
        $this->assertSame(2, $d['users']);
        $this->assertCount(2, $d['calendars'][0]['members']);
        $this->assertGreaterThan(0, $d['calendars'][0]['members'][0]['filled']);
        $this->assertStringNotContainsString('Rudolph', $r->body);   // keine Inhalte
        $this->assertTrue($app->handle('GET', '/api/me', [])->data()['admin']);
    }
}
