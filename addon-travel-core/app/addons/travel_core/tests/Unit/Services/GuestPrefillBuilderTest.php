<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\Services;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tygh\Addons\TravelCore\Services\GuestPrefillBuilder;

/**
 * Behavior tests for the shared edit-mode prefill builder both providers'
 * edit_booking controllers use: stored guests_data in any shape becomes the
 * guest_prefill map keyed like the shared guest-card input names.
 */
final class GuestPrefillBuilderTest extends TestCase
{
    public function testKeyedGuestsDataProjectsDirectly(): void
    {
        $prefill = GuestPrefillBuilder::build([
            'room1_adult_1' => ['last_name' => 'Popescu', 'first_name' => 'Ion', 'dob' => '27/05/1990'],
            'room1_child_1' => ['last_name' => 'Popescu', 'first_name' => 'Ana'],
        ]);

        self::assertSame(
            ['last_name' => 'Popescu', 'first_name' => 'Ion', 'dob' => '27/05/1990', 'title' => ''],
            $prefill['room1_adult_1'],
        );
        self::assertSame('', $prefill['room1_child_1']['dob'], 'missing dob resolves to empty string');
    }

    /**
     * The title select comes back filled in on the edit page: the stored code,
     * or, for a booking made before titles, the one its stored gender reads
     * back as (Sphinx m/f, Eurosite B/F; Eurosite's C for a child says no sex).
     */
    public function testTheTitleComesBackAsItsCodeOrFromAnOlderGender(): void
    {
        $prefill = GuestPrefillBuilder::build([
            'room1_adult_1' => ['last_name' => 'Pop', 'first_name' => 'Ana', 'title' => 'mrs', 'gender' => 'f'],
            'room1_adult_2' => ['last_name' => 'Pop', 'first_name' => 'Ion', 'gender' => 'm'],
            'room2_adult_1' => ['last_name' => 'Rus', 'first_name' => 'Eva', 'gender' => 'F'],
            'room2_adult_2' => ['last_name' => 'Rus', 'first_name' => 'Dan', 'gender' => 'B'],
            'room1_child_1' => ['last_name' => 'Pop', 'first_name' => 'Mia', 'type' => 'child', 'gender' => 'f'],
            'room2_child_1' => ['last_name' => 'Rus', 'first_name' => 'Ola', 'type' => 'child', 'gender' => 'C'],
            'room1_child_2' => ['last_name' => 'Pop', 'first_name' => 'Tom', 'type' => 'child', 'title' => 'mr'],
        ]);

        self::assertSame('mrs', $prefill['room1_adult_1']['title'], 'the stored code wins');
        self::assertSame('mr', $prefill['room1_adult_2']['title'], 'Sphinx m');
        self::assertSame('ms', $prefill['room2_adult_1']['title'], 'Eurosite F reads as the neutral Ms');
        self::assertSame('mr', $prefill['room2_adult_2']['title'], 'Eurosite B');
        self::assertSame('girl', $prefill['room1_child_1']['title'], 'a child\'s f');
        self::assertSame('', $prefill['room2_child_1']['title'], 'Eurosite C says no sex');
        self::assertSame('', $prefill['room1_child_2']['title'], 'an adult code is not a child\'s');
    }

    public function testIndexedRowsGetRoomTypeCounterKeys(): void
    {
        // The sphinx shape: a row list with type/room fields (no keys).
        $prefill = GuestPrefillBuilder::build([
            ['last_name' => 'Ionescu', 'first_name' => 'Maria', 'type' => 'adult', 'room' => 1],
            ['last_name' => 'Ionescu', 'first_name' => 'Dan', 'type' => 'adult', 'room' => 1],
            ['last_name' => 'Ionescu', 'first_name' => 'Vlad', 'type' => 'child', 'room' => 2, 'age' => 8],
        ]);

        self::assertArrayHasKey('room1_adult_1', $prefill);
        self::assertArrayHasKey('room1_adult_2', $prefill);
        self::assertArrayHasKey('room2_child_1', $prefill);
        self::assertSame('Dan', $prefill['room1_adult_2']['first_name']);
    }

    public function testJsonStringInputDecodesLikeTheStoredColumn(): void
    {
        $json = (string) json_encode([
            'room1_adult_1' => ['last_name' => 'Georgescu', 'first_name' => 'Elena'],
        ]);

        $prefill = GuestPrefillBuilder::build($json);

        self::assertSame('Georgescu', $prefill['room1_adult_1']['last_name']);
    }

    public function testBirthdayConvertsToDobMaskFormatWhenDobIsMissing(): void
    {
        $prefill = GuestPrefillBuilder::build([
            'room1_child_1' => ['last_name' => 'Popa', 'first_name' => 'Ioana', 'birthday' => '2020-05-27'],
            'room1_child_2' => ['last_name' => 'Popa', 'first_name' => 'Radu', 'dob' => '01/02/2019', 'birthday' => '2019-02-01'],
        ]);

        self::assertSame('27/05/2020', $prefill['room1_child_1']['dob'], 'YYYY-MM-DD birthday becomes DD/MM/YYYY');
        self::assertSame('01/02/2019', $prefill['room1_child_2']['dob'], 'an explicit dob wins over birthday');
    }

