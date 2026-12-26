<?php

declare(strict_types=1);

namespace Tygh\Addons\SphinxHolidays\Tests\Unit\Booking;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use Tygh\Addons\SphinxHolidays\Tests\Support\Storefront;

/**
 * What the booking pages show: the product's name in the summary (the
 * supplier's stays in the form and the record), and, while a booking is being
 * changed, its guests already filled in.
 */
#[CoversNothing]
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class BookingFormsTest extends TestCase
{
    private const array TRIP = ['adults' => '2', 'children' => '0', 'children_ages' => '', 'rooms' => '1', 'departure_id' => '111'];

    private Storefront $store;

    #[\Override]
    protected function setUp(): void
    {
        $this->store = Storefront::open();
        $this->store->offers = [
            Storefront::ADMIRAL => [Storefront::offer('Double Room', 'ALL INCLUSIVE', 543.0)],
            Storefront::PORTO_BELLO => [Storefront::offer('Double Room', 'ALL INCLUSIVE', 1400.0)],
        ];
        $this->store->packages['pkg'] = Storefront::package(Storefront::ADMIRAL, 'flight', ['2027-07-10', '2027-07-17'], [['name' => 'Double Room', 'adults' => 2, 'children_ages' => []]], 1200.0);
    }

    /** @return array<string, array<string, string>> */
    private static function couple(): array
    {
        return Storefront::guests(1, ['mrs', 'Popescu', 'Ana', '14/03/1988'], ['mr', 'Ionescu', 'Mihai', '02/11/1985']);
    }

    /** @return array<string, mixed> the hotel's one option */
    private function room(string $hotel): array
    {
        return Storefront::option($this->store->results($hotel, Storefront::stay('2027-07-10', '2027-07-17', [2])), 'Double Room', 'All Inclusive');
    }

    /** Opens one of the three new-booking forms. */
    private function open(string $form): void
    {
        match ($form) {
            'booking_form' => $this->store->get($form, Storefront::query($this->room(Storefront::ADMIRAL)['book_url'])),
            'package_booking_form' => $this->store->get($form, ['offer_id' => 'pkg', 'departure_date' => '2027-07-10'] + self::TRIP),
            default => $this->store->get($form, ['circuit_id' => (string) Storefront::CIRCUIT, 'departure_date' => '2027-06-20'] + self::TRIP),
        };
    }

    /** @return array<string, array{string, string, string, string}> the form, the name shown, where the supplier's is, what it is */
    public static function forms(): array
    {
        return [
            'a hotel' => ['booking_form', 'Admiral Hotel', 'sphinx_booking_data.hotel_name', 'ADMIRAL'],
            'a package, by its hotel' => ['package_booking_form', 'Admiral Hotel', 'sphinx_package_booking.hotel_name', 'ADMIRAL'],
            'a circuit' => ['circuit_booking_form', 'Capadocia și Antalya, 8 zile', 'sphinx_circuit_booking.title', 'CAPPADOCIA & ANTALYA 8 DAYS'],
        ];
    }

    #[DataProvider('forms')]
    public function testTheSummaryHasTheProductsName(string $form, string $shown, string $path, string $supplier): void
    {
        $this->open($form);

        self::assertSame($shown, $this->store->page['travel_booking_sidebar']['name']);
        [$data, $key] = explode('.', $path);
        self::assertSame($supplier, $this->store->page[$data][$key]);
        self::assertSame([], $this->store->page['guest_prefill'], 'nobody\'s booking is being changed');
    }

    public function testTheNameIsTextNotMarkup(): void
    {
        $this->store->get('booking_form', Storefront::query($this->room(Storefront::PORTO_BELLO)['book_url']));

        self::assertSame('Porto Bello Hotel Resort & Spa', $this->store->page['travel_booking_sidebar']['name']);
    }

    /** The line, the record and what Sphinx is sent keep the supplier's name. */
    public function testTheBookingKeepsTheSuppliersName(): void
    {
        $this->store->book($this->room(Storefront::ADMIRAL), self::couple());

        self::assertSame('ADMIRAL', $this->store->line(345)[1]['extra']['hotel_name']);
        self::assertSame(['ADMIRAL'], array_column($this->store->bookings, 'hotel_name'));
    }

    /** @param string $form the form that comes next, whatever was booked */
    #[DataProvider('forms')]
    public function testAChangedBookingsGuestsAreFilledIn(string $form): void
    {
        $this->store->book($this->room(Storefront::PORTO_BELLO), self::couple());
        $this->store->change($this->store->line(346)[0]);

        $this->open($form);

        self::assertSame([
            'room1_adult_1' => ['last_name' => 'Popescu', 'first_name' => 'Ana', 'dob' => '14/03/1988', 'title' => 'mrs'],
            'room1_adult_2' => ['last_name' => 'Ionescu', 'first_name' => 'Mihai', 'dob' => '02/11/1985', 'title' => 'mr'],
        ], $this->store->page['guest_prefill']);
        self::assertArrayNotHasKey('is_edit_mode', $this->store->page, 'a new booking all the same');
    }

    /**
     * A girl of 7 on the new first day, and a search for children of 12 and
     * 7: hers is the second place, and nobody's date is in the first.
     */
    #[DataProvider('forms')]
    public function testAChildIsFilledInWhereOneOfTheirAgeWasSearched(string $form): void
    {
        $this->store->book(
            Storefront::option($this->store->results(Storefront::PORTO_BELLO, Storefront::stay('2027-07-10', '2027-07-17', [2, 7])), 'Double Room', 'All Inclusive'),
            Storefront::guests(1, ['mrs', 'Popescu', 'Ana', '14/03/1988'], ['mr', 'Ionescu', 'Mihai', '02/11/1985'], ['girl', 'Popescu', 'Ioana', '05/05/2020', 7]),
        );
        $this->store->change($this->store->line(346)[0]);
        $stay = Storefront::stay('2027-07-10', '2027-07-17', [2, 12, 7]);
        $this->store->packages['pkg'] = Storefront::package(Storefront::ADMIRAL, 'flight', ['2027-07-10', '2027-07-17'], [['name' => 'Double Room', 'adults' => 2, 'children_ages' => [12, 7]]], 1200.0);

        match ($form) {
            'booking_form' => $this->store->get($form, Storefront::query(Storefront::option($this->store->results(Storefront::ADMIRAL, $stay), 'Double Room', 'All Inclusive')['book_url'])),
            'package_booking_form' => $this->store->get($form, ['offer_id' => 'pkg'] + $stay),
            default => $this->store->get($form, ['circuit_id' => (string) Storefront::CIRCUIT, 'departure_date' => '2027-06-20'] + $stay),
        };

        $prefill = $this->store->page['guest_prefill'];
        self::assertSame(['room1_adult_1', 'room1_adult_2', 'room1_child_2'], array_keys($prefill));
        self::assertSame(['Ioana', '05/05/2020'], [$prefill['room1_child_2']['first_name'], $prefill['room1_child_2']['dob']]);
    }

    /** By the rooms the page draws, in their order; the coach's guests arrive a day after they leave. */
    public function testAChildOfASecondRoomIsFilledInThere(): void
    {
        $this->store->packages['old'] = Storefront::package(Storefront::PORTO_BELLO, 'flight', ['2027-07-10', '2027-07-17'], [['name' => 'Double Room', 'adults' => 2, 'children_ages' => [7]]], 1200.0);
        $this->store->bookPackage(
            ['offer_id' => 'old', 'children' => '1', 'children_ages' => '7'] + self::TRIP,
            Storefront::guests(1, ['mrs', 'Popescu', 'Ana', '14/03/1988'], ['mr', 'Ionescu', 'Mihai', '02/11/1985'], ['girl', 'Popescu', 'Ioana', '11/07/2019', 7]),
        );
        $this->store->change($this->store->line(346)[0]);
        // 8 on the hotel's first day, 7 on the day the coach leaves.
        $this->store->packages['new'] = Storefront::package(Storefront::ADMIRAL, 'bus', ['2027-07-11', '2027-07-18'], [
            ['name' => 'Double Room', 'adults' => 1, 'children_ages' => [7]],
            ['name' => 'Double Room', 'adults' => 1, 'children_ages' => [8]],
        ], 1200.0);

        $this->store->get('package_booking_form', ['offer_id' => 'new', 'departure_date' => '2027-07-10', 'children' => '2', 'children_ages' => '7,8', 'rooms' => '2'] + self::TRIP);

        self::assertArrayNotHasKey('room1_child_1', $this->store->page['guest_prefill']);
        self::assertSame('Ioana', $this->store->page['guest_prefill']['room2_child_1']['first_name'] ?? null);
    }

    /** Two tabs, two bookings being changed: each hotel's form has its own booking's guests. */
    public function testOfTwoChangesTheFormHasItsOwnHotelsGuests(): void
    {
        $this->store->book($this->room(Storefront::ADMIRAL), self::couple());
        $this->store->book($this->room(Storefront::PORTO_BELLO), Storefront::guests(1, ['mr', 'Marin', 'Dan', '01/02/1980'], ['mrs', 'Marin', 'Ema', '03/04/1982']));
        $this->store->change($this->store->line(345)[0]);
        $this->store->change($this->store->line(346)[0]);

        foreach (['booking_form', 'package_booking_form'] as $form) {
            $this->open($form);
            self::assertSame('Popescu', $this->store->page['guest_prefill']['room1_adult_1']['last_name'], $form);
        }
    }

    /** The edit page: the product's name, a change of this very line, and not one word to Sphinx. */
    public function testTheEditPageShowsTheLineItEdits(): void
    {
        $this->store->book($this->room(Storefront::ADMIRAL), self::couple());
        [$cartId, $line] = $this->store->line(345);

        self::assertNull($this->store->get('edit_booking', ['booking_id' => (string) $line['extra']['travel_booking_id'], 'cart_id' => (string) $cartId]));

        $sidebar = $this->store->page['travel_booking_sidebar'];
        self::assertSame(['Admiral Hotel', 'travel_change.start?cart_id=' . $cartId], [$sidebar['name'], $sidebar['change_url']]);
        self::assertTrue($this->store->page['is_edit_mode']);
        self::assertSame('Ana', $this->store->page['guest_prefill']['room1_adult_1']['first_name']);
        self::assertSame([], $this->store->asked);
    }

    /** A circuit's line keeps the circuit's number where a hotel's keeps the hotel's. */
    public function testTheEditPageOfACircuitIsNotAHotels(): void
    {
        $this->store->bookCircuit(['departure_date' => '2027-06-20'] + self::TRIP, self::couple());
        [$cartId, $line] = $this->store->line(900);

        $this->store->get('edit_booking', ['booking_id' => (string) $line['extra']['travel_booking_id'], 'cart_id' => (string) $cartId]);

        self::assertSame(['Capadocia și Antalya, 8 zile', ''], [$this->store->page['travel_booking_sidebar']['name'], $this->store->page['travel_booking_sidebar']['location_line']]);
    }
}
