<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Services;

use Tygh\Addons\TravelCore\Helpers\TypeCoerce;
use Tygh\Settings;

/**
 * The CS-Cart feature each hotel detail is written to, edited on Feature
 * Mappings › Hotels ("CS-Cart features for hotel details").
 *
 * They are still the add-on's own settings (addons.travel_core.feature_id_*),
 * now hidden on the settings page: what reads them (FeatureMapper, the
 * suppliers' syncs) is unchanged and nothing was migrated.
 */
final class HotelFeatureSettings
{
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
     * Why the syncs write no hotel detail to a feature, in the words of a
     * cron command; '' when they do, and for 0 (none chosen). Feature
     * Mappings flags the detail's row by the same rule (FeatureMappingChecks).
     */
    public static function misfit(int $featureId): string
    {
        if ($featureId <= 0) {
            return '';
        }
        $type = (new FeatureValueWriter())->type($featureId);

        return match (true) {
            $type === '' => 'no longer exists in CS-Cart, so nothing is written to it',
            in_array($type, FeatureValueWriter::STYLES['list'], true) => '',
            default => 'cannot hold this detail, so nothing is written to it',
        };
    }

    /**
     * What the card posted, brought to what is saved: every detail present,
     * and a feature the store does not have read as none.
     *
     * @param array<array-key, mixed> $raw
     * @param array<int, mixed> $features FeatureCatalog::features()
     *
     * @return array<string, int> feature type => feature_id
     */
    public static function normalize(array $raw, array $features): array
    {
        $posted = is_array($raw['features'] ?? null) ? $raw['features'] : [];
        $chosen = [];
        foreach (array_keys(self::FIELDS) as $type) {
            $featureId = TypeCoerce::toInt($posted[$type] ?? 0);
            $chosen[$type] = $featureId > 0 && isset($features[$featureId]) ? $featureId : 0;
        }

        return $chosen;
    }

    /**
     * Save what the card posted, against the features the store has now.
     *
     * @param mixed $posted $_REQUEST['hotel_features']
     */
    public static function saveFromRequest(mixed $posted, string $lang): void
    {
        self::save(self::normalize(is_array($posted) ? $posted : [], FeatureCatalog::features($lang)));
        FeatureMapper::clearCache();
    }

    /**
     * @param array<string, int> $features normalize()'s result
     */
    public static function save(array $features): void
    {
        $settings = Settings::instance();
        if (!$settings instanceof Settings) {
            return;
        }
        foreach (self::FIELDS as $type => $setting) {
            $settings->updateValue($setting, (string) ($features[$type] ?? 0), self::ADDON);
        }
    }
}
