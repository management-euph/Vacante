<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Services;

use Tygh\Addons\TravelCore\Contracts\FeatureMapperInterface;
use Tygh\Addons\TravelCore\Contracts\FeatureMapRepositoryInterface;
use Tygh\Addons\TravelCore\Helpers\TypeCoerce;
use Tygh\Addons\TravelCore\Repository\FeatureMapRepository;

/**
 * Feature mapper service.
 *
 * Resolves API-specific values (e.g., "Mic dejun", "AI", "Twin Room with Sea View")
 * to canonical codes using the travel_feature_map + travel_api_alias tables.
 *
 * Static facade pattern: all public methods remain static for backward compatibility.
 * DB operations are delegated to FeatureMapRepository for testability.
 *
 * Supports:
 * - Multi-pass fuzzy matching (exact > prefix > contains)
 * - New cities and regions registered by themselves; any other unknown value
 *   waits on the Unmapped values page
 * - 3-pass variant name matching (exact → case-insensitive → normalized)
 * - Auto-creation of CS-Cart variants
 * - Manual lock (variant_source='manual') to prevent auto-overwrite
 */
class FeatureMapper implements FeatureMapperInterface
{
    /** @var array<string, array<string, mixed>|null> Per-request in-memory cache for resolve() results */
    private static array $cache = [];

    /** @var array<string, bool> Per-request in-memory cache for isSwitchedOff() results */
    private static array $switchedOff = [];

    /** @var array<string, true> Per-request deduplication for trackUnmapped() */
    private static array $trackedUnmapped = [];

    /** @var VariantResolver|null Lazy-initialized variant resolver */
    private static ?VariantResolver $variantResolver = null;

    /** @var FeatureMapRepositoryInterface|null Injectable repository (defaults to FeatureMapRepository) */
    private static ?FeatureMapRepositoryInterface $repository = null;

    /**
     * Strict feature types: unknown codes are logged + skipped, never auto-registered.
     * These have well-defined value sets that shouldn't grow automatically.
     */
    public const array STRICT_FEATURE_TYPES = [
        'board', 'room_type', 'stars', 'property_type', 'travel_group',
    ];

    /**
     * Dynamic feature types: values can be added and deleted. Only a place is
     * added by itself (PlaceNames::FEATURE_TYPES). An unknown facility waits on
     * the Unmapped values page: Eurosite's are free text ("Hotelul are 6
     * etaje"), and each phrase would be one more value of the filter.
     */
    public const array DYNAMIC_FEATURE_TYPES = [
        'hotel_facility', 'room_facility', 'region', 'city', 'beach_access',
    ];

    // ── Repository access ──

    /**
     * Get the repository instance (lazy-initialized).
     */
    public static function getRepository(): FeatureMapRepositoryInterface
    {
        if (self::$repository === null) {
            self::$repository = new FeatureMapRepository();
        }
        return self::$repository;
    }

    /**
     * Inject a custom repository (for testing).
     */
    public static function setRepository(?FeatureMapRepositoryInterface $repository): void
    {
        self::$repository = $repository;
    }

    // ── Core resolve ──

    /**
     * Resolve an API value to a canonical mapping.
     *
     * Uses a single combined query with priority ordering (exact > prefix > contains)
     * and caches results in memory for the duration of the request.
     *
     * @param string $apiSource Provider name ('novoton', 'sphinx')
     * @param string $featureType Feature type ('board', 'room_type', 'stars', 'hotel_facility', etc.)
     * @param string $apiValue Raw value from the API
     * @return array<string, mixed>|null {map_id, feature_type, canonical_code, display_name_en, display_name_ro, cscart_feature_id, cscart_variant_id, variant_source}
     */
    #[\Override]
    public static function resolve(string $apiSource, string $featureType, string $apiValue): ?array
    {
        $cacheKey = $apiSource . "\0" . $featureType . "\0" . $apiValue;

        if (array_key_exists($cacheKey, self::$cache)) {
            return self::$cache[$cacheKey];
        }

        $result = self::getRepository()->findByAlias($apiSource, $featureType, $apiValue);
        if (($result === null || $result === []) && in_array($featureType, self::CODE_RESOLVED_TYPES, true)) {
            $result = self::getRepository()->findByCode($featureType, $apiValue);
        }

        if ($result !== null && $result !== []) {
            // Batch last_used_at updates — collect map_ids and flush at clearCache()
            self::$usedMapIds[TypeCoerce::toInt($result['map_id'])] = true;
        }

        self::$cache[$cacheKey] = $result;

        return self::$cache[$cacheKey];
    }

