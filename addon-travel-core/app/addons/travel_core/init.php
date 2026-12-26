<?php

declare(strict_types=1);
/***************************************************************************
 *                                                                          *
 *   (c) 2024-2026 VacanteLitoral.ro                                       *
 *                                                                          *
 *   Location: app/addons/travel_core/init.php                             *
 *                                                                          *
 ***************************************************************************/

use Tygh\Registry;

if (!defined('BOOTSTRAP')) {
    exit('Access denied');
}

// Addon version constant
if (!defined('TRAVEL_CORE_VERSION')) {
    $__tvRaw = Registry::get('addons.travel_core.version');
    $__tv = is_scalar($__tvRaw) && $__tvRaw !== '' ? (string) $__tvRaw : '0.0.0';
    define('TRAVEL_CORE_VERSION', preg_replace('/-.*$/', '', $__tv));
    unset($__tv);
}

// React bundle cache version — bump when JS bundles are rebuilt
if (!defined('TRAVEL_CACHE_VER')) {
    define('TRAVEL_CACHE_VER', '17');
}

// PSR-4 autoloader for the travel_core namespace (shared with func.php).
require_once __DIR__ . '/autoload.php';

// Load shared function libraries
require_once __DIR__ . '/functions/booking_change.php';
require_once __DIR__ . '/functions/booking_sidebar.php';
require_once __DIR__ . '/functions/cart_card.php';
require_once __DIR__ . '/functions/cart_guests.php';
require_once __DIR__ . '/functions/cart_skip.php';
require_once __DIR__ . '/functions/checkout_page.php';
require_once __DIR__ . '/functions/destinations.php';
require_once __DIR__ . '/functions/exchange_rates.php';
require_once __DIR__ . '/functions/geocoding.php';
require_once __DIR__ . '/functions/guest_title.php';
require_once __DIR__ . '/functions/hotels.php';
require_once __DIR__ . '/functions/list_cards.php';
require_once __DIR__ . '/functions/order_card.php';
require_once __DIR__ . '/functions/seo.php';
require_once __DIR__ . '/functions/self_heal.php';

// Load hook functions
require_once __DIR__ . '/hooks.php';

// Self-heal, two parts, each once per deployed version of what it runs (every
// later admin request pays one ?:storage_data read per part):
//  - the tables, columns and indexes added since the store was set up;
//  - the hotel details' values: Location's and the regions known by number
//    go, the standard values added since come in, before the suppliers' own
//    heals (their init.php) link theirs to them. On its own, so a table that
//    cannot be changed never holds the values back.
// The classes, NOT fn_travel_core_ensure_schema(): that lives in func.php,
// and some CS-Cart versions include init.php FIRST (see the language heal
// below). There function_exists() was always false, and no update reached
// the store's tables or values, without a word.
if (defined('AREA') && AREA === 'A') {
    $__tc_install = __DIR__ . '/src/Install/';
    $__tc_heal_fp = (string) @md5_file($__tc_install . 'SchemaMigrator.php');
    if (fn_travel_core_self_heal_due('travel_core_schema', $__tc_heal_fp)) {
        fn_travel_core_self_heal_guard('travel_core_schema', static function (): void {
            \Tygh\Addons\TravelCore\Install\SchemaMigrator::ensure(
                \Tygh\Addons\TravelCore\Helpers\RegistryCoerce::string('config.table_prefix'),
            );
        });
        fn_travel_core_self_heal_stamp('travel_core_schema', $__tc_heal_fp);
    }

    $__tc_heal_fp = md5(
        (string) @md5_file($__tc_install . 'PlaceValuesCleanup.php')
        . (string) @md5_file($__tc_install . 'StandardValues.php'),
    );
    if (fn_travel_core_self_heal_due('travel_core_values', $__tc_heal_fp)) {
        fn_travel_core_self_heal_guard('travel_core_values', static function (): void {
            \Tygh\Addons\TravelCore\Install\PlaceValuesCleanup::run();
            \Tygh\Addons\TravelCore\Install\StandardValues::seed();
        });
        fn_travel_core_self_heal_stamp('travel_core_values', $__tc_heal_fp);
    }
    unset($__tc_install, $__tc_heal_fp);
}

