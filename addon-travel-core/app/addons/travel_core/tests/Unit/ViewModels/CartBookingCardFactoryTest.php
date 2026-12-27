<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\ViewModels;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\TravelCore\Dto\Hotel\HotelSeoData;
use Tygh\Addons\TravelCore\Services\MoneyFormatter;
use Tygh\Addons\TravelCore\ViewModels\CartBookingCardFactory;

/**
 * The checkout / cart booking card: every value prepared once, for every
 * provider, so the template carries no provider branch and no arithmetic.
 */
final class CartBookingCardFactoryTest extends TestCase
{
    private static function factory(string $today = '2026-09-30'): CartBookingCardFactory
    {
        $usd = new MoneyFormatter(['symbol' => '$', 'after' => 'N', 'decimals' => 2, 'decimals_separator' => '.', 'thousands_separator' => ',']);

        return new CartBookingCardFactory($usd, $today, '%m/%d/%Y');
    }

    /**
     * The line from the checkout screenshot: novoton, one room, two adults.
     * The store's product is "Admiral Hotel"; the supplier calls it "ADMIRAL".
     *
     * @param array<string, mixed> $extra
     * @return array<string, mixed>
     */
    private static function line(array $extra = [], float $price = 468.75): array
    {
        return [
            'product_id' => 42,
            'product' => 'Admiral Hotel',
            'price' => $price,
            'extra' => $extra + [
                'travel_booking' => true,
                'novoton_booking' => true,
                'novoton_booking_id' => 17,
                'hotel_name' => 'ADMIRAL',
                'room_type_display' => 'Double Room (DBL 2+0 DELUXE NO BALCONY)',
                'board_name' => 'Ultra All Inclusive (ULTRA ALL INCL)',
                'check_in' => '2026-10-05',
                'check_out' => '2026-10-11',
                'nights' => 6,
                'adults' => 2,
                'children' => 0,
                'num_rooms' => 1,
                'guests_data' => json_encode([
                    'room1_adult_1' => ['name' => 'Ion Popescu', 'type' => 'adult', 'room' => 1, 'is_holder' => 1],
                    'room1_adult_2' => ['first_name' => 'Maria', 'last_name' => 'Popescu', 'type' => 'adult', 'room' => 1, 'is_holder' => 0],
                ]),
                'total_price' => 468.75,
            ],
        ];
    }

    private static function hotel(?string $address = 'Golden Sands Resort, 9007 Varna', ?float $latitude = null, ?float $longitude = null): HotelSeoData
    {
        return new HotelSeoData(
            hotelId: '123',
            providerName: 'novoton',
            name: 'ADMIRAL HOTEL',
            classification: 5,
            city: 'GOLDEN SANDS',
            country: 'Bulgaria',
            address: $address,
            latitude: $latitude,
            longitude: $longitude,
        );
    }

    private static function mapSearch(string $place): string
    {
        return 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($place);
    }

    public function testNonTravelLinesGetNoCard(): void
    {
        self::assertSame([], self::factory()->build(['product_id' => 1, 'price' => 10.0, 'extra' => []]));
    }

    public function testSingleRoomCardFromTheCheckoutScreenshot(): void
    {
        $card = self::factory()->build(self::line(), '991', self::hotel(), ['icon' => ['image_path' => 'x.jpg']]);

        // Hotel identity: the product's name, the owner's stars and destination
        // (never the street address — too long for the sidebar).
        self::assertSame('Admiral Hotel', $card['hotel']['name']);
        self::assertSame(5, $card['hotel']['stars']);
        self::assertSame('Golden Sands, Bulgaria', $card['hotel']['location']);
        self::assertSame(['icon' => ['image_path' => 'x.jpg']], $card['hotel']['image_pair']);

        // Store date format, weekday as its own label.
        self::assertSame(['date' => '10/05/2026', 'weekday' => 'Monday'], $card['check_in']);
        self::assertSame(['date' => '10/11/2026', 'weekday' => 'Sunday'], $card['check_out']);
        self::assertTrue($card['show_weekday']);
        self::assertSame(6, $card['nights']);
        self::assertSame('$468.75', $card['price']);
        self::assertSame('$78.13', $card['per_night']);

        // One party line, supplier codes split off the names.
        self::assertSame(1, $card['rooms']);
        self::assertSame(2, $card['adults']);
        self::assertSame(0, $card['children']);
        self::assertSame(['name' => 'Double Room', 'code' => 'DBL 2+0 DELUXE NO BALCONY'], $card['room']);
        self::assertSame('Ultra All Inclusive', $card['board']);
        self::assertSame([], $card['room_list']);

        self::assertSame(2, $card['guest_count']);
        self::assertSame('Ion Popescu', $card['lead_guest']);
        self::assertTrue($card['guests'][0]['is_holder']);
        self::assertSame('Popescu Maria', $card['guests'][1]['name'], 'no display name: "last first", as before');

        self::assertSame('novoton_booking.edit_booking?booking_id=17&cart_id=991', $card['edit_url']);
        self::assertFalse($card['has_terms']);
        self::assertSame('', $card['cancel']['state']);
        self::assertSame([], $card['deposit']);
        self::assertSame([], $card['price_change']);
    }

