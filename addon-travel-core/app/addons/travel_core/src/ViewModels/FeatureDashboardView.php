<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\ViewModels;

use Tygh\Addons\TravelCore\Contracts\FeatureMapRepositoryInterface;
use Tygh\Addons\TravelCore\Services\AliasCoverage;
use Tygh\Addons\TravelCore\Services\FeatureMappingChecks;

/**
 * Feature Mappings › Hotels, the dashboard (travel_feature_mappings.manage
 * without feature_type): the tiles, the providers that send no value for a
 * detail that needs one (AliasCoverage), and the card of hotel details with
 * their features (HotelFeaturesCardView).
 */
final class FeatureDashboardView
{
    /**
     * @param array<string, array<string, int>> $aliasCounts FeatureMapRepositoryInterface::getAliasCountsBySource()
     * @param array<string, string> $registered the providers (TravelProviderRegistry) name => label
     * @param list<string> $scanProviders the providers whose hotels' facilities can be scanned
     *
     * @return array<string, mixed> the template's variables
     */
    public static function build(FeatureMapRepositoryInterface $repo, FeatureMappingChecks $checks, array $aliasCounts, array $registered, array $scanProviders): array
    {
        // Which providers' values reach each detail (the chips on its row)
        $providers = FeatureMappingsView::providers($registered, $aliasCounts);
        $typeStats = $repo->getTypeStats();
        foreach ($typeStats as $type => $stat) {
            $typeStats[$type]['coverage'] = FeatureMappingsView::coverage($providers, $aliasCounts, (string) $type);
        }

        return [
            'view_mode' => 'dashboard',
            'type_stats' => $typeStats,
            'type_labels' => FeatureMappingsView::typeLabels(),
            'alias_providers' => count(array_filter($aliasCounts, static fn (array $counts): bool => array_sum($counts) > 0)),
            'unmapped_count' => $repo->getUnmappedCount(),
            'mapping_stats' => $repo->getGlobalStats(),
            'scan_providers' => $scanProviders,
            'alias_gaps' => AliasCoverage::gaps($aliasCounts),
            'hotel_card' => HotelFeaturesCardView::build($checks, $typeStats),
        ];
    }
}
