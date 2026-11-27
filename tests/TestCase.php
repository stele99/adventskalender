<?php
declare(strict_types=1);

namespace Advent\Tests;

use Advent\Auth;
use Advent\Calendars;
use Advent\Clock;
use Advent\Config;
use Advent\Db;
use Advent\Doors;
use Advent\Push;
use Advent\Types\Ctx;
use Advent\Types\DoorType;

abstract class TestCase extends \PHPUnit\Framework\TestCase
{
    protected string $dataDir;

    protected function setUp(): void
    {
        $this->dataDir = sys_get_temp_dir() . '/advent-test-' . bin2hex(random_bytes(4));
        mkdir($this->dataDir);
        Config::override(['DATA_DIR' => $this->dataDir, 'APP_SECRET' => 'test-secret', 'GOOGLE_CLIENT_ID' => 'client.apps.googleusercontent.com', 'GOOGLE_CLIENT_KEY' => 'geheim']);
        Db::use(Db::connect(':memory:'));
        Clock::set('2026-11-27 18:00');
        Push::$enabled = false;
        Auth::reset();
    }

    protected function tearDown(): void
    {
        Clock::set(null);
        exec('rm -rf ' . escapeshellarg($this->dataDir));
    }

    protected function user(string $name): array
    {
        $id = Auth::upsertUser('google:' . strtolower($name), strtolower($name) . '@example.org', $name, null);
        return Db::one('SELECT * FROM users WHERE id = ?', [$id]);
    }

    /** @return array{0:array,1:array,2:array} [Kalender, Ersteller, Partner] */
    protected function couple(array $opts = []): array
    {
        $a = $this->user('Steffen');
        $b = $this->user('Anna');
        $cal = Calendars::create($a, $opts + ['title' => 'Advent', 'distribution' => 'alternating', 'appreciation_day' => 13, 'final_word' => 'SCHNEE', 'prefill' => 'none']);
        $token = Calendars::createInvite($cal, 'owner');
        Calendars::join($token, $b);
        return [Calendars::find((int) $cal['id']), $a, $b];
    }

    protected function door(array $cal, int $day, ?string $authorRole = null): array
    {
        $sql = 'SELECT * FROM doors WHERE calendar_id = ? AND day = ? AND kind = ?' . ($authorRole ? ' AND author_role = ?' : '');
        $params = [$cal['id'], $day, 'regular'];
        if ($authorRole) {
            $params[] = $authorRole;
        }
        return Db::one($sql, $params);
    }

    /** @return array{0:Ctx,1:?DoorType} */
    protected function ctx(int $doorId, array $user): array
    {
        return Doors::load($doorId, (int) $user['id']);
    }

    protected function act(int $doorId, array $user, string $action, array $body = []): void
    {
        [$c, $t] = $this->ctx($doorId, $user);
        Doors::act($c, $t, $action, $body);
    }

    protected function view(int $doorId, array $user, bool $poll = false): array
    {
        [$c, $t] = $this->ctx($doorId, $user);
        return json_decode(json_encode(Doors::view($c, $t, $poll)), true);
    }

    /** Beide betreten den Raum, Countdown läuft ab. */
    protected function startTogether(int $doorId, array $a, array $b): void
    {
        $this->view($doorId, $a, true);
        $this->view($doorId, $b, true);
        Clock::set(Clock::now() + 4);
    }

    protected function points(int $doorId): array
    {
        $out = [];
        foreach (Db::all('SELECT user_id, points FROM scores WHERE door_id = ?', [$doorId]) as $r) {
            $out[(int) $r['user_id']] = (int) $r['points'];
        }
        return $out;
    }
}