    public function testWeekdayIsNotRepeatedWhenTheStoreFormatPrintsIt(): void
    {
        $usd = new MoneyFormatter(['symbol' => '$']);
        $card = (new CartBookingCardFactory($usd, '2026-09-30', '%a, %d %b %Y'))->build(self::line());

        self::assertFalse($card['show_weekday']);
        self::assertSame('Mon, 05 Oct 2026', $card['check_in']['date']);
    }

    public function testHotelFallsBackToTheLineWhenNoProviderOwnsTheProduct(): void
    {
        $card = self::factory()->build(self::line([
            'hotel_name' => '',
            'hotel_city' => 'NISIPURILE DE AUR',
            'hotel_country' => 'Bulgaria',
        ]));

        self::assertSame('Admiral Hotel', $card['hotel']['name']);
        self::assertSame(0, $card['hotel']['stars']);
        self::assertSame('Nisipurile De Aur, Bulgaria', $card['hotel']['location']);
    }

    /**
     * One name for the hotel everywhere the customer looks: the product's, as
     * on the hotel page. The supplier's ("ADMIRAL") shows only for a line
     * that has no other: a product deleted since, a row without its name.
     */
    public function testTheProductsNameComesFirstTheSuppliersLast(): void
    {
        $line = self::line();
        self::assertSame('Admiral Hotel', self::factory()->build($line, '', self::hotel())['hotel']['name'], "the product's");

        $line['product'] = '';
        self::assertSame('ADMIRAL HOTEL', self::factory()->build($line, '', self::hotel())['hotel']['name'], "no product name: the hotel record's");
        self::assertSame('ADMIRAL', self::factory()->build($line)['hotel']['name'], 'neither: the booked one');

        unset($line['product']);
        self::assertSame('ADMIRAL', self::factory()->build($line)['hotel']['name']);
    }

    /** CS-Cart keeps product names with their entities; the template escapes them itself. */
    public function testAProductsNameIsPlainText(): void
    {
        self::assertSame('Porto Bello Resort & Spa', CartBookingCardFactory::plainName('Porto Bello Resort &amp; Spa'));
        self::assertSame("L'Azur", CartBookingCardFactory::plainName('L&#039;Azur'));
        self::assertSame('Hotel Nisipurile de Aur – «Riviera»', CartBookingCardFactory::plainName('Hotel Nisipurile de Aur &ndash; &laquo;Riviera&raquo;'));
        self::assertSame('Admiral Hotel', CartBookingCardFactory::plainName(" <b>Admiral</b> Hotel\n"));
        self::assertSame('', CartBookingCardFactory::plainName('  '));
        self::assertSame('', CartBookingCardFactory::plainName('<br>'));
        self::assertSame('', CartBookingCardFactory::plainName(null));
        self::assertSame('', CartBookingCardFactory::plainName(['Admiral Hotel']), 'not a name');

        $line = self::line();
        $line['product'] = 'Porto Bello Resort &amp; Spa';
        $card = self::factory()->build($line, '', self::hotel(null));
        self::assertSame('Porto Bello Resort & Spa', $card['hotel']['name']);
        self::assertSame('Porto Bello Resort & Spa, Golden Sands, Bulgaria', $card['hotel']['copy_text'], 'copied as read, no entity');
    }

    /**
     * A click on the address copies the hotel's name and the whole address,
     * the street too, although the card shows the destination alone.
     */
    public function testTheAddressIsCopiedWithTheNameAndTheStreet(): void
    {
        $hotel = self::factory()->build(self::line(), '', self::hotel())['hotel'];

        self::assertSame('Golden Sands, Bulgaria', $hotel['location'], 'shown');
        self::assertSame('Admiral Hotel, Golden Sands Resort, 9007 Varna, Golden Sands, Bulgaria', $hotel['copy_text'], 'copied');
        self::assertSame(self::mapSearch('Admiral Hotel, Golden Sands Resort, 9007 Varna, Golden Sands, Bulgaria'), $hotel['map_url'], 'the map looks for the same words');
    }