    /**
     * Eurosite keeps each date of birth as its API wants it. The booking
     * forms read DD/MM/YYYY alone, so a guest whose saved date came out
     * another way would have to type a date they already gave.
     */
    public function testADobKeptYearFirstComesOutAsTheFormTakesIt(): void
    {
        $prefill = GuestPrefillBuilder::build([
            ['room' => 1, 'type' => 'adult', 'last_name' => 'Rusu', 'first_name' => 'Elena', 'dob' => '1985-03-14', 'gender' => 'F', 'title' => 'mrs'],
            ['room' => 1, 'type' => 'child', 'last_name' => 'Rusu', 'first_name' => 'Teo', 'dob' => '2023-01-02', 'gender' => 'C', 'title' => 'boy'],
        ]);

        self::assertSame(['14/03/1985', '02/01/2023'], array_column($prefill, 'dob'));
    }

    /** A date that is not a whole year-first one is nobody's to rewrite: the guest sees what was saved. */
    public function testAnyOtherDobStaysAsItWasSaved(): void
    {
        foreach (['14/03/1985', '14.03.1985', '14/03/', '1985-3-14', '1985-03-14 00:00:00', 'x1985-03-14', ''] as $saved) {
            $prefill = GuestPrefillBuilder::build(['room1_adult_1' => ['last_name' => 'Rusu', 'first_name' => 'Elena', 'dob' => $saved]]);

            self::assertSame($saved, $prefill['room1_adult_1']['dob']);
        }
    }

    // ── The same guests, for another search ────────────────────────────

    /**
     * Which guest each field of the new form gets, by first name.
     *
     * @param array<string, array{string, string}> $booked field => [first name, date of birth]
     * @param list<array<string, mixed>> $rooms
     * @return array<string, string>
     */
    private static function filled(array $booked, array $rooms, string $checkIn = '2027-07-10'): array
    {
        $prefill = array_map(
            static fn (array $guest): array => ['last_name' => 'Pop', 'first_name' => $guest[0], 'dob' => $guest[1], 'title' => ''],
            $booked,
        );
        $new = GuestPrefillBuilder::forRooms($prefill, $rooms, $checkIn);
        foreach ($new as $guest) {
            self::assertContains($guest, $prefill, 'a guest moves with their own name and date of birth');
        }

        return array_column(array_map(static fn (string $field, array $guest): array => [$field, $guest['first_name']], array_keys($new), $new), 1, 0);
    }

