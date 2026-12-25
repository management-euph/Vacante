<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\Services;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\TravelCore\Dto\Package\PackageFeatureFacts;
use Tygh\Addons\TravelCore\Services\FeatureValueWriter;
use Tygh\Addons\TravelCore\Services\PackageFeatureAssigner;
use Tygh\Addons\TravelCore\Services\PackageFeatureConfig;
use Tygh\Addons\TravelCore\Tests\Support\DbStub;
use Tygh\Registry;

/**
 * A hotel's package facts are written to its product's features as the
 * admin mapped them (Feature Mappings › Packages), each in the feature's own
 * style; a fact the hotel lacks clears its feature, and a feature that holds
 * one of the hotel's own details is never written.
 */
final class PackageFeatureAssignerTest extends TestCase
{
    /** Feature => its CS-Cart type: lists, a number, a text, single checkboxes, a date, a number list. */
    private const array TYPES = [10 => 'M', 20 => 'M', 30 => 'O', 40 => 'M', 50 => 'C', 60 => 'S', 70 => 'S', 12 => 'T', 14 => 'S', 15 => 'D', 11 => 'C', 16 => 'N'];

    /** Feature => its own values, for the features whose values can be chosen. */
    private const array VALUES = [10 => [501, 502], 40 => [605, 606]];

    /** @var list<array{0: string, 1: list<mixed>}> */
    private array $queries = [];

    /** @var list<int> the products that hold a package feature, for clear() */
    private array $holding = [];

    protected function setUp(): void
    {
        DbStub::reset();
        $this->queries = [];
        $this->holding = [];
        DbStub::$getField = static fn (string $q, mixed ...$p): mixed => str_contains($q, 'feature_type FROM')
            ? (self::TYPES[(int) ($p[0] ?? 0)] ?? '')
            : null;
        DbStub::$getFields = fn (string $q, mixed ...$p): array => match (true) {
            str_contains($q, 'FROM ?:languages') => ['en', 'ro'],
            $q === 'SELECT variant_id FROM ?:product_feature_variants WHERE feature_id = ?i' => self::VALUES[(int) ($p[0] ?? 0)] ?? [],
            str_contains($q, 'SELECT DISTINCT product_id') => $this->holding,
            default => [],
        };
        DbStub::$query = function (string $q, mixed ...$p): int {
            $this->queries[] = [$q, array_values($p)];

            return str_contains($q, 'INSERT INTO ?:product_feature_variants ') ? 99 : 1;
        };
    }

    protected function tearDown(): void
    {
        DbStub::reset();
    }

    /**
     * @param array<string, int> $features fact => feature
     * @param array<string, array<array-key, int>> $values
     */
    private static function assigner(array $features, array $values = [], array $hotelFeatures = []): PackageFeatureAssigner
    {
        return new PackageFeatureAssigner(PackageFeatureConfig::normalize(['features' => $features, 'values' => $values]), null, $hotelFeatures);
    }

    private static function sold(): PackageFeatureFacts
    {
        return new PackageFeatureFacts(
            transports: ['bus', 'flight'],
            departureCities: ['București', 'Cluj-Napoca'],
            nights: [5, 7, 10],
            months: [5, 6, 12],
            available: true,
            departureAirports: ['OTP'],
            arrivalAirports: ['AYT'],
        );
    }

    /** @return list<array<string, mixed>> the plain values written (INSERT … ?e rows) */
    private function rows(int $featureId): array
    {
        $rows = [];
        foreach ($this->queries as [$q, $p]) {
            if (str_contains($q, 'INSERT INTO ?:product_features_values ?e') && is_array($p[0]) && ($p[0]['feature_id'] ?? 0) === $featureId) {
                $rows[] = $p[0];
            }
        }

        return $rows;
    }

    private function queriesLike(string $sql): int
    {
        return count(array_filter($this->queries, static fn (array $q): bool => str_contains($q[0], $sql)));
    }

    /** @return list<list<mixed>> the params of the single-product DELETEs */
    private function cleared(): array
    {
        $cleared = [];
        foreach ($this->queries as [$q, $p]) {
            if ($q === 'DELETE FROM ?:product_features_values WHERE feature_id = ?i AND product_id = ?i') {
                $cleared[] = $p;
            }
        }

        return $cleared;
    }

    public function testEveryMappedFactOfAHotelWithPackages(): void
    {
        $assigner = self::assigner(
            ['transport' => 10, 'departure_city' => 20, 'nights' => 30, 'month' => 40, 'available' => 50, 'departure_airport' => 60, 'arrival_airport' => 70],
            ['transport' => ['bus' => 501, 'flight' => 502], 'month' => [5 => 605, 6 => 606]],
        );

        self::assertFalse($assigner->nothingMapped());
        self::assertSame(7, $assigner->assign(5, self::sold()));
        self::assertSame(array_fill_keys(PackageFeatureConfig::FIELDS, PackageFeatureAssigner::REPORT_WRITTEN), $assigner->report());

        $linked = [];
        foreach ($this->queries as [$q, $p]) {
            if (str_contains($q, 'INSERT INTO ?:product_features_values ?e ON DUPLICATE KEY UPDATE variant_id = ?i') && is_array($p[0]) && $p[0]['lang_code'] === 'en') {
                $linked[$p[0]['feature_id']][] = $p[0]['variant_id'];
            }
        }
        self::assertSame([501, 502], $linked[10], 'the transports as chosen');
        self::assertSame([605, 606, 99], $linked[40], 'December has no value chosen: made');
        self::assertSame([5, 5], array_column($this->rows(30), 'value_int'), 'a Number feature: the shortest stay, in each language');
        self::assertSame(['Y', 'Y'], array_column($this->rows(50), 'value'), 'the single checkbox ticked');
        self::assertSame(5, $this->queriesLike('INSERT INTO ?:product_feature_variants '), 'December, two cities and two airports made');
    }