    public function testWithoutAStreetTheDestinationIsCopied(): void
    {
        foreach ([null, '', ' , '] as $street) {
            $hotel = self::factory()->build(self::line(), '', self::hotel($street))['hotel'];

            self::assertSame('Golden Sands, Bulgaria', $hotel['location']);
            self::assertSame('Admiral Hotel, Golden Sands, Bulgaria', $hotel['copy_text']);
            self::assertSame(self::mapSearch('Admiral Hotel, Golden Sands, Bulgaria'), $hotel['map_url']);
        }
    }

    /** The map opens on the hotel's own point when the provider knows it, else on a search. */
    public function testTheMapUsesTheHotelsCoordinates(): void
    {
        $pin = self::factory()->build(self::line(), '', self::hotel(latitude: 43.28512, longitude: 28.04213))['hotel'];
        self::assertSame('https://www.google.com/maps?q=43.28512,28.04213', $pin['map_url']);
        self::assertSame('Admiral Hotel, Golden Sands Resort, 9007 Varna, Golden Sands, Bulgaria', $pin['copy_text'], 'the words are copied, not the point');

        $zero = self::factory()->build(self::line(), '', self::hotel(null, 0.0, 0.0))['hotel'];
        self::assertSame(self::mapSearch('Admiral Hotel, Golden Sands, Bulgaria'), $zero['map_url'], '0, 0 is no place');
    }

    /** Novoton writes the destination on the line itself; it serves when the hotel record has none. */
    public function testTheLinesOwnDestinationIsShownCopiedAndMapped(): void
    {
        $line = self::line(['hotel_city' => 'GOLDEN SANDS', 'hotel_region' => 'VARNA', 'hotel_country' => 'BULGARIA']);

        $alone = self::factory()->build($line)['hotel'];
        self::assertSame('Golden Sands, Varna, Bulgaria', $alone['location']);
        self::assertSame('Admiral Hotel, Golden Sands, Varna, Bulgaria', $alone['copy_text']);
        self::assertSame(self::mapSearch('Admiral Hotel, Golden Sands, Varna, Bulgaria'), $alone['map_url']);

        // A record that knows only the hotel's point still gives the map its pin.
        $bare = new HotelSeoData(hotelId: '123', providerName: 'novoton', name: 'ADMIRAL', latitude: 43.28512, longitude: 28.04213);
        $placed = self::factory()->build($line, '', $bare)['hotel'];
        self::assertSame('Golden Sands, Varna, Bulgaria', $placed['location']);
        self::assertSame('Admiral Hotel, Golden Sands, Varna, Bulgaria', $placed['copy_text']);
        self::assertSame('https://www.google.com/maps?q=43.28512,28.04213', $placed['map_url']);
    }

    /** No place known: no address line, so nothing to copy and no map beside it. */
    public function testWithoutADestinationThereIsNothingToCopy(): void
    {
        $street = new HotelSeoData(hotelId: '123', providerName: 'novoton', name: 'ADMIRAL', address: 'Str. Plajei 1');
        self::assertSame('', self::factory()->build(self::line(), '', $street)['hotel']['copy_text'], 'a street in no town');

        $hotel = self::factory()->build(self::line())['hotel'];

        self::assertSame('', $hotel['location']);
        self::assertSame('', $hotel['copy_text']);
        self::assertSame('', $hotel['map_url']);
    }

    public function testChildrenAreCountedFromTheirAgesWhenTheLineHasNoCount(): void
    {
        // eurosite: children_ages "5,9", no children count.
        $card = self::factory()->build(self::line(['children' => 0, 'children_ages' => '5,9']));

        self::assertSame(2, $card['children']);
        self::assertSame('5, 9', $card['children_ages']);
    }

    public function testEditLinkFollowsTheProviderAndEurositeHasNone(): void
    {
        $sphinx = self::factory()->build(self::line([
            'travel_provider' => 'sphinx',
            'travel_booking_id' => 5,
            'novoton_booking_id' => 0,
        ]), 'abc');
        self::assertSame('sphinx_booking.edit_booking?booking_id=5&cart_id=abc', $sphinx['edit_url']);

        $eurosite = self::factory()->build(self::line(['novoton_booking_id' => 0, 'eurosite_booking_id' => 9]));
        self::assertSame('', $eurosite['edit_url']);
    }