    /**
     * Booked for 10 July 2027: Ion and Ana, with Mia (7) and Dan (12) in one
     * room, unless the case says otherwise.
     *
     * @return array<string, array{array<string, array{string, string}>, list<array<string, mixed>>, string, array<string, string>}>
     */
    public static function newSearches(): array
    {
        $adults = ['room1_adult_1' => ['Ion', ''], 'room1_adult_2' => ['Ana', '']];
        $names = ['room1_adult_1' => 'Ion', 'room1_adult_2' => 'Ana'];
        $mia = ['Mia', '14/03/2020'];
        $dan = ['Dan', '02/05/2015'];
        $family = $adults + ['room1_child_1' => $mia, 'room1_child_2' => $dan];
        $day = '2027-07-10';

        return [
            'the same guests' => [$family, [['childrenAges' => [7, 12]]], $day, $names + ['room1_child_1' => 'Mia', 'room1_child_2' => 'Dan']],
            'the ages the other way round' => [$family, [['childrenAges' => [12, 7]]], $day, $names + ['room1_child_1' => 'Dan', 'room1_child_2' => 'Mia']],
            'only the one of 12' => [$family, [['childrenAges' => [12]]], $day, $names + ['room1_child_1' => 'Dan']],
            'no children' => [$family, [['childrenAges' => []]], $day, $names],
            'no rooms' => [$family, [], $day, $names],
            'a child nobody booked' => [$family, [['childrenAges' => [3, 7]]], $day, $names + ['room1_child_2' => 'Mia']],
            'ages as a text' => [$family, [['children_ages' => '12,7']], $day, $names + ['room1_child_1' => 'Dan', 'room1_child_2' => 'Mia']],
            'the two rooms swapped' => [
                $adults + ['room1_child_1' => $mia, 'room2_adult_1' => ['Eva', ''], 'room2_child_1' => $dan],
                [['childrenAges' => [12]], ['childrenAges' => [7]]],
                $day,
                $names + ['room2_adult_1' => 'Eva', 'room1_child_1' => 'Dan', 'room2_child_1' => 'Mia'],
            ],
            'the day before a birthday' => [$family, [['childrenAges' => [7]]], '2028-03-13', $names + ['room1_child_1' => 'Mia']],
            'a birthday between the stays, searched at the old age' => [$family, [['childrenAges' => [7]]], '2028-03-14', $names + ['room1_child_1' => 'Mia']],
            'a birthday between the stays, searched at the new one' => [$family, [['childrenAges' => [8]]], '2028-03-14', $names + ['room1_child_1' => 'Mia']],
            'an earlier stay, before the birthday' => [$family, [['childrenAges' => [7]]], '2027-03-01', $names + ['room1_child_1' => 'Mia']],
            'two years off is another child' => [$family, [['childrenAges' => [9]]], $day, $names],
            'of a sister of 7 and a brother of 8, the one of 8' => [
                $adults + ['room1_child_1' => $mia, 'room1_child_2' => ['Teo', '20/01/2019']],
                [['childrenAges' => [8]]],
                $day,
                $names + ['room1_child_1' => 'Teo'],
            ],
            'an exact age counts before a year off, in whichever field' => [
                $adults + ['room1_child_1' => $mia],
                [['childrenAges' => [8]], ['childrenAges' => [7]]],
                $day,
                $names + ['room2_child_1' => 'Mia'],
            ],
            'twins keep their places' => [
                $adults + ['room1_child_1' => $mia, 'room1_child_2' => ['Ema', '14/03/2020']],
                [['childrenAges' => [7, 7]]],
                $day,
                $names + ['room1_child_1' => 'Mia', 'room1_child_2' => 'Ema'],
            ],
            'of twins, the one who had the place' => [
                $adults + ['room1_child_1' => $mia, 'room2_child_1' => ['Ema', '14/03/2020']],
                [['childrenAges' => []], ['childrenAges' => [7]]],
                $day,
                $names + ['room2_child_1' => 'Ema'],
            ],
            'a baby of a few months' => [$adults + ['room1_child_1' => ['Ada', '01/02/2027']], [['childrenAges' => [0]]], $day, $names + ['room1_child_1' => 'Ada']],
            'a child not born yet by then' => [$adults + ['room1_child_1' => ['Ada', '01/02/2027']], [['childrenAges' => [0]]], '2027-01-05', $names],
            'a child without a date of birth' => [$adults + ['room1_child_1' => ['Mia', '']], [['childrenAges' => [7]]], $day, $names],
            'a date nobody can read' => [$adults + ['room1_child_1' => ['Mia', '14.03.2020']], [['childrenAges' => [7]]], $day, $names],
            'a new day nobody can read' => [$family, [['childrenAges' => [7, 12]]], '', $names],
        ];
    }

    /**
     * A child's price is their age's: one filled in where another age was
     * searched would be booked, and priced, as somebody else.
     *
     * @param array<string, array{string, string}> $booked
     * @param list<array<string, mixed>> $rooms
     * @param array<string, string> $expected
     */
    #[DataProvider('newSearches')]
    public function testEachChildGoesWhereTheirAgeWasSearched(array $booked, array $rooms, string $checkIn, array $expected): void
    {
        $filled = self::filled($booked, $rooms, $checkIn);
        ksort($filled);
        ksort($expected);

        self::assertSame($expected, $filled);
    }

    /** Where the form asks no date of birth (a switch of the add-on), the age booked says who fits. */
    public function testAChildWithoutADateOfBirthGoesByTheAgeBooked(): void
    {
        $guests = [
            'room1_adult_1' => ['last_name' => 'Pop', 'first_name' => 'Ana', 'type' => 'adult', 'age' => 30],
            'room1_child_1' => ['last_name' => 'Pop', 'first_name' => 'Mia', 'type' => 'child', 'age' => '7'],
            'room1_child_2' => ['last_name' => 'Pop', 'first_name' => 'Teo', 'type' => 'child', 'age' => 11, 'declared_age' => 12],
            'room1_child_3' => ['last_name' => 'Pop', 'first_name' => 'Ada', 'type' => 'child', 'age' => 3, 'dob' => '14.03.2024'],
        ];
        $ages = GuestPrefillBuilder::bookedAges($guests);
        self::assertSame(['room1_child_1' => 7, 'room1_child_2' => 12, 'room1_child_3' => 3], $ages);

        $filled = GuestPrefillBuilder::forRooms(GuestPrefillBuilder::build($guests), [['childrenAges' => [12, 3]], ['childrenAges' => [7]]], '2027-07-10', $ages);

        self::assertEquals(
            ['room1_adult_1' => 'Ana', 'room1_child_1' => 'Teo', 'room2_child_1' => 'Mia'],
            array_map(static fn (array $guest): string => $guest['first_name'], $filled),
            'a date nobody can read is not an age',
        );
        self::assertSame([], GuestPrefillBuilder::bookedAges(''));
    }

    public function testGarbageInputYieldsAnEmptyMap(): void
    {
        self::assertSame([], GuestPrefillBuilder::build('not json'));
        self::assertSame([], GuestPrefillBuilder::build(''));
        self::assertSame([], GuestPrefillBuilder::build([]));
    }
}
