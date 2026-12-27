<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\Services;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tygh\Addons\TravelCore\Services\CheckoutContact;
use Tygh\Addons\TravelCore\Tests\Support\BookingLines;

/**
 * The name the checkout offers for the contact, taken from the tourists the
 * guest typed a page earlier: the adult who leads the booking, never a child,
 * and nothing rather than half a guess.
 */
final class CheckoutContactTest extends TestCase
{
    private const array NOBODY = ['first' => '', 'last' => ''];

    /** @return array<string, mixed> */
    private static function adult(string $first, string $last, bool $holder = false): array
    {
        return ['first_name' => $first, 'last_name' => $last, 'type' => 'adult', 'room' => 1, 'is_holder' => $holder];
    }

    /** @return array<string, mixed> */
    private static function child(string $first, string $last, bool $holder = false): array
    {
        return ['type' => 'child'] + self::adult($first, $last, $holder);
    }

    /** Each provider's own way of saving the guests: a map by room and place, or a list without a holder. */
    public function testTheLeadGuestOfEachProvidersLine(): void
    {
        self::assertSame(['first' => 'Ion', 'last' => 'Popescu'], CheckoutContact::leadGuest(self::extra(BookingLines::novoton())));
        self::assertSame(['first' => 'Maria', 'last' => 'Ionescu'], CheckoutContact::leadGuest(self::extra(BookingLines::sphinx())));
        self::assertSame(['first' => 'Elena', 'last' => 'Rusu'], CheckoutContact::leadGuest(self::extra(BookingLines::eurosite())));
    }

    /**
     * @param array<string, mixed> $line
     * @return array<string, mixed>
     */
    private static function extra(array $line): array
    {
        self::assertIsArray($line['extra']);

        return $line['extra'];
    }

    public function testTheHolderComesBeforeTheFirstAdult(): void
    {
        $guests = [
            'room1_adult_1' => self::adult('Ana', 'Popescu'),
            'room1_adult_2' => self::adult('Ion', 'Popescu', holder: true),
        ];

        self::assertSame(['first' => 'Ion', 'last' => 'Popescu'], CheckoutContact::leadGuest(['guests_data' => json_encode($guests)]));
        self::assertSame(['first' => 'Ion', 'last' => 'Popescu'], CheckoutContact::leadGuest(['guests_data' => $guests]), 'saved as an array too');
    }

    /** A child cannot be the contact of a booking, wherever it stands in the list and whatever it is marked as. */
    public function testAChildIsNeverTheContact(): void
    {
        self::assertSame(['first' => 'Ana', 'last' => 'Popescu'], CheckoutContact::leadGuest(['guests_data' => [
            self::child('Mia', 'Popescu'),
            self::adult('Ana', 'Popescu'),
        ]]));
        self::assertSame(['first' => 'Ana', 'last' => 'Popescu'], CheckoutContact::leadGuest(['guests_data' => [
            'room1_child_1' => ['type' => 'Child'] + self::child('Mia', 'Popescu', holder: true),
            'room1_adult_1' => self::adult('Ana', 'Popescu'),
        ]]));
        self::assertSame(self::NOBODY, CheckoutContact::leadGuest(['guests_data' => [self::child('Mia', 'Popescu')]]));
    }

    public function testAnAdultWithoutANameIsSkipped(): void
    {
        self::assertSame(['first' => 'Ion', 'last' => 'Popescu'], CheckoutContact::leadGuest(['guests_data' => [
            'room1_adult_1' => self::adult(' ', '', holder: true),
            'room1_adult_2' => self::adult(' Ion ', 'Popescu'),
        ]]));
        self::assertSame(
            ['first' => '', 'last' => 'Popescu'],
            CheckoutContact::leadGuest(['guests_data' => [self::adult('', 'Popescu')]]),
            'one half of a name is still theirs',
        );
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function withoutGuests(): array
    {
        return [
            'no guests' => [[]],
            'an empty text' => [['guests_data' => '']],
            'an empty list' => [['guests_data' => []]],
            'an empty map as text' => [['guests_data' => '{}']],
            'text that is no JSON' => [['guests_data' => 'Popescu Ion']],
            'null' => [['guests_data' => null]],
        ];
    }

    /** @param array<string, mixed> $extra */
    #[DataProvider('withoutGuests')]
    public function testNobodyWithoutGuests(array $extra): void
    {
        self::assertSame(self::NOBODY, CheckoutContact::leadGuest($extra));
    }

    public function testTheCartsContactIsItsFirstBookingsLeadGuest(): void
    {
        self::assertSame(['first' => 'Elena', 'last' => 'Rusu'], CheckoutContact::ofCart([
            11 => BookingLines::product(),
            12 => BookingLines::balance(),
            44021 => BookingLines::eurosite(),
            3044526915 => BookingLines::novoton(),
        ]));
        self::assertSame(['first' => 'Ion', 'last' => 'Popescu'], CheckoutContact::ofCart([
            44021 => BookingLines::eurosite(['guests_data' => '']),
            3044526915 => BookingLines::novoton(),
        ]), 'a booking without its guests says nothing');
    }

    /** Guests are only looked for on a travel booking: what another add-on keeps on its line is not ours. */
    public function testOtherLinesNameNobody(): void
    {
        $other = BookingLines::product();
        $other['extra'] = ['guests_data' => [self::adult('Ion', 'Popescu')]];

        self::assertSame(self::NOBODY, CheckoutContact::ofCart([]));
        self::assertSame(self::NOBODY, CheckoutContact::ofCart([1 => BookingLines::product(), 2 => BookingLines::balance(), 3 => $other, 4 => 'broken']));
    }
}