    public function testAFactTheHotelLacksClearsItsFeature(): void
    {
        $assigner = self::assigner(['departure_airport' => 60, 'arrival_airport' => 70, 'transport' => 10], ['transport' => ['bus' => 501]]);

        $written = $assigner->assign(5, new PackageFeatureFacts(transports: ['bus'], departureCities: ['Cluj-Napoca'], nights: [7], months: [6], available: true));

        self::assertSame(1, $written);
        self::assertSame(
            ['transport' => PackageFeatureAssigner::REPORT_WRITTEN, 'departure_airport' => PackageFeatureAssigner::REPORT_CLEARED, 'arrival_airport' => PackageFeatureAssigner::REPORT_CLEARED],
            $assigner->report(),
            'a hotel reached by coach only has no airport',
        );
        self::assertSame([[60, 5], [70, 5]], $this->cleared());
    }

    public function testATransportWithNoValueChosenIsFoundByNameOrMade(): void
    {
        DbStub::$getArray = static fn (string $q): array => str_contains($q, 'product_feature_variant_descriptions') ? [['variant_id' => '502', 'variant' => 'Avion']] : [];
        $assigner = self::assigner(['transport' => 10]);

        self::assertSame(1, $assigner->assign(5, new PackageFeatureFacts(transports: ['bus', 'flight'], available: true)));
        self::assertSame(['transport' => PackageFeatureAssigner::REPORT_WRITTEN], $assigner->report());
        $names = array_values(array_filter($this->queries, static fn (array $q): bool => str_contains($q[0], 'INSERT INTO ?:product_feature_variant_descriptions')));
        self::assertSame(['Coach', 'Autocar'], array_map(static fn (array $q): mixed => $q[1][2], $names), 'the plane is there already');
        self::assertSame([], $this->cleared());

        $assigner->assign(5, new PackageFeatureFacts());
        self::assertSame(['transport' => PackageFeatureAssigner::REPORT_CLEARED], $assigner->report(), 'no transport at all');
        self::assertSame([[10, 5]], $this->cleared());
    }

    /** Two hotels, two suppliers, five ways to write it: one value per city and per airport, named in both languages. */
    public function testOneValuePerCityAndPerAirport(): void
    {
        DbStub::$getArray = static fn (string $q): array => str_contains($q, 'product_feature_variant_descriptions') ? [['variant_id' => '700', 'variant' => 'Antalya (AYT)'], ['variant_id' => '701', 'variant' => 'Bucharest']] : [];
        $assigner = self::assigner(['departure_city' => 20, 'arrival_airport' => 40]);

        $assigner->assign(5, new PackageFeatureFacts(departureCities: ['Bucuresti', 'București', 'Timisoara'], arrivalAirports: ['AYT', 'HER'], available: true));
        $assigner->assign(6, new PackageFeatureFacts(departureCities: ['BUCHAREST', 'Timișoara'], arrivalAirports: ['HER'], available: true));

        $made = [];
        $given = [];
        foreach ($this->queries as [$q, $p]) {
            if (str_contains($q, 'INSERT INTO ?:product_feature_variant_descriptions')) {
                $made[] = $p[2];
            } elseif (str_contains($q, 'INSERT INTO ?:product_features_values ?e ON DUPLICATE') && is_array($p[0]) && $p[0]['lang_code'] === 'en') {
                $given[] = [$p[0]['product_id'], $p[0]['feature_id'], $p[0]['variant_id']];
            }
        }
        self::assertSame(['Timișoara', 'Timișoara', 'HER – Heraklion', 'HER – Heraklion'], $made, 'Bucharest and Antalya are there, the second under the admin\'s own name');
        self::assertSame([[5, 20, 701], [5, 20, 99], [5, 40, 700], [5, 40, 99], [6, 20, 701], [6, 20, 99], [6, 40, 99]], $given);
    }

