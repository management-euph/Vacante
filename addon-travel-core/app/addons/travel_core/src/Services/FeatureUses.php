<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Services;

/**
 * Which detail each CS-Cart feature is written for, over the three Feature
 * Mappings tabs: the rows of Hotels, Circuits and Packages as saved, and
 * the single hotel values written to a feature of their own.
 *
 * Hotels, circuits and packages share no feature: each has its own, with
 * its own values, even when the names match (docs/packages-features-seo-plan.md
 * §6). Within a tab two details share none either: the one written last
 * would replace the other. Only the hotel's three facility details may share
 * one, because their values are written together.
 *
 * A hotel value can have a feature of its own, whatever its detail's row
 * says: chosen on the value's Edit page, or left from the detail's earlier
 * feature. Novoton and Eurosite write the value there; Sphinx does so for
 * the facilities and the linked regions, and writes the rest to the row's.
 *
 * @phpstan-type FeatureUse array{tab: string, field: string, values: int, value: string}
 */
final readonly class FeatureUses
{
    public const string HOTELS = 'hotels';
    public const string CIRCUITS = 'circuits';
    public const string PACKAGES = 'packages';

    /** @var array<int, list<FeatureUse>> feature_id => who writes it: rows ('values' 0), then single hotel values ('values' how many, 'value' the name when it is one) */
    private array $uses;

    /** @var array<string, array<int, FeatureUse>> hotel detail => feature_id => its values that have this feature */
    private array $values;

    /**
     * @param array<string, array<string, int>> $rows tab => detail => feature_id (0: none)
     * @param list<array{feature_type: string, feature_id: int, values: int, name: string}> $hotelValues FeatureMapRepositoryInterface::getValueFeatures()
     */
    public function __construct(array $rows, array $hotelValues = [])
    {
        $uses = [];
        foreach ($rows as $tab => $features) {
            foreach ($features as $field => $featureId) {
                if ($featureId > 0) {
                    $uses[$featureId][] = ['tab' => $tab, 'field' => $field, 'values' => 0, 'value' => ''];
                }
            }
        }
        // In the order of the rows, as the page's script names them.
        $order = array_flip(array_keys($rows[self::HOTELS] ?? []));
        usort($hotelValues, static fn (array $a, array $b): int => ($order[$a['feature_type']] ?? count($order)) <=> ($order[$b['feature_type']] ?? count($order)));
        $values = [];
        foreach ($hotelValues as $own) {
            if ($own['feature_id'] <= 0) {
                continue;
            }
            $use = ['tab' => self::HOTELS, 'field' => $own['feature_type'], 'values' => $own['values'], 'value' => $own['name']];
            $values[$own['feature_type']][$own['feature_id']] = $use;
            // Where their detail's row says: that row's use, not one of their own.
            if ($own['feature_id'] !== ($rows[self::HOTELS][$own['feature_type']] ?? 0)) {
                $uses[$own['feature_id']][] = $use;
            }
        }
        $this->uses = $uses;
        $this->values = $values;
    }

    /** The store as saved. */
    public static function load(string $lang): self
    {
        return new self([
            self::HOTELS => HotelFeatureSettings::features(),
            self::CIRCUITS => CircuitFeatureConfig::load()['features'],
            self::PACKAGES => PackageFeatureConfig::load()['features'],
        ], FeatureMapper::getRepository()->getValueFeatures($lang));
    }

    /**
     * The features that hold something of the hotels: a detail, or single
     * values. A package is written to the same products, so never to these.
     *
     * @return list<int>
     */
    public static function hotelFeatureIds(): array
    {
        return array_values(array_unique([
            ...array_values(array_filter(HotelFeatureSettings::features())),
            ...array_column(FeatureMapper::getRepository()->getValueFeatures('en'), 'feature_id'),
        ]));
    }

    /**
     * Everything written to the features, as they are used.
     *
     * @return array<int, list<FeatureUse>> feature_id => its uses
     */
    public function all(): array
    {
        return $this->uses;
    }

    /**
     * The other details written to a feature that $field of $tab may not
     * share with them: every other tab's, and the same tab's unless both are
     * facilities. The detail's own single values are no clash.
     *
     * @return list<FeatureUse>
     */
    public function clashes(string $tab, string $field, int $featureId): array
    {
        return array_values(array_filter(
            $this->uses[$featureId] ?? [],
            static fn (array $use): bool => $use['tab'] !== $tab || ($use['field'] !== $field && !self::mayShare($tab, $field, $use['field'])),
        ));
    }

    /**
     * The features a hotel detail's values have, the one its row names
     * included: they keep it when the row gets another.
     *
     * @return array<int, FeatureUse> feature_id => the values
     */
    public function valuesOf(string $field): array
    {
        return $this->values[$field] ?? [];
    }

    /** How many of a hotel detail's values have a feature other than the one its row names. */
    public function ownValues(string $field): int
    {
        $count = 0;
        foreach ($this->uses as $uses) {
            foreach ($uses as $use) {
                $count += $use['tab'] === self::HOTELS && $use['field'] === $field ? $use['values'] : 0;
            }
        }

        return $count;
    }

    /** Whether two details of a tab may be written to one feature: the hotel's facilities only. */
    public static function mayShare(string $tab, string $field, string $other): bool
    {
        return self::isFacility($tab, $field) && self::isFacility($tab, $other);
    }

    /** One of the hotel's facility details (hotel, room, beach). */
    public static function isFacility(string $tab, string $field): bool
    {
        return $tab === self::HOTELS && in_array($field, FeatureMapper::FACILITY_TYPES, true);
    }
}
