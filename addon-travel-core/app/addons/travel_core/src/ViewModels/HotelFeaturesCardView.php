<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\ViewModels;

use Tygh\Addons\TravelCore\Helpers\TypeCoerce;
use Tygh\Addons\TravelCore\Services\FeatureCatalog;
use Tygh\Addons\TravelCore\Services\FeatureOptgroups;
use Tygh\Addons\TravelCore\Services\HotelFeatureSettings;

/**
 * Feature Mappings › Hotels, "CS-Cart features for hotel details": one row
 * per hotel detail with the feature it is written to (or that it no longer
 * exists), its style, how many values it has and how many are not linked to
 * a CS-Cart variant yet, which providers send them, and how its values are
 * made; and the lists of features, by CS-Cart group (FeatureOptgroups).
 *
 * @phpstan-import-type Feature from FeatureOptgroups
 * @phpstan-import-type Optgroup from FeatureOptgroups
 * @phpstan-type Chip array{provider: string, label: string, state: string, count: int}
 * @phpstan-type Row array{type: string, setting: string, feature_id: int, missing: bool, style: string, values: int, unlinked: int, providers: list<Chip>, note: string}
 */
final class HotelFeaturesCardView
{
    /** Values worked out from the hotel's facilities (TravelGroupResolver). */
    public const string NOTE_DERIVED = 'derived';

    /** Values written by name, a missing one created (the suppliers' location names). */
    public const string NOTE_BY_NAME = 'by_name';

    /** @var array<string, string> detail => how its values are made, when it is not by mapping */
    private const array NOTES = [
        'travel_group' => self::NOTE_DERIVED,
        'region' => self::NOTE_BY_NAME,
        'city' => self::NOTE_BY_NAME,
    ];

    /**
     * The card for the Hotels tab: the saved settings, the store's features,
     * and each detail's values from the dashboard's per-type stats
     * ('total', 'unmapped' and 'coverage', FeatureMappingsView::coverage()):
     * how many, how many are not linked yet, and the providers that send them.
     *
     * @param array<array-key, array<string, mixed>> $typeStats the dashboard's per-type stats
     *
     * @return array{optgroups: list<Optgroup>, rows: list<Row>}
     */
    public static function load(string $lang, array $typeStats): array
    {
        $values = [];
        $unlinked = [];
        $coverage = [];
        foreach ($typeStats as $type => $stat) {
            $values[(string) $type] = TypeCoerce::toInt($stat['total'] ?? 0);
            $unlinked[(string) $type] = TypeCoerce::toInt($stat['unmapped'] ?? 0);
            $coverage[(string) $type] = self::chips($stat['coverage'] ?? []);
        }

        return (new self())->build(
            HotelFeatureSettings::features(),
            FeatureCatalog::features($lang),
            FeatureCatalog::groups($lang),
            $values,
            $unlinked,
            $coverage,
        );
    }

    /**
     * @param array<string, int> $chosen HotelFeatureSettings::features()
     * @param array<int, Feature> $features FeatureCatalog::features()
     * @param array<int, string> $groups FeatureCatalog::groups()
     * @param array<string, int> $values feature type => how many mapped values it has
     * @param array<string, int> $unlinked feature type => how many have no CS-Cart variant yet
     * @param array<string, list<Chip>> $coverage feature type => the providers that send its values, or should
     *
     * @return array{optgroups: list<Optgroup>, rows: list<Row>}
     */
    public function build(array $chosen, array $features, array $groups, array $values, array $unlinked = [], array $coverage = []): array
    {
        $rows = [];
        foreach (HotelFeatureSettings::FIELDS as $type => $setting) {
            $featureId = $chosen[$type] ?? 0;
            $rows[] = [
                'type' => $type,
                'setting' => $setting,
                'feature_id' => $featureId,
                'missing' => FeatureOptgroups::isMissing($featureId, $features),
                'style' => $features[$featureId]['style'] ?? '',
                'values' => max(0, $values[$type] ?? 0),
                'unlinked' => max(0, $unlinked[$type] ?? 0),
                'providers' => $coverage[$type] ?? [],
                'note' => self::NOTES[$type] ?? '',
            ];
        }

        return [
            'optgroups' => FeatureOptgroups::build($features, $groups),
            'rows' => $rows,
        ];
    }

    /**
     * The providers worth a chip: the ones that send this detail's values,
     * and the ones that should but send none (FeatureMappingsView::coverage()
     * 'ok' and 'missing'). A provider that does not map it is left out.
     *
     * @return list<Chip>
     */
    private static function chips(mixed $coverage): array
    {
        $chips = [];
        foreach (is_array($coverage) ? $coverage : [] as $chip) {
            $state = is_array($chip) ? TypeCoerce::toString($chip['state'] ?? '') : '';
            if ($state === 'ok' || $state === 'missing') {
                $chips[] = [
                    'provider' => TypeCoerce::toString($chip['provider'] ?? ''),
                    'label' => TypeCoerce::toString($chip['label'] ?? ''),
                    'state' => $state,
                    'count' => TypeCoerce::toInt($chip['count'] ?? 0),
                ];
            }
        }

        return $chips;
    }
}
