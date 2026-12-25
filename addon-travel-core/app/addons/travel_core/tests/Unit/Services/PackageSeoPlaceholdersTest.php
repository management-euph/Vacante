<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\Services;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\TravelCore\Dto\Package\PackageRoute;
use Tygh\Addons\TravelCore\Dto\Package\PackageRouteSet;
use Tygh\Addons\TravelCore\Services\PackageSeoPlaceholders;

/**
 * A hotel's package placeholders come from the routes that reach it, from
 * today on, the same for every supplier: none without a departure ahead
 * (its Hotels templates write its three fields), and the words of each
 * language where the language reads them differently.
 */
final class PackageSeoPlaceholdersTest extends TestCase
{
    private const string TODAY = '2026-12-10';

    /** The store's words, as __() gives them: each transport, and "[a] or [b]". */
    private static function translate(): \Closure
    {
        $words = [
            'travel_core.seo_transport_flight' => ['ro' => 'cu avionul', 'en' => 'by plane'],
            'travel_core.seo_transport_bus' => ['ro' => 'cu autocarul', 'en' => 'by coach'],
            'travel_core.seo_transport_or' => ['ro' => '[a] sau [b]', 'en' => '[a] or [b]'],
        ];

        return static fn (string $key, array $params, string $lang): string => strtr($words[$key][$lang] ?? $key, $params);
    }

    /**
     * @param list<int> $nights
     * @param list<string> $dates
     */
    private static function route(string $transport, string $from, array $nights, array $dates, string $code = ''): PackageRoute
    {
        return new PackageRoute($transport, $from, $code, 'Antalya', '3713', $nights, $dates);
    }

    /**
     * @param list<PackageRoute> $routes
     *
     * @return array<string, mixed>|null
     */
    private static function placeholders(array $routes): ?array
    {
        return PackageSeoPlaceholders::fromRoutes(new PackageRouteSet([], $routes), self::TODAY, self::translate());
    }

    /**
     * @param array<string, mixed> $placeholders
     */
    private static function in(array $placeholders, string $key, string $lang): mixed
    {
        $value = $placeholders[$key] ?? null;

        return $value instanceof \Closure ? $value($lang) : $value;
    }

    public function testNoDepartureAheadNoPlaceholders(): void
    {
        self::assertNull(self::placeholders([]));
        self::assertNull(self::placeholders([self::route('flight', 'București', [7], ['2026-11-30', '2026-12-09'])]), 'its dates have passed');
        self::assertNull(self::placeholders([self::route('flight', 'București', [], ['2027-06-04'])]), 'it offers no stay');
        self::assertNull(self::placeholders([self::route('train', 'București', [7], ['2027-06-04'])]), 'no hotel page sells it');
    }

    public function testOneTransportInEachLanguage(): void
    {
        $placeholders = self::placeholders([self::route('flight', 'București', [7], ['2027-06-04'])]);

        self::assertNotNull($placeholders);
        self::assertSame('cu avionul', self::in($placeholders, 'transport', 'ro'));
        self::assertSame('by plane', self::in($placeholders, 'transport', 'en'));
    }

    public function testBothTransportsTheCoachFirstAsOnTheHotelsPage(): void
    {
        $placeholders = self::placeholders([
            self::route('flight', 'București', [7], ['2027-06-04']),
            self::route('bus', 'Ploiești', [7], ['2027-06-09']),
        ]);

        self::assertNotNull($placeholders);
        self::assertSame('cu autocarul sau cu avionul', self::in($placeholders, 'transport', 'ro'));
        self::assertSame('by coach or by plane', self::in($placeholders, 'transport', 'en'));
    }

    public function testTheCitiesWithTheMostDeparturesFirst(): void
    {
        $placeholders = self::placeholders([
            self::route('flight', 'Iași', [7], ['2027-06-04']),
            self::route('flight', 'București', [7], ['2027-06-04', '2027-06-11', '2027-06-18']),
            self::route('bus', 'București', [7], ['2027-06-09']),
            self::route('flight', 'Cluj-Napoca', [7], ['2027-06-05', '2027-06-12']),
            self::route('flight', 'Craiova', [7], ['2027-06-06', '2027-06-13']),
            self::route('flight', 'Bacău', [7], ['2026-12-01', '2026-12-08', '2027-06-01']),   // its passed dates count for nothing
            self::route('flight', '', [7], ['2027-06-07'], 'SBZ'),                                 // no name: its code
        ]);

        self::assertNotNull($placeholders);
        self::assertSame(['București', 'Cluj-Napoca', 'Craiova', 'Bacău', 'Iași', 'SBZ'], self::in($placeholders, 'departure_cities', 'ro'));
        self::assertSame(['Bucharest', 'Cluj-Napoca', 'Craiova', 'Bacău', 'Iași', 'SBZ'], self::in($placeholders, 'departure_cities', 'en'));
    }

    public function testTheStaysOffered(): void
    {
        $one = self::placeholders([self::route('flight', 'București', [7], ['2027-06-04'])]);
        $range = self::placeholders([
            self::route('flight', 'București', [7, 10], ['2027-06-04']),
            self::route('bus', 'București', [3, 14], ['2027-06-09']),
        ]);

        self::assertNotNull($one);
        self::assertNotNull($range);
        self::assertSame('7', $one['nights']);
        self::assertSame('3-14', $range['nights']);
    }

