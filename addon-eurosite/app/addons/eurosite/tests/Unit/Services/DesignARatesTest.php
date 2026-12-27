<?php

declare(strict_types=1);

namespace Tygh\Addons\Eurosite\Tests\Unit\Services;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\Eurosite\Dto\HotelOffer;
use Tygh\Addons\Eurosite\Services\DesignARates;
use Tygh\Addons\TravelCore\Results\RateOffer;
use Tygh\Addons\TravelCore\Results\RoomResultsBuilder;
use Tygh\Addons\TravelCore\Services\MoneyFormatter;

/**
 * Eurosite's offers for one hotel → the Design A room cards' rates
 * (board 13b): one room at one meal plan per offer, the cart line's price,
 * the reduction with the offer's own text, IM / OR, stop sale left out, the
 * terms loaded when opened. Several rooms: the offer has a room per room
 * searched, a card per combination of rooms, each listed with its guests.
 */
final class DesignARatesTest extends TestCase
{
    /** @param list<array{adults: int, children_ages: list<int>}> $occupancy */
    private static function mapper(float $coefficient = 1.0, array $occupancy = []): DesignARates
    {
        return new DesignARates(
            static fn (string $currency): float => $currency === 'EUR' ? $coefficient : 0.0,
            static fn (string $url): string => '/index.php?dispatch=' . $url,
            'Avans 30% la rezervare',
            292,
            'Fără masă',
            $occupancy,
        );
    }

    /**
     * @param list<array<string, string>> $meals
     * @param array<string, mixed> $more
     */
    private static function offer(string $code, string $room, array $meals, float $price, array $more = []): HotelOffer
    {
        return new HotelOffer(...$more + [
            'productCode' => 'RO0099',
            'productName' => 'Condor',
            'countryCode' => 'RO',
            'cityCode' => 'ROMM',
            'cityName' => 'Mamaia',
            'category' => 4,
            'class' => 'Hotel',
            'firstImage' => '',
            'latitude' => '0',
            'longitude' => '0',
            'currency' => 'EUR',
            'offerType' => 'Normal',
            'availability' => 'Immediate',
            'checkIn' => '2027-07-10',
            'checkOut' => '2027-07-17',
            'price' => $price,
            'gross' => $price,
            'net' => round($price * 0.9, 2),
            'commission' => round($price * 0.1, 2),
            'variantId' => '0|' . $code . '_' . (int) $price,
            'grila' => 'Standard',
            'rooms' => [['code' => $code, 'gcode' => 'DB', 'name' => $room, 'quantity' => '1', 'price' => '0']],
            'meals' => $meals,
            'availabilityCode' => 'IM',
        ]);
    }

    /** @return list<array{offer: HotelOffer, key: string}> */
    private static function condor(): array
    {
        $bb = [['type' => '2', 'code' => '11', 'name' => 'Mic dejun', 'price' => '0']];
        $hb = [['type' => '2', 'code' => '12', 'name' => 'Demipensiune', 'price' => '0']];

        return [
            ['offer' => self::offer('40', 'Double Room', $hb, 640.0), 'key' => 'aa01'],
            ['offer' => self::offer('40', 'Double Room', $bb, 520.0, [
                'gross' => 560.0, 'priceNoRedd' => 640.0, 'offerDescription' => 'Reducere Oferta Speciala 12% pana la 31.12.2026',
            ]), 'key' => 'aa02'],
            ['offer' => self::offer('41', 'Family Room Sea View', $bb, 790.0, ['availabilityCode' => 'OR', 'availability' => 'OnRequest']), 'key' => 'aa03'],
            // Stop sale: shown for information only, never bookable.
            ['offer' => self::offer('42', 'Suite', $bb, 990.0, ['availabilityCode' => 'ST']), 'key' => 'aa04'],
            // Without a snapshot key there is nothing to book.
            ['offer' => self::offer('43', 'Studio', $bb, 450.0), 'key' => ''],
        ];
    }

