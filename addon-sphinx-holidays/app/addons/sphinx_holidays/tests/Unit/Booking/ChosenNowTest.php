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
 * "Chosen now": while a booking is being changed, the hotel's page marks the
 * room and the meals it has. Both sides are the real ones: the cart line is
 * written by add_to_cart from Sphinx's verified offer, the cards by the hotel
 * page's search, its polls and its cache (Services\DesignARates), and Travel
 * Core's Results\CurrentChoice finds the one in the other.
 */
#[CoversNothing]
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ChosenNowTest extends TestCase
{
    private const string TWIN = 'Twin Room with Sea View';
    private const string POOL = 'STANDARD POOL VIEW - 1 x DOUBLE';

    private Storefront $store;

    #[\Override]
    protected function setUp(): void
    {
        $this->store = Storefront::open();
        $this->store->offers = [
            Storefront::ADMIRAL => [
                Storefront::offer(self::TWIN, 'ULTRA ALL INCLUSIVE', 987.5),
                Storefront::offer(self::TWIN, 'Mic dejun', 640.0),
                Storefront::offer(self::POOL, 'ULTRA ALL INCLUSIVE', 843.0),
                Storefront::offer(['Double Room', 'Family Room'], 'ULTRA ALL INCLUSIVE', 1900.0),
            ],
            Storefront::PORTO_BELLO => [Storefront::offer(self::TWIN, 'ULTRA ALL INCLUSIVE', 987.5)],
        ];
    }

    /** @return array<string, string> two adults and a child who will be 7 at check-in */
    private static function stay(): array
    {
        return Storefront::stay('2027-07-10', '2027-07-17', [2, 7]);
    }

    /** @return array<string, array<string, string>> the child has a birthday before the stay */
    private static function family(): array
    {
        return Storefront::guests(1, ['mrs', 'Popescu', 'Ana', '14/03/1988'], ['mr', 'Popescu', 'Mihai', '02/11/1985'], ['girl', 'Popescu', 'Ioana', '05/05/2020', 7]);
    }

    /**
     * Books an option of the Admiral's and asks to change it.
     *
     * @param array<string, string> $more
     *
     * @return array<string, mixed> the cart line
     */
    private function bookAndChange(string $room, string $meal, array $more = []): array
    {
        $this->store->book(Storefront::option($this->store->results(Storefront::ADMIRAL, self::stay()), $room, $meal), self::family(), $more);
        [$cartId, $line] = $this->store->line(345);
        self::assertNotSame('', $this->store->change($cartId));

        return $line;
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

    /** @return array<string, array{string, string, string, bool}> room, meals as the card reads, as Sphinx writes them, the older verify answer */
    public static function options(): array
    {
        return [
            'a room and meals' => [self::TWIN, 'Ultra All Inclusive', 'ULTRA ALL INCLUSIVE', false],
            'the same room, other meals' => [self::TWIN, 'Mic dejun', 'Mic dejun', false],
            'another room, the same meals' => [self::POOL, 'Ultra All Inclusive', 'ULTRA ALL INCLUSIVE', false],
            'verified in the older shape' => [self::TWIN, 'Ultra All Inclusive', 'ULTRA ALL INCLUSIVE', true],
        ];
    }

    /** By the first search, which the page polls, and by the next, which the store answers from its cache. */
    #[DataProvider('options')]
    public function testTheOptionInTheCartIsMarkedAndNoOther(string $room, string $meal, string $written, bool $flat): void
    {
        $this->store->flatVerify = $flat;
        $line = $this->bookAndChange($room, $meal);
        self::assertSame([$room, $written], [$line['extra']['room_name'], $line['extra']['board_name']], 'the line keeps the supplier\'s words');

        self::assertTrue($this->store->search(Storefront::ADMIRAL, self::stay()), 'from the cache');
        self::assertSame([[$room, $meal, true]], self::marked($this->store->page['travel_design_a_results']));

        $this->store->cache = [];
        self::assertFalse($this->store->search(Storefront::ADMIRAL, self::stay()), 'a new search, polled');
        self::assertSame([[$room, $meal, true]], self::marked($this->store->results(Storefront::ADMIRAL, self::stay())));
    }

    /** One guest's mark is on their page only: the store's cache and the session's part results never hold it. */
    public function testTheMarkIsNeverKeptForSomeoneElse(): void
    {
        $this->bookAndChange(self::TWIN, 'Ultra All Inclusive');
        $this->store->cache = [];
        $this->store->search(Storefront::ADMIRAL, self::stay());
        do {
            $done = $this->store->poll()['done'];
            self::assertStringNotContainsString('"current', (string) json_encode([$this->store->cache, $_SESSION]));
        } while (!$done);
        self::assertCount(1, self::marked($this->store->page['results']));
        self::assertNotSame([], $this->store->cache, 'the answer was kept');

        $this->store->visitor('second');
        self::assertTrue($this->store->search(Storefront::ADMIRAL, self::stay()), 'the kept answer');
        self::assertSame([], self::marked($this->store->page['travel_design_a_results']));
    }

    /** Without a change open, or once it is over, the page is what it always was. */
    public function testNothingIsMarkedWithoutAChange(): void
    {
        $results = $this->store->results(Storefront::ADMIRAL, self::stay());
        $this->bookAndChange(self::TWIN, 'Mic dejun');
        self::assertNotEquals($results, $this->store->results(Storefront::ADMIRAL, self::stay()));

        fn_travel_core_booking_change_end();

        self::assertEquals($results, $this->store->results(Storefront::ADMIRAL, self::stay()));
    }

    /** Sphinx's price moved since: still the room they have, but booking it again is a choice now. */
    public function testAtAnotherPriceItIsStillTheRoomTheyHave(): void
    {
        $this->bookAndChange(self::TWIN, 'Mic dejun');
        $this->store->cache = [];
        $this->store->offers[Storefront::ADMIRAL][1]['price'] = 655.0;

        self::assertSame([[self::TWIN, 'Mic dejun', false]], self::marked($this->store->results(Storefront::ADMIRAL, self::stay())));
    }

    /** One room and meals sold on two terms (free to cancel, for more): the price tells which. */
    public function testThePriceTellsTwoAlikeApart(): void
    {
        $this->store->offers[Storefront::ADMIRAL][] = Storefront::offer(self::TWIN, 'Mic dejun', 700.0, true);
        $results = $this->store->results(Storefront::ADMIRAL, self::stay());
        $dearer = null;
        foreach (array_merge(...array_column($results['rooms'], 'options')) as $option) {
            $dearer = abs($option['amount'] - Storefront::price(700.0)) < 0.01 ? $option : $dearer;
        }
        self::assertNotNull($dearer);
        $this->store->book($dearer, self::family());
        $this->store->change($this->store->line(345)[0]);

        $current = array_values(array_filter(
            array_merge(...array_column($this->store->results(Storefront::ADMIRAL, self::stay())['rooms'], 'options')),
            static fn (array $option): bool => $option['current'],
        ));
        self::assertCount(1, $current);
        self::assertEqualsWithDelta(Storefront::price(700.0), $current[0]['amount'], 0.01);
    }

    /** A deposit line's price is what is paid now: the whole price is the one compared. */
    public function testABookingPaidWithADepositIsFoundByItsWholePrice(): void
    {
        $line = $this->bookAndChange(self::TWIN, 'Ultra All Inclusive', ['pay_mode' => 'deposit']);
        self::assertLessThan(Storefront::price(987.5) / 2, $line['price']);

        self::assertSame([[self::TWIN, 'Ultra All Inclusive', true]], self::marked($this->store->results(Storefront::ADMIRAL, self::stay())));
    }

    /** No meals named: the line has no words for it and the card does, so the price finds it. */
    public function testARoomWithoutMealsIsFoundByItsPrice(): void
    {
        $this->store->offers[Storefront::ADMIRAL] = [Storefront::offer(self::TWIN, '', 510.0), Storefront::offer(self::TWIN, 'Mic dejun', 640.0)];
        $options = array_merge(...array_column($this->store->results(Storefront::ADMIRAL, self::stay())['rooms'], 'options'));
        $this->store->book($options[0], self::family());
        [$cartId, $line] = $this->store->line(345);
        self::assertSame('', $line['extra']['board_name']);
        $this->store->change($cartId);

        self::assertSame([[self::TWIN, $options[0]['meal'], true]], self::marked($this->store->results(Storefront::ADMIRAL, self::stay())));
    }

    /** @return array<string, array{string, array<string, string>}> */
    public static function otherSearches(): array
    {
        return [
            'another hotel, with the same room at the same price' => [Storefront::PORTO_BELLO, self::stay()],
            'other dates' => [Storefront::ADMIRAL, Storefront::stay('2027-07-11', '2027-07-18', [2, 7])],
            'a child of another age' => [Storefront::ADMIRAL, Storefront::stay('2027-07-10', '2027-07-17', [2, 6])],
            'fewer guests' => [Storefront::ADMIRAL, Storefront::stay('2027-07-10', '2027-07-17', [2])],
            'two rooms' => [Storefront::ADMIRAL, Storefront::stay('2027-07-10', '2027-07-17', [1], [1, 7])],
        ];
    }

    /** @param array<string, string> $stay */
    #[DataProvider('otherSearches')]
    public function testAnotherSearchHasNothingMarked(string $hotel, array $stay): void
    {
        $this->bookAndChange(self::TWIN, 'Ultra All Inclusive');

        self::assertSame([], self::marked($this->store->results($hotel, $stay)));
    }

    /** A package at the hotel is not one of its rooms, whatever its name and dates. */
    public function testAPackageIsNotMarkedAmongTheRooms(): void
    {
        $this->store->packages['pkg'] = Storefront::package(Storefront::ADMIRAL, 'flight', ['2027-07-10', '2027-07-17'], [['name' => self::TWIN, 'adults' => 2, 'children_ages' => [7]]], 987.5);
        $this->store->bookPackage(['offer_id' => 'pkg', 'adults' => '2', 'children' => '1', 'children_ages' => '7', 'rooms' => '1'], self::family());
        $this->store->change($this->store->line(345)[0]);
        self::assertTrue($this->store->isChanging());

        self::assertSame([], self::marked($this->store->results(Storefront::ADMIRAL, self::stay())));
    }
}
