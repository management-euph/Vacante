<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\Results;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tygh\Addons\TravelCore\Results\CurrentChoice;
use Tygh\Addons\TravelCore\Results\RateOffer;
use Tygh\Addons\TravelCore\Results\RoomResultsBuilder;
use Tygh\Addons\TravelCore\Services\DepositCartLine;
use Tygh\Addons\TravelCore\Services\DepositPlan;
use Tygh\Addons\TravelCore\Services\MoneyFormatter;
use Tygh\Addons\TravelCore\Tests\Support\BookingLines;

/**
 * "Chosen now" on the hotel page while a booking in the cart is being
 * changed. The mark says "you have this one", and takes its button away when
 * booking it again would change nothing: on another room it is a wrong
 * statement about what the guest bought, so every doubt marks nothing.
 *
 * The views are the page's own (RoomResultsBuilder), from rates as the
 * providers' mappers hand them over.
 */
final class CurrentChoiceTest extends TestCase
{
    // ── The hotel pages ────────────────────────────────────────────────

    /**
     * @param list<RateOffer> $rates
     * @return array<string, mixed>
     */
    private static function view(array $rates): array
    {
        $builder = new RoomResultsBuilder(
            new MoneyFormatter(['symbol' => '€', 'after' => 'Y', 'decimals' => 0, 'decimals_separator' => ',', 'thousands_separator' => '.']),
            static fn (string $iso): string => date('d.m.Y', (int) strtotime($iso)),
        );

        return $builder->build($rates, 7, 2, 1);
    }

    /** One of Novoton's rates: a room by its code, the meal in the store's language. */
    private static function novotonRate(string $code, string $title, string $meal, int $rank, float $price): RateOffer
    {
        return new RateOffer(
            roomKey: $code,
            roomName: 'Cameră Dublă',
            mealPlan: $meal,
            price: $price,
            bookUrl: 'novoton_booking.booking_form?room_id=' . rawurlencode($code) . '&price=' . $price,
            roomTitle: $title,
            mealRank: $rank,
            freeCancellationUntil: '2027-06-30',
            roomCode: $code,
        );
    }

    /**
     * Admiral, 10–17 Jul 2027: three double rooms, each with breakfast or all
     * inclusive. BookingLines::novoton() is the second one, all inclusive.
     *
     * @return list<RateOffer>
     */
    private static function admiral(float $booked = 905.0): array
    {
        $rates = [];
        foreach ([
            ['DBL 2+0 DELUXE NO BALCONY', 'Cameră Dublă Deluxe, fără balcon', 615.0, 845.0],
            ['DBL 2+1 DELUXE', 'Cameră Dublă Deluxe', 675.0, $booked],
            ['DBL 2+1 DELUXE SEA SIDE', 'Cameră Dublă Deluxe, spre mare', 735.0, 965.0],
        ] as [$code, $title, $breakfast, $allInclusive]) {
            $rates[] = self::novotonRate($code, $title, 'Mic Dejun Inclus', RateOffer::MEAL_BREAKFAST, $breakfast);
            $rates[] = self::novotonRate($code, $title, 'Ultra All Inclusive', RateOffer::MEAL_ULTRA_ALL_INCLUSIVE, $allInclusive);
        }

        return $rates;
    }

    /** One of Sphinx's or Eurosite's rates: a room by its name alone. */
    private static function namedRate(string $room, string $meal, float $price, bool $free = false): RateOffer
    {
        return new RateOffer(
            roomKey: '|' . mb_strtolower($room),
            roomName: $room,
            mealPlan: $meal,
            price: $price,
            bookUrl: 'sphinx_booking.booking_form?price=' . $price,
            mealRank: RateOffer::MEAL_BREAKFAST,
            nonRefundable: !$free,
            freeCancellation: $free,
        );
    }

    /**
     * What the page searched: the booked stay of BookingLines::novoton().
     *
     * @param array<string, mixed> $other
     * @return array<string, mixed>
     */
    private static function search(array $other = []): array
    {
        return $other + [
            'product_id' => 1201,
            'check_in' => '2027-07-10',
            'check_out' => '2027-07-17',
            'adults' => 2,
            'children_ages' => [7],
            'rooms' => 1,
        ];
    }

    /** @return array<string, mixed> the stay of BookingLines::sphinx() */
    private static function sphinxSearch(): array
    {
        return ['product_id' => 3310, 'check_in' => '2027-06-05', 'check_out' => '2027-06-12', 'adults' => '2', 'children_ages' => '', 'rooms' => '1'];
    }

