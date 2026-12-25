<?php

declare(strict_types=1);
/***************************************************************************
 *                                                                          *
 *   (c) 2024-2026 VacanteLitoral.ro                                       *
 *                                                                          *
 *   Location: app/addons/travel_core/func.php                             *
 *                                                                          *
 ***************************************************************************/

if (!defined('BOOTSTRAP')) {
    exit('Access denied');
}

// SELF-SUFFICIENCY GUARD: during travel_core's OWN installation the addon is
// not yet active, so CS-Cart never runs init.php. CS-Cart DOES load this file
// and calls the fn_settings_variants_addons_travel_core_* callbacks to build
// the selectbox settings, so this file registers the Tygh\Addons\TravelCore\*
// autoloader itself: a class it could not find was a silent fatal ("click
// Install, nothing happens"; on CS-Cart 4.22.1 the console installer stopped
// at the availability-mode variants). Guarded by FuncSelfSufficiencyTest.
require_once __DIR__ . '/autoload.php';

/**
 * Addon uninstall function.
 * Drops shared tables and cleans up language variables.
 */
function fn_travel_core_uninstall(): bool
{
    // Block uninstall if provider addons are still active.
    //
    // Deliberately a LITERAL, not TravelProviderRegistry::KNOWN_PROVIDER_ADDONS:
    // this runs during uninstall, where init.php — the only registrar of the
    // Tygh\Addons\TravelCore\* autoloader — may not have run. Referencing the
    // class here would reintroduce exactly the bootstrap coupling the provider
    // init.php files were just cleaned of.
    //
    // The cost of a literal is drift, and it drifted: eurosite was added to
    // the registry and not to this list, so travel_core could be uninstalled
    // out from under a live eurosite — dropping ?:travel_bookings,
    // ?:travel_api_alias and ?:travel_feature_map, all of which eurosite
    // writes to. UninstallGuardCoverageTest now fails if the two disagree.
    $active_providers = [];
    $provider_addons = ['novoton_holidays', 'sphinx_holidays', 'eurosite'];
    foreach ($provider_addons as $addon) {
        $status = db_get_field('SELECT status FROM ?:addons WHERE addon = ?s', $addon);
        if ($status === 'A') {
            $active_providers[] = $addon;
        }
    }

    if (!empty($active_providers)) {
        fn_set_notification(
            'E',
            __('error'),
            'Cannot disable travel_core: the following addons depend on it: '
            . implode(', ', $active_providers)
            . '. Please disable them first.',
        );
        return false;
    }

    // Drop shared tables (order matters: aliases reference feature_map)
    db_query('DROP TABLE IF EXISTS ?:travel_api_alias');
    db_query('DROP TABLE IF EXISTS ?:travel_unmapped_values');
    db_query('DROP TABLE IF EXISTS ?:travel_bookings');
    db_query('DROP TABLE IF EXISTS ?:travel_alternative_requests');
    db_query('DROP TABLE IF EXISTS ?:travel_balances');
    db_query('DROP TABLE IF EXISTS ?:travel_hotel_availability');
    db_query('DROP TABLE IF EXISTS ?:travel_hotel_state_log');
    db_query('DROP TABLE IF EXISTS ?:travel_circuit_departures');
    db_query('DROP TABLE IF EXISTS ?:travel_package_seo');
    db_query('DROP TABLE IF EXISTS ?:travel_feature_map');

    // Placed stay-summary blocks (dedicated type travel_stay_summary), with
    // their descriptions and layout placements: without the schema and
    // template they would break the checkout layout.
    $block_ids = \Tygh\Addons\TravelCore\Helpers\TypeCoerce::toIntList(
        db_get_fields("SELECT block_id FROM ?:bm_blocks WHERE type = 'travel_stay_summary'"),
    );
    if ($block_ids !== []) {
        db_query('DELETE FROM ?:bm_blocks_descriptions WHERE block_id IN (?n)', $block_ids);
        db_query('DELETE FROM ?:bm_snapping WHERE block_id IN (?n)', $block_ids);
        db_query('DELETE FROM ?:bm_blocks WHERE block_id IN (?n)', $block_ids);
    }

    // Remove language variables
    db_query("DELETE FROM ?:language_values WHERE name LIKE 'travel_core.%'");
    db_query("DELETE FROM ?:language_values WHERE name IN ('block_travel_stay_summary', 'tmpl_travel_stay_summary')");

    return true;
}