    /**
     * A card shows the meal as pages do ("Mic dejun (BB)", MealPlanNames),
     * ranked by the hotel's own words; Type="2" is Eurosite's service type
     * (meals), the same on every meal.
     */
    public function testACardShowsTheMealPlanAndRanksItByTheHotelsWords(): void
    {
        $bb = [['type' => '2', 'code' => '2036', 'name' => 'BB', 'label' => 'Mic dejun (BB)', 'price' => '0']];
        $ai = [['type' => '2', 'code' => '25', 'name' => 'All Inclusive', 'label' => 'All inclusive', 'price' => '0']];

        $two = [['type' => '2', 'code' => '11', 'name' => 'Mic dejun', 'label' => 'Mic dejun'], ['type' => '2', 'code' => '14', 'name' => 'Cina', 'label' => 'Cina']];

        [$breakfast, $allInclusive, $both] = self::mapper()->rates([
            ['offer' => self::offer('5879', 'Camera verde', $bb, 334.0), 'key' => 'cg01'],
            ['offer' => self::offer('5879', 'Camera verde', $ai, 520.0), 'key' => 'cg02'],
            ['offer' => self::offer('5879', 'Camera verde', $two, 440.0), 'key' => 'cg03'],
        ]);

        self::assertSame(['Mic dejun (BB)', RateOffer::MEAL_BREAKFAST], [$breakfast->mealPlan, $breakfast->mealRank]);
        self::assertSame(['All inclusive', RateOffer::MEAL_ALL_INCLUSIVE], [$allInclusive->mealPlan, $allInclusive->mealRank]);
        self::assertSame(['Mic dejun + Cina', RateOffer::MEAL_BREAKFAST], [$both->mealPlan, $both->mealRank]);
    }

    /**
     * One room sold at two rates (Casa Georgius Krauss, 2 Nov 2026): the
     * same meal, two prices. Each option names its rate (GrilaName) and the
     * non-refundable one carries the card's "Nerambursabil" pill.
     */
    public function testEachOptionNamesItsRateAndTheNonRefundableOneSaysSo(): void
    {
        $bb = [['type' => '2', 'code' => '2036', 'name' => 'BB', 'label' => 'Mic dejun (BB)', 'price' => '0']];

        [$nonRefundable, $flexible] = self::mapper()->rates([
            ['offer' => self::offer('5879', 'Camera verde', $bb, 334.0, ['grila' => 'Cazare cu mic dejun - nerambursabil']), 'key' => 'cg01'],
            ['offer' => self::offer('5879', 'Camera verde', $bb, 371.0, ['grila' => 'Cazare cu mic dejun - flexibil']), 'key' => 'cg02'],
        ]);

        self::assertSame($nonRefundable->roomKey, $flexible->roomKey, 'one card, two options');
        self::assertSame(['Cazare cu mic dejun - nerambursabil', true], [$nonRefundable->rateName, $nonRefundable->nonRefundable]);
        self::assertSame(['Cazare cu mic dejun - flexibil', false], [$flexible->rateName, $flexible->nonRefundable]);
    }

    public function testARateNamedStandardNamesNothing(): void
    {
        self::assertSame('', DesignARates::rateName('Standard'));
        self::assertSame('', DesignARates::rateName(' '));
        self::assertTrue(DesignARates::nonRefundable('Tarif NON-REFUNDABLE'));
        self::assertTrue(DesignARates::nonRefundable('Cazare fără rambursare'));
        self::assertFalse(DesignARates::nonRefundable('Cazare cu mic dejun - flexibil'));
    }

    public function testEachBookableOfferIsOneRoomAtOneMealPlan(): void
    {
        $rates = self::mapper()->rates(self::condor());

        self::assertCount(3, $rates, 'stop sale and keyless offers are left out');
        [$hb, $bb, $family] = $rates;
        self::assertSame($hb->roomKey, $bb->roomKey, 'one card for the room, its meal plans as options');
        self::assertNotSame($bb->roomKey, $family->roomKey);
        self::assertSame(['Double Room', 'Double Room', '', ''], [$bb->roomName, $bb->roomTitle ?: $bb->roomName, $bb->roomCode, $bb->packageName]);
        self::assertSame(['Mic dejun', RateOffer::MEAL_BREAKFAST], [$bb->mealPlan, $bb->mealRank]);
        self::assertSame(['Demipensiune', RateOffer::MEAL_HALF_BOARD], [$hb->mealPlan, $hb->mealRank]);

        self::assertSame(520.0, $bb->price);
        self::assertSame(594.29, $bb->standardPrice, 'PriceNoRedd on the price scale: 520 × 640 / 560');
        self::assertSame('Reducere Oferta Speciala 12% pana la 31.12.2026', $bb->discountLabel);
        self::assertSame([0.0, ''], [$hb->standardPrice, $hb->discountLabel]);

        self::assertFalse($bb->onRequest);
        self::assertTrue($family->onRequest, 'OR = on request');
        self::assertSame('Avans 30% la rezervare', $bb->paymentText);
        self::assertSame('/index.php?dispatch=eurosite_booking.booking_form?offer_key=aa02&return_product_id=292', $bb->bookUrl);
        self::assertSame('/index.php?dispatch=eurosite_booking.offer_terms?offer_key=aa02&design=a', $bb->termsUrl);
        self::assertSame(['', false, false], [$bb->freeCancellationUntil, $bb->freeCancellation, $bb->nonRefundable], 'no terms in the search');
    }

