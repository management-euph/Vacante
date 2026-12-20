<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\Results;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\TravelCore\Results\RoomSet;

/**
 * An offer for several rooms at one price for the whole party (Sphinx,
 * Eurosite): its card's name and what puts two offers on one card.
 */
final class RoomSetTest extends TestCase
{
    public function testTheNameSaysEachRoomTypeOnceWithHowMany(): void
    {
        $line = static fn (string $name): array => ['name' => $name, 'adults' => 2, 'children' => 0];

        self::assertSame('Double Room + Family Room', RoomSet::name([$line('Double Room'), $line('Family Room')]));
        self::assertSame('2 × Double Room', RoomSet::name([$line('Double Room'), $line(' Double Room ')]));
        self::assertSame('2 × Double Room + Triple Room', RoomSet::name([$line('Double Room'), $line('Triple Room'), $line('Double Room')]));
        self::assertSame('Double Room', RoomSet::name([$line('Double Room'), $line('')]));
    }

    public function testTheSameRoomsForTheSameRoomsSearchedShareACard(): void
    {
        $a = [['name' => 'Double Room', 'adults' => 2, 'children' => 0], ['name' => 'Family Room', 'adults' => 2, 'children' => 1]];
        $b = [['name' => 'double room', 'adults' => 2, 'children' => 0], ['name' => 'FAMILY ROOM', 'adults' => 2, 'children' => 1]];

        self::assertSame(RoomSet::key($a), RoomSet::key($b));
        self::assertNotSame(RoomSet::key($a), RoomSet::key(array_reverse($a)), 'room 1 a double, room 2 a family room is not the other way round');
        self::assertStringStartsWith('set|', RoomSet::key($a));
    }
}
