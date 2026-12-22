<?php
declare(strict_types=1);
/**
 * Travel Core - Feature Mappings › Circuits and › Packages
 *
 * The Circuits tab of the Feature Mappings page: which CS-Cart feature each
 * circuit fact is written to (CircuitFeatureConfig), and "Apply to all
 * circuits". The Packages tab: the same for a hotel's package facts
 * (PackageFeatureConfig, docs/packages-features-seo-plan.md §3), and "Apply
 * to all hotels with packages". Its own controller so each tab has its own
 * URL; the Hotels tab is travel_feature_mappings.
 *
 * @package TravelCore
 */

use Tygh\Tygh;
use Tygh\Addons\TravelCore\Helpers\TypeCoerce;
use Tygh\Addons\TravelCore\Services\CircuitFeatureConfig;
use Tygh\Addons\TravelCore\Services\FeatureMapper;
use Tygh\Addons\TravelCore\Services\FeatureMappingChecks;
use Tygh\Addons\TravelCore\Services\FeatureUses;
use Tygh\Addons\TravelCore\Services\PackageFeatureConfig;
use Tygh\Addons\TravelCore\Services\PackageFeatures;
use Tygh\Addons\TravelCore\Services\TravelProviderRegistry;
use Tygh\Addons\TravelCore\ViewModels\CircuitFeaturesPageView;
use Tygh\Addons\TravelCore\ViewModels\FeatureTabView;
use Tygh\Addons\TravelCore\ViewModels\PackageFeaturesPageView;

if (!defined('BOOTSTRAP')) { exit('Access denied'); }

if (fn_allowed_for('MULTIVENDOR') || (defined('RESTRICTED_ADMIN') && RESTRICTED_ADMIN)) {
    return [CONTROLLER_STATUS_DENIED];
}

/** @var \Smarty $view */
$view = Tygh::$app['view'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Save which feature each circuit fact goes to
    if ($mode === 'update') {
        CircuitFeatureConfig::save(is_array($_REQUEST['circuit_features'] ?? null) ? $_REQUEST['circuit_features'] : []);
        fn_set_notification('N', __('notice'), __('travel_core.fmc_saved'));
    }

    // Write the mapped features to every circuit product now
    if ($mode === 'apply') {
        if (CircuitFeatureConfig::isEmpty(CircuitFeatureConfig::load())) {
            fn_set_notification('W', __('warning'), __('travel_core.fmc_nothing_mapped'));
        } else {
            $result = TravelProviderRegistry::applyCircuitFeatures();
            fn_set_notification('N', __('notice'), __('travel_core.fmc_applied', ['[count]' => $result['written']]));
            if ($result['notes'] !== []) {
                // Why some mapped features were not written: one line each, never silent.
                fn_set_notification('W', __('warning'), TypeCoerce::toString(__('travel_core.fmc_not_written')) . ': ' . implode('; ', $result['notes']));
            }
        }
    }

    // Save which feature each package fact goes to
    if ($mode === 'update_packages') {
        PackageFeatureConfig::save(is_array($_REQUEST['package_features'] ?? null) ? $_REQUEST['package_features'] : []);
        fn_set_notification('N', __('notice'), __('travel_core.fmp_saved'));
    }

    // Write the mapped package features to every hotel product now, with
    // CS-Cart's progress bar: every supplier's hotel products are read.
    if ($mode === 'apply_packages') {
        if (PackageFeatureConfig::isEmpty(PackageFeatureConfig::load())) {
            fn_set_notification('W', __('warning'), __('travel_core.fmc_nothing_mapped'));
        } else {
            return fn_travel_core_run_long_task(
                TypeCoerce::toString(__('travel_core.fmp_applying')),
                static fn (): array => (new PackageFeatures(null, static function (string $line): void {
                    fn_travel_core_progress('echo', $line);
                }))->applyAll(date('Y-m-d')),
                'travel_circuit_features.packages',
                static function (array $result): void {
                    fn_set_notification('N', __('notice'), __('travel_core.fmp_applied', [
                        '[count]' => TypeCoerce::toInt($result['written'] ?? 0),
                        '[cleared]' => TypeCoerce::toInt($result['cleared'] ?? 0),
                    ]));
                    $notes = TypeCoerce::toStringList($result['notes'] ?? []);
                    if ($notes !== []) {
                        // Why some mapped features were not written: one line each, never silent.
                        fn_set_notification('W', __('warning'), TypeCoerce::toString(__('travel_core.fmc_not_written')) . ': ' . implode('; ', $notes));
                    }
                },
            );
        }
    }

    return [CONTROLLER_STATUS_REDIRECT, in_array($mode, ['update_packages', 'apply_packages'], true) ? 'travel_circuit_features.packages' : 'travel_circuit_features.manage'];
}

// ── GET: Circuits and Packages tabs — one feature per fact ──
// Every feature is offered, by CS-Cart group; one that another tab uses
// can't be chosen (FeatureTabView).
if ($mode === 'manage' || $mode === 'packages') {
    $checks = FeatureMappingChecks::load(TypeCoerce::toString(DESCR_SL));
    $view->assign('fm_tab', $mode === 'manage' ? FeatureUses::CIRCUITS : FeatureUses::PACKAGES);
    $view->assign('fm_tab_counts', FeatureTabView::counts($checks, FeatureMapper::getRepository()->getAliasCountsBySource()));
    if ($mode === 'manage') {
        $view->assign('circuit_page', CircuitFeaturesPageView::build($checks));
    } else {
        $view->assign('package_page', PackageFeaturesPageView::build($checks, TravelProviderRegistry::packageFeatureProviders()));
    }
}