    public function testFreeCancellationHeadlineWithWhatFollows(): void
    {
        $card = self::factory()->build(self::line(), '', null, [], [
            'cancel_windows' => [
                ['to' => '2026-10-01', 'percent' => 0],
                ['to' => '2026-10-04', 'percent' => 50],
                ['to' => null, 'percent' => 100, 'no_show' => true],
            ],
            'payment_rows' => [['due' => null, 'percent' => 100]],
        ]);

        self::assertTrue($card['has_terms']);
        self::assertSame('free', $card['cancel']['state']);
        self::assertSame('10/01/2026', $card['cancel']['free_until']);
        self::assertSame('50%', $card['cancel']['then']['percent_label']);
        self::assertSame('$234.38', $card['cancel']['then']['amount_label']);
        self::assertCount(3, $card['terms']['cancel_steps']);
        self::assertCount(1, $card['terms']['payment_steps']);
        self::assertSame([], $card['terms']['cancel_lines'], 'prose only without a timeline');
    }

    public function testTheProvidersDeadlineHourArrivalAndNightPricesReachTheTimeline(): void
    {
        // Novoton (cartTerms' cancel_meta): a deadline day ends at 23:59, the
        // last period runs through the arrival, "2 nights" is the first two.
        $windows = [
            ['to' => '2026-10-01', 'percent' => 0],
            ['to' => '2026-10-04', 'nights' => 2],
            ['to' => '2026-10-05', 'percent' => 100],
        ];
        $card = self::factory()->build(self::line(), '', null, [], [
            'cancel_windows' => $windows,
            'cancel_meta' => ['cutoff' => '23:59', 'check_in' => '2026-10-05', 'night_shares' => [0.16, 0.16, 0.16, 0.16, 0.16, 0.16]],
        ]);

        $steps = $card['terms']['cancel_steps'];
        self::assertSame('23:59', $card['terms']['cancel_cutoff']);
        self::assertSame(['23:59', '23:59', '23:59'], array_column($steps, 'to_time'));
        self::assertSame(['tomorrow', '', ''], array_column($steps, 'to_rel'));
        self::assertSame([false, false, true], array_column($steps, 'is_last'));
        self::assertTrue($steps[2]['from_arrival']);
        self::assertSame('$150.00', $steps[1]['amount_label'], 'the first two nights, exact: 32% of $468.75');
        self::assertFalse($steps[1]['approx']);

        // What is not a deadline hour or a list of shares is left out: the
        // average night again, no hour, the note gone.
        $bad = self::factory()->build(self::line(), '', null, [], [
            'cancel_windows' => $windows,
            'cancel_meta' => ['cutoff' => '25:00', 'night_shares' => [0.14, 'x', 0.16, 0.16, 0.16, 0.16]],
        ]);
        self::assertSame('', $bad['terms']['cancel_cutoff']);
        self::assertSame(['', '', ''], array_column($bad['terms']['cancel_steps'], 'to_time'));
        self::assertSame('$156.25', $bad['terms']['cancel_steps'][1]['amount_label']);
        self::assertTrue($bad['terms']['cancel_steps'][1]['approx']);
        self::assertNotContains(true, array_column($bad['terms']['cancel_steps'], 'is_last'), 'no arrival, no last period');
    }

    public function testCancellingAlreadyCostsSomething(): void
    {
        $partial = self::factory()->build(self::line(), '', null, [], [
            'cancel_windows' => [['from' => '2026-09-20', 'to' => '2026-10-04', 'percent' => 30]],
        ]);
        self::assertSame('partial', $partial['cancel']['state']);
        self::assertSame('', $partial['cancel']['free_until']);
        self::assertSame('30%', $partial['cancel']['now']['percent_label']);

        $full = self::factory()->build(self::line(), '', null, [], [
            'cancel_windows' => [['from' => '2026-09-20', 'to' => '2026-10-11', 'percent' => 100]],
        ]);
        self::assertSame('full', $full['cancel']['state']);
    }

    public function testProseTermsWhenTheProviderHasNoStructuredOnes(): void
    {
        $card = self::factory()->build(self::line(), '', null, [], [
            'cancel_lines' => ['Free cancellation until 01.10.2026', ' ', 'Then 100%'],
            'payment_lines' => ['100% on booking'],
        ]);

        self::assertTrue($card['has_terms']);
        self::assertSame('', $card['cancel']['state']);
        self::assertSame(['Free cancellation until 01.10.2026', 'Then 100%'], $card['terms']['cancel_lines']);
        self::assertSame(['100% on booking'], $card['terms']['payment_lines']);
    }

