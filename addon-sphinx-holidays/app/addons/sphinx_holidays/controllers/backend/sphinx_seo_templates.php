<?php
declare(strict_types=1);
/**
 * Sphinx Holidays — SEO Templates Admin Page
 *
 * The template strings applied to Sphinx products when they are created, or
 * all at once with "Apply templates now", with a tab per type Sphinx sells:
 * Hotels, Packages (?type=packages: the hotels' page title, meta description
 * and keywords while they have a departure ahead) and Circuits
 * (?type=circuits), each its own template set. The page itself is Travel
 * Core's shared one (components/seo_templates_page.tpl); this controller only
 * supplies what is Sphinx's: each type's products and their placeholders.
 *
 * Modes:
 *   - manage     (GET):  the page, on the type asked for
 *   - save       (POST): mode, "Apply" ticks, per-language templates of the type
 *   - bulk_apply (POST): save, then re-apply to every product of the type (the
 *                        Packages tab: Travel Core's PackageSeo)
 *
 * Hotels are stored under travel_core_seo_sphinx_holidays (and the old
 * addons.sphinx_holidays.seo_* settings), packages under
 * travel_core_seo_sphinx_holidays_packages, circuits under
 * travel_core_seo_sphinx_holidays_circuits (fn_travel_core_seo_settings).
 *
 * @package SphinxHolidays
 * @since   1.3.0
 */

use Tygh\Addons\SphinxHolidays\Helpers\SphinxProductFactory;
use Tygh\Addons\SphinxHolidays\Providers\SphinxPackageModesProvider;
use Tygh\Addons\SphinxHolidays\Seo\CircuitSeoPlaceholders;
use Tygh\Addons\SphinxHolidays\Services\Container;
use Tygh\Addons\TravelCore\Helpers\TypeCoerce;
use Tygh\Addons\TravelCore\Services\PackageSeo;

if (!defined('BOOTSTRAP')) { exit('Access denied'); }

/**
 * Placeholders for one sphinx_hotels row, as the product factory builds them.
 *
 * @param array<mixed> $hotel
 * @return array<string, mixed>
 */
function _sphinx_seo_placeholders_for(array $hotel): array
{
    $hotelMap = TypeCoerce::toStringMap($hotel);

    return SphinxProductFactory::buildPlaceholders($hotelMap, [
        'city'    => $hotelMap['destination_name'] ?? '',
        'country' => $hotelMap['country_name'] ?? '',
        'region'  => $hotelMap['region_name'] ?? '',
    ]);
}

$seoType = fn_travel_core_seo_page_type('sphinx_holidays', $_REQUEST);
$seoSet = fn_travel_core_seo_set('sphinx_holidays', $seoType);
$seoPage = 'sphinx_seo_templates.manage?type=' . $seoType;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if ($mode === 'save') {
        fn_travel_core_seo_page_save($seoSet, $_REQUEST);

        return [CONTROLLER_STATUS_REDIRECT, $seoPage];
    }

    if ($mode === 'bulk_apply') {
        if ($seoType === 'packages') {
            return fn_travel_core_seo_page_package_apply($seoSet, SphinxPackageModesProvider::PROVIDER, $_REQUEST, $seoPage);
        }
        if ($seoType === 'circuits') {
            // Each page of circuits comes with its placeholders (one read of
            // the page's departures).
            $circuits = new CircuitSeoPlaceholders();

            return fn_travel_core_seo_page_bulk_apply(
                $seoSet,
                $_REQUEST,
                static fn (int $offset, int $batch): array => $circuits->linkedBatch($offset, $batch),
                static fn (array $row): array => TypeCoerce::toStringMap($row['placeholders'] ?? []),
                $seoPage,
            );
        }

        $hotelRepo = Container::getHotelRepository();

        return fn_travel_core_seo_page_bulk_apply(
            $seoSet,
            $_REQUEST,
            static fn (int $offset, int $batch): array => $hotelRepo->fetchLinkedBatchForSeo($offset, $batch),
            static fn (array $hotel): array => _sphinx_seo_placeholders_for($hotel),
            $seoPage,
        );
    }
}

// The apply address opened or reloaded as a page (it only takes a POST): back
// to the templates, not a 404.
if ($mode === 'bulk_apply') {
    return [CONTROLLER_STATUS_REDIRECT, $seoPage];
}

if ($mode === 'manage' || $mode === '') {
    // The preview uses the first linked hotel (or circuit); the Packages tab
    // a hotel with a departure ahead.
    if ($seoType === 'packages') {
        $sample = (new PackageSeo())->sample(SphinxPackageModesProvider::PROVIDER, date('Y-m-d'));
    } elseif ($seoType === 'circuits') {
        $sampleRows = (new CircuitSeoPlaceholders())->linkedBatch(0, 1);
        $sample = $sampleRows === [] ? null : $sampleRows[0]['placeholders'];
    } else {
        $sampleRows = Container::getHotelRepository()->fetchLinkedBatchForSeo(0, 1);
        $sample = $sampleRows === [] ? null : _sphinx_seo_placeholders_for($sampleRows[0]);
    }

    fn_travel_core_seo_page_assign($seoSet, $sample, [
        'save'  => 'sphinx_seo_templates.save',
        'apply' => 'sphinx_seo_templates.bulk_apply',
        'title' => TypeCoerce::toString(__('travel_core.seo_templates')),
    ]);
}
