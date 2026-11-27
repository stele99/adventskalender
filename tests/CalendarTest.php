<?php
declare(strict_types=1);

namespace Advent\Tests;

use Advent\Calendars;
use Advent\Clock;
use Advent\Db;
use Advent\Http\HttpError;

final class CalendarTest extends TestCase
{
    public function testAlternatingLayout(): void
    {
        [$cal] = $this->couple();
        $doors = Db::all('SELECT * FROM doors WHERE calendar_id = ? AND bonus = 0 ORDER BY day, id', [$cal['id']]);
        $this->assertCount(24, $doors);
        $this->assertSame('appreciation', $doors[12]['kind']);
        $this->assertSame(13, (int) $doors[12]['day']);
        $this->assertSame('finale', $doors[23]['kind']);
        $this->assertSame('owner', $doors[0]['author_role']);
        $this->assertSame('partner', $doors[1]['author_role']);
        $this->assertSame(11, (int) Db::value("SELECT COUNT(*) FROM doors WHERE calendar_id = ? AND author_role = 'owner'", [$cal['id']]));
        $this->assertSame(2026, (int) $cal['year']);
    }

    public function testBothAndSurprise(): void
    {
        $a = $this->user('A');
        $cal = Calendars::create($a, ['title' => 'X', 'distribution' => 'both', 'appreciation_day' => 'surprise']);
        $day = (int) $cal['appreciation_day'];
        $this->assertGreaterThanOrEqual(8, $day);
        $this->assertLessThanOrEqual(20, $day);
        // jeder hat 23 Türchen, der Schätz-Tag kommt zusätzlich und verrät sich nicht in „Meine Türchen“
        $this->assertSame(23, (int) Db::value("SELECT COUNT(*) FROM doors WHERE calendar_id = ? AND author_role = 'owner'", [$cal['id']]));
        $this->assertSame(1, (int) Db::value("SELECT COUNT(*) FROM doors WHERE calendar_id = ? AND kind = 'appreciation' AND day = ?", [$cal['id'], $day]));
    }

    public function testInviteIsSingleUseAndReplaced(): void
    {
        $a = $this->user('A');
        $b = $this->user('B');
        $c = $this->user('C');
        $cal = Calendars::create($a, ['title' => 'X', 'appreciation_day' => 6]);
        $old = Calendars::createInvite($cal, 'owner');
        $new = Calendars::createInvite($cal, 'owner');
        $this->assertFalse(Calendars::inviteInfo($old)['valid']);
        $this->assertTrue(Calendars::inviteInfo($new)['valid']);
        Calendars::join($new, $b);
        $this->assertSame('partner', Calendars::role((int) $cal['id'], (int) $b['id']));
        $this->expectException(HttpError::class);
        Calendars::join($new, $c);
    }

    public function testInviteExpires(): void
    {
        $a = $this->user('A');
        $cal = Calendars::create($a, ['title' => 'X', 'appreciation_day' => 6]);
        $token = Calendars::createInvite($cal, 'owner');
        Clock::set(Clock::now() + 8 * 86400);
        $this->assertFalse(Calendars::inviteInfo($token)['valid']);
    }

    public function testOnlyOwnerInvites(): void
    {
        [$cal] = $this->couple();
        $this->expectException(HttpError::class);
        Calendars::createInvite($cal, 'partner');
    }

    public function testLetterDaysAndUnlock(): void
    {
        $this->assertSame(range(1, 23), Calendars::letterDays(23));
        $days = Calendars::letterDays(6);
        $this->assertSame(1, $days[0]);
        $this->assertCount(6, array_unique($days));
        [$cal] = $this->couple();
        $letters = Calendars::letters($cal);
        $this->assertSame([null, null, null, null, null, null], array_column($letters, 'letter'));
        Db::run("UPDATE doors SET status = 'done' WHERE calendar_id = ? AND day = 1", [$cal['id']]);
        $this->assertSame('S', Calendars::letters($cal)[0]['letter']);
    }

    public function testWordTooLong(): void
    {
        $this->expectException(HttpError::class);
        Calendars::create($this->user('A'), ['title' => 'X', 'appreciation_day' => 6, 'final_word' => str_repeat('A', 24)]);
    }
}
