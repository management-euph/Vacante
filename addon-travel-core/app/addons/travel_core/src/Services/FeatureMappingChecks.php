<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Services;

/**
 * What keeps a detail of the Feature Mappings tabs from reaching its
 * products as the admin means it, read from what is saved: no feature, one
 * that no longer exists, one another detail is written to as well
 * (FeatureUses), a style that cannot hold the detail, or, for the transport
 * and the months, no value linked.
 *
 * One place for the three tabs: the flag under a row, the number on a tab,
 * "Needs attention" and what "Apply" writes all come from here, by the rules
 * the writers follow (CircuitFeatureAssigner, PackageFeatureAssigner).
 *
 * @phpstan-import-type Feature from FeatureOptgroups
 * @phpstan-import-type Mapping from FeatureMappingDocument
 * @phpstan-import-type FeatureUse from FeatureUses
 * @phpstan-type FeatureProblem array{kind: string, clashes: list<FeatureUse>, need: string}
 */
final readonly class FeatureMappingChecks
{
    /** No feature is chosen. */
    public const string NO_FEATURE = 'no_feature';

    /** The feature no longer exists in CS-Cart. */
    public const string GONE = 'gone';

    /** Another detail is written to the feature too ('clashes' says which). */
    public const string SHARED = 'shared';

    /** The feature's style cannot hold the detail ('need' says which can: a key of FeatureValueWriter::STYLES). */
    public const string STYLE = 'style';

    /** None of the feature's values is linked to a transport, or to a month. */
    public const string NOT_LINKED = 'not_linked';

    /**
     * @param array<int, Feature> $features FeatureCatalog::features()
     * @param array<int, string> $groups FeatureCatalog::groups()
     * @param array<string, int> $hotels HotelFeatureSettings::features()
     * @param Mapping $circuits CircuitFeatureConfig::load()
     * @param Mapping $packages PackageFeatureConfig::load()
     * @param array<int, array<int, string>> $variants feature_id => its values (variant_id => name), for the features whose values are linked
     */
    public function __construct(
        public array $features,
        public array $groups,
        public FeatureUses $uses,
        public array $hotels,
        public array $circuits,
        public array $packages,
        public array $variants,
    ) {
    }

    /** The store as saved. */
    public static function load(string $lang): self
    {
        $circuits = CircuitFeatureConfig::load();
        $packages = PackageFeatureConfig::load();
        $variants = [];
        foreach ([$circuits, $packages] as $mapping) {
            foreach (array_keys($mapping['values']) as $field) {
                $featureId = $mapping['features'][$field];
                if ($featureId > 0) {
                    $variants[$featureId] ??= FeatureCatalog::variants($featureId, $lang);
                }
            }
        }

        return new self(
            FeatureCatalog::features($lang),
            FeatureCatalog::groups($lang),
            FeatureUses::load($lang),
            HotelFeatureSettings::features(),
            $circuits,
            $packages,
            $variants,
        );
    }

    /**
     * The feature each detail of a tab is written to, in the tab's order.
     *
     * @return array<string, int> detail => feature_id (0: none)
     */
    public function chosen(string $tab): array
    {
        return match ($tab) {
            FeatureUses::CIRCUITS => $this->circuits['features'],
            FeatureUses::PACKAGES => $this->packages['features'],
            default => $this->hotels,
        };
    }

    /**
     * The values of a detail's feature linked to the transports or to the
     * months, each still one of that feature's own.
     *
     * @return array<array-key, int>|null transport code or month => variant_id; null when the detail links no values
     */
    public function links(string $tab, string $field): ?array
    {
        $links = match ($tab) {
            FeatureUses::CIRCUITS => $this->circuits['values'][$field] ?? null,
            FeatureUses::PACKAGES => $this->packages['values'][$field] ?? null,
            default => null,
        };
        if ($links === null) {
            return null;
        }
        $own = $this->variants[$this->chosen($tab)[$field] ?? 0] ?? [];

        return array_filter($links, static fn (int $variantId): bool => isset($own[$variantId]));
    }

    /** Whether a hotel detail's values can be written to a feature, and linked in it (VariantResolver). */
    public function holdsHotelValues(int $featureId): bool
    {
        return in_array($this->features[$featureId]['type'] ?? '', FeatureValueWriter::STYLES['list'], true);
    }

    /** The style a detail's feature needs, a key of FeatureValueWriter::STYLES. */
    public static function need(string $tab, string $field): string
    {
        return match ($tab) {
            FeatureUses::CIRCUITS => CircuitFeatureAssigner::need($field),
            FeatureUses::PACKAGES => PackageFeatureAssigner::need($field),
            // A hotel's details are words chosen from a list ("4 Stars").
            default => 'list',
        };
    }

    /**
     * What is wrong with one detail's feature; [] when nothing is.
     *
     * @return list<FeatureProblem>
     */
    public function problems(string $tab, string $field): array
    {
        $problems = $this->featureProblems($tab, $field, $this->chosen($tab)[$field] ?? 0);
        // A feature that is not there, or cannot hold the detail, has nothing to link yet.
        if (array_diff(array_column($problems, 'kind'), [self::SHARED]) === [] && $this->links($tab, $field) === []) {
            $problems[] = self::problem(self::NOT_LINKED);
        }

        return $problems;
    }

    /**
     * What is wrong with writing a detail, or one of its values, to a
     * feature; [] when nothing is.
     *
     * @return list<FeatureProblem>
     */
    public function featureProblems(string $tab, string $field, int $featureId): array
    {
        if ($featureId <= 0) {
            return [self::problem(self::NO_FEATURE)];
        }
        $feature = $this->features[$featureId] ?? null;
        if ($feature === null) {
            return [self::problem(self::GONE)];
        }

        $problems = [];
        $clashes = $this->uses->clashes($tab, $field, $featureId);
        if ($clashes !== []) {
            $problems[] = self::problem(self::SHARED, $clashes);
        }
        $need = self::need($tab, $field);
        if (!in_array($feature['type'], FeatureValueWriter::STYLES[$need], true)) {
            $problems[] = self::problem(self::STYLE, [], $need);
        }

        return $problems;
    }

    /**
     * The details of a tab with something wrong.
     *
     * @return array<string, list<FeatureProblem>> detail => its problems
     */
    public function tabProblems(string $tab): array
    {
        $problems = [];
        foreach (array_keys($this->chosen($tab)) as $field) {
            $found = $this->problems($tab, $field);
            if ($found !== []) {
                $problems[$field] = $found;
            }
        }

        return $problems;
    }

    /**
     * Why "Apply" and the syncs leave a detail unwritten; '' when they write
     * it. A package detail shares its product with the hotel, so a feature
     * written for the hotels is never written for a package
     * (PackageFeatureAssigner).
     *
     * @return string NO_FEATURE, GONE, SHARED, STYLE, NOT_LINKED or ''
     */
    public function skipped(string $tab, string $field): string
    {
        foreach ($this->problems($tab, $field) as $problem) {
            $hotels = array_filter($problem['clashes'], static fn (array $use): bool => $use['tab'] === FeatureUses::HOTELS);
            if ($problem['kind'] !== self::SHARED || ($tab === FeatureUses::PACKAGES && $hotels !== [])) {
                return $problem['kind'];
            }
        }

        return '';
    }

    /**
     * @param list<FeatureUse> $clashes
     *
     * @return FeatureProblem
     */
    private static function problem(string $kind, array $clashes = [], string $need = ''): array
    {
        return ['kind' => $kind, 'clashes' => $clashes, 'need' => $need];
    }
}
