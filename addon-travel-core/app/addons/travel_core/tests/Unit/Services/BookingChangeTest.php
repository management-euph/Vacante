<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\Services;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tygh\Addons\TravelCore\Services\BookingChange;
use Tygh\Addons\TravelCore\Tests\Support\BookingLines;

/**
 * "Change your selection" on a booking that is in the cart: which lines can
 * be changed, how long the change stays open, the hotel page's search it
 * leads back to, and the one line the next booking replaces. A wrong answer
 * here takes a booking out of a guest's cart, or leaves them two.
 */
final class BookingChangeTest extends TestCase
{
    private const int NOW = 1_800_000_000;

    /** A cart id as PHP keeps it in the cart: an integer key, whatever it was made from. */
    private const string CART_ID = '3044526915';

    // ── Which lines hold a booking ─────────────────────────────────────

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function bookingLines(): array
    {
        return [
            'novoton' => [BookingLines::novoton(), 'novoton:57'],
            'sphinx, a hotel' => [BookingLines::sphinx(), 'sphinx:912'],
            'sphinx, a package' => [BookingLines::sphinxPackage(), 'sphinx:913'],
            'sphinx, a circuit' => [BookingLines::sphinxCircuit(), 'sphinx:914'],
            'eurosite, a hotel' => [BookingLines::eurosite(), 'eurosite:31'],
            'eurosite, a package' => [BookingLines::eurositePackage(), 'eurosite:32'],
            'the number as a string' => [BookingLines::novoton(['novoton_booking_id' => '57']), 'novoton:57'],
        ];
    }

