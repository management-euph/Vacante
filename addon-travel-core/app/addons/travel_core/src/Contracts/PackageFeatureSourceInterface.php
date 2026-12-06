<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Contracts;

use Tygh\Addons\TravelCore\Dto\Package\PackageRouteSet;

/**
 * The routes that reach each of a supplier's hotel products, read in bulk
 * from stored data, for the hotels' package features (Feature Mappings ›
 * Packages; docs/packages-features-seo-plan.md §3): Travel Core makes the
 * facts (PackageFeatureFacts) and writes them, the same for every supplier.
 *
 * A provider's PackageModesProviderInterface implementation that also
 * implements this one gets its hotels' package features written
 * (TravelProviderRegistry::packageFeatureProviders()).
 */
interface PackageFeatureSourceInterface
{
    /**
     * Every hotel product of this supplier (or only $productIds), grouped by
     * the routes that reach it: hotels in one place share one set. A product
     * whose hotel no route reaches, or is no longer sold, comes with an
     * empty set: its package features are cleared. No API call.
     *
     * @param string $today Y-m-d: earlier departure dates are gone
     * @param list<int>|null $productIds only these CS-Cart products; null: all of this supplier's hotel products
     *
     * @return iterable<array{product_ids: list<int>, routes: PackageRouteSet}>
     */
    public function productRoutes(string $today, ?array $productIds = null): iterable;

    /**
     * The package facts this supplier's routes can give (PackageFeatureConfig::FIELDS),
     * for the Suppliers column of Feature Mappings › Packages: a supplier
     * that names no airport gives neither airport.
     *
     * @return list<string>
     */
    public function packageFeatureFields(): array;
}
