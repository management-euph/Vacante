<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\ViewModels;

use Tygh\Addons\TravelCore\Contracts\FeatureMapRepositoryInterface;
use Tygh\Addons\TravelCore\Helpers\TypeCoerce;
use Tygh\Addons\TravelCore\Services\FeatureMappingChecks;
use Tygh\Addons\TravelCore\Services\FeatureOptgroups;

/**
 * One hotel value's Edit page (travel_feature_mappings.edit): the value, the
 * CS-Cart feature it is written to itself, with the same checks as the
 * details' lists (FeatureTabView::valueChoice), that feature's variants, and
 * a card per provider with the values it sends for it.
 */
final class FeatureMappingEditView
{
    /**
     * @param array<string, mixed> $mapping the value's row
     * @param array<string, string> $registered the providers (TravelProviderRegistry) name => label
     *
     * @return array<string, mixed> the template's variables
     */
    public static function build(FeatureMapRepositoryInterface $repo, FeatureMappingChecks $checks, array $mapping, array $registered, string $lang): array
    {
        $type = TypeCoerce::toString($mapping['feature_type'] ?? '');
        $featureId = TypeCoerce::toInt($mapping['cscart_feature_id'] ?? 0);
        $aliasCounts = $repo->getAliasCountsBySource();

        return [
            'mapping' => $mapping,
            'type_label' => FeatureMappingsView::typeLabel($type),
            'created_by_key' => FeatureMappingsView::createdByKey(TypeCoerce::toString($mapping['mapping_source'] ?? '')),
            'feature_choice' => FeatureTabView::valueChoice($checks, $type, $featureId),
            'feature_optgroups' => FeatureOptgroups::build($checks->features, $checks->groups),
            'feature_variants' => $featureId > 0 ? $repo->findVariantsForFeature($featureId, $lang) : [],
            'alias_cards' => FeatureMappingsView::aliasCards(
                FeatureMappingsView::providers($registered, $aliasCounts),
                $aliasCounts,
                $type,
                $repo->getAliasesForMapping(TypeCoerce::toInt($mapping['map_id'] ?? 0)),
            ),
        ];
    }
}