    public function testTheNightsInTheFeaturesOwnStyle(): void
    {
        self::assigner(['nights' => 12])->assign(5, self::sold());
        self::assertSame(['5 nights, 7 nights, 10 nights', '5 nopți, 7 nopți, 10 nopți'], array_column($this->rows(12), 'value'), 'a Text feature: every stay');

        self::assigner(['nights' => 10])->assign(6, self::sold());
        self::assertSame(3, $this->queriesLike('INSERT INTO ?:product_feature_variants '), 'checkboxes: a value made for each stay');

        self::assigner(['nights' => 14])->assign(7, self::sold());
        self::assertSame(4, $this->queriesLike('INSERT INTO ?:product_feature_variants '), 'a one-value list: the shortest only');

        $this->queries = [];
        self::assigner(['nights' => 16])->assign(8, self::sold());
        $names = array_values(array_filter($this->queries, static fn (array $q): bool => str_contains($q[0], 'INSERT INTO ?:product_feature_variant_descriptions')));
        self::assertSame(['5', '5'], array_map(static fn (array $q): mixed => $q[1][2], $names), 'a number list: the bare number, in both languages');
        self::assertSame(['UPDATE ?:product_features_values SET value_int = ?d WHERE feature_id = ?i AND product_id = ?i', [5, 16, 8]], $this->queries[count($this->queries) - 1], 'its filter reads the number, not the value\'s id');
    }

    public function testAStyleThatCannotHoldTheFactWritesNothing(): void
    {
        $assigner = self::assigner(['available' => 14, 'departure_city' => 11, 'nights' => 15, 'month' => 99, 'arrival_airport' => 16], ['month' => [5 => 605]]);

        self::assertSame(0, $assigner->assign(5, self::sold()));
        self::assertSame(array_fill_keys(['departure_city', 'nights', 'month', 'available', 'arrival_airport'], PackageFeatureAssigner::REPORT_STYLE), $assigner->report(), 'a feature that no longer exists cannot hold it either, nor a number list an airport');
        self::assertSame([], $this->queries, 'no stray value, nothing cleared');

        self::assertSame(
            ['transport' => 'list', 'departure_city' => 'list', 'nights' => 'number', 'month' => 'list', 'available' => 'checkbox', 'departure_airport' => 'list', 'arrival_airport' => 'list'],
            array_map(PackageFeatureAssigner::need(...), array_combine(PackageFeatureConfig::FIELDS, PackageFeatureConfig::FIELDS)),
        );
        self::assertSame(['C'], FeatureValueWriter::STYLES['checkbox']);
        self::assertSame(['S', 'E', 'M'], FeatureValueWriter::STYLES['list'], 'words: no number list');
        self::assertEqualsCanonicalizing(['O', 'T', 'S', 'N', 'E', 'M'], FeatureValueWriter::STYLES['number']);
    }

    public function testAFeatureHoldingAHotelDetailIsNeverWritten(): void
    {
        $assigner = self::assigner(['departure_city' => 20, 'available' => 50], [], [20]);
        $this->holding = [7];

        self::assertSame(1, $assigner->assign(5, self::sold()));
        self::assertSame(PackageFeatureAssigner::REPORT_HOTEL_DETAIL, $assigner->report()['departure_city']);
        self::assertSame(0, $this->queriesLike('INSERT INTO ?:product_feature_variants '), 'no city made on the hotel\'s feature');

        self::assertSame(1, $assigner->clear([7, 8]));
        self::assertSame([[50], [7]], array_slice($this->queries[count($this->queries) - 1][1], 0, 2), 'the hotel\'s feature is not cleared either');
    }

    /** Read from the store when no list is given: the hotel details' rows, and the features of single hotel values. */
    public function testASingleHotelValuesOwnFeatureIsNeverWrittenEither(): void
    {
        Registry::set('addons.travel_core.feature_id_city', '20');
        DbStub::$getArray = static fn (string $q): array => str_contains($q, 'FROM ?:travel_feature_map')
            ? [['feature_type' => 'hotel_facility', 'cscart_feature_id' => '50', 'value_count' => '1', 'display_name_en' => 'Spa']]
            : [];
        try {
            $assigner = new PackageFeatureAssigner(PackageFeatureConfig::normalize(['features' => ['departure_city' => 20, 'available' => 50, 'nights' => 30]]));
            self::assertSame(1, $assigner->assign(5, self::sold()), 'the nights only');
        } finally {
            Registry::del('addons.travel_core.feature_id_city');
        }

        self::assertSame(
            ['departure_city' => PackageFeatureAssigner::REPORT_HOTEL_DETAIL, 'nights' => PackageFeatureAssigner::REPORT_WRITTEN, 'available' => PackageFeatureAssigner::REPORT_HOTEL_DETAIL],
            $assigner->report(),
        );
    }

    public function testHotelsWithNoDepartureAheadAreClearedTogether(): void
    {
        $assigner = self::assigner(['transport' => 10, 'nights' => 30, 'available' => 14], ['transport' => ['bus' => 501]]);
        $this->holding = [6];

        self::assertSame(1, $assigner->clear([5, 6, 7, 6]));
        self::assertSame(
            [['DELETE FROM ?:product_features_values WHERE feature_id IN (?n) AND product_id IN (?n)', [[10, 30], [6]]]],
            $this->queries,
            'only the products holding a value, only the features that can be written',
        );

        $this->queries = [];
        $this->holding = [];
        self::assertSame(0, $assigner->clear([5]));
        self::assertSame(0, $assigner->clear([]));
        self::assertSame([], $this->queries);
        self::assertTrue(self::assigner([])->nothingMapped());
    }
}
