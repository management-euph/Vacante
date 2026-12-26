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
 * "Change your selection" from the cart leads where the same link of the
 * booking form led: to the hotel's (or circuit's) page on the search the
 * booking was made from. Travel Core builds the one from the cart line
 * (Services\BookingChange), the add-on the other from its form.
 */
#[CoversNothing]
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class WayBackTest extends TestCase
{
    private const string FAMILY = '[{"adults":2,"children":1,"childrenAges":[7]}]';

    private Storefront $store;

    #[\Override]
    protected function setUp(): void
    {
        $this->store = Storefront::open();
        $this->store->offers = [Storefront::ADMIRAL => [
            Storefront::offer('Double Room', 'ALL INCLUSIVE', 543.0),
            Storefront::offer(['Double Room', 'Family Room'], 'ALL INCLUSIVE', 1900.0),
        ]];
    }

    /** @return array<string, array<string, string>> */
    private static function family(): array
    {
        return Storefront::guests(1, ['mrs', 'Popescu', 'Ana', '14/03/1988'], ['mr', 'Popescu', 'Mihai', '02/11/1985'], ['girl', 'Popescu', 'Ioana', '05/05/2020', 7]);
    }

    public function testAHotel(): void
    {
        $stay = Storefront::stay('2027-07-10', '2027-07-17', [2, 7]);
        $option = Storefront::option($this->store->results(Storefront::ADMIRAL, $stay), 'Double Room', 'All Inclusive');
        $this->store->get('booking_form', Storefront::query($option['book_url']));
        $form = Storefront::query($this->store->page['travel_booking_sidebar']['change_url']);

        $this->store->book($option, self::family());

        self::assertEquals(['product_id' => '345'] + $stay, $form);
        self::assertEquals($form, Storefront::query($this->store->change($this->store->line(345)[0])));
    }

    /**
     * One offer for several rooms is one line, with one room's row and all
     * the guests in it: the rooms as they were searched stay beside it.
     */
    public function testSeveralRoomsOfAHotelStayOnTheLineAsSearched(): void
    {
        $stay = Storefront::stay('2027-07-10', '2027-07-17', [2], [2, 7]);
        $option = Storefront::option($this->store->results(Storefront::ADMIRAL, $stay), 'Double Room + Family Room', 'All Inclusive');
        $this->store->get('booking_form', Storefront::query($option['book_url']));
        $form = Storefront::query($this->store->page['travel_booking_sidebar']['change_url']);
        self::assertSame(['2', $stay['rooms_data']], [$form['rooms'], $form['rooms_data']]);

        $this->store->book($option, Storefront::guests(
            1,
            ['mrs', 'Popescu', 'Ana', '14/03/1988'],
            ['mr', 'Popescu', 'Mihai', '02/11/1985'],
            ['mrs', 'Ionescu', 'Elena', '20/09/1979'],
            ['mr', 'Ionescu', 'Radu', '11/01/1977'],
            ['girl', 'Popescu', 'Ioana', '05/05/2020', 7],
        ));

        self::assertSame($stay['rooms_data'], $this->store->line(345)[1]['extra']['travel_search_rooms']);
        self::assertEquals($form, Storefront::query($this->store->change($this->store->line(345)[0])), 'from the checkout, the same two rooms');
    }

    /** @return array<string, array{string}> */
    public static function transports(): array
    {
        return ['by plane' => ['flight'], 'by coach' => ['bus']];
    }

    /** From Cluj-Napoca on the 10th; the coach's stay starts the day after. */
    #[DataProvider('transports')]
    public function testAPackage(string $transport): void
    {
        $this->store->packages['pkg'] = Storefront::package(Storefront::ADMIRAL, $transport, ['2027-07-11', '2027-07-18'], [['name' => 'Double Room', 'adults' => 2, 'children_ages' => [7]]], 1200.0);
        $link = ['offer_id' => 'pkg', 'adults' => '2', 'children' => '1', 'children_ages' => '7', 'rooms' => '1', 'departure_id' => '197', 'departure_date' => '2027-07-10'];
        $this->store->get('package_booking_form', $link);
        $form = Storefront::query($this->store->page['travel_booking_sidebar']['change_url']);

        // A title forgotten: the form comes back on the same departure.
        $answer = $this->store->bookPackage($link, ['room1_adult_1' => ['title' => ''] + self::family()['room1_adult_1']] + self::family());
        self::assertSame('197 2027-07-10', implode(' ', array_intersect_key(Storefront::query($answer[1] ?? ''), ['departure_id' => 1, 'departure_date' => 1])));
        $this->store->bookPackage(Storefront::query($answer[1] ?? ''), self::family());

        self::assertEquals([
            'product_id' => '345', 'transport' => $transport, 'departure_id' => '197', 'departure_date' => '2027-07-10', 'nights' => '7',
            'adults' => '2', 'children' => '1', 'children_ages' => '7', 'rooms' => '1', 'rooms_data' => self::FAMILY,
        ], $form);
        self::assertEquals($form, Storefront::query($this->store->change($this->store->line(345)[0])));
    }

    public function testACircuit(): void
    {
        $link = ['adults' => '2', 'children' => '1', 'children_ages' => '7', 'rooms' => '1', 'rooms_data' => self::FAMILY, 'departure_id' => '111', 'departure_date' => '2027-06-20'];
        $this->store->get('circuit_booking_form', ['circuit_id' => (string) Storefront::CIRCUIT] + $link);
        $form = Storefront::query($this->store->page['travel_booking_sidebar']['change_url']);

        $this->store->bookCircuit($link, self::family());

        self::assertEquals(['product_id' => '900'] + $link, $form);
        self::assertEquals($form, Storefront::query($this->store->change($this->store->line(900)[0])));
    }
}