    /**
     * Every marked option of a view, as [room title, meal, price, booking it again changes nothing].
     *
     * @param array<string, mixed> $view
     * @return list<array{string, string, string, bool}>
     */
    private static function marked(array $view): array
    {
        $marked = [];
        foreach ($view['rooms'] as $room) {
            foreach ($room['options'] as $i => $option) {
                if ($option['current'] ?? false) {
                    self::assertTrue($room['current'], 'its card is marked too');
                    self::assertSame([$i, true], [$room['chosen'], $option['chosen']], 'and opens on it');
                    $marked[] = [$room['title'], $option['meal'], $option['price'], $option['current_same']];
                }
            }
        }

        return $marked;
    }

    // ── The right one ──────────────────────────────────────────────────

    public function testTheRoomAndTheMealInTheCartAreMarkedAndNothingElse(): void
    {
        $view = CurrentChoice::mark(self::view(self::admiral()), BookingLines::novoton(), self::search());

        self::assertSame([['Cameră Dublă Deluxe', 'Ultra All Inclusive', '905 €', true]], self::marked($view));
        self::assertSame([false, true, false], array_column($view['rooms'], 'current'));
        self::assertSame([[false, false], [false, true], [false, false]], array_map(static fn (array $room): array => array_column($room['options'], 'current'), $view['rooms']));
        self::assertSame([[false, false], [false, true], [false, false]], array_map(static fn (array $room): array => array_column($room['options'], 'current_same'), $view['rooms']));
    }

    /** Its card opens on the meal they have, not on the cheapest; the other cards on theirs, as always. */
    public function testOnlyTheirRoomOpensOnAnotherOption(): void
    {
        $before = self::view(self::admiral());
        $after = CurrentChoice::mark($before, BookingLines::novoton(), self::search());

        self::assertSame([0, 0, 0], array_column($before['rooms'], 'chosen'), 'breakfast is the cheapest in every room');
        self::assertSame([0, 1, 0], array_column($after['rooms'], 'chosen'));
        self::assertSame([[true, false], [false, true], [true, false]], array_map(static fn (array $room): array => array_column($room['options'], 'chosen'), $after['rooms']));
    }

    /** Prices, terms, order, links, counts: what the page says of every room stays what the builder said. */
    public function testTheRestOfTheViewStaysAsItWas(): void
    {
        $bare = static function (array $view): array {
            $view['rooms'] = array_map(static function (array $room): array {
                $room['options'] = array_map(static fn (array $option): array => array_diff_key($option, ['current' => 0, 'current_same' => 0, 'chosen' => 0]), $room['options']);

                return array_diff_key($room, ['current' => 0, 'chosen' => 0]);
            }, $view['rooms']);

            return $view;
        };
        $before = self::view(self::admiral());

        self::assertSame($bare($before), $bare(CurrentChoice::mark($before, BookingLines::novoton(), self::search())));
    }

    /** The code tells the rooms apart where the type has one name for all three. */
    public function testARoomIsFoundByItsCodeHoweverItWasWritten(): void
    {
        foreach ([
            'as shown' => ['room_type_display' => 'Cameră Dublă (DBL 2+1 DELUXE)'],
            'in English' => ['room_type_display' => 'Double Room (DBL 2+1 DELUXE)'],
            'with the plus of an address' => ['room_type_display' => 'Cameră Dublă (DBL 2%2B1 DELUXE)'],
            'the code alone' => ['room_type_display' => '', 'room_name' => 'DBL 2+1 DELUXE'],
            'its id alone' => ['room_type_display' => '', 'room_name' => '', 'room_id' => 'DBL 2%2b1 DELUXE'],
            'in small letters' => ['room_type_display' => 'cameră dublă (dbl 2+1  deluxe)'],
        ] as $how => $room) {
            self::assertSame(
                [['Cameră Dublă Deluxe', 'Ultra All Inclusive', '905 €', true]],
                self::marked(CurrentChoice::mark(self::view(self::admiral()), BookingLines::novoton($room), self::search())),
                $how,
            );
        }
    }

