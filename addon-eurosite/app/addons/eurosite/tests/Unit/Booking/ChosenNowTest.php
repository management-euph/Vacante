<?php

declare(strict_types=1);

namespace Tygh\Addons\Eurosite\Tests\Unit\Booking;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use Tygh\Addons\Eurosite\Tests\Support\Storefront;

/**
 * "Chosen now": while a booking is being changed, the hotel's page marks the
 * room and the meals it has. Both sides are the real ones: the cart line is
 * written by add_to_cart from Eurosite's answer, the cards by the hotel
 * page's search from another answer of Eurosite's, and Travel Core's
 * Results\CurrentChoice finds the one in the other by the names a guest reads
 * (room_name and board_name on the line, a card's name and its option's meal).
 */
#[CoversNothing]
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ChosenNowTest extends TestCase
{
    private const array STAY = ['check_in' => '2027-07-10', 'check_out' => '2027-07-16', 'adults' => '2', 'children_ages' => ''];

    private Storefront $store;

    #[\Override]
    protected function setUp(): void
    {
        $this->store = Storefront::open();
        // The Admiral as Eurosite answers it: the hotel's own words for its
        // rooms and meals, one room with two of them, two rooms alike.
        $this->store->offers = [Storefront::ADMIRAL => [
            Storefront::offer('DB Double Room', 'BB', 640.0),
            Storefront::offer('DB Double Room', 'All Inclusive', 903.35),
            Storefront::offer('DB Double Room Sea View', 'BB', 702.1),
            Storefront::offer('DB Double Room Sea View', 'All Inclusive', 965.45, 'Standard', 'OR'),
            Storefront::offer('AP Apartament', 'BB', 1120.0),
        ]];
    }

    /** @return array<string, array<string, string>> */
    private static function couple(int $room = 1): array
    {
        return Storefront::guests($room, ['mrs', 'Popescu', 'Ana', '14/03/1988'], ['mr', 'Popescu', 'Mihai', '02/11/1985']);
    }

    /**
     * Books an option of the Admiral's and asks to change it.
     *
     * @param array<string, array<string, string>>|null $guests
     * @param array<string, string> $stay
     */
    private function bookAndChange(string $room, string $meal, ?array $guests = null, array $stay = []): void
    {
        $this->store->book(Storefront::option($this->store->results(Storefront::ADMIRAL, $stay + self::STAY), $room, $meal), $guests ?? self::couple());
        self::assertNotSame('', $this->store->change($this->store->newest()[0]));
    }

    /**
     * What the hotel's page marks, over all its options.
     *
     * @param array<string, mixed> $results
     *
     * @return list<array{string, string, bool}> each marked option: its card, its meals, whether at the price the guest has
     */
    private static function marked(array $results): array
    {
        self::assertNotEmpty($results['rooms'] ?? [], 'the page has room cards');
        $marked = [];
        foreach ($results['rooms'] as $card) {
            foreach ($card['options'] as $i => $option) {
                if ($option['current'] ?? false) {
                    self::assertSame([true, $i], [$card['current'], $card['chosen']], 'its card opens on it');
                    $marked[] = [$card['name'], $option['meal'], $option['current_same']];
                }
            }
        }

        return $marked;
    }

    /**
     * Room and meals as add_to_cart keeps them, for each of the Admiral's
     * options.
     *
     * @return array<string, array{string, string}>
     */
    public static function options(): array
    {
        return [
            'a room Eurosite\'s catalog names' => ['Cameră dublă', 'Mic dejun (BB)'],
            'the same room, all inclusive' => ['Cameră dublă', 'All inclusive'],
            'a room the hotel says more about' => ['Cameră dublă (Double Room Sea View)', 'Mic dejun (BB)'],
            'that room on request' => ['Cameră dublă (Double Room Sea View)', 'All inclusive'],
            'an apartment' => ['Apartament', 'Mic dejun (BB)'],
        ];
    }

    #[DataProvider('options')]
    public function testTheOptionInTheCartIsMarkedAndNoOther(string $room, string $meal): void
    {
        $this->bookAndChange($room, $meal);

        [, $line] = $this->store->newest();
        self::assertSame([$room, $meal], [$line['extra']['room_name'], $line['extra']['board_name']]);
        self::assertSame([[$room, $meal, true]], self::marked($this->store->results(Storefront::ADMIRAL, self::STAY)));
    }

    /** Without a change open, or once it is over, the page is what it always was. */
    public function testNothingIsMarkedWithoutAChange(): void
    {
        $results = $this->store->results(Storefront::ADMIRAL, self::STAY);
        $this->bookAndChange('Cameră dublă', 'Mic dejun (BB)');
        self::assertNotEquals($results, $this->store->results(Storefront::ADMIRAL, self::STAY));

        fn_travel_core_booking_change_end();

        self::assertEquals($results, $this->store->results(Storefront::ADMIRAL, self::STAY));
    }

    /** Eurosite's price moved since: still the room they have, but booking it again is a choice now. */
    public function testAtAnotherPriceItIsStillTheRoomTheyHave(): void
    {
        $this->bookAndChange('Cameră dublă', 'Mic dejun (BB)');
        $this->store->offers[Storefront::ADMIRAL][0]['price'] = 655.0;

        self::assertSame([['Cameră dublă', 'Mic dejun (BB)', false]], self::marked($this->store->results(Storefront::ADMIRAL, self::STAY)));
    }

    /** The hotel's own words tell its rooms apart: the sea view is no plain double, sold out or not. */
    public function testARoomIsNotTakenForItsPlainNamesake(): void
    {
        $seaView = 'Cameră dublă (Double Room Sea View)';
        $this->bookAndChange($seaView, 'Mic dejun (BB)');

        $this->store->offers[Storefront::ADMIRAL][2]['price'] = 688.0;
        self::assertSame([[$seaView, 'Mic dejun (BB)', false]], self::marked($this->store->results(Storefront::ADMIRAL, self::STAY)), 'at another price it is still theirs');

        $this->store->offers[Storefront::ADMIRAL] = [Storefront::offer('DB Double Room', 'BB', 640.0)];
        self::assertSame([], self::marked($this->store->results(Storefront::ADMIRAL, self::STAY)), 'sold out: the plain double is another room');
    }

    /** One room and meal sold at two rates (GrilaName): the price tells which one they have. */
    public function testOfTwoRatesTheOneTheyPaidForIsMarked(): void
    {
        $this->store->offers[Storefront::ADMIRAL] = [
            Storefront::offer('DB Camera verde', 'BB', 334.0, 'Cazare cu mic dejun - nerambursabil'),
            Storefront::offer('DB Camera verde', 'BB', 371.0, 'Cazare cu mic dejun - flexibil'),
        ];
        $results = $this->store->results(Storefront::ADMIRAL, self::STAY);
        self::assertCount(2, $results['rooms'][0]['options'], 'one card, two options');
        $this->store->book($results['rooms'][0]['options'][1], self::couple());
        $this->store->change($this->store->newest()[0]);

        $results = $this->store->results(Storefront::ADMIRAL, self::STAY);

        self::assertSame([['Cameră dublă (Camera verde)', 'Mic dejun (BB)', true]], self::marked($results));
        self::assertSame(Storefront::price(371.0), $results['rooms'][0]['options'][$results['rooms'][0]['chosen']]['amount']);
    }

    /** An offer without meals: no board on the line, "room only" on the card, so the price finds it. */
    public function testARoomWithoutMealsIsMarkedByItsPrice(): void
    {
        $this->store->offers[Storefront::ADMIRAL] = [
            Storefront::offer('DB Double Room', '', 540.0),
            Storefront::offer('DB Double Room', 'BB', 640.0),
        ];
        $roomOnly = __('travel_core.pdpa_r_room_only');
        $this->bookAndChange('Cameră dublă', $roomOnly);
        self::assertSame('', $this->store->newest()[1]['extra']['board_name']);

        self::assertSame([['Cameră dublă', $roomOnly, true]], self::marked($this->store->results(Storefront::ADMIRAL, self::STAY)));
    }

    /** The children count too, in whatever order the search bar has them. */
    public function testAFamilysRoomIsMarkedForTheSameChildren(): void
    {
        $family = self::couple() + Storefront::guests(1, ['girl', 'Popescu', 'Ioana', '05/05/2020', 7], ['boy', 'Popescu', 'Radu', '20/02/2022', 5]);
        $room = 'Cameră dublă';
        $meal = 'All inclusive';
        $this->bookAndChange($room, $meal, $family, ['children_ages' => '7,5']);
        self::assertSame('7,5', $this->store->newest()[1]['extra']['children_ages']);

        $rooms = static fn (int ...$ages): array => ['rooms_data' => (string) json_encode([['adults' => 2, 'children' => count($ages), 'childrenAges' => $ages]])];
        self::assertSame([[$room, $meal, true]], self::marked($this->store->results(Storefront::ADMIRAL, ['children_ages' => '7,5'] + self::STAY)));
        self::assertSame([[$room, $meal, true]], self::marked($this->store->results(Storefront::ADMIRAL, ['children_ages' => '5,7'] + $rooms(5, 7) + self::STAY)));
        self::assertSame([], self::marked($this->store->results(Storefront::ADMIRAL, ['children_ages' => '7,6'] + $rooms(7, 6) + self::STAY)), 'another age is another price');
        self::assertSame([], self::marked($this->store->results(Storefront::ADMIRAL, self::STAY)), 'and so is no child');
    }

    /** The page opened for something else shows its rooms unmarked. */
    public function testAnotherSearchIsNotMarked(): void
    {
        $this->store->offers[Storefront::CONDOR] = $this->store->offers[Storefront::ADMIRAL];
        $this->bookAndChange('Cameră dublă', 'Mic dejun (BB)');

        self::assertSame([], self::marked($this->store->results(Storefront::CONDOR, self::STAY)), 'another hotel, with the same rooms');
        self::assertSame([], self::marked($this->store->results(Storefront::ADMIRAL, ['check_out' => '2027-07-17'] + self::STAY)), 'other dates');
        self::assertSame([], self::marked($this->store->results(Storefront::ADMIRAL, ['adults' => '1'] + self::STAY)), 'other guests');
        $apart = ['rooms_data' => '[{"adults":1,"children":0,"childrenAges":[]},{"adults":1,"children":0,"childrenAges":[]}]'];
        self::assertSame([], self::marked($this->store->results(Storefront::ADMIRAL, $apart + self::STAY)), 'the same two, a room each');
        self::assertCount(1, self::marked($this->store->results(Storefront::ADMIRAL, self::STAY)), 'their own again');
    }

    /** A package is not the stay the page's rooms are priced for, same dates, room and price or not. */
    public function testAPackageIsNotMarked(): void
    {
        $this->store->offers = [Storefront::AYDINBEY => [Storefront::offer('DB STANDARD ROOM', 'UAI', 1321.6)]];
        $itsDates = ['check_in' => '2027-09-21', 'check_out' => '2027-09-28'] + self::STAY;
        $this->store->bookPackage('ROBCH1', self::couple());
        [$cartId, $line] = $this->store->newest();
        $results = $this->store->results(Storefront::AYDINBEY, $itsDates);
        self::assertSame(
            [$results['rooms'][0]['name'], $results['rooms'][0]['options'][0]['meal'], $results['rooms'][0]['options'][0]['amount'], $itsDates['check_in'], $itsDates['check_out']],
            [$line['extra']['room_name'], $line['extra']['board_name'], $line['price'], $line['extra']['check_in'], $line['extra']['check_out']],
            'nothing else tells them apart',
        );

        $this->store->change($cartId);

        self::assertSame([], self::marked($this->store->results(Storefront::AYDINBEY, $itsDates)));
    }

    /** Several rooms are booked together, at one price: the page has a card per combination, none of them marked. */
    public function testABookingOfSeveralRoomsIsNotMarked(): void
    {
        $this->store->offers[Storefront::ADMIRAL] = [Storefront::offer(['DB Double Room', 'DB Double Room Sea View'], 'BB', 1342.1)];
        $two = ['rooms_data' => '[{"adults":2,"children":0,"childrenAges":[]},{"adults":2,"children":0,"childrenAges":[]}]', 'adults' => '4'] + self::STAY;
        $results = $this->store->results(Storefront::ADMIRAL, $two);
        $this->store->book($results['rooms'][0]['options'][0], self::couple() + self::couple(2));
        self::assertSame(2, $this->store->newest()[1]['extra']['num_rooms']);
        $this->store->change($this->store->newest()[0]);

        self::assertSame([], self::marked($this->store->results(Storefront::ADMIRAL, $two)));
    }
}
