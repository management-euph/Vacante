<?php

declare(strict_types=1);

namespace Tygh\Addons\Eurosite\Tests\Unit\Services;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Tygh\Addons\Eurosite\Dto\HotelOffer;
use Tygh\Addons\Eurosite\Services\OfferContextStore;

/**
 * What a visitor's session keeps of the hotels they searched: the last one's
 * offers, all of them, then the ones before it while there is room.
 */
#[CoversClass(OfferContextStore::class)]
final class OfferContextStoreTest extends TestCase
{
    #[\Override]
    public static function setUpBeforeClass(): void
    {
        if (!class_exists(\Tygh\Tygh::class)) {
            eval('namespace Tygh; final class Tygh { /** @var array<string, mixed> */ public static $app = []; }');
        }
    }

    #[\Override]
    protected function setUp(): void
    {
        \Tygh\Tygh::$app['session'] = new \ArrayObject();
    }

    /** @return list<HotelOffer> $count offers of a hotel, the first at $price */
    private static function offers(string $hotel, int $count, float $price = 100.0): array
    {
        return array_map(static fn (int $i): HotelOffer => new HotelOffer(
            productCode: $hotel, productName: $hotel, countryCode: 'RO', cityCode: 'ROMM', cityName: 'Mamaia', category: 4, class: 'Hotel',
            firstImage: '', latitude: '', longitude: '', currency: 'EUR', offerType: 'Normal', availability: 'Immediate',
            checkIn: '2027-08-01', checkOut: '2027-08-08', price: $price + $i, gross: 0.0, net: 0.0, commission: 0.0,
            variantId: '0|' . $i, grila: 'Standard', availabilityCode: 'IM',
        ), range(0, $count - 1));
    }

    /** @param list<HotelOffer> $offers */
    private static function search(array $offers): void
    {
        OfferContextStore::remember($offers, ['adults' => 2, 'children_ages' => []]);
    }

    /** @param list<HotelOffer> $offers how many of them can still be booked */
    private static function kept(array $offers): int
    {
        return count(array_filter($offers, static fn (HotelOffer $offer): bool => OfferContextStore::get(OfferContextStore::keyFor($offer)) !== null));
    }

    public function testANewSearchReplacesTheSameHotelsOffersOnly(): void
    {
        $before = self::offers('RO0001', 3);
        $other = self::offers('RO0002', 3);
        $now = self::offers('RO0001', 3, 150.0);
        self::search($before);
        self::search($other);
        self::search($now);

        self::assertSame(3, self::kept($now));
        self::assertSame(0, self::kept($before), 'a price that is no longer on the page cannot be booked');
        self::assertSame(3, self::kept($other));
    }

    public function testTheHotelsSearchedLongestAgoMakeRoom(): void
    {
        $hotels = array_map(static fn (int $i): array => self::offers('RO000' . $i, 80), range(1, 3));
        foreach ($hotels as $offers) {
            self::search($offers);
        }

        self::assertSame([40, 80, 80], array_map(self::kept(...), $hotels), '200 in all, the last hotels whole');
    }

    public function testTheLastHotelKeepsAllItsOffersHoweverMany(): void
    {
        $small = self::offers('RO0001', 5);
        $large = self::offers('RO0002', 324);
        self::search($small);
        self::search($large);

        self::assertSame(324, self::kept($large));
        self::assertSame(0, self::kept($small));
    }

    public function testASearchWithNothingToSellKeepsTheOffersBeforeIt(): void
    {
        $offers = self::offers('RO0001', 3);
        self::search($offers);
        self::search([]);

        self::assertSame(3, self::kept($offers));
    }
}