    /** Sphinx's rooms have a name and no code. */
    public function testARoomWithoutACodeIsFoundByItsName(): void
    {
        $view = self::view([
            self::namedRate('Double Room', 'Bed & Breakfast', 590.0),
            self::namedRate('Double Room Sea View', 'Bed & Breakfast', 640.0),
            self::namedRate('Double Room Sea View', 'Half Board', 720.0),
        ]);

        self::assertSame(
            [['Double Room Sea View', 'Bed & Breakfast', '640 €', true]],
            self::marked(CurrentChoice::mark($view, BookingLines::sphinx(), self::sphinxSearch())),
        );
        self::assertSame(
            [['Double Room Sea View', 'Half Board', '720 €', true]],
            self::marked(CurrentChoice::mark($view, BookingLines::sphinx(['room_type_display' => 'DOUBLE ROOM SEA VIEW', 'board_name' => 'HALF BOARD'], ['price' => 720.0]), self::sphinxSearch())),
            'in the supplier\'s capitals',
        );
    }

    /** @return array<string, mixed> the stay of BookingLines::eurosite() */
    private static function eurositeSearch(): array
    {
        return ['product_id' => 7105, 'check_in' => '2027-08-01', 'check_out' => '2027-08-06', 'adults' => 2, 'children_ages' => [4], 'rooms' => 1];
    }

    /** Eurosite's say the type, and between brackets what the hotel calls it: no code, a part of the name. */
    public function testABracketInANameIsPartOfIt(): void
    {
        $view = self::view([
            self::namedRate('Cameră dublă', 'Mic dejun (BB)', 640.0),
            self::namedRate('Cameră dublă (Double Room Sea View)', 'Mic dejun (BB)', 702.0),
            self::namedRate('Apartament', 'Mic dejun (BB)', 1120.0),
        ]);

        foreach ([['Cameră dublă', 640.0, '640 €'], ['Cameră dublă (Double Room Sea View)', 702.0, '702 €'], ['Apartament', 1120.0, '1.120 €']] as [$room, $price, $text]) {
            self::assertSame(
                [[$room, 'Mic dejun (BB)', $text, true]],
                self::marked(CurrentChoice::mark($view, BookingLines::eurosite(['room_name' => $room], ['price' => $price]), self::eurositeSearch())),
                $room,
            );
        }
    }

    /** At another price only the name is left to find the room by: the whole of it, or the plain room would answer too. */
    public function testARoomNamedWithABracketIsFoundAtAnotherPrice(): void
    {
        $view = self::view([
            self::namedRate('Cameră dublă', 'Mic dejun (BB)', 640.0),
            self::namedRate('Cameră dublă (Double Room Sea View)', 'Mic dejun (BB)', 715.0),
        ]);
        $sphinx = self::view([
            self::namedRate('Double Room', 'Bed & Breakfast', 590.0),
            self::namedRate('Double Room (Sea View)', 'Bed & Breakfast', 655.0),
        ]);

        self::assertSame(
            [['Cameră dublă (Double Room Sea View)', 'Mic dejun (BB)', '715 €', false]],
            self::marked(CurrentChoice::mark($view, BookingLines::eurosite(['room_name' => 'Cameră dublă (Double Room Sea View)'], ['price' => 702.0]), self::eurositeSearch())),
        );
        self::assertSame(
            [['Cameră dublă', 'Mic dejun (BB)', '640 €', false]],
            self::marked(CurrentChoice::mark($view, BookingLines::eurosite(['room_name' => 'Cameră dublă'], ['price' => 625.0]), self::eurositeSearch())),
        );
        self::assertSame(
            [['Double Room (Sea View)', 'Bed & Breakfast', '655 €', false]],
            self::marked(CurrentChoice::mark($sphinx, BookingLines::sphinx(['room_id' => 'Double Room (Sea View)', 'room_name' => 'Double Room (Sea View)', 'room_type_display' => 'Double Room (Sea View)']), self::sphinxSearch())),
        );
    }

    /** One room and meal sold on two terms: the guest has the one at the price they agreed to. */
    public function testOfTwoTermsThePriceTellsWhichOne(): void
    {
        $view = self::view([
            self::namedRate('Double Room Sea View', 'Bed & Breakfast', 640.0),
            self::namedRate('Double Room Sea View', 'Bed & Breakfast', 690.0, free: true),
        ]);
        self::assertCount(2, $view['rooms'][0]['options'], 'one card, two choices');

        foreach ([[640.0, '640 €'], [690.0, '690 €']] as [$price, $text]) {
            self::assertSame(
                [['Double Room Sea View', 'Bed & Breakfast', $text, true]],
                self::marked(CurrentChoice::mark($view, BookingLines::sphinx([], ['price' => $price]), self::sphinxSearch())),
            );
        }
    }