    /**
     * Types whose values are travel_core's own canonical codes, not provider
     * values: travel groups are DERIVED from facilities (TravelGroupResolver
     * returns adults_only / family_friendly / pets_friendly), so no provider
     * seeds aliases for them. Without an alias they resolve by code; before
     * this every provider's travel group was logged as unmapped instead.
     */
    public const array CODE_RESOLVED_TYPES = ['travel_group'];

    /** All facility sub-types */
    public const array FACILITY_TYPES = ['hotel_facility', 'room_facility', 'beach_access'];

    /**
     * Resolve a facility API value across all facility sub-types.
     *
     * Facilities are split into hotel_facility, room_facility, and beach_access,
     * but callers (API syncs, scans) don't know which sub-type a given facility
     * belongs to. This tries each sub-type and returns the first match.
     *
     * @return array<string, mixed>|null
     */
    public static function resolveFacility(string $apiSource, string $apiValue): ?array
    {
        foreach (self::FACILITY_TYPES as $type) {
            $result = self::resolve($apiSource, $type, $apiValue);
            if ($result !== null && $result !== []) {
                return $result;
            }
        }
        return null;
    }

    /** @var array<int, true> Map IDs used in this request, flushed by clearCache() */
    private static array $usedMapIds = [];

    // ── Resolve with variant auto-creation ──

    /**
     * Resolve an API value and ensure a CS-Cart variant exists.
     *
     * If the mapping has no variant yet (or the variant was deleted from CS-Cart),
     * uses 3-pass name matching (exact → case-insensitive → normalized) to find
     * an existing variant, or auto-creates one.
     *
     * Respects variant_source='manual' — never auto-overwrites admin-locked mappings.
     *
     * @return array<string, mixed>|null The mapping with guaranteed cscart_variant_id (if resolvable) and the feature that variant is in
     */
    #[\Override]
    public static function resolveWithVariant(string $apiSource, string $featureType, string $apiValue): ?array
    {
        $mapping = self::resolve($apiSource, $featureType, $apiValue);
        if ($mapping === null || $mapping === []) {
            return null;
        }

        $variantId = self::getVariantResolver()->ensureVariantExists($mapping);
        if ($variantId > 0) {
            if ($variantId !== TypeCoerce::toInt($mapping['cscart_variant_id'] ?? 0)) {
                self::$cache = []; // The row holds the variant now
            }
            $mapping['cscart_variant_id'] = $variantId;
            if (TypeCoerce::toInt($mapping['cscart_feature_id'] ?? 0) <= 0) {
                // A value with none of its own: in the one chosen for its detail
                $mapping['cscart_feature_id'] = self::getFeatureId($featureType);
            }
        }

        return $mapping;
    }

    /**
     * resolveWithVariant(), after a new value was registered: a hotel gets a
     * City or Region no supplier sent before the first time it is synced, not
     * the second. Null for a value the admin switched off, and for one that
     * is not registered by itself (only places are).
     *
     * @return array<string, mixed>|null
     */
    #[\Override]
    public static function resolveOrRegister(string $apiSource, string $featureType, string $apiValue): ?array
    {
        $mapping = self::resolveWithVariant($apiSource, $featureType, $apiValue);
        if ($mapping === null && self::handleUnmapped($apiSource, $featureType, $apiValue) !== null) {
            $mapping = self::resolveWithVariant($apiSource, $featureType, $apiValue);
        }

        return $mapping;
    }

    /**
     * resolveWithVariant across all facility sub-types.
     *
     * @return array<string, mixed>|null
     */
    public static function resolveWithVariantFacility(string $apiSource, string $apiValue): ?array
    {
        foreach (self::FACILITY_TYPES as $type) {
            $result = self::resolveWithVariant($apiSource, $type, $apiValue);
            if ($result !== null && $result !== []) {
                return $result;
            }
        }
        return null;
    }

    // ── Unmapped value handling ──

    /**
     * Is a value that does not resolve one the admin switched off ("Active"
     * unticked)? It is known, so it is neither unmapped nor registered again.
     * A facility is looked up in all three facility types: callers do not
     * know which one it is in.
     */
    public static function isSwitchedOff(string $apiSource, string $featureType, string $apiValue): bool
    {
        $types = in_array($featureType, self::FACILITY_TYPES, true) ? self::FACILITY_TYPES : [$featureType];

        return self::$switchedOff[$apiSource . "\0" . $types[0] . "\0" . $apiValue]
            ??= self::getRepository()->hasInactiveAlias($apiSource, $types, $apiValue);
    }

