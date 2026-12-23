<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\Services;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\TravelCore\Dto\Circuit\CircuitFeatureFacts;
use Tygh\Addons\TravelCore\Dto\Package\PackageFeatureFacts;
use Tygh\Addons\TravelCore\Services\CircuitFeatureAssigner;
use Tygh\Addons\TravelCore\Services\CircuitFeatureConfig;
use Tygh\Addons\TravelCore\Services\FeatureMappingChecks;
use Tygh\Addons\TravelCore\Services\FeatureUses;
use Tygh\Addons\TravelCore\Services\PackageFeatureAssigner;
use Tygh\Addons\TravelCore\Services\PackageFeatureConfig;
use Tygh\Addons\TravelCore\Tests\Support\DbStub;
use Tygh\Addons\TravelCore\Tests\Support\FeatureChecks;

/**
 * What keeps a Feature Mappings detail from reaching its products, from what
 * is saved, by the rules the writers follow.
 */
final class FeatureMappingChecksTest extends TestCase
{
    /** @return list<string> */
    private static function kinds(FeatureMappingChecks $checks, string $tab, string $field): array
    {
        return array_column($checks->problems($tab, $field), 'kind');
    }

    public function testNoFeatureAFeatureThatIsGoneAndAStyleThatCannotHoldTheDetail(): void
    {
        $checks = FeatureChecks::store(
            hotels: ['stars' => 9, 'board' => 99, 'room_type' => 23],
            circuits: ['features' => ['countries' => 44, 'group_size' => 44, 'tags' => 42, 'difficulty' => 25]],
            packages: ['features' => ['available' => 22, 'nights' => 23]],
        );

        self::assertSame([], self::kinds($checks, FeatureUses::HOTELS, 'stars'));
        self::assertSame([FeatureMappingChecks::NO_FEATURE], self::kinds($checks, FeatureUses::HOTELS, 'city'));
        self::assertSame([FeatureMappingChecks::GONE], self::kinds($checks, FeatureUses::HOTELS, 'board'));
        self::assertSame(['kind' => FeatureMappingChecks::STYLE, 'clashes' => [], 'need' => 'list'], $checks->problems(FeatureUses::CIRCUITS, 'tags')[0], 'a date holds no list');
        self::assertSame('number', $checks->problems(FeatureUses::CIRCUITS, 'difficulty')[0]['need'], 'a single checkbox holds no level');
        self::assertSame([FeatureMappingChecks::STYLE], self::kinds($checks, FeatureUses::PACKAGES, 'available'));
        self::assertSame([FeatureMappingChecks::SHARED, FeatureMappingChecks::STYLE], self::kinds($checks, FeatureUses::HOTELS, 'room_type'), 'the package nights, and a number');
        self::assertSame([FeatureMappingChecks::SHARED, FeatureMappingChecks::STYLE], self::kinds($checks, FeatureUses::CIRCUITS, 'countries'));
        self::assertSame([FeatureMappingChecks::SHARED], self::kinds($checks, FeatureUses::CIRCUITS, 'group_size'), 'the same number feature, which can hold it');
    }

    /** #45 is a number list: the circuits write the stars as a number, the hotels as "4 Stars". */
    public function testANumberListHoldsNumbersNotWords(): void
    {
        $hotels = FeatureChecks::store(hotels: ['stars' => 45]);
        self::assertSame(['kind' => FeatureMappingChecks::STYLE, 'clashes' => [], 'need' => 'list'], $hotels->problems(FeatureUses::HOTELS, 'stars')[0]);

        self::assertSame([], self::kinds(FeatureChecks::store(circuits: ['features' => ['stars' => 45]]), FeatureUses::CIRCUITS, 'stars'));
        self::assertSame([], self::kinds(FeatureChecks::store(packages: ['features' => ['nights' => 45]]), FeatureUses::PACKAGES, 'nights'));
        self::assertSame([FeatureMappingChecks::STYLE], self::kinds(FeatureChecks::store(packages: ['features' => ['arrival_airport' => 45]]), FeatureUses::PACKAGES, 'arrival_airport'));
    }