// The classic hotel page ("Travel Core Template") is gone: wherever a store
// chose it, it moves to Design A (ClassicTemplateRetirement). In every area
// and here, before the storefront picks a page's template: a hotel page must
// not wait for an admin visit. Plain queries only (no Settings::updateValue,
// see below); once done, one ?:storage_data read per request.
if (function_exists('fn_travel_core_self_heal_due')
    && fn_travel_core_self_heal_due('travel_core_classic_template', \Tygh\Addons\TravelCore\Install\ClassicTemplateRetirement::VERSION)) {
    fn_travel_core_self_heal_guard('travel_core_classic_template', static function (): void {
        \Tygh\Addons\TravelCore\Install\ClassicTemplateRetirement::run(
            \Tygh\Addons\TravelCore\Helpers\RegistryCoerce::string('config.table_prefix'),
        );
        // This request read the setting before the move.
        $view = 'settings.Appearance.' . \Tygh\Addons\TravelCore\Install\ClassicTemplateRetirement::SETTING;
        $chosen = \Tygh\Addons\TravelCore\Helpers\RegistryCoerce::string($view);
        if (str_contains($chosen, \Tygh\Addons\TravelCore\Install\ClassicTemplateRetirement::OLD)) {
            Registry::set($view, \Tygh\Addons\TravelCore\Install\ClassicTemplateRetirement::retire($chosen));
        }
    });
    fn_travel_core_self_heal_stamp('travel_core_classic_template', \Tygh\Addons\TravelCore\Install\ClassicTemplateRetirement::VERSION);
}

// Labels nothing asks for any more leave the store's database, once per
// version of the list (RetiredLabels): the language seeders only add and
// update. Admin area only: an unused label harms no page meanwhile.
if (defined('AREA') && AREA === 'A' && function_exists('fn_travel_core_self_heal_due')
    && fn_travel_core_self_heal_due('travel_core_retired_labels', \Tygh\Addons\TravelCore\Install\RetiredLabels::VERSION)) {
    fn_travel_core_self_heal_guard('travel_core_retired_labels', static function (): void {
        \Tygh\Addons\TravelCore\Install\RetiredLabels::run(
            \Tygh\Addons\TravelCore\Helpers\RegistryCoerce::string('config.table_prefix'),
        );
    });
    fn_travel_core_self_heal_stamp('travel_core_retired_labels', \Tygh\Addons\TravelCore\Install\RetiredLabels::VERSION);
}

// The SETTINGS self-heal deliberately does NOT run here. This file is
// require'd from fn_init_addons(), which CS-Cart calls from fn_init() BEFORE
// it defines CART_LANGUAGE — and Settings::updateValue() dereferences that
// constant (Settings::getData). Seeding a default from here therefore threw
// "Undefined constant Tygh\CART_LANGUAGE" and 500'd every admin page. It now
// runs from fn_travel_core_heal_settings_once() on the dispatch_before_display
// hook, by which point the framework is fully initialised.

// Self-heal language keys: addon.xml/.po are only imported at install, so new
// or changed labels never reach existing stores on their own. The probe asks
// the database whether every INSTALLED language carries the current source
// fingerprint (LanguageDelivery::isCurrent — one indexed read per request),
// rather than trusting a single stamp row that a failed seed could have
// written anyway. Deliberately NOT gated to the admin area: a deploy followed
// by storefront-only traffic used to show customers raw "_travel_core.…" keys
// until someone opened an admin page.
//
// Guarded: this runs inside fn_init_addons(), so an uncaught throw here is a
// 503 on every page — the failure mode must be "not healed", never "no store".
if (function_exists('fn_travel_core_heal_language_keys')) {
    fn_travel_core_self_heal_guard('travel_core_langs', static function (): void {
        // The class, NOT the fn_travel_core_language_* helpers: those live in
        // func.php, which init.php never loads, and older CS-Cart cores include
        // init.php FIRST. There the call hit an undefined function, the guard
        // swallowed the Error on every request, and no label added after
        // install ever reached the store.
        fn_travel_core_heal_language_keys(
            'travel_core',
            static fn (): array => \Tygh\Addons\TravelCore\Install\LanguageSeeder::variables(),
            \Tygh\Addons\TravelCore\Install\LanguageSeeder::seedHash(),
        );
    });
}

// Register addon hooks
fn_register_hooks(
    'get_cart_product_data_post',      // Format cart items for travel bookings
    'calculate_cart_items_post',       // Ensure rooms_data preserved as array
    'pre_add_to_cart',                 // Storefront adds may not set travel/provider extra keys
    'dispatch_before_display',         // CSS loading for booking pages
    'get_order_info',                   // Format booking data in order view
    'place_order_post',                 // Deposit orders: record the balance owed
    'change_order_status',              // Balance paid / deposit order cancelled
);