    /**
     * Handle an unmapped API value based on feature type classification.
     *
     * - Every type: track in travel_unmapped_values
     * - Strict types: log a warning too
     * - Places: register as a new mapping row + alias
     * - A value the admin switched off: nothing
     *
     * @return int|null map_id of the row registered for a place, or null
     */
    #[\Override]
    public static function handleUnmapped(string $apiSource, string $featureType, string $apiValue, string $apiLabel = ''): ?int
    {
        if (self::isSwitchedOff($apiSource, $featureType, $apiValue)) {
            return null;
        }

        // Always track in unmapped_values for visibility
        self::trackUnmapped($apiSource, $featureType, $apiValue, $apiLabel);

        if (in_array($featureType, self::STRICT_FEATURE_TYPES, true)) {
            // Strict: log + skip
            if (function_exists('fn_log_event')) {
                fn_log_event('general', 'runtime', [
                    'message' => 'FeatureMapper: Unmapped strict value skipped',
                    'api_source' => $apiSource,
                    'feature_type' => $featureType,
                    'api_value' => $apiValue,
                ]);
            }
            return null;
        }

        if (in_array($featureType, PlaceNames::FEATURE_TYPES, true)) {
            return self::registerUnmapped($apiSource, $featureType, $apiValue, $apiLabel);
        }

        return null;
    }

    /**
     * Register an unmapped API value as a real mapping + alias: a place by
     * itself, any other when the admin asks for it (Unmapped values › Create new).
     *
     * Creates a travel_feature_map row (mapping_source='auto', status='A')
     * and a travel_api_alias row linking the API value. A place gets its code
     * and names from PlaceNames, so another supplier's spelling of one that
     * is there already becomes an alias of it.
     *
     * @return int|null map_id of the new row, or null on failure
     */
    public static function registerUnmapped(string $apiSource, string $featureType, string $apiValue, string $apiLabel = ''): ?int
    {
        $value = in_array($featureType, PlaceNames::FEATURE_TYPES, true)
            ? PlaceNames::identify($apiLabel !== '' ? $apiLabel : $apiValue)
            : self::newValue($apiValue, $apiLabel);
        if ($value === null) {
            return null;
        }

        // The feature chosen for the detail; not one the page flags, which
        // the value would keep after another is chosen
        $featureId = self::getFeatureId($featureType);
        if (HotelFeatureSettings::misfit($featureId) !== '') {
            $featureId = 0;
        }
        $repo = self::getRepository();

        // Insert mapping row
        $mapId = $repo->insertMapping($featureType, $value['code'], $value['en'], $value['ro'], $featureId ?: null);

        if ($mapId <= 0) {
            // Row may already exist (INSERT IGNORE), fetch existing map_id
            $mapId = $repo->findMapId($featureType, $value['code']);
        }

        if ($mapId <= 0) {
            return null;
        }

        // Create alias linking this api_value to the canonical row
        self::addAlias($apiSource, $apiValue, $mapId, 'exact');

        // Remove from unmapped_values since it's now mapped
        $repo->deleteUnmapped($apiSource, $featureType, $apiValue);

        self::$cache = [];

        return $mapId;
    }

    /**
     * The code and the name of a value no supplier sent before.
     *
     * @return array{code: string, en: string, ro: string}|null null when nothing is left of it as a code
     */
    private static function newValue(string $apiValue, string $apiLabel): ?array
    {
        // Lowercase, every run of other characters one underscore, none at the ends
        $code = trim((string) preg_replace('/[^a-z0-9]+/', '_', strtolower($apiValue)), '_');
        if ($code === '') {
            return null;
        }
        $label = $apiLabel !== '' ? $apiLabel : mb_convert_case($apiValue, MB_CASE_TITLE, 'UTF-8');

        return ['code' => $code, 'en' => $label, 'ro' => $label];
    }

    /**
     * Track an unmapped API value for admin visibility.
     *
     * Uses INSERT ... ON DUPLICATE KEY UPDATE to increment hotel_count
     * and refresh last_seen_at. Lightweight — one query per unique miss per request.
     */
    #[\Override]
    public static function trackUnmapped(string $apiSource, string $featureType, string $apiValue, string $apiLabel = ''): void
    {
        $dedupeKey = $apiSource . "\0" . $featureType . "\0" . $apiValue;
        if (isset(self::$trackedUnmapped[$dedupeKey])) {
            return;
        }
        self::$trackedUnmapped[$dedupeKey] = true;

        self::getRepository()->trackUnmapped($apiSource, $featureType, $apiValue, $apiLabel);
    }