    public function testMultiRoomLineListsEachRoomWithItsGuests(): void
    {
        $card = self::factory()->build(self::line([
            'num_rooms' => 2,
            'board_name' => 'All Inclusive',
            'rooms_data' => [
                ['room_type_display' => 'Double Room (DBL 2+0 STANDARD)', 'price' => 720, 'adults' => 2, 'children' => 0, 'board_name' => 'All Inclusive'],
                ['room_type_display' => 'Double Room (DBL 1+1)', 'price' => 566.4, 'adults' => 1, 'children' => 1, 'children_ages_str' => '7 years old', 'board_name' => 'All Inclusive'],
            ],
            'guests_data' => [
                ['name' => 'Ion Popescu', 'type' => 'adult', 'room' => 1, 'is_holder' => true],
                ['name' => 'Maria Popescu', 'type' => 'adult', 'room' => 1],
                ['name' => 'Ana Ionescu', 'type' => 'adult', 'room' => 2],
                ['name' => 'Luca Ionescu', 'type' => 'child', 'age' => 7, 'room' => 2],
            ],
        ], 1286.4));

        self::assertSame(2, $card['rooms']);
        self::assertSame(3, $card['adults'], 'summed across rooms');
        self::assertSame(1, $card['children']);
        self::assertSame([['qty' => 2, 'name' => 'Double Room']], $card['room_lines']);
        self::assertCount(2, $card['room_list']);

        $second = $card['room_list'][1];
        self::assertSame(2, $second['number']);
        self::assertSame('Double Room', $second['name']);
        self::assertSame('DBL 1+1', $second['code']);
        self::assertSame('$566.40', $second['price']);
        self::assertSame('7', $second['children_ages']);
        self::assertSame(['Ana Ionescu', 'Luca Ionescu'], array_column($second['guests'], 'name'));
        self::assertTrue($second['guests'][1]['is_child']);
        self::assertSame(7, $second['guests'][1]['age']);
        self::assertSame('$214.40', $card['per_night'], '1,286.40 over 6 nights');
    }

    public function testGuestsWithoutARoomNumberStayInTheFirstRoom(): void
    {
        $card = self::factory()->build(self::line([
            'num_rooms' => 2,
            'rooms_data' => json_encode([['room_name' => 'A'], ['room_name' => 'B']]),
            'guests_data' => [['name' => 'Ion Popescu'], ['name' => 'Maria Popescu']],
        ]));

        self::assertCount(2, $card['room_list'][0]['guests']);
        self::assertSame([], $card['room_list'][1]['guests']);
    }

    public function testDepositLineShowsTheSplitOfTheFullPrice(): void
    {
        $card = self::factory()->build(self::line([
            'travel_deposit' => ['ratio' => 0.3, 'balance_due' => '2027-06-12', 'full' => 1286.4, 'deposit' => 385.92, 'balance' => 900.48],
        ], 385.92));

        self::assertSame([
            'full' => '$1,286.40',
            'deposit' => '$385.92',
            'balance' => '$900.48',
            'balance_due' => '06/12/2027',
            'percent' => 30,
        ], $card['deposit']);
        self::assertSame('$1,286.40', $card['price'], 'the stay, not the deposit');
        self::assertSame('$214.40', $card['per_night'], 'per night of the stay, not of the deposit');
    }

    public function testSupplierPriceCorrection(): void
    {
        $up = self::factory()->build(self::line(['price_before_correction' => 440.0, 'total_price' => 468.75]));
        self::assertSame(['old' => '$440.00', 'new' => '$468.75', 'up' => true], $up['price_change']);

        $same = self::factory()->build(self::line(['price_before_correction' => 468.75]));
        self::assertSame([], $same['price_change']);
    }

    public function testSplitCode(): void
    {
        self::assertSame(['name' => 'Double Room', 'code' => 'DBL 2+0 DELUXE NO BALCONY'], CartBookingCardFactory::splitCode('Double Room (DBL 2+0 DELUXE NO BALCONY)'));
        self::assertSame(['name' => 'Camera dublă', 'code' => ''], CartBookingCardFactory::splitCode('Camera dublă'));
        self::assertSame(['name' => 'All Inclusive', 'code' => ''], CartBookingCardFactory::splitCode('All Inclusive (all inclusive)'));
        self::assertSame(['name' => '(DBL)', 'code' => ''], CartBookingCardFactory::splitCode('(DBL)'));
        self::assertSame(['name' => 'Suite (Sea View) Deluxe', 'code' => ''], CartBookingCardFactory::splitCode('Suite (Sea View) Deluxe'));
    }