    /** The line's price is the deposit there; the page shows full prices. */
    public function testADepositLineIsComparedByItsFullPrice(): void
    {
        $plan = DepositPlan::fromSaved(['ratio' => 0.3, 'balance_due' => '2027-06-10']);
        self::assertNotNull($plan);
        $line = DepositCartLine::apply(BookingLines::novoton(), $plan);
        self::assertSame(271.5, $line['price']);

        self::assertSame(
            [['Cameră Dublă Deluxe', 'Ultra All Inclusive', '905 €', true]],
            self::marked(CurrentChoice::mark(self::view(self::admiral()), $line, self::search())),
        );
    }

    // ── The price moved since ──────────────────────────────────────────

    /** Still their room, but now another price: marked, and the button stays, as booking it is a choice again. */
    public function testAtAnotherPriceTheOptionIsMarkedAndKeepsItsButton(): void
    {
        $view = CurrentChoice::mark(self::view(self::admiral(booked: 940.0)), BookingLines::novoton(), self::search());

        self::assertSame([['Cameră Dublă Deluxe', 'Ultra All Inclusive', '940 €', false]], self::marked($view));
        self::assertStringContainsString('price=940', $view['rooms'][1]['options'][1]['book_url']);
    }

    /** What another meal of the room costs now is no sign: the meal's name decides. */
    public function testAnotherMealAtTheOldPriceIsNotTheirs(): void
    {
        $rates = [
            self::novotonRate('DBL 2+1 DELUXE', 'Cameră Dublă Deluxe', 'Demipensiune', RateOffer::MEAL_HALF_BOARD, 905.0),
            self::novotonRate('DBL 2+1 DELUXE', 'Cameră Dublă Deluxe', 'Ultra All Inclusive', RateOffer::MEAL_ULTRA_ALL_INCLUSIVE, 1010.0),
        ];

        self::assertSame(
            [['Cameră Dublă Deluxe', 'Ultra All Inclusive', '1.010 €', false]],
            self::marked(CurrentChoice::mark(self::view($rates), BookingLines::novoton(), self::search())),
        );
    }

    /** Half a cent, from a currency's coefficient, is the same price; half a euro is not. */
    public function testAPriceIsTheSameToTheCent(): void
    {
        self::assertSame(
            [true],
            array_column(self::marked(CurrentChoice::mark(self::view(self::admiral(booked: 905.004)), BookingLines::novoton(), self::search())), 3),
        );
        foreach ([905.5, 904.5, 906.0] as $now) {
            self::assertSame(
                [false],
                array_column(self::marked(CurrentChoice::mark(self::view(self::admiral(booked: $now)), BookingLines::novoton(), self::search())), 3),
                (string) $now,
            );
        }
    }

    /**
     * The line in Romanian, the page in English: only the price is left to
     * tell the meals apart, and it does.
     */
    public function testAMealNamedOtherwiseIsFoundByItsPrice(): void
    {
        $view = self::view([
            self::novotonRate('DBL 2+1 DELUXE', 'Double Room Deluxe', 'Bed & Breakfast', RateOffer::MEAL_BREAKFAST, 675.0),
            self::novotonRate('DBL 2+1 DELUXE', 'Double Room Deluxe', 'Half Board', RateOffer::MEAL_HALF_BOARD, 760.0),
        ]);
        $line = BookingLines::novoton(['board_name' => 'Mic Dejun Inclus (BB)'], ['price' => 675.0]);

        self::assertSame([['Double Room Deluxe', 'Bed & Breakfast', '675 €', true]], self::marked(CurrentChoice::mark($view, $line, self::search())));
    }

    // ── Nothing is marked ──────────────────────────────────────────────

    /** Two terms of the meal they have, neither at their price: which one they hold cannot be told. */
    public function testOfTwoTermsWithoutTheirPriceNeitherIsMarked(): void
    {
        $view = self::view([
            self::namedRate('Double Room Sea View', 'Bed & Breakfast', 655.0),
            self::namedRate('Double Room Sea View', 'Bed & Breakfast', 705.0, free: true),
        ]);

        self::assertSame($view, CurrentChoice::mark($view, BookingLines::sphinx(), self::sphinxSearch()));
    }

