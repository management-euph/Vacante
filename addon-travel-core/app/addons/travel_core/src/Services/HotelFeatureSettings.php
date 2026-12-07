<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Services;

use Tygh\Addons\TravelCore\Helpers\TypeCoerce;
use Tygh\Settings;

/**
 * The CS-Cart feature each hotel detail is written to, edited on Feature
 * Mappings › Hotels ("CS-Cart features for hotel details"), and that tab's
 * feature group.
 *
 * The features are still the add-on's own settings
 * (addons.travel_core.feature_id_*), now hidden on the settings page: what
 * reads them (FeatureMapper, the suppliers' syncs) is unchanged and nothing
 * was migrated. The group only orders the card's lists and flags a feature
 * outside it, so it is kept in storage_data like the circuits' mapping.
 */
final class HotelFeatureSettings
{
    public const string STORAGE_KEY = 'travel_core_hotel_features';

    public const string ADDON = 'travel_core';

    /** Hotel detail (FeatureMapper's feature type) => its setting, in the card's order. */
    public const array FIELDS = [
        'stars' => 'feature_id_property_rating',
        'board' => 'feature_id_meals',
        'room_type' => 'feature_id_room_type',
        'property_type' => 'feature_id_property_type',
        'resort' => 'feature_id_location',
        'region' => 'feature_id_region',
        'city' => 'feature_id_city',
        'travel_group' => 'feature_id_travel_group',
        'hotel_facility' => 'feature_id_hotel_facility',
        'room_facility' => 'feature_id_room_facility',
        'beach_access' => 'feature_id_beach_access',
    ];

    /** The tab's feature group: 0 when none was chosen. */
    public static function groupId(): int
    {
        $raw = function_exists('fn_get_storage_data') ? fn_get_storage_data(self::STORAGE_KEY) : '';
        $decoded = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;

        return is_array($decoded) ? max(0, TypeCoerce::toInt($decoded['group_id'] ?? 0)) : 0;
    }

    /**
     * The feature each detail is written to now, 0 for none.
     *
     * @return array<string, int> feature type => feature_id
     */
    public static function features(): array
    {
        $features = [];
        foreach (self::FIELDS as $type => $setting) {
            $value = TravelCoreConfig::getSetting($setting);
            $features[$type] = is_numeric($value) ? max(0, (int) $value) : 0;
        }

        return $features;
    }

    /**
     * What the card posted, brought to what is saved: every detail present,
     * and a feature or a group the store does not have read as none.
     *
     * @param array<array-key, mixed> $raw
     * @param array<int, mixed> $features FeatureCatalog::features() (the groups apart)
     * @param array<int, string> $groups FeatureCatalog::groups()
     *
     * @return array{group_id: int, features: array<string, int>}
     */
    public static function normalize(array $raw, array $features, array $groups): array
    {
        $posted = is_array($raw['features'] ?? null) ? $raw['features'] : [];
        $chosen = [];
        foreach (array_keys(self::FIELDS) as $type) {
            $featureId = TypeCoerce::toInt($posted[$type] ?? 0);
            $chosen[$type] = $featureId > 0 && isset($features[$featureId]) ? $featureId : 0;
        }

        return [
            'group_id' => FeatureGroupChoice::groupOf(TypeCoerce::toInt($raw['group_id'] ?? 0), $groups),
            'features' => $chosen,
        ];
    }

    /**
     * Save what the card posted, against the features and groups the store
     * has now.
     *
     * @param mixed $posted $_REQUEST['hotel_features']
     */
    public static function saveFromRequest(mixed $posted, string $lang): void
    {
        self::save(self::normalize(
            is_array($posted) ? $posted : [],
            FeatureCatalog::features($lang),
            FeatureCatalog::groups($lang),
        ));
        FeatureMapper::clearCache();
    }

    /**
     * @param array{group_id: int, features: array<string, int>} $saved normalize()'s result
     */
    public static function save(array $saved): void
    {
        fn_set_storage_data(self::STORAGE_KEY, (string) json_encode(['group_id' => $saved['group_id']]));

        $settings = Settings::instance();
        if (!$settings instanceof Settings) {
            return;
        }
        foreach (self::FIELDS as $type => $setting) {
            $settings->updateValue($setting, (string) ($saved['features'][$type] ?? 0), self::ADDON);
        }
    }
}