    // ── Variant ID management ──

    /**
     * Update the variant_id for a mapping row.
     */
    #[\Override]
    public static function updateVariantId(int $mapId, int $variantId, string $source = 'auto'): void
    {
        self::getRepository()->updateVariantId($mapId, $variantId, $source);
        self::$cache = [];
    }

    // ── Cache management ──

    /**
     * Clear the in-memory resolve cache.
     * Call after import/sync operations to free memory.
     */
    #[\Override]
    public static function clearCache(): void
    {
        // Batch-flush last_used_at updates (one query instead of N)
        if (!empty(self::$usedMapIds)) {
            self::getRepository()->batchUpdateLastUsed(array_keys(self::$usedMapIds));
            self::$usedMapIds = [];
        }

        self::$cache = [];
        self::$switchedOff = [];
        self::$trackedUnmapped = [];
        self::$featureIdCache = [];
    }

    // ── Convenience methods ──

    /**
     * Get CS-Cart variant_id directly (for product feature assignment).
     */
    #[\Override]
    public static function toVariantId(string $apiSource, string $featureType, string $apiValue): ?int
    {
        $mapping = self::resolve($apiSource, $featureType, $apiValue);
        if ($mapping === null) {
            return null;
        }
        $vid = TypeCoerce::toInt($mapping['cscart_variant_id'] ?? 0);
        return $vid > 0 ? $vid : null;
    }

    /**
     * Bulk resolve for import performance (keyed result).
     *
     * @return array<string, array<string, mixed>> Keyed by api_value
     */
    #[\Override]
    public static function resolveMany(string $apiSource, string $featureType, array $apiValues): array
    {
        if (empty($apiValues)) {
            return [];
        }

        $result = [];
        foreach ($apiValues as $apiValue) {
            $mapping = self::resolve($apiSource, $featureType, $apiValue);
            if ($mapping !== null) {
                $result[$apiValue] = $mapping;
            }
        }

        return $result;
    }

    /**
     * Get display name for a canonical code (language-aware).
     */
    #[\Override]
    public static function getDisplayName(string $featureType, string $canonicalCode, string $lang = 'en'): string
    {
        return self::getRepository()->getDisplayName($featureType, $canonicalCode, $lang);
    }

    /**
     * Register an alias (called by each API addon during install/sync).
     */
    #[\Override]
    public static function addAlias(string $apiSource, string $apiValue, int $mapId, string $matchType = 'exact'): void
    {
        self::getRepository()->upsertAlias($apiSource, $apiValue, $mapId, $matchType);
        self::$cache = [];
    }

    /** @var array<string, int> In-request feature-id cache */
    private static array $featureIdCache = [];

    /**
     * The CS-Cart feature a hotel detail is written to: its travel_core
     * setting, as Feature Mappings › Hotels edits it (HotelFeatureSettings).
     * None chosen is 0, for City and Region too: no feature is looked for by
     * its name, and the page lists the detail under "Needs attention".
     *
     * @return int feature_id or 0 if not configured
     */
    #[\Override]
    public static function getFeatureId(string $featureType): int
    {
        if (isset(self::$featureIdCache[$featureType])) {
            return self::$featureIdCache[$featureType];
        }

        $value = TravelCoreConfig::getSetting(HotelFeatureSettings::FIELDS[$featureType] ?? ('feature_id_' . $featureType));

        return self::$featureIdCache[$featureType] = is_numeric($value) ? (int) $value : 0;
    }

    /**
     * Get all canonical codes for a feature type.
     *
     * @return array<string, array<string, mixed>>
     */
    #[\Override]
    public static function allCodes(string $featureType): array
    {
        return self::getRepository()->allCodes($featureType);
    }

    /**
     * Get the VariantResolver instance (lazy-initialized).
     */
    public static function getVariantResolver(): VariantResolver
    {
        if (self::$variantResolver === null) {
            self::$variantResolver = new VariantResolver(self::getRepository());
        }
        return self::$variantResolver;
    }

    /**
     * Inject a custom VariantResolver (for testing).
     */
    public static function setVariantResolver(?VariantResolver $resolver): void
    {
        self::$variantResolver = $resolver;
    }
}
