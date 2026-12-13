<?php
declare(strict_types=1);
/**
 * Novoton Holidays — Categories: where hotels become products
 * (docs/novoton-category-mapping-plan.md, phase 2).
 *
 * Every hotel goes to {root category} › {country} › {resort}. The page shows
 * the root category (the add-on setting hotels_category_id, chosen here or on
 * the settings page), what needs a look among the categories of the
 * destinations sold, as the next product run would see them
 * (HotelCategoryResolver::preview(): nothing is created or remembered), and
 * where one hotel would go.
 *
 * Modes:
 *   - manage (GET):  the page; &hotel=NVT10482 (or part of a name) tests a hotel
 *   - save   (POST): the root category and "Country names per language";
 *                    never moves a product
 *
 * @package NovotonHolidays
 */

use Tygh\Addons\NovotonHolidays\Repository\CategoryPageRepository;
use Tygh\Addons\NovotonHolidays\Repository\DestinationWhitelistRepository;
use Tygh\Addons\NovotonHolidays\Services\Categories\CategoriesPage;
use Tygh\Addons\NovotonHolidays\Services\Categories\CsCartCategoryTree;
use Tygh\Addons\NovotonHolidays\Services\Categories\HotelCategoryResolver;
use Tygh\Addons\NovotonHolidays\Services\Categories\WaitingHotels;
use Tygh\Addons\NovotonHolidays\Services\ConfigProvider;
use Tygh\Addons\NovotonHolidays\Services\Container;
use Tygh\Addons\NovotonHolidays\Services\DestinationScope;
use Tygh\Addons\TravelCore\Helpers\CategoryOptions;
use Tygh\Addons\TravelCore\Helpers\TypeCoerce;
use Tygh\Settings;
use Tygh\Tygh;

if (!defined('BOOTSTRAP')) { exit('Access denied'); }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!fn_check_permissions('manage_catalog', 'update', 'admin')) {
        return [CONTROLLER_STATUS_DENIED];
    }

    if ($mode === 'save') {
        // A category that exists, or none: the list the setting offers.
        $rootId = TypeCoerce::toInt($_POST['hotels_category_id'] ?? 0);
        if (!array_key_exists($rootId, CategoryOptions::build())) {
            fn_set_notification('E', __('error'), __('novoton_holidays.cat_unknown_root'));

            return [CONTROLLER_STATUS_REDIRECT, 'novoton_categories.manage'];
        }
        $perLanguage = ($_POST['country_names_per_language'] ?? '') === 'Y' ? 'Y' : 'N';

        // Read back: updateValue() on a setting row that is not there yet
        // reports nothing (Travel Core's CronKeyService), so a save is said
        // to be done only once the values are stored.
        $saved = false;
        $settings = Settings::instance();
        if ($settings instanceof Settings) {
            try {
                $settings->updateValue('hotels_category_id', (string) $rootId, 'novoton_holidays', true);
                $settings->updateValue('country_names_per_language', $perLanguage, 'novoton_holidays', true);
                $saved = TypeCoerce::toInt($settings->getValue('hotels_category_id', 'novoton_holidays')) === $rootId
                    && $settings->getValue('country_names_per_language', 'novoton_holidays') === $perLanguage;
            } catch (\Throwable $e) {
                error_log('novoton_holidays: could not save the root category — ' . $e->getMessage());
            }
        }

        if (!$saved) {
            fn_set_notification('E', __('error'), __('novoton_holidays.cat_save_failed'));
        } else {
            fn_set_notification('N', __('notice'), __($rootId > 0 ? 'novoton_holidays.cat_saved' : 'novoton_holidays.cat_saved_no_root'));
        }

        return [CONTROLLER_STATUS_REDIRECT, 'novoton_categories.manage'];
    }

    return [CONTROLLER_STATUS_REDIRECT, 'novoton_categories.manage'];
}

