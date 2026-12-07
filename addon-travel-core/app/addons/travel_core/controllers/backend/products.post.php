<?php

declare(strict_types=1);

/**
 * Travel Core — the admin product page's read-only supplier tabs, drawn by
 * hooks/products/tabs_extra.post.tpl:
 *  - "Circuit" (docs/circuit-page-plan.md step 5): for a product a supplier
 *    claims as a circuit, what its sync holds (CircuitAdminView);
 *  - "Packages" (docs/packages-features-seo-plan.md §5): for a hotel whose
 *    supplier sells packages, how its saved package routes reach it
 *    (PackageAdminView), even when none does.
 * Any other product gets neither tab.
 */

use Tygh\Addons\TravelCore\Helpers\RequestCoerce;
use Tygh\Addons\TravelCore\Helpers\TypeCoerce;
use Tygh\Addons\TravelCore\Repository\CircuitDepartureRepository;
use Tygh\Addons\TravelCore\Services\TravelProviderRegistry;
use Tygh\Addons\TravelCore\ViewModels\CircuitAdminView;
use Tygh\Addons\TravelCore\ViewModels\PackageAdminView;
use Tygh\Addons\TravelCore\ViewModels\PackageFeaturesWrittenView;
use Tygh\Registry;
use Tygh\Tygh;

if (!defined('BOOTSTRAP')) { exit('Access denied'); }

if ($mode === 'update' && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    $productId = RequestCoerce::int($_REQUEST, 'product_id');
    $productCode = $productId > 0
        ? TypeCoerce::toString(db_get_field('SELECT product_code FROM ?:products WHERE product_id = ?i', $productId))
        : '';
    if ($productCode !== '') {
        $circuit = null;
        try {
            $circuit = TravelProviderRegistry::resolveCircuit($productId, $productCode);
            if ($circuit !== null) {
                $circuitAdmin = (new CircuitAdminView())->build(
                    $circuit,
                    TravelProviderRegistry::circuitDetails($circuit),
                    (new CircuitDepartureRepository())->forCircuit($circuit->providerName, $circuit->circuitId, date('Y-m-d')),
                );
                Registry::set('navigation.tabs.travel_circuit', [
                    'title' => __('travel_core.circuit_admin_tab'),
                    'js' => true,
                ]);
                /** @var \Smarty $view */
                $view = Tygh::$app['view'];
                $view->assign('travel_circuit_admin', $circuitAdmin);
            }
        } catch (\Throwable $e) {
            // Never the product page's undoing: it shows without the tab.
            fn_log_event('general', 'runtime', ['message' => 'Circuit admin tab failed: ' . $e->getMessage()]);
        }

        if ($circuit === null) {
            try {
                $owner = TravelProviderRegistry::resolveProductOwner($productId, $productCode);
                $routes = $owner !== null
                    ? TravelProviderRegistry::packageRoutes($owner->providerName, $owner->hotelId, date('Y-m-d'))
                    : null;
                if ($owner !== null && $routes !== null) {
                    $packagesAdmin = (new PackageAdminView())->build($owner->providerName, $owner->hotelId, $routes);
                    Registry::set('navigation.tabs.travel_packages', [
                        'title' => __('travel_core.package_admin_tab'),
                        'js' => true,
                    ]);
                    /** @var \Smarty $view */
                    $view = Tygh::$app['view'];
                    $view->assign('travel_packages_admin', $packagesAdmin);
                    // "Features written": what the package routes sync wrote
                    // to this product (Feature Mappings › Packages).
                    $view->assign('travel_packages_features', PackageFeaturesWrittenView::load($productId, TypeCoerce::toString(DESCR_SL)));
                }
            } catch (\Throwable $e) {
                // As the Circuit tab: the product page shows without it.
                fn_log_event('general', 'runtime', ['message' => 'Packages admin tab failed: ' . $e->getMessage()]);
            }
        }
    }
}