    /** Two terms at the very price they paid: the line does not say which, and the other one is another contract. */
    public function testOfTwoTermsAtOnePriceNeitherIsMarked(): void
    {
        $view = self::view([
            self::namedRate('Double Room Sea View', 'Bed & Breakfast', 640.0, free: true),
            self::namedRate('Double Room Sea View', 'Bed & Breakfast', 640.0),
        ]);
        self::assertCount(2, $view['rooms'][0]['options']);

        self::assertSame($view, CurrentChoice::mark($view, BookingLines::sphinx(), self::sphinxSearch()));
    }

    /** Nor is it the half board that costs now what they paid: the page does have their meal, and this is another. */
    public function testTheirPriceOnAnotherMealIsNoAnswerWhileTheirsIsThere(): void
    {
        $view = self::view([
            self::namedRate('Double Room Sea View', 'Bed & Breakfast', 600.0),
            self::namedRate('Double Room Sea View', 'Bed & Breakfast', 620.0, free: true),
            self::namedRate('Double Room Sea View', 'Half Board', 640.0),
        ]);
        self::assertCount(3, $view['rooms'][0]['options']);

        self::assertSame($view, CurrentChoice::mark($view, BookingLines::sphinx(), self::sphinxSearch()));
    }

    /** No meal by that name, and their price on two others: a guess, so no. */
    public function testTwoOtherMealsAtTheirPriceAreNoAnswer(): void
    {
        $view = self::view([
            self::novotonRate('DBL 2+1 DELUXE', 'Double Room Deluxe', 'Half Board', RateOffer::MEAL_HALF_BOARD, 905.0),
            self::novotonRate('DBL 2+1 DELUXE', 'Double Room Deluxe', 'Full Board', RateOffer::MEAL_FULL_BOARD, 905.0),
        ]);

        self::assertSame($view, CurrentChoice::mark($view, BookingLines::novoton(['board_name' => 'Tot inclus']), self::search()));
    }

    /** Sold out meanwhile: the other rooms, at whatever price, are not theirs. */
    public function testARoomThatIsGoneMarksNoOther(): void
    {
        $view = self::view(array_values(array_filter(self::admiral(), static fn (RateOffer $rate): bool => $rate->roomCode !== 'DBL 2+1 DELUXE')));

        self::assertSame($view, CurrentChoice::mark($view, BookingLines::novoton(), self::search()));
        self::assertSame($view, CurrentChoice::mark($view, BookingLines::novoton([], ['price' => 965.0]), self::search()), 'the same price in another room');
    }