    public function testSeveralRoomsAreACardPerCombinationOfRooms(): void
    {
        $bb = [['type' => '2', 'code' => '11', 'name' => 'Mic dejun', 'price' => '0']];
        $hb = [['type' => '2', 'code' => '12', 'name' => 'Demipensiune', 'price' => '0']];
        $double = ['code' => '40', 'gcode' => 'DB', 'name' => 'Double Room', 'quantity' => '1', 'price' => '0'];
        $family = ['code' => '41', 'gcode' => 'DB', 'name' => 'Family Room Sea View', 'quantity' => '1', 'price' => '0'];
        $occupancy = [['adults' => 2, 'children_ages' => []], ['adults' => 2, 'children_ages' => [5, 9]]];

        $rates = self::mapper(1.0, $occupancy)->rates([
            ['offer' => self::offer('40', 'Double Room', $bb, 1290.0, ['rooms' => [$double, $family]]), 'key' => 'cc01'],
            ['offer' => self::offer('40', 'Double Room', $hb, 1490.0, ['rooms' => [$double, $family]]), 'key' => 'cc02'],
            ['offer' => self::offer('40', 'Double Room', $bb, 1190.0, ['rooms' => [$double, ['code' => '40', 'name' => ''] + $double]]), 'key' => 'cc03'],
        ]);

        self::assertCount(3, $rates);
        [$mixedBb, $mixedHb, $doubles] = $rates;
        self::assertSame(['set|double room|family room sea view', 'Double Room + Family Room Sea View'], [$mixedBb->roomKey, $mixedBb->roomName]);
        self::assertSame($mixedBb->roomKey, $mixedHb->roomKey, 'the same rooms at another meal plan: the same card');
        self::assertSame(['set|double room|double room', '2 × Double Room'], [$doubles->roomKey, $doubles->roomName], 'a room without a name takes the first\'s');
        self::assertSame([
            ['name' => 'Double Room', 'adults' => 2, 'children' => 0],
            ['name' => 'Family Room Sea View', 'adults' => 2, 'children' => 2],
        ], $mixedBb->roomLines, 'each room with its guests, in the order searched');
        self::assertSame(1290.0, $mixedBb->price, 'one price for the whole party');
        self::assertSame('/index.php?dispatch=eurosite_booking.booking_form?offer_key=cc01&return_product_id=292', $mixedBb->bookUrl, 'the snapshot keeps the rooms');

        $money = new MoneyFormatter(['symbol' => '€', 'after' => 'Y', 'decimals' => 0, 'decimals_separator' => ',', 'thousands_separator' => '.']);
        $view = (new RoomResultsBuilder($money, static fn (string $iso): string => $iso))->build($rates, 7, 4, 2);
        self::assertSame(RoomResultsBuilder::WORD_ROOM_SETS, $view['room_word'], '"combinații de camere"');
        self::assertSame(['2 × Double Room', 'Double Room + Family Room Sea View'], array_column($view['rooms'], 'title'), 'cheapest first');
        self::assertSame([2, 2], [$view['rooms'][1]['set'][1]['adults'], $view['rooms'][1]['set'][1]['children']]);
    }

    public function testOneRoomListsNoRooms(): void
    {
        $rates = self::mapper(1.0, [['adults' => 2, 'children_ages' => [7]]])->rates(self::condor());

        self::assertSame([[], 'Double Room'], [$rates[0]->roomLines, $rates[0]->roomName]);
    }

    public function testPricesAreOnTheCartLinesScale(): void
    {
        $rates = self::mapper(4.97)->rates(self::condor());

        self::assertSame(2584.4, $rates[1]->price, '520 EUR × 4.97, as add_to_cart charges it');
        self::assertSame(2953.62, $rates[1]->standardPrice, '594.29 × 4.97');
    }

    public function testAnOfferWithoutAMealIsRoomOnly(): void
    {
        $rates = self::mapper()->rates([['offer' => self::offer('40', 'Double Room', [], 400.0), 'key' => 'bb01']]);

        self::assertSame(['Fără masă', RateOffer::MEAL_ROOM_ONLY], [$rates[0]->mealPlan, $rates[0]->mealRank]);
    }

