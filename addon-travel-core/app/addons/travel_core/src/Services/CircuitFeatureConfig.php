<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Services;

/**
 * The admin's mapping of a circuit's facts to CS-Cart product features
 * (Feature Mappings › Circuits): the feature group, one feature per fact,
 * and for the facts with a closed list (transport, month) the feature
 * value each one is linked to. Kept as one JSON document in storage_data,
 * like the SEO templates: no table, nothing to migrate (FeatureMappingDocument).
 *
 * @phpstan-import-type Mapping from FeatureMappingDocument
 */
final class CircuitFeatureConfig
{
    public const string STORAGE_KEY = 'travel_core_circuit_features';

    /** The facts that can be mapped, in the order the page lists them. */
    public const array FIELDS = ['transport', 'duration', 'countries', 'month', 'departure_city', 'tags', 'included', 'not_included', 'difficulty', 'group_size', 'stars'];

    /** The transport codes a provider sends. */
    public const array TRANSPORTS = ['flight', 'bus'];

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
     * Any input brought to the stored shape (FeatureMappingDocument): unknown
     * keys dropped, ids as non-negative integers, months 1–12, the known
     * transports only.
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
     * Whether anything is mapped at all (no feature chosen: circuits get no
     * feature, and the provider need not gather the facts).
     *
     * @param array{features: array<string, int>} $config
     */
    public static function isEmpty(array $config): bool
    {
        return FeatureMappingDocument::isEmpty($config);
    }
}