    /**
     * Without codes too: the plain double room is not the one with the sea
     * view that is sold out, nor the other way round.
     */
    public function testARoomThatIsGoneIsNotTheOneNamedLikeIt(): void
    {
        $plain = 'Cameră dublă';
        $seaView = 'Cameră dublă (Double Room Sea View)';

        foreach ([[$seaView, $plain], [$plain, $seaView]] as [$booked, $left]) {
            $view = self::view([self::namedRate($left, 'Mic dejun (BB)', 640.0), self::namedRate('Apartament', 'Mic dejun (BB)', 1120.0)]);

            foreach ([702.0, 640.0] as $price) {
                self::assertSame(
                    $view,
                    CurrentChoice::mark($view, BookingLines::eurosite(['room_name' => $booked], ['price' => $price]), self::eurositeSearch()),
                    "{$booked}, {$price}",
                );
            }
        }
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function otherSearches(): array
    {
        return [
            'another hotel' => [['product_id' => 1202]],
            'another arrival' => [['check_in' => '2027-07-11']],
            'another departure' => [['check_out' => '2027-07-18']],
            'one adult more' => [['adults' => 3]],
            'the child a year older' => [['children_ages' => [8]]],
            'without the child' => [['children_ages' => []]],
            'a second child' => [['children_ages' => '7,4']],
            'two rooms' => [['rooms' => 2]],
        ];
    }

    /** @param array<string, mixed> $other */
    #[DataProvider('otherSearches')]
    public function testAnotherSearchIsLeftAlone(array $other): void
    {
        $view = self::view(self::admiral());

        self::assertSame($view, CurrentChoice::mark($view, BookingLines::novoton(), self::search($other)));
    }

    /**
     * A package or a circuit to the same hotel, room, meal, days and guests,
     * at the same price: its price has a journey in it, so it is another thing.
     */
    public function testAPackageAndACircuitAreNoRoomOfThisPage(): void
    {
        $view = self::view(self::admiral());
        $asBooked = BookingLines::novoton();
        self::assertCount(1, self::marked(CurrentChoice::mark($view, $asBooked, self::search())));

        foreach (['package', 'circuit'] as $kind) {
            self::assertSame($view, CurrentChoice::mark($view, BookingLines::novoton(['booking_type' => $kind]), self::search()), $kind);
        }
    }

    /** Several rooms are chosen room by room, on cards of their own: none of them is "the" booking. */
    public function testABookingOfSeveralRoomsIsLeftAlone(): void
    {
        $view = self::view(self::admiral());

        foreach ([2, 1] as $rooms) {
            self::assertSame($view, CurrentChoice::mark($view, BookingLines::novotonTwoRooms(), self::search(['adults' => 4, 'rooms' => $rooms])));
        }
    }

    public function testAPageWithoutRoomsIsLeftAlone(): void
    {
        $empty = self::view([]);

        self::assertSame([], $empty['rooms']);
        self::assertSame($empty, CurrentChoice::mark($empty, BookingLines::novoton(), self::search()));
        self::assertSame([], CurrentChoice::mark([], BookingLines::novoton(), self::search()), 'a provider\'s "no results"');
    }

    /** The ages come as the search wrote them: a list or a text, in the order the guest typed. */
    public function testTheChildrensAgesInAnyOrder(): void
    {
        $line = BookingLines::novoton(['children' => 2, 'children_ages' => '7,5', 'rooms_data' => [['adults' => 2, 'children' => 2, 'childrenAges' => [7, 5]]]]);

        foreach (['7,5', '5,7', [5, 7], ['7', '5']] as $ages) {
            self::assertCount(1, self::marked(CurrentChoice::mark(self::view(self::admiral()), $line, self::search(['children_ages' => $ages]))));
        }
        self::assertSame([], self::marked(CurrentChoice::mark(self::view(self::admiral()), $line, self::search(['children_ages' => '7,7']))));
    }

    // ── Behind "see all" ───────────────────────────────────────────────

    /**
     * Six room types by price: two of them wait behind "see all".
     *
     * @return list<RateOffer>
     */
    private static function sixRooms(): array
    {
        $rates = [];
        foreach ([
            ['Economy Room', 500.0], ['Double Room', 590.0], ['Double Room Garden View', 610.0],
            ['Triple Room', 630.0], ['Double Room Sea View', 640.0], ['Family Room', 880.0],
        ] as [$room, $price]) {
            $rates[] = self::namedRate($room, 'Bed & Breakfast', $price);
        }

        return $rates;
    }

    /** The guest looks for what they have: its card is on the page at once, and "see all" counts the others. */
    public function testTheirRoomIsNeverBehindSeeAll(): void
    {
        $before = self::view(self::sixRooms());
        self::assertSame(['count' => 2, 'names' => 'Double Room Sea View, Family Room', 'from' => '640 €'], $before['more']);

        $after = CurrentChoice::mark($before, BookingLines::sphinx(), self::sphinxSearch());

        self::assertSame([['Double Room Sea View', 'Bed & Breakfast', '640 €', true]], self::marked($after));
        self::assertSame([false, false, false, false, false, true], array_column($after['rooms'], 'more'));
        self::assertSame(['count' => 1, 'names' => 'Family Room', 'from' => '880 €'], $after['more']);
        self::assertSame(array_column($before['rooms'], 'title'), array_column($after['rooms'], 'title'), 'in the same order, by price');
    }

    /** It was the only one hidden: nothing is left to see, so no "see all". */
    public function testWithNothingLeftToHideSeeAllGoes(): void
    {
        $view = CurrentChoice::mark(self::view(array_slice(self::sixRooms(), 0, 5)), BookingLines::sphinx(), self::sphinxSearch());

        self::assertSame([false, false, false, false, false], array_column($view['rooms'], 'more'));
        self::assertNull($view['more']);
    }

    /** A room among the first four changes nothing of what waits behind "see all". */
    public function testARoomAlreadyShownLeavesSeeAllAsItWas(): void
    {
        $before = self::view(self::sixRooms());
        $line = BookingLines::sphinx(['room_name' => 'Triple Room', 'room_type_display' => 'Triple Room'], ['price' => 630.0]);

        $after = CurrentChoice::mark($before, $line, self::sphinxSearch());

        self::assertSame([['Triple Room', 'Bed & Breakfast', '630 €', true]], self::marked($after));
        self::assertSame(array_column($before['rooms'], 'more'), array_column($after['rooms'], 'more'));
        self::assertSame($before['more'], $after['more']);
    }
}