    public function testATransportOrAMonthNeedsALinkedValueOfTheFeatureItself(): void
    {
        $none = FeatureChecks::store(packages: ['features' => ['transport' => 21, 'month' => 24, 'departure_city' => 22]]);
        self::assertSame([FeatureMappingChecks::NOT_LINKED], self::kinds($none, FeatureUses::PACKAGES, 'transport'));
        self::assertSame([FeatureMappingChecks::NOT_LINKED], self::kinds($none, FeatureUses::PACKAGES, 'month'));
        self::assertSame([], self::kinds($none, FeatureUses::PACKAGES, 'departure_city'), 'its values are made by name');
        self::assertNull($none->links(FeatureUses::PACKAGES, 'departure_city'));
        self::assertNull($none->links(FeatureUses::HOTELS, 'stars'));

        $old = FeatureChecks::store(circuits: ['features' => ['transport' => 41], 'values' => ['transport' => ['flight' => 502, 'bus' => 501]]]);
        self::assertSame([FeatureMappingChecks::NOT_LINKED], self::kinds($old, FeatureUses::CIRCUITS, 'transport'), 'the links of #21, chosen before');

        $half = FeatureChecks::store(circuits: ['features' => ['transport' => 41], 'values' => ['transport' => ['flight' => 701, 'bus' => 501]]]);
        self::assertSame([], self::kinds($half, FeatureUses::CIRCUITS, 'transport'));
        self::assertSame(['flight' => 701], $half->links(FeatureUses::CIRCUITS, 'transport'));

        $shared = FeatureChecks::store(circuits: ['features' => ['transport' => 21]], packages: ['features' => ['transport' => 21], 'values' => ['transport' => ['bus' => 501]]]);
        self::assertSame([FeatureMappingChecks::SHARED, FeatureMappingChecks::NOT_LINKED], self::kinds($shared, FeatureUses::CIRCUITS, 'transport'));
        self::assertSame([FeatureMappingChecks::SHARED], self::kinds($shared, FeatureUses::PACKAGES, 'transport'));
    }

    public function testTheDetailsOfATabWithSomethingWrong(): void
    {
        $empty = FeatureChecks::store(hotels: ['stars' => 9, 'city' => 10]);

        self::assertSame(CircuitFeatureConfig::FIELDS, array_keys($empty->tabProblems(FeatureUses::CIRCUITS)), 'none has a feature');
        self::assertCount(9, $empty->tabProblems(FeatureUses::HOTELS), 'all but the stars and the city');
    }

    /** A value's own feature, on its Edit page. */
    public function testTheFeatureOfOneHotelValue(): void
    {
        $checks = FeatureChecks::store(
            hotels: ['stars' => 9, 'hotel_facility' => 6, 'room_facility' => 4],
            packages: ['features' => ['departure_city' => 22]],
            hotelValues: [['feature_type' => 'hotel_facility', 'feature_id' => 50, 'values' => 1, 'name' => 'Spa']],
        );

        self::assertSame([], $checks->featureProblems(FeatureUses::HOTELS, 'hotel_facility', 6));
        self::assertSame([], $checks->featureProblems(FeatureUses::HOTELS, 'hotel_facility', 4), 'the facility details may share');
        self::assertSame([], $checks->featureProblems(FeatureUses::HOTELS, 'hotel_facility', 50), 'its own');
        self::assertSame(FeatureMappingChecks::SHARED, $checks->featureProblems(FeatureUses::HOTELS, 'hotel_facility', 22)[0]['kind']);
        self::assertSame(FeatureMappingChecks::SHARED, $checks->featureProblems(FeatureUses::HOTELS, 'board', 50)[0]['kind'], 'Spa has it');
        self::assertSame(FeatureMappingChecks::STYLE, $checks->featureProblems(FeatureUses::HOTELS, 'board', 23)[0]['kind']);
    }

