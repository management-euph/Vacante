<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Contracts;

/**
 * A supplier whose hotel products get the Packages templates (SEO Templates ›
 * Packages; docs/packages-features-seo-plan.md §4): besides the routes that
 * reach each of them (PackageFeatureSourceInterface), it gives what its
 * Hotels templates render with. Travel Core makes the package placeholders
 * (PackageSeoPlaceholders) and writes the three fields (PackageSeo), the
 * same for every supplier.
 *
 * A provider's PackageModesProviderInterface implementation that also
 * implements this one gets them (TravelProviderRegistry::packageSeoSource()).
 */
interface PackageSeoSourceInterface extends PackageFeatureSourceInterface
{
    /**
     * The add-on whose SEO Templates page has this supplier's tabs
     * ('sphinx_holidays'): its Hotels templates are the set named after it,
     * its Packages templates "<add-on>:packages" (fn_travel_core_seo_set()).
     */
    public function seoAddon(): string;

    /**
     * Each product's placeholders, as its Hotels templates render them (the
     * hotel's name, stars, city…). A product whose hotel is no longer stored
     * is left out. No API call.
     *
     * @param list<int> $productIds CS-Cart products
     *
     * @return array<int, array<string, mixed>> product id => placeholders
     */
    public function hotelSeoPlaceholders(array $productIds): array;
}