if ($mode === 'manage') {
    $language = TypeCoerce::toString(defined('DESCR_SL') ? DESCR_SL : CART_LANGUAGE);
    $resolver = HotelCategoryResolver::fromSettings();
    $tree = new CsCartCategoryTree();
    $scope = DestinationScope::current();
    $countries = array_values(ConfigProvider::getSelectedCountries());
    $destinations = CategoriesPage::destinations($scope, $countries, (new DestinationWhitelistRepository())->catalog());
    $pageRepo = new CategoryPageRepository();
    $page = CategoriesPage::build($resolver, $tree, $destinations, $pageRepo->productPlaces(), $language);
    $rootOk = $page['root_problem'] === HotelCategoryResolver::ROOT_OK;

    // "Test a hotel": the first match is tested, the others are linked.
    $query = trim(TypeCoerce::toString($_REQUEST['hotel'] ?? ''));
    $matches = $query === '' ? [] : $pageRepo->findHotels($query);
    $test = null;
    $others = [];
    foreach ($matches as $i => $hotel) {
        if ($i === 0) {
            $test = CategoriesPage::probe(
                $resolver,
                $tree,
                $hotel,
                CategoriesPage::isSold($scope, $countries, $hotel['country'], $hotel['resort']),
                $language,
            );
            continue;
        }
        $others[] = [
            'name' => $hotel['hotel_name'],
            'url' => TypeCoerce::toString(fn_url('novoton_categories.manage?hotel=' . rawurlencode('NVT' . $hotel['hotel_id']))) . '#nvt-cat-test',
        ];
    }

    // What needs a look, each with where to fix it in Products › Categories:
    // the category moved out of the root (moved back, it is used again), else
    // the one the next hotel uses (disabled or hidden, or found in place of a
    // deleted one). A deleted one with nothing in its place has no link.
    $problems = [];
    foreach ($page['problems'] as $problem) {
        $level = $problem['level'];
        $fixId = $level['lost'] === HotelCategoryResolver::LOST_MOVED_OUT ? $level['lost_id'] : $level['category_id'];
        $problems[] = $problem + [
            'url' => $fixId > 0 ? TypeCoerce::toString(fn_url('categories.update?category_id=' . $fixId)) : '',
        ];
    }

    // The script's words: the unsaved changes it lists.
    $words = [];
    foreach ([
        'pending' => 'travel_core.dest_w_pending',
        'clean' => 'travel_core.dest_w_no_pending',
        'root_change' => 'novoton_holidays.cat_w_root_change',
        'root_removed' => 'novoton_holidays.cat_w_root_removed',
        'names_on' => 'novoton_holidays.cat_w_names_on',
        'names_off' => 'novoton_holidays.cat_w_names_off',
        'none' => 'novoton_holidays.cat_w_none',
    ] as $key => $langKey) {
        $words[$key] = TypeCoerce::toString(__($langKey));
    }

    /** @var \Smarty\Smarty $view */
    $view = Tygh::$app['view'];
    $view->assign('novoton_categories', [
        'page' => $page,
        'root_ok' => $rootOk,
        'root_options' => CategoriesPage::rootOptions(CategoryOptions::build(), $page['root_id']),
        'names_per_language' => ConfigProvider::isCountryNamesPerLanguage(),
        'waiting' => $rootOk ? 0 : WaitingHotels::count($scope, Container::getInstance()->hotelSearchRepository(), $countries),
        'problems' => $problems,
        'to_move' => array_sum(array_column($page['to_move'], 'n')),
        'test_query' => $query,
        'test' => $test,
        'test_others' => $others,
        'save_url' => TypeCoerce::toString(fn_url('novoton_categories.save')),
        'test_url' => TypeCoerce::toString(fn_url('novoton_categories.manage')),
        'root_url' => $rootOk ? TypeCoerce::toString(fn_url('categories.update?category_id=' . $page['root_id'])) : '',
        'destinations_url' => TypeCoerce::toString(fn_url('novoton_destinations.manage')),
        'words_json' => (string) json_encode($words, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP),
    ]);
}
