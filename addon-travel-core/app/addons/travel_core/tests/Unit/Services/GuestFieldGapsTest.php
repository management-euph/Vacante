<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\Services;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\TravelCore\Services\GuestFieldGaps;

/**
 * The server's side of the "required" the guest row puts on the title and the
 * date of birth: the first guest a submission left short, by key.
 */
final class GuestFieldGapsTest extends TestCase
{
    public function testTheFirstGuestWithoutAValidTitleIsNamed(): void
    {
        self::assertNull(GuestFieldGaps::firstMissingTitle([
            'room1_adult_1' => ['title' => 'mr'],
            'room1_child_1' => ['title' => 'girl', 'type' => 'child'],
        ]));
        self::assertSame('room1_adult_2', GuestFieldGaps::firstMissingTitle([
            'room1_adult_1' => ['title' => 'ms'],
            'room1_adult_2' => [],
            'room1_child_1' => [],
        ]));
        self::assertSame('room1_child_1', GuestFieldGaps::firstMissingTitle([
            'room1_adult_1' => ['title' => 'mr'],
            'room1_child_1' => ['title' => 'mr'],
        ]), "an adult's code does not count for a child");
        self::assertNull(GuestFieldGaps::firstMissingTitle([]));
    }

    public function testTheFirstGuestAskedForADateOfBirthWithoutOneIsNamed(): void
    {
        $guests = [
            'room1_adult_1' => ['birthday' => '1985-05-12'],
            'room1_adult_2' => ['birthday' => ''],
            'room1_child_1' => ['type' => 'child', 'birthday' => ''],
        ];

        self::assertSame('room1_adult_2', GuestFieldGaps::firstMissingDob($guests, true, true));
        self::assertSame('room1_child_1', GuestFieldGaps::firstMissingDob($guests, false, true), 'adults not asked');
        self::assertSame('room1_adult_2', GuestFieldGaps::firstMissingDob($guests, true, false), 'children not asked');
        self::assertNull(GuestFieldGaps::firstMissingDob($guests, false, false));
        self::assertNull(GuestFieldGaps::firstMissingDob(['room1_adult_1' => ['birthday' => '1985-05-12']], true, true));
        // A provider's own parsed list (Eurosite): the type and the date ('dob') on the entry.
        self::assertSame('1', (string) GuestFieldGaps::firstMissingDob([
            ['type' => 'adult', 'dob' => '1985-05-12'],
            ['type' => 'child', 'dob' => ''],
        ], true, true));
    }

    /** The customer hears about the title first, as the row asks it first; then the date of birth. */
    public function testTheMessageNamesTheFirstGapInTheRowsOrder(): void
    {
        $noTitleNoDob = ['room1_adult_1' => ['birthday' => '']];

        self::assertSame('travel_core.guest_title_missing', GuestFieldGaps::messageKey($noTitleNoDob, true, true, true));
        self::assertSame('travel_core.guest_birth_date_missing', GuestFieldGaps::messageKey($noTitleNoDob, false, true, true), 'no title asked');
        self::assertNull(GuestFieldGaps::messageKey($noTitleNoDob, false, false, true), 'only a child would need one');
        self::assertNull(GuestFieldGaps::messageKey(['room1_adult_1' => ['title' => 'mr', 'birthday' => '1985-05-12']], true, true, true));

        /** @var array<string, array<string, string>> $keys */
        $keys = require dirname(__DIR__, 3) . '/lang_keys.php';
        self::assertArrayHasKey('travel_core.guest_title_missing', $keys, 'seeded, so the customer reads words, not a key');
        self::assertArrayHasKey('travel_core.guest_birth_date_missing', $keys);
    }
}
