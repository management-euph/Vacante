<?php

declare(strict_types=1);

namespace Tygh\Addons\Eurosite\Tests\Unit\Services;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tygh\Addons\Eurosite\Services\BookingGuests;
use Tygh\Addons\TravelCore\Services\GuestDataNormalizer;
use Tygh\Addons\TravelCore\Services\GuestDataService;
use Tygh\Addons\TravelCore\Services\GuestPrefillBuilder;

/**
 * The guests of the booking being changed, in the next form's fields: the
 * date of birth as the form's mask takes it (DD/MM/YYYY), whichever supplier
 * the booking is of (Travel Core's GuestPrefillBuilder). A Eurosite line is
 * the one that keeps the date only as its supplier wants it (Y-m-d,
 * BookingGuests::parse()).
 */
final class BookingGuestPrefillTest extends TestCase
{
    /** What a guest typed, by the form's field names. */
    private const array TYPED = [
        'room1_adult_1' => ['title' => 'mrs', 'last_name' => 'Popescu', 'first_name' => 'Ana', 'dob' => '14/03/1988', 'type' => 'adult', 'room' => '1', 'is_holder' => '1'],
        'room1_child_1' => ['title' => 'girl', 'last_name' => 'Popescu', 'first_name' => 'Ioana', 'dob' => '05/06/2020', 'type' => 'child', 'age' => '7', 'room' => '1'],
        'room2_adult_1' => ['title' => 'mr', 'last_name' => 'Ionescu', 'first_name' => 'Ștefan', 'dob' => '01/12/1979', 'type' => 'adult', 'room' => '2'],
    ];

    /** @return array<string, array{string}> guests_data as each supplier's add_to_cart keeps it on the line */
    public static function lines(): array
    {
        $shared = GuestDataService::parseAndValidateGuests(self::TYPED, '2027-07-10');
        self::assertIsArray($shared);

        return [
            'Eurosite: the date as the supplier wants it' => [(string) json_encode(BookingGuests::parse(self::TYPED)['guests'], JSON_UNESCAPED_UNICODE)],
            'Sphinx: both forms of it' => [(string) json_encode($shared['guests_data'], JSON_UNESCAPED_UNICODE)],
            'Novoton: the same, normalized' => [(new GuestDataNormalizer())->toJson($shared['guests_data'])],
        ];
    }

    #[DataProvider('lines')]
    public function testEverySuppliersGuestsComeBackAsTheyWereTyped(string $stored): void
    {
        $prefill = GuestPrefillBuilder::build($stored);

        self::assertSame(array_keys(self::TYPED), array_keys($prefill), 'the form\'s own field names');
        foreach (self::TYPED as $field => $typed) {
            self::assertEquals(array_intersect_key($typed, array_flip(['title', 'last_name', 'first_name', 'dob'])), $prefill[$field]);
        }
    }

    /** @return array<string, array{array<string, string>, string}> the dates a stored guest has, the date in the form */
    public static function dates(): array
    {
        return [
            'as Eurosite keeps it' => [['dob' => '1988-03-14'], '14/03/1988'],
            'the day and the month alike' => [['dob' => '1988-05-04'], '04/05/1988'],
            'both forms: the form\'s own' => [['dob' => '14/03/1988', 'birthday' => '1988-03-14'], '14/03/1988'],
            'the birthday alone' => [['birthday' => '1988-03-14'], '14/03/1988'],
            'no date (the form did not ask an adult\'s)' => [['dob' => ''], ''],
            'something else is left for the guest to see' => [['dob' => '14.03.1988'], '14.03.1988'],
        ];
    }

    /** @param array<string, string> $stored */
    #[DataProvider('dates')]
    public function testTheDateOfBirthIsTheMasks(array $stored, string $inTheForm): void
    {
        $guest = $stored + ['type' => 'adult', 'room' => 1, 'last_name' => 'Popescu', 'first_name' => 'Ana'];

        $prefill = GuestPrefillBuilder::build([$guest]);

        self::assertSame(['room1_adult_1' => $inTheForm], array_map(static fn (array $row): string => $row['dob'], $prefill));
    }
}
