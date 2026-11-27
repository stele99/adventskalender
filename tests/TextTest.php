<?php
declare(strict_types=1);

namespace Advent\Tests;

use Advent\Text;

final class TextTest extends \PHPUnit\Framework\TestCase
{
    public function testMatches(): void
    {
        $this->assertTrue(Text::matches('rudolf', 'Rudolph; Rudolf'));
        $this->assertTrue(Text::matches('Rudolph!', 'Rudolph'));
        $this->assertTrue(Text::matches('der Weihnachtsmann', 'Weihnachtsmann'));
        $this->assertTrue(Text::matches('weihnachtsman', 'Weihnachtsmann'));
        $this->assertTrue(Text::matches('Glühwein', 'Gluehwein'));
        $this->assertTrue(Text::matches('kevin allein zuhaus', 'Kevin allein zu Haus'));
        $this->assertFalse(Text::matches('25', '24'));
        $this->assertFalse(Text::matches('', '24'));
        $this->assertFalse(Text::matches('Hund', 'Hand'));
        $this->assertFalse(Text::matches('Baum', 'Weihnachtsbaum'));
    }
}
