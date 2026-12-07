<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Services;

use Tygh\Addons\TravelCore\Dto\Package\PackageRoute;

/**
 * The admin's mapping of a hotel's package facts to CS-Cart product
 * features (Feature Mappings › Packages; docs/packages-features-seo-plan.md
 * §3): the feature group, one feature per fact, and the feature value each
 * transport and each month is linked to. Stored as Circuits' is
 * (FeatureMappingDocument), under its own key.
 *
 * @phpstan-import-type Mapping from FeatureMappingDocument
 */
final class PackageFeatureConfig
{
    public const string STORAGE_KEY = 'travel_core_package_features';

    /** The facts that can be mapped, in the order the page lists them. */
    public const array FIELDS = ['transport', 'departure_city', 'nights', 'month', 'available', 'departure_airport', 'arrival_airport'];

    /** The transports a package travels by, in the hotel page's order (the coach, then the plane). */
    public const array TRANSPORTS = PackageRoute::TRANSPORTS;

    /**
     * The saved mapping; every key present, zero meaning "not mapped".
     *
     * @return Mapping
     */
    public static function load(): array
    {
        return self::normalize(FeatureMappingDocument::read(self::STORAGE_KEY));
    }

    /**
     * @param array<array-key, mixed> $config what the page posted (or a decoded document)
     */
    public static function save(array $config): void
    {
        fn_set_storage_data(self::STORAGE_KEY, (string) json_encode(self::normalize($config)));
    }

    /**
     * Any input brought to the stored shape: unknown keys dropped, ids as
     * non-negative integers, months 1–12, the known transports only.
     *
     * @param array<array-key, mixed> $raw
     *
     * @return Mapping
     */
    public static function normalize(array $raw): array
    {
        return FeatureMappingDocument::normalize($raw, self::FIELDS, self::TRANSPORTS);
    }

    /**
     * Whether anything is mapped at all (none: no hotel gets a package
     * feature, and no route is read for them).
     *
     * @param array{features: array<string, int>} $config
     */
    public static function isEmpty(array $config): bool
    {
        return FeatureMappingDocument::isEmpty($config);
    }
}
