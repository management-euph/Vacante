<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\Services;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tygh\Addons\TravelCore\Services\FeatureMapper;
use Tygh\Addons\TravelCore\Services\HotelFeatureSettings;
use Tygh\Addons\TravelCore\Tests\Support\DbStub;
use Tygh\Registry;

/**
 * "CS-Cart features for hotel details" on Feature Mappings › Hotels: the
 * card edits the addon's own feature_id_* settings, so what reads them is
 * unchanged and nothing moves (docs/packages-features-seo-plan.md §2).
 */
final class HotelFeatureSettingsTest extends TestCase
{
    #[\Override]
    protected function tearDown(): void
    {
        foreach (HotelFeatureSettings::FIELDS as $setting) {
            Registry::del('addons.travel_core.' . $setting);
        }
        FeatureMapper::clearCache();
        DbStub::reset();
    }

    public function testTheCardHasTheElevenSettingsThatWereOnTheSettingsPage(): void
    {
        self::assertSame(
            ['stars', 'board', 'room_type', 'property_type', 'resort', 'region', 'city', 'travel_group', 'hotel_facility', 'room_facility', 'beach_access'],
            array_keys(HotelFeatureSettings::FIELDS),
        );
        self::assertSame(
            [
                'feature_id_property_rating', 'feature_id_meals', 'feature_id_room_type', 'feature_id_property_type',
                'feature_id_location', 'feature_id_region', 'feature_id_city', 'feature_id_travel_group',
                'feature_id_hotel_facility', 'feature_id_room_facility', 'feature_id_beach_access',
            ],
            array_values(HotelFeatureSettings::FIELDS),
        );
    }

    public function testItReadsTheSettingsTheSuppliersSyncsRead(): void
    {
        Registry::set('addons.travel_core.feature_id_property_rating', '12');
        Registry::set('addons.travel_core.feature_id_room_type', 31);
        Registry::set('addons.travel_core.feature_id_meals', 'not a number');

        $features = HotelFeatureSettings::features();

        self::assertSame(12, $features['stars']);
        self::assertSame(31, $features['room_type']);
        self::assertSame(0, $features['board']);
        self::assertSame(0, $features['beach_access'], 'never set');
        self::assertSame(array_keys(HotelFeatureSettings::FIELDS), array_keys($features));

        FeatureMapper::clearCache();
        self::assertSame(12, FeatureMapper::getFeatureId('stars'), 'FeatureMapper reads the same setting');
        self::assertSame(31, FeatureMapper::getFeatureId('room_type'));
    }

    public function testThePostedCardIsBroughtToWhatIsSaved(): void
    {
        $saved = HotelFeatureSettings::normalize([
            'features' => ['stars' => '12', 'board' => '99', 'room_type' => '-31', 'city' => '40', 'unknown' => '12'],
        ], [12 => [], 31 => [], 40 => []]);

        self::assertSame(array_keys(HotelFeatureSettings::FIELDS), array_keys($saved), 'every detail, nothing else');
        self::assertSame(12, $saved['stars']);
        self::assertSame(0, $saved['board'], 'no such feature');
        self::assertSame(0, $saved['room_type'], 'a negative id is not a feature');
        self::assertSame(40, $saved['city']);
        self::assertSame(0, $saved['beach_access'], 'not posted: none');
    }

    public function testNoInputSavesNone(): void
    {
        $none = array_fill_keys(array_keys(HotelFeatureSettings::FIELDS), 0);

        self::assertSame($none, HotelFeatureSettings::normalize(['features' => 'not a list'], [12 => []]));
        self::assertSame($none, HotelFeatureSettings::normalize([], [12 => []]));
    }

    /** @return array<string, array{0: ?string, 1: string}> the feature's style => why nothing is written to it */
    public static function styles(): array
    {
        $cannot = 'cannot hold this detail, so nothing is written to it';

        return [
            'a list of one value' => ['S', ''],
            'a brand' => ['E', ''],
            'checkboxes' => ['M', ''],
            'a number list' => ['N', $cannot],
            'a number' => ['O', $cannot],
            'a text' => ['T', $cannot],
            'a single checkbox' => ['C', $cannot],
            'a date' => ['D', $cannot],
            'a feature that is gone' => [null, 'no longer exists in CS-Cart, so nothing is written to it'],
        ];
    }

    #[DataProvider('styles')]
    public function testItSaysWhyNothingIsWrittenToAFeature(?string $style, string $why): void
    {
        DbStub::$getField = static fn (string $query, mixed ...$params): ?string => str_starts_with($query, 'SELECT feature_type FROM ?:product_features') && $params === [23] ? $style : 'M';

        self::assertSame($why, HotelFeatureSettings::misfit(23));
    }

    public function testNoFeatureChosenIsForTheCallerToSay(): void
    {
        DbStub::$getField = static fn (): never => self::fail('there is no feature to look up');

        self::assertSame('', HotelFeatureSettings::misfit(0));
    }
}
