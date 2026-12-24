<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\ViewModels;

use Tygh\Addons\TravelCore\Helpers\TypeCoerce;
use Tygh\Addons\TravelCore\Services\FeatureMappingChecks;
use Tygh\Addons\TravelCore\Services\FeatureOptgroups;
use Tygh\Addons\TravelCore\Services\FeatureUses;
use Tygh\Addons\TravelCore\Services\HotelFeatureSettings;

/**
 * Feature Mappings › Hotels, "CS-Cart features for hotel details": one row
 * per hotel detail with the feature it is written to and what is wrong with
 * it (FeatureTabView), how many values it has and how many are not linked to
 * a CS-Cart variant yet, which providers send them, and how its values are
 * made; the lists of features, by CS-Cart group (FeatureOptgroups); the
 * lines of "Needs attention" about the features; and whether some of the
 * values not linked yet wait for a feature that can hold them.
 *
 * @phpstan-import-type Optgroup from FeatureOptgroups
 * @phpstan-import-type FeatureChoice from FeatureTabView
 * @phpstan-type Chip array{provider: string, label: string, state: string, count: int}
 * @phpstan-type Row array{type: string, choice: FeatureChoice, values: int, unlinked: int, providers: list<Chip>, note: string}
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
     * The card for the Hotels tab: the store as saved, and each detail's
     * values from the dashboard's per-type stats ('total', 'unmapped' and
     * 'coverage', FeatureMappingsView::coverage()): how many, how many are
     * not linked yet, and the providers that send them.
     *
     * @param array<array-key, array<string, mixed>> $typeStats the dashboard's per-type stats
     *
     * @return array{optgroups: list<Optgroup>, rows: list<Row>, attention: list<string>, waiting: bool}
     */
    public static function build(FeatureMappingChecks $checks, array $typeStats): array
    {
        $tab = new FeatureTabView($checks, FeatureUses::HOTELS);
        $rows = [];
        $waiting = false;
        foreach (array_keys(HotelFeatureSettings::FIELDS) as $type) {
            $stat = $typeStats[$type] ?? [];
            $unlinked = max(0, TypeCoerce::toInt($stat['unmapped'] ?? 0));
            $waiting = $waiting || ($unlinked > 0 && $checks->skipped(FeatureUses::HOTELS, $type) !== '');
            $rows[] = [
                'type' => $type,
                'choice' => $tab->choice($type),
                'values' => max(0, TypeCoerce::toInt($stat['total'] ?? 0)),
                'unlinked' => $unlinked,
                'providers' => self::chips($stat['coverage'] ?? []),
                'note' => self::NOTES[$type] ?? '',
            ];
        }

        return [
            'optgroups' => FeatureOptgroups::build($checks->features, $checks->groups),
            'rows' => $rows,
            'attention' => $tab->attention(),
            'waiting' => $waiting,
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