/**
 * Post-install function.
 * Seeds feature mapping data. Settings and their labels are handled
 * by addon.xml <settings> and PO files (same approach as novoton_holidays).
 */
function fn_travel_core_post_install(): bool
{
    fn_travel_core_ensure_schema();
    // Seed the labels rather than trusting CS-Cart's install-time .po import:
    // it only covers the languages the store had when the pack was imported,
    // and lang_keys.php entries added since the .po was last regenerated would
    // otherwise wait for the runtime probe to notice them.
    fn_travel_core_seed_language_keys();
    return true;
}

/**
 * Everything an installed store may lack: the tables and columns
 * (Install\SchemaMigrator), then the hotel details' values. init.php does
 * the same through the classes, because it can run before this file is
 * loaded; this is the install's way in.
 */
function fn_travel_core_ensure_schema(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    \Tygh\Addons\TravelCore\Install\SchemaMigrator::ensure(
        \Tygh\Addons\TravelCore\Helpers\RegistryCoerce::string('config.table_prefix'),
    );
    \Tygh\Addons\TravelCore\Install\PlaceValuesCleanup::run();
    \Tygh\Addons\TravelCore\Install\StandardValues::seed();
}

/**
 * Build a dropdown list of all CS-Cart product features for addon settings.
 * Used by fn_settings_variants_addons_travel_core_feature_id_*() functions.
 *
 * The feature_id_* settings are hidden now: Feature Mappings › Hotels edits
 * them ("CS-Cart features for hotel details", HotelFeatureSettings). These
 * callbacks stay for one page view: the settings heal retypes an installed
 * store's rows on dispatch_before_display, after the settings page has read
 * them, so that first view still draws them as dropdowns and must not show
 * them empty.
 *
 * @return array<int, string> feature_id => "Description #id (Type)"
 */
function fn_travel_core_get_feature_variants(): array
{
    $features = db_get_array(
        'SELECT f.feature_id, f.feature_type, ' . \Tygh\Addons\TravelCore\Services\FeatureCatalog::nameSql('fd') . ' AS feature_name
         FROM ?:product_features f
         LEFT JOIN ?:product_features_descriptions fd ON f.feature_id = fd.feature_id AND fd.lang_code = ?s
         ORDER BY feature_name, f.feature_id',
        DESCR_SL,
    );

    $result = [0 => '-- ' . \Tygh\Addons\TravelCore\Helpers\TypeCoerce::toString(__('none')) . ' --'];
    foreach (\Tygh\Addons\TravelCore\Helpers\TypeCoerce::toRowList($features) as $f) {
        $featureType = \Tygh\Addons\TravelCore\Helpers\TypeCoerce::toString($f['feature_type'] ?? '');
        $featureId = \Tygh\Addons\TravelCore\Helpers\TypeCoerce::toInt($f['feature_id'] ?? 0);
        $description = \Tygh\Addons\TravelCore\Helpers\TypeCoerce::toString($f['feature_name'] ?? '');
        $typeLabel = match ($featureType) {
            'M' => 'Multi',
            'S' => 'Select',
            'C' => 'Checkbox',
            'T' => 'Text',
            'N' => 'Number',
            'O' => 'Date',
            default => $featureType,
        };
        $result[$featureId] = ($description !== '' ? $description : 'Feature') . " #{$featureId} ({$typeLabel})";
    }

    return $result;
}

// CS-Cart auto-discovers these by naming convention for a selectbox setting
// (the feature_id_* ones were, and stay so until the settings heal retypes them).