    /** What "Apply" says it skips is what the writers skip: the same store given to both. */
    public function testWhatIsSkippedIsWhatTheWritersSkip(): void
    {
        $circuits = ['features' => ['transport' => 41, 'month' => 24, 'countries' => 44, 'included' => 40, 'not_included' => 40, 'tags' => 99, 'departure_city' => 10], 'values' => ['transport' => ['flight' => 701], 'month' => [5 => 9999]]];
        $packages = ['features' => ['transport' => 21, 'month' => 24, 'departure_city' => 10, 'nights' => 23, 'available' => 22, 'departure_airport' => 50], 'values' => ['month' => [5 => 605]]];
        $checks = FeatureChecks::store(['city' => 10], $circuits, $packages, [['feature_type' => 'hotel_facility', 'feature_id' => 50, 'values' => 1, 'name' => 'Spa']]);

        $skipped = [];
        foreach ([FeatureUses::CIRCUITS => CircuitFeatureConfig::FIELDS, FeatureUses::PACKAGES => PackageFeatureConfig::FIELDS] as $tab => $fields) {
            foreach ($fields as $field) {
                $skipped[$tab][$field] = $checks->skipped($tab, $field);
            }
        }

        self::assertSame(
            ['transport' => '', 'countries' => 'style', 'month' => 'not_linked', 'departure_city' => '', 'tags' => 'gone', 'included' => '', 'not_included' => ''],
            array_intersect_key($skipped[FeatureUses::CIRCUITS], $circuits['features']),
            'a circuit is a product of its own: a feature the hotels use is still written, and flagged',
        );
        self::assertSame(
            ['transport' => 'not_linked', 'departure_city' => 'shared', 'nights' => '', 'month' => '', 'available' => 'style', 'departure_airport' => 'shared', 'arrival_airport' => 'no_feature'],
            $skipped[FeatureUses::PACKAGES],
            'a package is the hotel itself: never on a feature the hotels use',
        );

        // The same mapping given to the writers.
        DbStub::reset();
        DbStub::$getField = static fn (string $q, mixed ...$p): mixed => str_contains($q, 'feature_type FROM') ? ($checks->features[(int) ($p[0] ?? 0)]['type'] ?? '') : null;
        DbStub::$getFields = static fn (string $q, mixed ...$p): array => match (true) {
            str_contains($q, 'FROM ?:languages') => ['en'],
            str_contains($q, 'SELECT variant_id FROM ?:product_feature_variants') => array_keys($checks->variants[(int) ($p[0] ?? 0)] ?? []),
            default => [],
        };
        DbStub::$query = static fn (string $q): int => str_contains($q, 'INSERT INTO ?:product_feature_variants ') ? 99 : 1;
        try {
            $circuitWriter = new CircuitFeatureAssigner($checks->circuits);
            $circuitWriter->assign(5, new CircuitFeatureFacts(transport: 'flight', nights: 7, countries: ['Malta'], departureCities: ['București'], tags: ['City break'], months: [5], included: ['Zbor'], notIncluded: ['Vize']));
            $packageWriter = new PackageFeatureAssigner($checks->packages, null, [10, 50]);
            $packageWriter->assign(6, new PackageFeatureFacts(transports: ['bus'], departureCities: ['București'], nights: [7], months: [5], available: true, departureAirports: ['OTP – București'], arrivalAirports: ['AYT – Antalya']));
        } finally {
            DbStub::reset();
        }

        $written = static fn (array $report): array => array_keys($report, CircuitFeatureAssigner::REPORT_WRITTEN, true);
        self::assertSame(CircuitFeatureAssigner::REPORT_WRITTEN, PackageFeatureAssigner::REPORT_WRITTEN);
        self::assertEqualsCanonicalizing(array_keys(array_intersect_key($skipped[FeatureUses::CIRCUITS], $circuits['features']), '', true), $written($circuitWriter->report()));
        self::assertEqualsCanonicalizing(array_keys($skipped[FeatureUses::PACKAGES], '', true), $written($packageWriter->report()));
    }
}
