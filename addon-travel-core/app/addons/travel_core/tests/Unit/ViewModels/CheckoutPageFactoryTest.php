<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\ViewModels;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tygh\Addons\TravelCore\Services\DepositCartLine;
use Tygh\Addons\TravelCore\Services\DepositPlan;
use Tygh\Addons\TravelCore\Tests\Support\BookingLines;
use Tygh\Addons\TravelCore\ViewModels\CheckoutPageFactory;

/**
 * What the checkout page says around the store's own form: the ways back
 * behind the two done steps, the contact's name, and what "1 Product(s)" in
 * the order summary really is. A cart of several lines keeps the store's own
 * words, as one way back or one stay would speak of only one of them.
 */
final class CheckoutPageFactoryTest extends TestCase
{
    /** @return array<string, array{array<string, mixed>, string, array{kind: string, nights: int, deposit: bool}}> */
    public static function bookings(): array
    {
        return [
            'novoton, a hotel' => [
                BookingLines::novoton(),
                'novoton_booking.edit_booking?booking_id=57&cart_id=3044526915',
                ['kind' => 'hotel', 'nights' => 7, 'deposit' => false],
            ],
            'sphinx, a hotel' => [
                BookingLines::sphinx(),
                'sphinx_booking.edit_booking?booking_id=912&cart_id=3044526915',
                ['kind' => 'hotel', 'nights' => 7, 'deposit' => false],
            ],
            'sphinx, a package' => [
                BookingLines::sphinxPackage(),
                'sphinx_booking.edit_booking?booking_id=913&cart_id=3044526915',
                ['kind' => 'package', 'nights' => 7, 'deposit' => false],
            ],
            'sphinx, a circuit' => [
                BookingLines::sphinxCircuit(),
                'sphinx_booking.edit_booking?booking_id=914&cart_id=3044526915',
                ['kind' => 'circuit', 'nights' => 7, 'deposit' => false],
            ],
            'eurosite, a hotel: it has no page to edit the guests on' => [
                BookingLines::eurosite(),
                '',
                ['kind' => 'hotel', 'nights' => 5, 'deposit' => false],
            ],
        ];
    }

    /**
     * @param array<string, mixed> $line
     * @param array{kind: string, nights: int, deposit: bool} $stay
     */
    #[DataProvider('bookings')]
    public function testACartOfOneBookingHasItsStepsAndItsStay(array $line, string $detailsUrl, array $stay): void
    {
        $page = CheckoutPageFactory::build([3044526915 => $line]);

        self::assertSame(['offer_url', 'details_url', 'contact', 'stay'], array_keys($page));
        self::assertSame('travel_change.start?cart_id=3044526915', $page['offer_url'], 'back to the offer opens a change of this very line');
        self::assertSame($detailsUrl, $page['details_url']);
        self::assertSame($stay, $page['stay']);
    }

    public function testTheContactIsTheBookingsLeadGuest(): void
    {
        self::assertSame(['first' => 'Ion', 'last' => 'Popescu'], CheckoutPageFactory::build([3044526915 => BookingLines::novoton()])['contact'] ?? null);
        self::assertSame(
            ['first' => '', 'last' => ''],
            CheckoutPageFactory::build([3044526915 => BookingLines::novoton(['guests_data' => ''])])['contact'] ?? null,
        );
    }

    /** "Pay a deposit": the amount beside the words is not the stay's price, so they say so. */
    public function testADepositIsSaid(): void
    {
        $plan = DepositPlan::fromSaved(['ratio' => 0.3, 'balance_due' => '2027-06-10']);
        self::assertNotNull($plan);

        $page = CheckoutPageFactory::build([3044526915 => DepositCartLine::apply(BookingLines::novoton(), $plan)]);

        self::assertSame(['kind' => 'hotel', 'nights' => 7, 'deposit' => true], $page['stay'] ?? null);
    }

    /** @return array<string, array{array<array-key, mixed>}> */
    public static function cartsWithoutABooking(): array
    {
        return [
            'an empty cart' => [[]],
            'an ordinary product' => [[11 => BookingLines::product()]],
            'the rest of a deposit, paid later' => [[12 => BookingLines::balance()]],
            'a broken line' => [[13 => null]],
        ];
    }

    /** @param array<array-key, mixed> $cart */
    #[DataProvider('cartsWithoutABooking')]
    public function testACartWithoutABookingIsTheStoresOwnPage(array $cart): void
    {
        self::assertSame([], CheckoutPageFactory::build($cart));
    }

    /** @return array<string, array{array<array-key, mixed>}> */
    public static function cartsOfSeveralLines(): array
    {
        return [
            'two bookings' => [[3044526915 => BookingLines::novoton(), 44021 => BookingLines::eurosite()]],
            'a booking and a product' => [[3044526915 => BookingLines::novoton(), 11 => BookingLines::product()]],
            'a booking and the rest of another\'s deposit' => [[12 => BookingLines::balance(), 3044526915 => BookingLines::novoton()]],
        ];
    }

    /** @param array<array-key, mixed> $cart */
    #[DataProvider('cartsOfSeveralLines')]
    public function testSeveralLinesKeepTheStoresWordsAndTheStepsLeadNowhere(array $cart): void
    {
        self::assertSame(
            ['offer_url' => '', 'details_url' => '', 'contact' => ['first' => 'Ion', 'last' => 'Popescu'], 'stay' => null],
            CheckoutPageFactory::build($cart),
        );
    }

    /** Without its nights the summary keeps "1 Product(s)"; the steps still lead back. */
    public function testABookingWithoutItsNightsIsNotNamed(): void
    {
        foreach ([0, '', null] as $nights) {
            $page = CheckoutPageFactory::build([3044526915 => BookingLines::novoton(['nights' => $nights])]);

            self::assertNull($page['stay'] ?? null);
            self::assertSame('travel_change.start?cart_id=3044526915', $page['offer_url'] ?? null);
        }
        self::assertSame(
            7,
            CheckoutPageFactory::build([3044526915 => BookingLines::novoton(['nights' => '7'])])['stay']['nights'] ?? null,
            'a number, however it was saved',
        );
    }

    /** No product page to choose again on: the first step is done, and no link. */
    public function testABookingWithoutAProductHasNoWayBackToTheOffer(): void
    {
        $page = CheckoutPageFactory::build([3044526915 => BookingLines::novoton([], ['product_id' => 0])]);

        self::assertSame('', $page['offer_url'] ?? null);
        self::assertSame('novoton_booking.edit_booking?booking_id=57&cart_id=3044526915', $page['details_url'] ?? null);
    }
}
