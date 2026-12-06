<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\Services;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\TravelCore\Services\FeatureMapper;
use Tygh\Addons\TravelCore\Services\HotelFeatureSettings;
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
        $features = [12 => [], 31 => [], 40 => []];
        $groups = [10 => 'Hotels', 20 => 'Packages'];

        $saved = HotelFeatureSettings::normalize([
            'group_id' => '10',
            'features' => ['stars' => '12', 'board' => '99', 'room_type' => '-31', 'city' => '40', 'unknown' => '12'],
        ], $features, $groups);

        self::assertSame(10, $saved['group_id']);
        self::assertSame(array_keys(HotelFeatureSettings::FIELDS), array_keys($saved['features']), 'every detail, nothing else');
        self::assertSame(12, $saved['features']['stars']);
        self::assertSame(0, $saved['features']['board'], 'no such feature');
        self::assertSame(0, $saved['features']['room_type'], 'a negative id is not a feature');
        self::assertSame(40, $saved['features']['city']);
        self::assertSame(0, $saved['features']['beach_access'], 'not posted: none');
    }

    public function testAnUnknownGroupOrNoInputSavesNone(): void
    {
        $saved = HotelFeatureSettings::normalize(['group_id' => '77', 'features' => 'not a list'], [12 => []], [10 => 'Hotels']);

        self::assertSame(0, $saved['group_id']);
        self::assertSame(array_fill_keys(array_keys(HotelFeatureSettings::FIELDS), 0), $saved['features']);
        self::assertSame(0, HotelFeatureSettings::groupId(), 'nothing stored yet');
    }
}
