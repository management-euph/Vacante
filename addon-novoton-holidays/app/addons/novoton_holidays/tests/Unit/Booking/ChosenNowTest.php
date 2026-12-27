<?php

declare(strict_types=1);

namespace Tygh\Addons\NovotonHolidays\Tests\Unit\Booking;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use Tygh\Addons\NovotonHolidays\Tests\Support\Storefront;

/**
 * "Chosen now": while a booking is being changed, the hotel's page marks the
 * room and the meals it has. Both sides are the real ones: the cart line is
 * written by add_to_cart from Novoton's answer for that room, the cards by
 * the hotel page's search from Novoton's answer for the whole hotel, and
 * Travel Core's Results\CurrentChoice finds the one in the other by the
 * room's code, the meals as a guest reads them, and the price.
 */
#[CoversNothing]
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ChosenNowTest extends TestCase
{
    private const string ROOM = 'DBL 2+1 DELUXE';
    private const string MEAL = 'Ultra All Inclusive';

    /** @var array<string, string> 7–13 June, two adults and a child of 7 */
    private array $stay;

    private Storefront $store;

    /** The Admiral as Novoton answers it: one name for two rooms, one room with three meals, a room by request. */
    private function open(string $language = 'ro', string $currency = 'RON'): void
    {
        $this->store = Storefront::open($language, $currency);
        $this->store->offers = [Storefront::ADMIRAL => [
            Storefront::offer(self::ROOM, 'BB', 640.0),
            Storefront::offer(self::ROOM, 'BB+HB', 730.5),
            Storefront::offer(self::ROOM, 'ULTRA ALL INCL', 1020.91),
            Storefront::offer('DBL 2+1 DELUXE NO BALCONY', 'ULTRA ALL INCL', 985.4),
            Storefront::offer('FAM 2+2', 'ULTRA ALL INCL', 1310.0, ['type' => 'QUATRIPLE']),
            Storefront::offer('DBL 2+1 SEA VIEW', 'ULTRA ALL INCL', 1165.0, ['quota' => 'RQ']),
        ]];
        $this->stay = ['check_in' => Storefront::june(7), 'check_out' => Storefront::june(13), 'adults' => '2', 'children' => '1', 'children_ages' => '7'];
    }

    /** @return array<string, array<string, string>> */
    private static function family(int $room = 1): array
    {
        return Storefront::guests(
            $room,
            ['mr', 'Popescu', 'Ion', '02/11/1985'],
            ['mrs', 'Popescu', 'Ana', '14/03/1988'],
            ['girl', 'Popescu', 'Mia', '05/02/' . (Storefront::year() - 7), 7],
        );
    }

    /** Payment terms that let a guest pay 30% now, the rest in May. */
    private static function deposit(): string
    {
        return '<Percent>30</Percent><Percent tillDate="' . Storefront::year() . '-05-01">70</Percent>';
    }

    /**
     * Books an option of the Admiral's and asks to change it.
     *
     * @param array<string, string> $choices
     *
     * @return string the hotel's page as the change opens it
     */
    private function bookAndChange(string $room = self::ROOM, string $meal = self::MEAL, array $choices = [], string $package = ''): string
    {
        $this->store->book(Storefront::option($this->store->results(Storefront::ADMIRAL, $this->stay), $room, $meal, $package), self::family(), $choices);
        $page = $this->store->change($this->store->newest()[0]);
        self::assertStringStartsWith('products.view?product_id=345&', $page);

        return $page;
    }

    /**
     * What the hotel's page marks, over all its options.
     *
     * @param array<string, mixed> $results
     *
     * @return list<array{string, string, bool}> each marked option: its room's code, its meals, whether at the price the guest has
     */
    private static function marked(array $results): array
    {
        self::assertNotEmpty($results['rooms'] ?? [], 'the page has room cards');
        $marked = [];
        foreach ($results['rooms'] as $card) {
            foreach ($card['options'] as $i => $option) {
                if ($option['current'] ?? false) {
                    self::assertSame([true, $i, false], [$card['current'], $card['chosen'], $card['more']], 'its card opens on it, never behind "see all"');
                    $marked[] = [$card['code'], $option['meal'], $option['current_same']];
                }
            }
        }

        return $marked;
    }

    /** The store owner's own booking, in a store that sells in euros: 1123 €. */
    public function testTheBookingAGuestHasIsMarkedOnThePageTheChangeOpens(): void
    {
        $this->open('ro', 'EUR');
        $page = $this->bookAndChange();

        [, $line] = $this->store->newest();
        self::assertSame(1123.0, $line['price']);
        self::assertSame(
            ['ADMIRAL', 'Cameră Dublă (DBL 2+1 DELUXE)', 'Ultra All Inclusive (ULTRA ALL INCL)', '7', 6],
            [$line['extra']['hotel_name'], $line['extra']['room_type_display'], $line['extra']['board_name'], $line['extra']['children_ages'], $line['extra']['nights']],
        );
        // The page's search bar has what its address says.
        self::assertSame([[self::ROOM, self::MEAL, true]], self::marked($this->store->results(Storefront::ADMIRAL, Storefront::query($page))));
        // Its dates and guests alone, no list of rooms, are the same search.
        self::assertSame([[self::ROOM, self::MEAL, true]], self::marked($this->store->results(Storefront::ADMIRAL, $this->stay)));
    }

    /**
     * Room and meals as the page names them, and as add_to_cart does.
     *
     * @return array<string, array{string, string, string, string}>
     */
    public static function options(): array
    {
        return [
            'breakfast' => [self::ROOM, 'Mic Dejun Inclus', 'Cameră Dublă (DBL 2+1 DELUXE)', 'Mic Dejun Inclus (BB)'],
            'half board, a supplement on it' => [self::ROOM, 'Demipensiune', 'Cameră Dublă (DBL 2+1 DELUXE)', 'Demipensiune (HB)'],
            'ultra all inclusive' => [self::ROOM, self::MEAL, 'Cameră Dublă (DBL 2+1 DELUXE)', 'Ultra All Inclusive (ULTRA ALL INCL)'],
            'another room of that name' => ['DBL 2+1 DELUXE NO BALCONY', self::MEAL, 'Cameră Dublă (DBL 2+1 DELUXE NO BALCONY)', 'Ultra All Inclusive (ULTRA ALL INCL)'],
            'a room the page names otherwise' => ['FAM 2+2', self::MEAL, 'Cameră Familială (FAM 2+2)', 'Ultra All Inclusive (ULTRA ALL INCL)'],
            'a room by request' => ['DBL 2+1 SEA VIEW', self::MEAL, 'Cameră Dublă (DBL 2+1 SEA VIEW)', 'Ultra All Inclusive (ULTRA ALL INCL)'],
        ];
    }

    #[DataProvider('options')]
    public function testTheOptionInTheCartIsMarkedAndNoOther(string $room, string $meal, string $roomOnTheLine, string $mealOnTheLine): void
    {
        $this->open();
        $this->bookAndChange($room, $meal);

        [, $line] = $this->store->newest();
        self::assertSame([$roomOnTheLine, $mealOnTheLine], [$line['extra']['room_type_display'], $line['extra']['board_name']]);
        self::assertSame([[$room, $meal, true]], self::marked($this->store->results(Storefront::ADMIRAL, $this->stay)));
    }

    /** Paying a deposit, the line charges a part: the price the guest has is still the whole one. */
    public function testABookingPaidWithADepositIsMarkedAtItsWholePrice(): void
    {
        $this->open();
        $this->store->offers[Storefront::ADMIRAL][2]['payment'] = self::deposit();
        $this->bookAndChange(self::ROOM, self::MEAL, ['pay_mode' => 'deposit']);

        [, $line] = $this->store->newest();
        self::assertSame(
            [round($this->store->price(1020.91) * 0.3, 2), $this->store->price(1020.91)],
            [$line['price'], $line['extra']['travel_deposit']['full']],
        );
        self::assertSame([[self::ROOM, self::MEAL, true]], self::marked($this->store->results(Storefront::ADMIRAL, $this->stay)));
    }

    /** Novoton's price moved since: still the room they have, but booking it again is a choice now. */
    public function testAtAnotherPriceItIsStillTheRoomTheyHave(): void
    {
        $this->open();
        $this->bookAndChange();
        $this->store->offers[Storefront::ADMIRAL][2]['price'] = 1055.0;

        self::assertSame([[self::ROOM, self::MEAL, false]], self::marked($this->store->results(Storefront::ADMIRAL, $this->stay)));
    }

    /** One room and meals sold in two packages, the dearer one with a deposit: the price tells which they have. */
    public function testOfTwoPackagesTheOneTheyPaidForIsMarked(): void
    {
        $this->open();
        $dearer = 'ADMIRAL ***** ULTRA ALL INCL [STAY 01.05 - 30.09]';
        $this->store->offers[Storefront::ADMIRAL][] = Storefront::offer(self::ROOM, 'ULTRA ALL INCL', 1090.0, ['package' => $dearer, 'payment' => self::deposit()]);
        $this->bookAndChange(self::ROOM, self::MEAL, [], $dearer);
        self::assertSame([$dearer, $this->store->price(1090.0)], [$this->store->newest()[1]['extra']['package_name'], $this->store->newest()[1]['price']]);

        $results = $this->store->results(Storefront::ADMIRAL, $this->stay);

        self::assertSame([[self::ROOM, self::MEAL, true]], self::marked($results));
        $chosen = array_values(array_filter($results['rooms'], static fn (array $card): bool => $card['current']))[0];
        self::assertSame($dearer, Storefront::offerOf($chosen['options'][$chosen['chosen']])['package_name']);
    }

    /** A promotion ("6 = 5") is what the card charges and what the cart took. */
    public function testAPromotionsPriceIsThePriceTheyHave(): void
    {
        $this->open();
        $this->store->offers[Storefront::ADMIRAL][] = Storefront::offer(self::ROOM, 'ULTRA ALL INCL', 850.76, ['extras' => '6 = 5']);
        $this->bookAndChange();
        self::assertSame($this->store->price(850.76), $this->store->newest()[1]['price']);

        self::assertSame([[self::ROOM, self::MEAL, true]], self::marked($this->store->results(Storefront::ADMIRAL, $this->stay)));
    }

    /** In English the page says "Half Board" and the line "Demipensiune": the price finds it. */
    public function testInEnglishTheMealsHaveAnotherName(): void
    {
        $this->open('en');
        $this->bookAndChange(self::ROOM, 'Half Board');
        self::assertSame('Demipensiune (HB)', $this->store->newest()[1]['extra']['board_name']);

        self::assertSame([[self::ROOM, 'Half Board', true]], self::marked($this->store->results(Storefront::ADMIRAL, $this->stay)));
    }

    /** Without a change open, or once it is over, the page is what it always was. */
    public function testNothingIsMarkedWithoutAChange(): void
    {
        $this->open();
        $results = $this->store->results(Storefront::ADMIRAL, $this->stay);
        self::assertSame([], self::marked($results));
        $this->bookAndChange();
        self::assertNotEquals($results, $this->store->results(Storefront::ADMIRAL, $this->stay));

        fn_travel_core_booking_change_end();

        self::assertEquals($results, $this->store->results(Storefront::ADMIRAL, $this->stay));
    }

    /** The page opened for something else shows its rooms unmarked. */
    public function testAnotherSearchIsNotMarked(): void
    {
        $this->open();
        $this->store->offers[Storefront::MELIA] = $this->store->offers[Storefront::ADMIRAL];
        $this->bookAndChange();
        $marked = fn (array $other = [], string $hotel = Storefront::ADMIRAL): array => self::marked($this->store->results($hotel, $other + $this->stay));

        self::assertSame([], $marked([], Storefront::MELIA), 'another hotel, with the same rooms');
        self::assertSame([], $marked(['check_out' => Storefront::june(14)]), 'a night more');
        self::assertSame([], $marked(['check_in' => Storefront::june(8), 'check_out' => Storefront::june(14)]), 'other dates');
        self::assertSame([], $marked(['adults' => '3']), 'other guests');
        self::assertSame([], $marked(['children_ages' => '8']), 'another age is another price');
        self::assertSame([], $marked(['children' => '0', 'children_ages' => '']), 'and so is no child');
        self::assertCount(1, $marked(), 'their own again');
    }

    /** Several rooms are chosen one by one: none of them is marked, and one room alone is another search. */
    public function testABookingOfSeveralRoomsIsNotMarked(): void
    {
        $this->open();
        $room = ['adults' => 2, 'children' => 1, 'childrenAges' => [7]];
        self::assertSame([], $this->store->results(Storefront::ADMIRAL, ['rooms_data' => json_encode([$room, $room])] + $this->stay));
        $this->store->openRooms([[self::ROOM, self::MEAL], [self::ROOM, self::MEAL]]);
        $this->store->sendForm(self::family() + self::family(2));
        [$cartId, $line] = $this->store->newest();
        self::assertSame([2, 4, 2, '7,7'], [$line['extra']['num_rooms'], $line['extra']['adults'], $line['extra']['children'], $line['extra']['children_ages']]);
        self::assertEqualsWithDelta(2 * $this->store->price(1020.91), $line['price'], 0.02);
        $page = $this->store->change($cartId);

        self::assertSame([], $this->store->results(Storefront::ADMIRAL, Storefront::query($page)), 'not the cards of one room');
        $groups = $this->store->page['travel_design_a_groups'];
        self::assertSame([[1, 2]], array_column($groups['groups'], 'rooms'), 'the cards of two rooms alike');
        self::assertStringNotContainsString('"current":true', (string) json_encode($groups));
        self::assertSame([], self::marked($this->store->results(Storefront::ADMIRAL, $this->stay)));
    }
}
