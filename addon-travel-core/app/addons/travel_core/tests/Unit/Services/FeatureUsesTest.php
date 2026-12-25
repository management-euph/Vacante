<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\Services;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\TravelCore\Services\CircuitFeatureConfig;
use Tygh\Addons\TravelCore\Services\FeatureUses;
use Tygh\Addons\TravelCore\Services\PackageFeatureConfig;
use Tygh\Addons\TravelCore\Tests\Support\DbStub;
use Tygh\Registry;

require_once dirname(__DIR__, 2) . '/Support/storage.php';

/**
 * Who writes each CS-Cart feature, over the three Feature Mappings tabs: the
 * rows as saved and the hotel values with a feature of their own; and which
 * of them a detail may not share it with.
 */
final class FeatureUsesTest extends TestCase
{
    private static function uses(): FeatureUses
    {
        return new FeatureUses(
            [
                FeatureUses::HOTELS => ['stars' => 9, 'city' => 10, 'board' => 0, 'hotel_facility' => 6, 'room_facility' => 6, 'beach_access' => 5],
                FeatureUses::CIRCUITS => ['transport' => 21, 'countries' => 40, 'departure_city' => 40],
                FeatureUses::PACKAGES => ['transport' => 21, 'departure_city' => 10],
            ],
            [
                ['feature_type' => 'stars', 'feature_id' => 9, 'values' => 5, 'name' => ''],
                ['feature_type' => 'hotel_facility', 'feature_id' => 6, 'values' => 80, 'name' => ''],
                ['feature_type' => 'hotel_facility', 'feature_id' => 50, 'values' => 1, 'name' => 'Spa'],
                ['feature_type' => 'hotel_facility', 'feature_id' => 5, 'values' => 2, 'name' => ''],
                ['feature_type' => 'region', 'feature_id' => 31, 'values' => 3, 'name' => ''],
            ],
        );
    }

    /**
     * @param list<array{tab: string, field: string, values: int, value: string}> $uses
     *
     * @return list<string>
     */
    private static function named(array $uses): array
    {
        return array_map(static fn (array $use): string => "{$use['tab']}.{$use['field']}" . ($use['values'] > 0 ? " x{$use['values']} {$use['value']}" : ''), $uses);
    }

    public function testAFeatureOfAnotherTabIsAlwaysAClash(): void
    {
        $uses = self::uses();

        self::assertSame(['circuits.transport'], self::named($uses->clashes(FeatureUses::PACKAGES, 'transport', 21)), 'the same name on two tabs is still two details');
        self::assertSame(['packages.transport'], self::named($uses->clashes(FeatureUses::CIRCUITS, 'transport', 21)));
        self::assertSame(['hotels.city'], self::named($uses->clashes(FeatureUses::PACKAGES, 'departure_city', 10)));
        self::assertSame(['packages.departure_city'], self::named($uses->clashes(FeatureUses::HOTELS, 'city', 10)));
        self::assertSame([], $uses->clashes(FeatureUses::HOTELS, 'stars', 9), 'its own row and its own values');
        self::assertSame([], $uses->clashes(FeatureUses::HOTELS, 'stars', 77), 'a feature nothing uses');
    }

    public function testTwoDetailsOfOneTabShareNoneUnlessBothAreFacilities(): void
    {
        $uses = self::uses();

        self::assertSame(['circuits.departure_city'], self::named($uses->clashes(FeatureUses::CIRCUITS, 'countries', 40)));
        self::assertSame(['circuits.countries', 'circuits.departure_city'], self::named($uses->clashes(FeatureUses::CIRCUITS, 'tags', 40)));
        self::assertSame([], $uses->clashes(FeatureUses::HOTELS, 'hotel_facility', 6), 'the hotel and the room facilities are written together');
        self::assertSame(['hotels.hotel_facility', 'hotels.room_facility'], self::named($uses->clashes(FeatureUses::HOTELS, 'stars', 6)));

        self::assertTrue(FeatureUses::mayShare(FeatureUses::HOTELS, 'hotel_facility', 'beach_access'));
        self::assertFalse(FeatureUses::mayShare(FeatureUses::HOTELS, 'hotel_facility', 'stars'));
        self::assertFalse(FeatureUses::isFacility(FeatureUses::CIRCUITS, 'hotel_facility'));
    }

