<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\Services;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\TravelCore\Dto\Package\PackageFeatureFacts;
use Tygh\Addons\TravelCore\Dto\Package\PackageRoute;
use Tygh\Addons\TravelCore\Dto\Package\PackageRouteSet;

/**
 * A hotel's package facts (Feature Mappings › Packages;
 * docs/packages-features-seo-plan.md §3) come from the routes that reach it,
 * the same for every supplier: only a departure ahead counts, as on the
 * hotel's page, and a hotel with none has no fact at all.
 */
final class PackageFeatureFactsTest extends TestCase
{
    private const string TODAY = '2026-12-06';

    /** @param list<PackageRoute> $routes */
    private static function facts(array $routes): PackageFeatureFacts
    {
        return PackageFeatureFacts::fromRoutes(new PackageRouteSet([], $routes), self::TODAY);
    }

    public function testTheFactsOfTheRoutesThatReachAHotel(): void
    {
        $facts = self::facts([
            new PackageRoute('flight', 'București', 'OTP', 'Antalya', 'AYT', [10, 7], ['2026-11-30', '2027-06-12', '2027-05-01'], 'OTP', 'AYT'),
            new PackageRoute('bus', 'Cluj-Napoca', 'CLJ', 'Antalya', '', [5], ['2026-12-20']),
            new PackageRoute('flight', 'Iași', 'IAS', 'Side', 'AYT', [7], ['2027-12-01'], 'IAS', 'AYT'),
        ]);

        self::assertSame(['bus', 'flight'], $facts->transports, 'in the hotel page\'s order');
        self::assertSame(['București', 'Cluj-Napoca', 'Iași'], $facts->departureCities);
        self::assertSame([5, 7, 10], $facts->nights, 'each stay once, shortest first');
        self::assertSame([5, 6, 12], $facts->months, 'December 2027 is more than a year ahead');
        self::assertTrue($facts->available);
        self::assertSame(['IAS', 'OTP'], $facts->departureAirports, 'by code: the place named beside it is the supplier\'s, not the airport\'s');
        self::assertSame(['AYT'], $facts->arrivalAirports, 'each airport once');
    }

    public function testOnlyADepartureAheadCounts(): void
    {
        $facts = self::facts([
            new PackageRoute('bus', 'Arad', 'ARW', 'Antalya', '', [5], ['2026-11-01', '2026-12-05']),     // passed
            new PackageRoute('flight', 'Sibiu', 'SBZ', 'Antalya', 'AYT', [], ['2027-05-01'], 'SBZ', 'AYT'),  // no stay
            new PackageRoute('train', 'Oradea', 'OMR', 'Antalya', '', [7], ['2027-05-01']),               // no package transport
        ]);

        self::assertEquals(new PackageFeatureFacts(), $facts, 'no fact at all: the hotel\'s package features are cleared');
        self::assertFalse($facts->available);
        self::assertEquals(new PackageFeatureFacts(), self::facts([]));
    }

    public function testACoachHasNoAirportAndAnUnnamedCityItsCode(): void
    {
        $facts = self::facts([
            new PackageRoute('bus', '', 'ROBCH1', 'Thassos', 'GRTHS', [7], [self::TODAY], 'OTP', 'KVA'),
            new PackageRoute('flight', '', 'ROCLJ', '', 'GRKVA', [7], ['2027-06-12'], 'clj', 'kva'),
        ]);

        self::assertSame(['ROBCH1', 'ROCLJ'], $facts->departureCities);
        self::assertSame(['CLJ'], $facts->departureAirports, 'a flight\'s airport, in capitals; never a coach\'s');
        self::assertSame(['KVA'], $facts->arrivalAirports);
        self::assertSame([6, 12], $facts->months, 'a departure today counts');
    }
}