    /** @param array<string, mixed> $line */
    #[DataProvider('bookingLines')]
    public function testEveryProvidersLineSaysWhichBookingItHolds(array $line, string $booking): void
    {
        self::assertSame($booking, BookingChange::bookingOf($line));
        self::assertSame(
            ['cart_id' => self::CART_ID, 'booking' => $booking, 'started_at' => self::NOW],
            BookingChange::mark($line, self::CART_ID, self::NOW),
        );
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function otherLines(): array
    {
        return [
            'an ordinary product' => [BookingLines::product()],
            'the rest of a deposit' => [BookingLines::balance()],
            'a booking without its number' => [BookingLines::novoton(['novoton_booking_id' => 0])],
            'a number on a line that is no booking' => [BookingLines::novoton(['travel_booking' => false])],
            'a line that is not there' => [[]],
        ];
    }

    /** @param array<string, mixed> $line */
    #[DataProvider('otherLines')]
    public function testALineWithoutABookingCannotBeChanged(array $line): void
    {
        self::assertSame('', BookingChange::bookingOf($line));
        self::assertSame([], BookingChange::mark($line, self::CART_ID, self::NOW));
    }

    /** Without a product there is no page to choose again on; without a cart id, no line to replace. */
    public function testABookingWithoutAProductPageOrACartIdCannotBeChanged(): void
    {
        self::assertSame([], BookingChange::mark(BookingLines::novoton([], ['product_id' => 0]), self::CART_ID, self::NOW));
        self::assertSame([], BookingChange::mark(BookingLines::novoton(), '', self::NOW));
    }

    public function testTheLinkThatOpensAChangeNamesTheCartLine(): void
    {
        self::assertSame('travel_change.start?cart_id=3044526915', BookingChange::startUrl(self::CART_ID));
        self::assertSame('travel_change.start?cart_id=a%26b', BookingChange::startUrl('a&b'), 'one parameter, whatever the id');
    }

    // ── How long the marker counts ─────────────────────────────────────

    /** @return array{cart_id: string, booking: string, started_at: int} */
    private static function marker(string $booking = 'novoton:57'): array
    {
        return ['cart_id' => self::CART_ID, 'booking' => $booking, 'started_at' => self::NOW];
    }

    public function testTheMarkerSpeaksOfItsLineForTwoHours(): void
    {
        $line = BookingLines::novoton();
        $cart = [3044526915 => $line, 11 => BookingLines::product()];

        self::assertSame($line, BookingChange::lineOf(self::marker(), $cart, self::NOW));
        self::assertSame($line, BookingChange::lineOf(self::marker(), $cart, self::NOW + 7200), 'the last second still counts');
        self::assertSame([], BookingChange::lineOf(self::marker(), $cart, self::NOW + 7201), 'a guest who comes back later adds a booking');
        self::assertSame([], BookingChange::lineOf(self::marker(), $cart, self::NOW - 1), 'a marker from the future is none');
    }

    public function testTheMarkerIsVoidOnceItsBookingLeftTheLine(): void
    {
        $now = self::NOW + 60;

        self::assertSame([], BookingChange::lineOf(self::marker(), [], $now), 'the cart was emptied');
        self::assertSame([], BookingChange::lineOf(self::marker(), [11 => BookingLines::novoton()], $now), 'the same booking on another line');
        self::assertSame(
            [],
            BookingChange::lineOf(self::marker(), [3044526915 => BookingLines::novoton(['novoton_booking_id' => 58])], $now),
            'another booking took the line: at one hotel both have the same cart id',
        );
        self::assertSame(
            [],
            BookingChange::lineOf(self::marker(), [3044526915 => BookingLines::sphinx(['travel_booking_id' => 57])], $now),
            'number 57 of another provider is another booking',
        );
        self::assertSame([], BookingChange::lineOf(self::marker(), [3044526915 => BookingLines::product()], $now));
    }

    /** @return array<string, array{mixed}> */
    public static function brokenMarkers(): array
    {
        return [
            'no change open' => [null],
            'an empty one' => [[]],
            'a text' => ['3044526915'],
            'without its time' => [['cart_id' => self::CART_ID, 'booking' => 'novoton:57']],
            'without its line' => [['booking' => 'novoton:57', 'started_at' => self::NOW]],
            'without its booking' => [['cart_id' => self::CART_ID, 'started_at' => self::NOW]],
        ];
    }

    #[DataProvider('brokenMarkers')]
    public function testABrokenMarkerSpeaksOfNoLine(mixed $marker): void
    {
        $cart = [3044526915 => BookingLines::novoton()];

        self::assertSame([], BookingChange::lineOf($marker, $cart, self::NOW));
        self::assertSame('', BookingChange::replacedLine($marker, $cart, '777', self::NOW));
    }

    // ── Several changes open (two browser tabs) ────────────────────────

    /**
     * The open changes, as the session keeps them after each was opened.
     *
     * @param array<array-key, array<string, mixed>> $cart
     * @param list<int> $cartIds
     * @return list<array<string, mixed>>
     */
    private static function open(array $cart, array $cartIds): array
    {
        $open = [];
        foreach ($cartIds as $i => $cartId) {
            $marker = BookingChange::mark($cart[$cartId], (string) $cartId, self::NOW + $i);
            self::assertArrayHasKey('cart_id', $marker);
            $open = BookingChange::opened($open, $marker, $cart);
        }

        return $open;
    }

    /** With each change goes what else was in the cart then: a new choice on one of those has taken its place already. */
    public function testEachChangeKeepsTheOtherLinesOfTheCart(): void
    {
        $cart = [3044526915 => BookingLines::novoton(), 11 => BookingLines::product(), 44021 => BookingLines::eurosite()];

        self::assertSame([
            ['cart_id' => self::CART_ID, 'booking' => 'novoton:57', 'started_at' => self::NOW, 'others' => ['11', '44021']],
            ['cart_id' => '44021', 'booking' => 'eurosite:31', 'started_at' => self::NOW + 1, 'others' => [self::CART_ID, '11']],
        ], self::open($cart, [3044526915, 44021]));
    }

    public function testTheSameLineOpenedTwiceIsOneChange(): void
    {
        $cart = [3044526915 => BookingLines::novoton(), 44021 => BookingLines::eurosite()];

        $open = self::open($cart, [3044526915, 44021, 3044526915]);

        self::assertSame(['44021', self::CART_ID], array_column($open, 'cart_id'), 'the newest last');
        self::assertSame(self::NOW + 2, $open[1]['started_at'], 'and its two hours start again');
    }

    /** A session value nobody can read holds no change, and the next one opens all the same. */
    public function testABrokenListOfChangesIsAnEmptyOne(): void
    {
        $cart = [3044526915 => BookingLines::novoton(), 777 => BookingLines::sphinx()];
        $marker = self::marker();

        foreach ([null, '', 'broken', [], [null, 'x'], [[]], $marker] as $broken) {
            self::assertSame([], BookingChange::currentLine($broken, $cart, self::NOW));
            self::assertSame([], BookingChange::endedBy($broken, $cart, '777', self::NOW));
        }
        self::assertCount(1, BookingChange::opened('broken', $marker, $cart));
    }

    public function testThePagesOwnBookingIsTheOneBeingChanged(): void
    {
        $novoton = BookingLines::novoton();
        $eurosite = BookingLines::eurosite();
        $cart = [3044526915 => $novoton, 44021 => $eurosite];
        $open = self::open($cart, [3044526915, 44021]);
        $now = self::NOW + 60;

        self::assertSame($novoton, BookingChange::currentLine($open, $cart, $now, 1201));
        self::assertSame($eurosite, BookingChange::currentLine($open, $cart, $now, 7105));
        self::assertSame($eurosite, BookingChange::currentLine($open, $cart, $now, 3310), 'another hotel: the one opened last');
        self::assertSame($eurosite, BookingChange::currentLine($open, $cart, $now));
        self::assertSame($novoton, BookingChange::currentLine($open, [3044526915 => $novoton], $now), 'that one left the cart');
        self::assertSame($novoton, BookingChange::currentLine($open, [3044526915 => $novoton], $now, 7105));
        self::assertSame([], BookingChange::currentLine($open, $cart, self::NOW + 7202, 1201), 'both too old');
        self::assertSame([], BookingChange::currentLine([], $cart, $now, 1201));
    }

    /** Two of the same hotel being changed: its page speaks of the one opened last. */
    public function testOfTwoBookingsAtThePagesHotelTheLastOpenedIsShown(): void
    {
        $second = BookingLines::eurosite(['eurosite_booking_id' => 32]);
        $cart = [44021 => BookingLines::eurosite(), 44022 => $second, 3044526915 => BookingLines::novoton()];

        self::assertSame($second, BookingChange::currentLine(self::open($cart, [44021, 44022, 3044526915]), $cart, self::NOW + 60, 7105));
    }

    /**
     * What is in the cart, which lines are being changed, where the new
     * choice lands (with the booking it is), and the line whose change it
     * ends; null for none.
     *
     * @return array<string, array{array<int, array<string, mixed>>, list<int>, int, array<string, mixed>, int|null}>
     */
    public static function newChoices(): array
    {
        $novoton = BookingLines::novoton();
        $sphinx = BookingLines::sphinx();
        $eurosite = BookingLines::eurosite();
        $second = BookingLines::eurosite(['eurosite_booking_id' => 32]);
        $third = BookingLines::eurosite(['eurosite_booking_id' => 33]);
        $two = [3044526915 => $novoton, 44021 => $eurosite];

        return [
            'one open, another hotel' => [[3044526915 => $novoton], [3044526915], 777, $sphinx, 3044526915],
            'one open, on its own line' => [[3044526915 => $novoton], [3044526915], 3044526915, BookingLines::novoton(['novoton_booking_id' => 58]), 3044526915],
            'one open, the same hotel on a new line' => [[44021 => $eurosite, 3044526915 => $novoton], [44021], 44023, $third, 44021],
            'one open, in the place of another booking' => [$two, [44021], 3044526915, BookingLines::novoton(['novoton_booking_id' => 58]), null],
            'one open, beside a second booking at that hotel' => [[44021 => $eurosite, 44022 => $second], [44021], 44023, $third, 44021],
            'two open, on the line of the first' => [$two, [3044526915, 44021], 3044526915, BookingLines::novoton(['novoton_booking_id' => 58]), 3044526915],
            'two open, on the line of the second' => [$two, [44021, 3044526915], 3044526915, BookingLines::novoton(['novoton_booking_id' => 58]), 3044526915],
            'two open, a new line at the hotel of one' => [$two, [44021, 3044526915], 44023, $third, 44021],
            'two open, a third hotel' => [$two, [3044526915, 44021], 777, $sphinx, null],
            'two open at one hotel, a third line of it' => [[44021 => $eurosite, 44022 => $second], [44021, 44022], 44023, $third, null],
            'two open at one hotel, a third hotel' => [[44021 => $eurosite, 44022 => $second], [44021, 44022], 777, $sphinx, null],
            'none open' => [$two, [], 777, $sphinx, null],
        ];
    }

    /**
     * @param array<int, array<string, mixed>> $cart
     * @param list<int> $changing
     * @param array<string, mixed> $line
     */
    #[DataProvider('newChoices')]
    public function testWhichChangeANewChoiceEnds(array $cart, array $changing, int $newCartId, array $line, ?int $ended): void
    {
        $open = self::open($cart, $changing);

        $marker = BookingChange::endedBy($open, [$newCartId => $line] + $cart, (string) $newCartId, self::NOW + 60);

        self::assertSame($ended === null ? null : (string) $ended, $marker['cart_id'] ?? null);
    }

    /** A change that no longer counts is no second one to be unsure about. */
    public function testAChangeThatIsOverDoesNotStandInTheWay(): void
    {
        $cart = [3044526915 => BookingLines::novoton(), 44021 => BookingLines::eurosite()];
        $open = self::open($cart, [44021, 3044526915]);
        $with = [777 => BookingLines::sphinx()];

        self::assertSame([], BookingChange::endedBy($open, $cart + $with, '777', self::NOW + 60), 'both count');
        self::assertSame(self::CART_ID, BookingChange::endedBy($open, [3044526915 => BookingLines::novoton()] + $with, '777', self::NOW + 60)['cart_id'] ?? null, 'one left the cart');
        self::assertSame(self::CART_ID, BookingChange::endedBy($open, $cart + $with, '777', self::NOW + 7201)['cart_id'] ?? null, 'one is too old');
        self::assertSame([], BookingChange::endedBy($open, $cart, '777', self::NOW + 60), 'the store dropped the new line');
    }

    // ── What the line is ───────────────────────────────────────────────

    public function testTheKindOfALine(): void
    {
        self::assertSame('hotel', BookingChange::kindOf(BookingLines::novoton()));
        self::assertSame('hotel', BookingChange::kindOf(BookingLines::sphinx()));
        self::assertSame('package', BookingChange::kindOf(BookingLines::sphinxPackage()));
        self::assertSame('package', BookingChange::kindOf(BookingLines::eurositePackage()));
        self::assertSame('circuit', BookingChange::kindOf(BookingLines::sphinxCircuit()));
        self::assertSame('package', BookingChange::kindOf(BookingLines::sphinxPackage(['booking_type' => 'Package'])), 'in any case');
        self::assertSame('hotel', BookingChange::kindOf(BookingLines::sphinx(['booking_type' => 'cruise'])), 'an unknown word is a stay');
    }

    // ── The page to choose again on ────────────────────────────────────

    /**
     * The address parameters of a line's hotel page.
     *
     * @param array<string, mixed> $line
     * @return array<array-key, mixed>
     */
    private static function query(array $line): array
    {
        $url = BookingChange::returnUrl($line);
        self::assertStringStartsWith('products.view?', $url);
        parse_str(substr($url, strlen('products.view?')), $query);

        return $query;
    }

    public function testAHotelComesBackWithItsDatesAndGuests(): void
    {
        self::assertSame([
            'product_id' => '1201',
            'check_in' => '2027-07-10',
            'check_out' => '2027-07-17',
            'adults' => '2',
            'children' => '1',
            'children_ages' => '7',
            'rooms' => '1',
            'rooms_data' => '[{"adults":2,"children":1,"childrenAges":[7]}]',
        ], self::query(BookingLines::novoton()));
    }

    /** Two adults and no child: the zero and the empty ages are left out, the bar has its own. */
    public function testAHotelWithoutChildren(): void
    {
        self::assertSame([
            'product_id' => '3310',
            'check_in' => '2027-06-05',
            'check_out' => '2027-06-12',
            'adults' => '2',
            'rooms' => '1',
            'rooms_data' => '[{"adults":2,"children":0,"childrenAges":[]}]',
        ], self::query(BookingLines::sphinx()));
    }

    /** Eurosite saves the rooms as JSON and never counts the children: their ages do. */
    public function testRoomsSavedAsJsonAndChildrenCountedByTheirAges(): void
    {
        $query = self::query(BookingLines::eurosite());

        self::assertSame('1', $query['children']);
        self::assertSame('4', $query['children_ages']);
        self::assertSame('[{"adults":2,"children":1,"childrenAges":[4]}]', $query['rooms_data']);
    }

    public function testSeveralRoomsComeBackEachWithItsOwnGuests(): void
    {
        $query = self::query(BookingLines::novotonTwoRooms());

        self::assertSame(['4', '1', '7', '2'], [$query['adults'], $query['children'], $query['children_ages'], $query['rooms']]);
        self::assertSame(
            '[{"adults":2,"children":0,"childrenAges":[]},{"adults":2,"children":1,"childrenAges":[7]}]',
            $query['rooms_data'],
        );
    }

    /** The same from Eurosite's JSON: shared out from the totals, the child would have no room. */
    public function testSeveralRoomsSavedAsJsonComeBackEachWithItsOwnGuests(): void
    {
        $query = self::query(BookingLines::eurosite([
            'adults' => 3,
            'num_rooms' => 2,
            'rooms_data' => '[{"room_name":"Double Room Standard","adults":2,"children":0,"childrenAges":[]},{"room_name":"Single Room","adults":1,"children":1,"childrenAges":[4]}]',
        ]));

        self::assertSame(['3', '1', '4', '2'], [$query['adults'], $query['children'], $query['children_ages'], $query['rooms']]);
        self::assertSame(
            '[{"adults":2,"children":0,"childrenAges":[]},{"adults":1,"children":1,"childrenAges":[4]}]',
            $query['rooms_data'],
        );
    }

    /** A package's rows are the offer's own rooms, with the ages under Sphinx's name. */
    public function testAPackagesRoomsComeBackEachWithItsOwnGuests(): void
    {
        $query = self::query(BookingLines::sphinxPackage([
            'adults' => 3,
            'num_rooms' => 2,
            'rooms_data' => [
                ['code' => '75', 'room_name' => 'Twin Room', 'adults' => 2, 'children_ages' => [7], 'children' => 1],
                ['code' => 'UA-4514', 'room_name' => 'Deluxe Apartment', 'adults' => 1, 'children_ages' => [], 'children' => 0],
            ],
        ]));

        self::assertSame(['3', '1', '2'], [$query['adults'], $query['children'], $query['rooms']]);
        self::assertSame(
            '[{"adults":2,"children":1,"childrenAges":[7]},{"adults":1,"children":0,"childrenAges":[]}]',
            $query['rooms_data'],
        );
    }

    /** One offer of Sphinx for two rooms: the line's one row has the whole party, and beside it are the rooms that were searched. */
    public function testAnOfferOfSeveralRoomsComesBackAsTheRoomsThatWereSearched(): void
    {
        $searched = '[{"adults":2,"children":0,"childrenAges":[]},{"adults":2,"children":1,"childrenAges":[7]}]';
        $party = [
            'adults' => 4,
            'children' => 1,
            'children_ages' => '7',
            'rooms_data' => [['room_name' => 'Double Room Sea View', 'adults' => 4, 'children' => 1, 'childrenAges' => [7]]],
        ];

        $query = self::query(BookingLines::sphinx($party + ['travel_search_rooms' => $searched]));
        self::assertSame(['4', '1', '7', '2', $searched], [$query['adults'], $query['children'], $query['children_ages'], $query['rooms'], $query['rooms_data']]);

        foreach (['', null] as $none) {
            $query = self::query(BookingLines::sphinx($party + ['travel_search_rooms' => $none]));
            self::assertSame(['1', '[{"adults":4,"children":1,"childrenAges":[7]}]'], [$query['rooms'], $query['rooms_data']], 'one room for all of them');
        }
    }

    /** Rows that name the rooms and not who stays in each: the totals stand alone, sharing them out would be a guess. */
    public function testSeveralRoomsThatDoNotSayWhoStaysInEachKeepTheTotalsOnly(): void
    {
        $query = self::query(BookingLines::sphinxPackage([
            'adults' => 4,
            'num_rooms' => 2,
            'rooms_data' => [['room_id' => '75', 'room_name' => 'Double Room'], ['room_id' => '75', 'room_name' => 'Double Room']],
        ]));

        self::assertSame(['4', '1', '7', '2'], [$query['adults'], $query['children'], $query['children_ages'], $query['rooms']]);
        self::assertArrayNotHasKey('rooms_data', $query);
    }

    /** One room whose row counts a child and not the age (an offer without room details): the booking's totals say who stays there. */
    public function testTheOneRoomOfABookingGetsTheBookingsGuests(): void
    {
        $row = ['room_id' => '', 'room_name' => 'Double Room', 'adults' => 2, 'children' => 1];

        self::assertSame(
            '[{"adults":2,"children":1,"childrenAges":[7]}]',
            self::query(BookingLines::sphinxPackage(['rooms_data' => [$row]]))['rooms_data'],
        );
        self::assertSame(
            '[{"adults":2,"children":1,"childrenAges":[7]}]',
            self::query(BookingLines::novoton(['rooms_data' => []]))['rooms_data'],
        );
    }

    /** The number of rooms is the larger of the two the line says: rows without a count, a count without rows. */
    public function testTheNumberOfRoomsComesFromTheRowsOrTheCount(): void
    {
        $two = [['room_name' => 'A', 'adults' => 1], ['room_name' => 'B', 'adults' => 1]];

        self::assertSame('2', self::query(BookingLines::novoton(['num_rooms' => 1, 'rooms_data' => $two]))['rooms']);
        self::assertSame('3', self::query(BookingLines::novoton(['num_rooms' => 3, 'rooms_data' => []]))['rooms']);
        self::assertSame('1', self::query(BookingLines::novoton(['num_rooms' => 0, 'rooms_data' => null]))['rooms']);
    }

    /** Sphinx's line has no departure of its own: the package leaves the day the stay starts. */
    public function testAPackageComesBackWithItsTransportDepartureAndNights(): void
    {
        self::assertSame([
            'product_id' => '3310',
            'transport' => 'bus',
            'departure_date' => '2027-06-05',
            'nights' => '7',
            'adults' => '2',
            'children' => '1',
            'children_ages' => '7',
            'rooms' => '1',
            'rooms_data' => '[{"adults":2,"children":1,"childrenAges":[7]}]',
        ], self::query(BookingLines::sphinxPackage()));
    }

    /**
     * Leaving the evening before the stay: the page asks for the day it
     * leaves and the 6 nights that were searched, not for the check-in and
     * the 5 nights at the hotel, a length its bar does not have.
     */
    public function testAPackageWithItsOwnDepartureAndSearchedNightsKeepsThem(): void
    {
        self::assertSame(5, BookingLines::eurositePackage()['extra']['nights']);
        self::assertSame([
            'product_id' => '7105',
            'transport' => 'flight',
            'departure_id' => '44021',
            'departure_date' => '2027-07-31',
            'nights' => '6',
            'adults' => '2',
            'children' => '1',
            'children_ages' => '4',
            'rooms' => '1',
            'rooms_data' => '[{"adults":2,"children":1,"childrenAges":[4]}]',
        ], self::query(BookingLines::eurositePackage()));
    }

    /** A line that does not say what was searched has the nights of its stay. */
    public function testAPackageWithoutItsSearchedNightsAsksForTheOnesOfTheStay(): void
    {
        foreach ([null, ''] as $searched) {
            self::assertSame('5', self::query(BookingLines::eurositePackage(['search_nights' => $searched]))['nights']);
        }
    }

    /** The page's switch knows "bus" and "flight"; its first choice, the stay alone, has no word in the address. */
    public function testThePackagesTransportIsTheSwitchsWord(): void
    {
        self::assertSame('flight', self::query(BookingLines::sphinxPackage(['transport_type' => 'FLIGHT']))['transport']);
        $stayOnly = self::query(BookingLines::sphinxPackage(['transport_type' => 'hotel-only', 'check_in' => '2027-07-11', 'check_out' => '2027-07-18']));
        self::assertArrayNotHasKey('transport', $stayOnly);
        self::assertSame(['2027-07-11', '2027-07-18'], [$stayOnly['check_in'] ?? '', $stayOnly['check_out'] ?? ''], 'the page opens on the stay alone, with its dates');
        self::assertArrayNotHasKey('transport', self::query(BookingLines::sphinxPackage(['transport_type' => ''])));
        self::assertSame(
            'bus',
            self::query(BookingLines::sphinxPackage(['transport' => 'bus', 'transport_type' => 'flight']))['transport'],
            'eurosite\'s key first, sphinx\'s where that one is missing',
        );
    }

    public function testACircuitComesBackWithItsDepartureAndNoStay(): void
    {
        self::assertSame([
            'product_id' => '4100',
            'departure_id' => '8812',
            'departure_date' => '2027-05-08',
            'adults' => '2',
            'rooms' => '1',
            'rooms_data' => '[{"adults":2,"children":0,"childrenAges":[]}]',
        ], self::query(BookingLines::sphinxCircuit()), 'its days are the departure\'s: no nights, no check-out');
    }

    public function testNoProductNoPage(): void
    {
        self::assertSame('', BookingChange::returnUrl(BookingLines::novoton([], ['product_id' => 0])));
        self::assertSame('', BookingChange::returnUrl([]));
    }

    /** @return array<string, array{mixed, string}> */
    public static function ages(): array
    {
        return [
            'as a text' => ['7,5', '7,5'],
            'as a list' => [[7, 5], '7,5'],
            'with words' => ['7, 5 years old', '7,5'],
            'a baby' => ['0', '0'],
            'none' => ['', ''],
            'missing' => [null, ''],
        ];
    }

    #[DataProvider('ages')]
    public function testTheChildrensAgesHoweverTheyWereSaved(mixed $saved, string $ages): void
    {
        $params = BookingChange::guestParams(['adults' => 2, 'children_ages' => $saved]);

        self::assertSame($ages, $params['children_ages']);
        self::assertSame((string) count($ages === '' ? [] : explode(',', $ages)), $params['children']);
    }

    /** A child whose age nobody saved: the page then asks, and is not told a room that is wrong. */
    public function testAChildWithoutAnAgeIsCountedAndNoRoomIsMadeUp(): void
    {
        self::assertSame(
            ['adults' => '2', 'children' => '1', 'children_ages' => '', 'rooms' => '1', 'rooms_data' => ''],
            BookingChange::guestParams(['adults' => 2, 'children' => 1]),
        );
    }

    // ── Which line the new choice replaces ─────────────────────────────

    /** Another hotel, or any Eurosite booking: the new line has a cart id of its own. */
    public function testANewLineReplacesTheOneBeingChanged(): void
    {
        $cart = [3044526915 => BookingLines::novoton(), 777 => BookingLines::sphinx()];

        self::assertSame(self::CART_ID, BookingChange::replacedLine(self::marker(), $cart, '777', self::NOW + 60));
        self::assertTrue(BookingChange::answers(self::marker(), $cart, '777', self::NOW + 60));
    }

    /** Another room at the same hotel lands on the same cart id: the store has put it in the old one's place. */
    public function testOnTheSameLineNothingIsLeftToReplace(): void
    {
        $cart = [3044526915 => BookingLines::novoton(['novoton_booking_id' => 58])];

        self::assertSame('', BookingChange::replacedLine(self::marker(), $cart, self::CART_ID, self::NOW + 60));
        self::assertTrue(BookingChange::answers(self::marker(), $cart, self::CART_ID, self::NOW + 60), 'and it is still the new choice');
    }

    /** The very same choice again: the one line there is may not be removed as the old one. */
    public function testTheSameBookingOnTheSameLineStays(): void
    {
        $cart = [3044526915 => BookingLines::sphinx()];
        $marker = self::marker('sphinx:912');

        self::assertSame(BookingLines::sphinx(), BookingChange::lineOf($marker, $cart, self::NOW + 60));
        self::assertSame('', BookingChange::replacedLine($marker, $cart, self::CART_ID, self::NOW + 60));
        self::assertTrue(BookingChange::answers($marker, $cart, self::CART_ID, self::NOW + 60));
    }

    /**
     * Sent twice within the hour, Sphinx reuses its booking: the new line has
     * the booking number of the old one. The cart ids tell them apart.
     */
    public function testTheSameBookingNumberOnBothLinesReplacesTheOldLine(): void
    {
        $cart = [3044526915 => BookingLines::sphinx(), 777 => BookingLines::sphinx(['room_name' => 'Family Room'])];

        self::assertSame(self::CART_ID, BookingChange::replacedLine(self::marker('sphinx:912'), $cart, '777', self::NOW + 60));
    }

    /** The guest removed the old booking in another tab: the new one is added, and nothing else leaves the cart. */
    public function testTheOldLineAlreadyGone(): void
    {
        $cart = [777 => BookingLines::sphinx(), 11 => BookingLines::product()];

        self::assertSame('', BookingChange::replacedLine(self::marker(), $cart, '777', self::NOW + 60));
        self::assertFalse(BookingChange::answers(self::marker(), $cart, '777', self::NOW + 60));
    }

    /** Never the wrong line: what holds another booking by now stays in the cart. */
    public function testALineThatHoldsAnotherBookingNowIsNotReplaced(): void
    {
        $cart = [3044526915 => BookingLines::novoton(['novoton_booking_id' => 58]), 777 => BookingLines::sphinx()];

        self::assertSame('', BookingChange::replacedLine(self::marker(), $cart, '777', self::NOW + 60));
        self::assertFalse(BookingChange::answers(self::marker(), $cart, '777', self::NOW + 60));
    }

    public function testNothingIsAnsweredWithoutANewLineOrAnOpenChange(): void
    {
        $cart = [3044526915 => BookingLines::novoton(), 777 => BookingLines::sphinx()];
        $now = self::NOW + 60;

        self::assertFalse(BookingChange::answers(self::marker(), $cart, '888', $now), 'the store would not sell it: it is not in the cart');
        self::assertFalse(BookingChange::answers(self::marker(), $cart, '', $now));
        self::assertFalse(BookingChange::answers(null, $cart, '777', $now), 'no change open');
        self::assertFalse(BookingChange::answers([], $cart, '777', $now));
        self::assertFalse(BookingChange::answers(self::marker(), $cart, '777', self::NOW + 7201), 'too old');
        self::assertFalse(BookingChange::answers(self::marker(), $cart, self::CART_ID, self::NOW + 7201), 'too old, on its own line too');
        self::assertSame('', BookingChange::replacedLine(self::marker(), $cart, '777', self::NOW + 7201));
    }
}