    public function testAHotelValueWrittenToAFeatureOfItsOwnUsesItToo(): void
    {
        $uses = self::uses();

        self::assertSame(['hotels.hotel_facility x1 Spa'], self::named($uses->clashes(FeatureUses::PACKAGES, 'available', 50)));
        self::assertSame(['hotels.hotel_facility x1 Spa'], self::named($uses->clashes(FeatureUses::HOTELS, 'board', 50)));
        self::assertSame([], $uses->clashes(FeatureUses::HOTELS, 'beach_access', 5), 'two hotel facilities on the beach feature: facilities may share');
        self::assertSame([], $uses->clashes(FeatureUses::HOTELS, 'region', 31), 'its own values, from before');
        self::assertSame(['hotels.region x3 '], self::named($uses->clashes(FeatureUses::HOTELS, 'property_type', 31)));

        self::assertSame(
            [6 => 'hotels.hotel_facility x80 ', 50 => 'hotels.hotel_facility x1 Spa', 5 => 'hotels.hotel_facility x2 '],
            array_map(static fn (array $use): string => self::named([$use])[0], $uses->valuesOf('hotel_facility')),
            'every feature its values have, the row\'s included',
        );
        self::assertSame([9], array_keys($uses->valuesOf('stars')));
        self::assertSame([], $uses->valuesOf('city'), 'no value has a feature');

        self::assertSame(3, $uses->ownValues('region'));
        self::assertSame(3, $uses->ownValues('hotel_facility'), 'Spa and the two on the beach feature; not the 80 on the row\'s');
        self::assertSame(0, $uses->ownValues('stars'));
    }

    /** As the page's script writes them, whatever order the values are read in. */
    public function testHotelValuesOnOneFeatureComeInTheOrderOfTheRows(): void
    {
        $uses = new FeatureUses(
            [FeatureUses::HOTELS => ['stars' => 9, 'board' => 0, 'city' => 0, 'beach_access' => 0]],
            [
                ['feature_type' => 'an_older_type', 'feature_id' => 50, 'values' => 2, 'name' => ''],
                ['feature_type' => 'beach_access', 'feature_id' => 50, 'values' => 1, 'name' => 'Blue Flag'],
                ['feature_type' => 'board', 'feature_id' => 50, 'values' => 3, 'name' => ''],
                ['feature_type' => 'stars', 'feature_id' => 50, 'values' => 1, 'name' => '5 Stars'],
            ],
        );

        self::assertSame(
            ['hotels.stars x1 5 Stars', 'hotels.board x3 ', 'hotels.beach_access x1 Blue Flag', 'hotels.an_older_type x2 '],
            self::named($uses->clashes(FeatureUses::HOTELS, 'city', 50)),
        );
    }

    public function testTheStoreAsSaved(): void
    {
        $documents = [
            CircuitFeatureConfig::STORAGE_KEY => json_encode(['features' => ['transport' => 41]]),
            PackageFeatureConfig::STORAGE_KEY => json_encode(['features' => ['transport' => 21]]),
        ];
        DbStub::reset();
        DbStub::$getArray = static fn (string $q): array => str_contains($q, 'FROM ?:travel_feature_map')
            ? [
                ['feature_type' => 'stars', 'cscart_feature_id' => '9', 'value_count' => '5', 'canonical_code' => '1', 'display_name_en' => '1 star'],
                ['feature_type' => 'hotel_facility', 'cscart_feature_id' => '50', 'value_count' => '1', 'canonical_code' => 'spa', 'display_name_en' => 'Spa', 'display_name_ro' => 'Centru SPA'],
            ]
            : [];
        foreach ($documents as $key => $document) {
            fn_set_storage_data($key, (string) $document);
        }
        Registry::set('addons.travel_core.feature_id_property_rating', '9');

        try {
            $uses = FeatureUses::load('ro');
            $hotelIds = FeatureUses::hotelFeatureIds();
        } finally {
            Registry::del('addons.travel_core.feature_id_property_rating');
            foreach (array_keys($documents) as $key) {
                fn_set_storage_data($key, '');
            }
            DbStub::reset();
        }

        self::assertSame([9, 41, 21, 50], array_keys($uses->all()));
        self::assertSame(['hotels.stars'], self::named($uses->all()[9]), 'the values where their row says are the row\'s');
        self::assertSame(['hotels.hotel_facility x1 Centru SPA'], self::named($uses->all()[50]), 'one value goes by its name');
        self::assertSame([9, 50], $hotelIds, 'the features no package is written to');
    }
}
