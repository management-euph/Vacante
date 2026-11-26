<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\Services;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\TravelCore\Services\GuestTitle;

/**
 * A guest's title: the code no language owns (mr, mrs, ms, miss; a child's
 * boy, girl), the sex a supplier gets from it, and the select's options in
 * each language — Romanian's one "Dna." for three codes included.
 */
final class GuestTitleTest extends TestCase
{
    /** The seeded labels, as CS-Cart's __() answers them; a missing key comes back as "_key". */
    private static function speaking(string $lang): \Closure
    {
        /** @var array<string, array<string, string>> $keys */
        $keys = require dirname(__DIR__, 3) . '/lang_keys.php';

        return static fn (string $key): string => $keys[$key][$lang] ?? '_' . $key;
    }

    public function testEachTypeHasItsOwnCodesInOfferOrder(): void
    {
        self::assertSame(['mr', 'mrs', 'ms', 'miss'], GuestTitle::codes('adult'));
        self::assertSame(['mr', 'mrs', 'ms', 'miss'], GuestTitle::codes(''), 'anything but child is an adult');
        self::assertSame(['boy', 'girl'], GuestTitle::codes('child'));
    }

    public function testOnlyACodeOfTheGuestsTypeIsKept(): void
    {
        self::assertSame('mrs', GuestTitle::normalize(' MRS ', 'adult'), 'case and spaces do not matter');
        self::assertSame('', GuestTitle::normalize('boy', 'adult'), "a child's code is not an adult's");
        self::assertSame('', GuestTitle::normalize('mr', 'child'), "an adult's code is not a child's");
        self::assertSame('girl', GuestTitle::normalize('girl', 'child'));
        self::assertSame('', GuestTitle::normalize('Dna.', 'adult'), 'a label is not a code');
        self::assertSame('', GuestTitle::normalize(['mr'], 'adult'));
        self::assertSame('', GuestTitle::normalize(null, 'adult'));
    }

    public function testEachCodeSaysASex(): void
    {
        self::assertSame('m', GuestTitle::gender('mr'));
        self::assertSame('f', GuestTitle::gender('mrs'));
        self::assertSame('f', GuestTitle::gender('ms'));
        self::assertSame('f', GuestTitle::gender('miss'));
        self::assertSame('m', GuestTitle::gender('boy'));
        self::assertSame('f', GuestTitle::gender('girl'));
        self::assertSame('', GuestTitle::gender(''));
        self::assertSame('', GuestTitle::gender('x'));
    }

    /** Bookings stored before titles: Sphinx m/f, Eurosite B/F, and C for every child (no sex). */
    public function testAnOlderGenderReadsBackAsATitle(): void
    {
        self::assertSame('mr', GuestTitle::fromGender('m', 'adult'));
        self::assertSame('ms', GuestTitle::fromGender('f', 'adult'), 'the neutral female title');
        self::assertSame('mr', GuestTitle::fromGender('B', 'adult'));
        self::assertSame('ms', GuestTitle::fromGender('F', 'adult'));
        self::assertSame('boy', GuestTitle::fromGender('M', 'child'));
        self::assertSame('girl', GuestTitle::fromGender('f', 'child'));
        self::assertSame('', GuestTitle::fromGender('C', 'child'));
        self::assertSame('', GuestTitle::fromGender('', 'adult'));
    }

    public function testRomanianOffersOneDnaForTheThreeFemaleTitles(): void
    {
        self::assertSame(['mr' => 'Dl.', 'ms' => 'Dna.'], GuestTitle::options('adult', '', self::speaking('ro')));
        self::assertSame(['boy' => 'Băiat', 'girl' => 'Fată'], GuestTitle::options('child', '', self::speaking('ro')));
    }

    /** Editing an English booking in Romanian keeps a Mrs a Mrs: the shared option carries the guest's code. */
    public function testRomanianDnaKeepsTheCodeTheGuestAlreadyHas(): void
    {
        self::assertSame(['mr' => 'Dl.', 'mrs' => 'Dna.'], GuestTitle::options('adult', 'mrs', self::speaking('ro')));
        self::assertSame(['mr' => 'Dl.', 'miss' => 'Dna.'], GuestTitle::options('adult', 'miss', self::speaking('ro')));
        self::assertSame(['mr' => 'Dl.', 'ms' => 'Dna.'], GuestTitle::options('adult', 'mr', self::speaking('ro')));
    }

    public function testEnglishOffersEveryTitle(): void
    {
        self::assertSame(
            ['mr' => 'Mr', 'mrs' => 'Mrs', 'ms' => 'Ms', 'miss' => 'Miss'],
            GuestTitle::options('adult', '', self::speaking('en')),
        );
        self::assertSame(['boy' => 'Master', 'girl' => 'Miss'], GuestTitle::options('child', 'girl', self::speaking('en')));
    }

    /** A language that has none of the labels yet (an unseeded store) reads English, never "_travel_core…". */
    public function testUnseededLabelsFallBackToEnglish(): void
    {
        $unseeded = static fn (string $key): string => '_' . $key;

        self::assertSame(['mr' => 'Mr', 'mrs' => 'Mrs', 'ms' => 'Ms', 'miss' => 'Miss'], GuestTitle::options('adult', '', $unseeded));
        self::assertSame('Master', GuestTitle::label('boy', $unseeded));
        self::assertSame('Mrs', GuestTitle::label('mrs', static fn (string $key): string => ''));
        self::assertSame('', GuestTitle::label('x', $unseeded), 'no code, no label');
        self::assertSame('Dna.', GuestTitle::label('miss', self::speaking('ro')));
    }

    public function testAGuestsTypeComesFromItsKeyItsTypeOrItsCard(): void
    {
        self::assertSame('child', GuestTitle::typeOf('room1_child_2', []));
        self::assertSame('child', GuestTitle::typeOf(0, ['type' => 'Child']));
        self::assertSame('child', GuestTitle::typeOf('', ['is_child' => true]));
        self::assertSame('adult', GuestTitle::typeOf('room1_adult_1', ['type' => 'adult']));
        self::assertSame('adult', GuestTitle::typeOf(3, []));
    }

    public function testAStoredGuestsCodeIsItsTitleElseItsOlderGender(): void
    {
        self::assertSame('miss', GuestTitle::ofGuest(['title' => 'miss', 'gender' => 'f']));
        self::assertSame('mr', GuestTitle::ofGuest(['gender' => 'm']));
        self::assertSame('girl', GuestTitle::ofGuest(['gender' => 'f'], 'room1_child_1'));
        self::assertSame('', GuestTitle::ofGuest(['title' => 'girl'], 'room1_adult_1'), "a child's code on an adult reads as none");
        self::assertSame('', GuestTitle::ofGuest([]));
    }
}