    public function testTheBuilderMakesOneCardPerRoom(): void
    {
        $money = new MoneyFormatter(['symbol' => '€', 'after' => 'Y', 'decimals' => 0, 'decimals_separator' => ',', 'thousands_separator' => '.']);
        $view = (new RoomResultsBuilder($money, static fn (string $iso): string => $iso))->build(self::mapper()->rates(self::condor()), 7);

        self::assertSame(2, $view['room_count']);
        self::assertSame(['Mic dejun', 'Demipensiune'], array_column($view['meal_plans'], 'name'));
        $double = $view['rooms'][0];
        self::assertSame(['Double Room', 'Double Room'], [$double['name'], $double['title']]);
        self::assertSame('', $double['code'], 'the hotel\'s internal room number is not shown');
        self::assertSame(['Mic dejun', 'Demipensiune'], array_column($double['options'], 'meal'));
        self::assertSame([true, false], array_column($double['options'], 'chosen'), 'the cheapest chosen');
        self::assertSame('−13%', $double['options'][0]['off'], '520 against 594.29');
        self::assertSame(['on_request' => false, 'deposit_percent' => 0, 'balance_due' => '', 'text' => 'Avans 30% la rezervare'], $double['payment']);
        self::assertSame([0, 1], array_column($double['terms'], 'for'), 'each option loads its own terms');
        self::assertTrue($view['rooms'][1]['on_request']);
    }

    /** Of the offers alike (one room, one meal, the same terms) a card has the cheapest: only that one can be booked. */
    public function testTheShownOffersAreTheOnesTheCardsSell(): void
    {
        $bb = [['type' => '2', 'code' => '11', 'name' => 'Mic dejun', 'price' => '0']];
        $offers = [
            ['offer' => self::offer('40', 'Double Room', $bb, 560.0), 'key' => 'aa01'],
            ['offer' => self::offer('40', 'Double Room', $bb, 520.0), 'key' => 'aa02'],
            ['offer' => self::offer('41', 'Suite', $bb, 790.0), 'key' => 'aa03'],
            ['offer' => self::offer('42', 'Studio', $bb, 450.0, ['availabilityCode' => 'ST']), 'key' => 'aa04'],
        ];
        $view = (new RoomResultsBuilder(new MoneyFormatter([]), static fn (string $iso): string => $iso))->build(self::mapper()->rates($offers), 7);

        self::assertSame([$offers[1]['offer'], $offers[2]['offer']], DesignARates::shown($view, $offers));
        self::assertSame([], DesignARates::shown([], $offers), 'no cards, nothing to book');
    }

    public function testTheTermsTheCardLoadsAreWordedAsTheSidebar(): void
    {
        $texts = [
            'cancel' => 'Condiții de anulare',
            'payment' => 'Termeni de plată',
            'fee_line' => 'Între [from] - [to]: penalizare [value]',
            'unavailable' => 'Condițiile de anulare vor fi confirmate la rezervare.',
        ];
        $fees = [
            ['type' => 'cancel', 'from_date' => '2027-06-01', 'to_date' => '2027-06-30', 'value' => 30.0, 'is_percent' => true],
            ['type' => 'cancel', 'from_date' => '2027-07-01', 'to_date' => '2027-07-10', 'value' => 100.0, 'is_percent' => true],
        ];

        self::assertSame([
            ['title' => 'Condiții de anulare', 'lines' => ['Între 01.06.2027 - 30.06.2027: penalizare 30%', 'Între 01.07.2027 - 10.07.2027: penalizare 100%']],
            ['title' => 'Termeni de plată', 'lines' => ['Avans 30% la rezervare', 'Diferența de 70% cu 30 de zile înainte']],
        ], DesignARates::termsSections($fees, ['Avans 30% la rezervare', 'Diferența de 70% cu 30 de zile înainte'], 'EUR', $texts, '%d.%m.%Y'));

        self::assertSame(
            [['title' => 'Condiții de anulare', 'lines' => ['Condițiile de anulare vor fi confirmate la rezervare.']]],
            DesignARates::termsSections([], [], 'EUR', $texts, '%d.%m.%Y'),
            'no fees from Eurosite: confirmed at booking',
        );
    }

    public function testThePaymentLineIsTheAdminTextsFirstLine(): void
    {
        self::assertSame('Avans 30% la rezervare', DesignARates::firstLine("\n  Avans 30% la rezervare\nDiferența de 70% …"));
        self::assertSame('', DesignARates::firstLine("  \n"));
    }
}