/** @return array<int, string> */
function fn_settings_variants_addons_travel_core_feature_id_property_rating(): array
{
    return fn_travel_core_get_feature_variants();
}
/** @return array<int, string> */
function fn_settings_variants_addons_travel_core_feature_id_meals(): array
{
    return fn_travel_core_get_feature_variants();
}
/** @return array<int, string> */
function fn_settings_variants_addons_travel_core_feature_id_room_type(): array
{
    return fn_travel_core_get_feature_variants();
}
/** @return array<int, string> */
function fn_settings_variants_addons_travel_core_feature_id_property_type(): array
{
    return fn_travel_core_get_feature_variants();
}
/** @return array<int, string> */
function fn_settings_variants_addons_travel_core_feature_id_region(): array
{
    return fn_travel_core_get_feature_variants();
}
/** @return array<int, string> */
function fn_settings_variants_addons_travel_core_feature_id_city(): array
{
    return fn_travel_core_get_feature_variants();
}
/** @return array<int, string> */
function fn_settings_variants_addons_travel_core_feature_id_travel_group(): array
{
    return fn_travel_core_get_feature_variants();
}
/** @return array<int, string> */
function fn_settings_variants_addons_travel_core_feature_id_hotel_facility(): array
{
    return fn_travel_core_get_feature_variants();
}
/** @return array<int, string> */
function fn_settings_variants_addons_travel_core_feature_id_room_facility(): array
{
    return fn_travel_core_get_feature_variants();
}
/** @return array<int, string> */
function fn_settings_variants_addons_travel_core_feature_id_beach_access(): array
{
    return fn_travel_core_get_feature_variants();
}

/**
 * Options of the per-supplier hotel availability mode settings.
 *
 * A function rather than addon.xml <variants>: on stores updated by pulling
 * code, SettingsMigrator creates the setting with bare option ids and no
 * labels, while these labels come from language keys, which self-seed.
 *
 * @return array<string, string>
 */
function fn_travel_core_availability_mode_variants(string $provider = ''): array
{
    // Automatic only for a supplier whose hotels Travel Core's gate hides and shows.
    $source = \Tygh\Addons\TravelCore\Services\TravelProviderRegistry::getAvailabilitySources()[$provider] ?? null;
    $variants = [];
    foreach (\Tygh\Addons\TravelCore\Enums\AvailabilityMode::offered($source?->capabilities()->sharedGate ?? false) as $mode) {
        $variants[$mode->value] = \Tygh\Addons\TravelCore\Helpers\TypeCoerce::toString(__('travel_core.availability_mode_' . $mode->value));
    }

    return $variants;
}
/** @return array<string, string> */
function fn_settings_variants_addons_travel_core_availability_mode_novoton(): array
{
    return fn_travel_core_availability_mode_variants('novoton');
}
/** @return array<string, string> */
function fn_settings_variants_addons_travel_core_availability_mode_eurosite(): array
{
    return fn_travel_core_availability_mode_variants('eurosite');
}
/** @return array<string, string> */
function fn_settings_variants_addons_travel_core_availability_mode_sphinx(): array
{
    return fn_travel_core_availability_mode_variants('sphinx');
}

/**
 * Variants function for the default_currency addon setting.
 * Pulls currencies from CS-Cart's configured currencies.
 *
 * @return array<string, string>
 */
function fn_settings_variants_addons_travel_core_default_currency(): array
{
    $currencies = \Tygh\Registry::get('currencies');
    $result = [];

    if (empty($currencies) || !is_array($currencies)) {
        return $result;
    }

    foreach ($currencies as $code => $currency) {
        $currencyRow = \Tygh\Addons\TravelCore\Helpers\TypeCoerce::toStringMap($currency);
        $symbol = \Tygh\Addons\TravelCore\Helpers\TypeCoerce::toString($currencyRow['symbol'] ?? '');
        $result[(string) $code] = (string) $code . ($symbol !== '' ? ' (' . $symbol . ')' : '');
    }

    return $result;
}

/**
 * Order summary of a cart / order with deposit lines — Order total (full),
 * Deposit paid now, Balance by date (DepositCartLine::totals). Called from
 * components/deposit_totals.tpl.
 *
 * @param mixed $products
 * @param mixed $chargedTotal the cart / order total, i.e. what is charged now
 * @return array<string, float|string>
 */
