<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\Services;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\TravelCore\Services\AdultAge;

/**
 * An adult must be at least 18 on the check-in date, for every provider; a
 * younger traveller is booked as a child, with their age.
 */
final class AdultAgeTest extends TestCase
{
    private const string CHECK_IN = '2027-07-10';

    public function testTheMinimumIsOneYearPastTheOldestChild(): void
    {
        self::assertSame(18, AdultAge::MINIMUM);
    }

    public function testAnAdultUnder18AtCheckInIsNamed(): void
    {
        self::assertSame('room1_adult_2', AdultAge::firstUnderage([
            'room1_adult_1' => ['type' => 'adult', 'birthday' => '1985-05-12'],
            'room1_adult_2' => ['type' => 'adult', 'birthday' => '2009-07-11'],
        ], self::CHECK_IN), '17 until the day after check-in');
    }

    public function testEighteenOnTheCheckInDayIsAnAdult(): void
    {
        self::assertNull(AdultAge::firstUnderage([
            'room1_adult_1' => ['type' => 'adult', 'birthday' => '2009-07-10'],
        ], self::CHECK_IN));
    }

    public function testChildrenAndAdultsWithoutADateOfBirthAreNotJudged(): void
    {
        self::assertNull(AdultAge::firstUnderage([
            'room1_adult_1' => ['type' => 'adult', 'birthday' => ''],
            'room1_adult_2' => ['type' => 'adult'],
            'room1_child_1' => ['type' => 'child', 'birthday' => '2020-05-06'],
        ], self::CHECK_IN));
    }

    /** Eurosite parses its own guests: a list, the date kept as 'dob' (Y-m-d). */
    public function testAProvidersOwnListIsJudgedByItsDob(): void
    {
        self::assertSame(1, AdultAge::firstUnderage([
            ['type' => 'adult', 'dob' => '1985-05-12'],
            ['type' => 'adult', 'dob' => '2012-01-01'],
            ['type' => 'child', 'dob' => '2015-01-01'],
        ], self::CHECK_IN));
    }

    public function testWithoutACheckInDateNobodyIsJudged(): void
    {
        $minor = ['room1_adult_1' => ['type' => 'adult', 'birthday' => '2015-01-01']];

        self::assertNull(AdultAge::firstUnderage($minor, ''));
        self::assertNull(AdultAge::firstUnderage($minor, '10/07/2027'));
        self::assertSame('room1_adult_1', AdultAge::firstUnderage($minor, '2027-07-10 00:00:00'), 'a time after the date is ignored');
    }

    public function testADateThatIsNotOneIsNotJudged(): void
    {
        self::assertNull(AdultAge::firstUnderage([
            'room1_adult_1' => ['type' => 'adult', 'birthday' => '2015-02-30'],
            'room1_adult_2' => ['type' => 'adult', 'birthday' => '2028-01-01'],
        ], self::CHECK_IN), 'an impossible date, and one after check-in');
    }
}