    /**
     * REGRESSION (31 Oct 2026): the checkout's product list hands the card's
     * hook rows without the cart line's extra, so the sidebar had no card,
     * no guests and no "edit guests" although the cart held both bookings.
     */
    public function testACheckoutRowTakesItsBookingFromTheCartLine(): void
    {
        $cartLine = self::line();
        $row = ['product_id' => 42, 'product' => 'Admiral Hotel - Golden Sands', 'price' => 468.75, 'amount' => 1];

        $line = CartBookingCardFactory::withCartExtra($row, '519910614', [519910614 => $cartLine]);

        self::assertSame($cartLine['extra'], $line['extra']);
        self::assertSame('Admiral Hotel - Golden Sands', $line['product'], 'the row keeps its own display fields');
        self::assertSame([], self::factory()->build($row, '519910614'), 'the bare row alone is no booking');
        self::assertNotSame([], self::factory()->build($line, '519910614'));
    }

    public function testOnlyTheSameProductsCartLineLendsItsBooking(): void
    {
        $row = ['product_id' => 7, 'price' => 100.0];
        $cartLines = [519910614 => self::line()];

        self::assertSame($row, CartBookingCardFactory::withCartExtra($row, '519910614', $cartLines), 'another product');
        self::assertSame($row, CartBookingCardFactory::withCartExtra($row, '', $cartLines), 'no cart id');
        self::assertSame($row, CartBookingCardFactory::withCartExtra($row, '1', $cartLines), 'no such cart line');
        self::assertSame($row, CartBookingCardFactory::withCartExtra($row, '1', [1 => ['product_id' => 7, 'extra' => ['gift' => 'Y']]]), 'a plain line');
    }

    public function testARowThatCarriesItsBookingIsKept(): void
    {
        $row = self::line(['hotel_name' => 'Row Hotel']);
        $cartLines = [5 => self::line(['hotel_name' => 'Cart Hotel'])];

        self::assertSame($row, CartBookingCardFactory::withCartExtra($row, '5', $cartLines));
    }

    /**
     * An adult's stored age is the booking form's stand-in when no date of
     * birth was given (novoton: 30): shown only when a date of birth backs
     * it, counted on the check-in day.
     */
    public function testAnAdultsAgeShowsOnlyFromADateOfBirth(): void
    {
        self::assertSame(0, CartBookingCardFactory::guestAge(['type' => 'adult', 'age' => 30], '2027-06-07'), 'stand-in age');
        self::assertSame(16, CartBookingCardFactory::guestAge(['type' => 'child', 'age' => 16], '2027-06-07'));
        self::assertSame(41, CartBookingCardFactory::guestAge(['type' => 'adult', 'age' => 30, 'birthday' => '1985-06-08'], '2027-06-07'), 'day before the birthday');
        self::assertSame(42, CartBookingCardFactory::guestAge(['type' => 'adult', 'birthday' => '1985-06-07'], '2027-06-07'), 'on the birthday');
        self::assertSame(42, CartBookingCardFactory::guestAge(['type' => 'adult', 'dob' => '07/06/1985'], '2027-06-07 00:00:00'));
        self::assertSame(42, CartBookingCardFactory::guestAge(['type' => 'adult', 'birth_date' => '07.06.1985'], '2027-06-07'));
        self::assertSame(40, CartBookingCardFactory::guestAge(['type' => 'adult', 'age' => 40, 'birthday' => '1985-06-07'], ''), 'no check-in: the stored age');
        self::assertSame(0, CartBookingCardFactory::guestAge(['type' => 'adult', 'age' => 30, 'birthday' => '31/02/1985'], '2027-06-07'), 'not a date');

        $guests = CartBookingCardFactory::guests([
            ['first_name' => 'Ion', 'last_name' => 'Popescu', 'type' => 'adult', 'age' => 30],
            ['first_name' => 'Maria', 'last_name' => 'Popescu', 'type' => 'adult', 'age' => 41, 'birthday' => '1985-06-08'],
            ['first_name' => 'Andrei', 'last_name' => 'Popescu', 'type' => 'child', 'age' => 16],
        ], '2027-06-07');
        self::assertSame([0, 41, 16], array_column($guests, 'age'));
    }
}