    public function testTheMonthsASeasonAndTheNextDateInEachLanguage(): void
    {
        $placeholders = self::placeholders([
            self::route('flight', 'București', [7], ['2027-09-24', '2027-05-28', '2027-06-04', '2027-12-03']),   // December 2027: more than a year ahead
            self::route('bus', 'București', [7], ['2027-07-02', '2026-12-09']),
        ]);

        self::assertNotNull($placeholders);
        self::assertSame(['mai', 'iunie', 'iulie', 'septembrie'], self::in($placeholders, 'months', 'ro'));
        self::assertSame(['May', 'June', 'July', 'September'], self::in($placeholders, 'months', 'en'));
        self::assertSame('mai – iulie, septembrie', self::in($placeholders, 'season', 'ro'));
        self::assertSame('May – July, September', self::in($placeholders, 'season', 'en'));
        self::assertSame('28 mai 2027', self::in($placeholders, 'next_departure', 'ro'));
        self::assertSame('28 May 2027', self::in($placeholders, 'next_departure', 'en'));
        self::assertSame('2027', $placeholders['year']);
    }

    public function testASeasonListsEachRunOfMonthsSoAChristmasFlightDoesNotReadAsAWinterSeason(): void
    {
        // Serenis Hotel, Side, on 10 Dec 2026: a flight on 30 Dec, then April to October.
        $summer = ['2027-04-03', '2027-05-01', '2027-06-05', '2027-07-03', '2027-08-07', '2027-09-04', '2027-10-23'];
        $placeholders = self::placeholders([self::route('flight', 'Bucuresti', [3, 7], ['2026-12-30', ...$summer])]);

        self::assertNotNull($placeholders);
        self::assertSame('decembrie, aprilie – octombrie', self::in($placeholders, 'season', 'ro'));
        self::assertSame('December, April – October', self::in($placeholders, 'season', 'en'));
        self::assertSame('30 decembrie 2026', self::in($placeholders, 'next_departure', 'ro'));
        self::assertSame('2027', $placeholders['year'], 'the summer\'s year, not the Christmas flight\'s');
    }

    public function testTheYearMostDeparturesFallInTheLaterOfTwoWithAsMany(): void
    {
        $even = self::placeholders([self::route('bus', 'București', [5], ['2026-12-27', '2027-01-03'])]);
        $winter = self::placeholders([self::route('bus', 'București', [5], ['2026-12-20', '2026-12-27', '2027-01-03'])]);

        self::assertNotNull($even);
        self::assertNotNull($winter);
        self::assertSame('2027', $even['year']);
        self::assertSame('2026', $winter['year']);
    }

    public function testASeasonOfOneMonthAndOneAcrossTheNewYear(): void
    {
        $june = self::placeholders([self::route('flight', 'București', [7], ['2027-06-04', '2027-06-25'])]);
        $winter = self::placeholders([self::route('bus', 'București', [5], ['2027-02-13', '2026-12-27', '2027-01-03'])]);

        self::assertNotNull($june);
        self::assertNotNull($winter);
        self::assertSame('iunie', self::in($june, 'season', 'ro'));
        self::assertSame('decembrie – februarie', self::in($winter, 'season', 'ro'));
        self::assertSame('27 decembrie 2026', self::in($winter, 'next_departure', 'ro'));
    }

    public function testADepartureMoreThanAYearAheadStillSellsThePackage(): void
    {
        $placeholders = self::placeholders([self::route('flight', 'București', [7], ['2028-01-14'])]);

        self::assertNotNull($placeholders);
        self::assertSame([], self::in($placeholders, 'months', 'ro'));
        self::assertSame('', self::in($placeholders, 'season', 'ro'));
        self::assertSame('14 ianuarie 2028', self::in($placeholders, 'next_departure', 'ro'));
        self::assertSame('2028', $placeholders['year'], 'the next departure\'s');
    }

    public function testThePackagesTabListsThemWithTheirLabels(): void
    {
        self::assertSame(
            ['transport', 'departure_cities', 'nights', 'season', 'months', 'next_departure', 'year'],
            array_keys(PackageSeoPlaceholders::GROUP['package']),
        );
        $placeholders = self::placeholders([self::route('flight', 'București', [7], ['2027-06-04'])]);
        self::assertNotNull($placeholders);
        self::assertSame(array_keys(PackageSeoPlaceholders::GROUP['package']), array_keys($placeholders), 'each one listed is filled');
    }

    public function testAPackagesTabListsTheHotelsGroupsWithoutTheYearItReplaces(): void
    {
        $groups = PackageSeoPlaceholders::groups([
            'hotel' => ['name', 'classification'],
            'location' => ['city', 'country', 'country_translated'],
            'price' => ['min_price' => 'travel_core.seo_ph_min_price', 'year' => 'travel_core.seo_ph_year', 'currency'],
            'other' => ['year'],
        ]);

        self::assertSame(['package', 'hotel', 'location', 'price'], array_keys($groups), 'a group left with nothing is left out');
        self::assertSame(PackageSeoPlaceholders::GROUP['package'], $groups['package']);
        self::assertSame(['city', 'country', 'country_translated'], $groups['location']);
        self::assertSame(['min_price' => 'travel_core.seo_ph_min_price', 'currency'], $groups['price'], 'a labelled group keeps its keys');
    }
}