function fn_travel_core_deposit_totals(mixed $products, mixed $chargedTotal): array
{
    return \Tygh\Addons\TravelCore\Services\DepositCartLine::totals(
        is_array($products) ? $products : [],
        \Tygh\Addons\TravelCore\Helpers\TypeCoerce::toFloat($chargedTotal),
    );
}

/**
 * A Y-m-d date in the store's date format (deposit / balance lines in the
 * cart, order and email templates).
 */
function fn_travel_core_store_date(mixed $iso): string
{
    return \Tygh\Addons\TravelCore\Services\DateHelper::formatStoreDate(\Tygh\Addons\TravelCore\Helpers\TypeCoerce::toString($iso));
}

/**
 * Whether a provider's booking page offers "Pay a deposit" (Settings ->
 * Travel Core -> "Let guests pay a deposit"; sphinx and novoton only).
 * Called from booking_sidebar.tpl.
 */
function fn_travel_core_deposit_offered(string $addon): bool
{
    return \Tygh\Addons\TravelCore\Services\DepositPolicy::current()->offers($addon);
}

/**
 * Options of "Skip the cart page for" (a multiple-checkboxes setting).
 *
 * Supplied here, not only by addon.xml, because a store that got the setting
 * through SettingsMigrator's self-heal has no ?:settings_variants labels, and
 * CS-Cart lists no option without one ("No items defined"). The keys are the
 * add-on ids CartSkipPolicy checks; the names are brands, the same in every
 * language.
 *
 * @return array<string, string>
 */
function fn_settings_variants_addons_travel_core_skip_cart_for(): array
{
    return [
        'novoton_holidays' => 'Novoton Holidays',
        'sphinx_holidays' => 'Sphinx Holidays',
        'eurosite' => 'Eurosite',
    ];
}

/**
 * The standard values of the hotel details (Install\StandardValues). The
 * suppliers' syncs and Feature Mappings' "Restore standard values" call it
 * by this name.
 */
function fn_travel_core_seed_feature_map(): void
{
    \Tygh\Addons\TravelCore\Install\StandardValues::seed();
}

/**
 * Force a full language (re)seed, ignoring both the stamp and the probe.
 *
 * The delivery rules — which installed languages get which source values, and
 * the read-back that must succeed before a language is stamped as done — live
 * in LanguageDelivery so all three addons share them. The self-healing entry
 * point is fn_travel_core_heal_language_keys() (functions/self_heal.php);
 * this shell is what post_install and dev/tools/seed-langs.php call when the
 * caller wants the write attempted unconditionally.
 */
function fn_travel_core_seed_language_keys(): void
{
    \Tygh\Addons\TravelCore\Install\LanguageDelivery::seed(
        'travel_core._lang_seed_hash',
        fn_travel_core_language_variables(),
        fn_travel_core_language_seed_hash(),
    );
}

/**
 * All travel_core language variables from both sources, merged.
 *
 * @return array<string, array<string, string>> name => [lang_code => value]
 */
function fn_travel_core_language_variables(): array
{
    // Delegates to a class init.php can reach whatever the file load order —
    // see LanguageSeeder's docblock. Required explicitly because func.php also
    // runs at install time, before any autoloader is registered.
    require_once __DIR__ . '/src/Install/LanguageSeeder.php';

    return \Tygh\Addons\TravelCore\Install\LanguageSeeder::variables();
}

/**
 * Fingerprint of the language-variable sources — the value stamped onto every
 * installed language once its labels are verified in the database.
 *
 * stat-based (size + mtime), not a content hash: addon.xml alone is hundreds
 * of KB and this is computed on every request. It only has to answer "did the
 * sources change?"; whether the ROWS are present is a separate question, and
 * LanguageDelivery::isCurrent() asks the database that one directly.
 */
function fn_travel_core_language_seed_hash(): string
{
    require_once __DIR__ . '/src/Install/LanguageSeeder.php';

    return \Tygh\Addons\TravelCore\Install\LanguageSeeder::seedHash();
}
