<?php

declare(strict_types=1);
/***************************************************************************
 *                                                                          *
 *   (c) 2024-2026 VacanteLitoral.ro                                       *
 *                                                                          *
 *   Location: app/addons/travel_core/autoload.php                         *
 *                                                                          *
 ***************************************************************************/

if (!defined('BOOTSTRAP')) {
    exit('Access denied');
}

/*
 * The PSR-4 autoloader of the Tygh\Addons\TravelCore\* classes (src/).
 *
 * Required (once) by both init.php and func.php. CS-Cart runs init.php only
 * for an ACTIVE add-on, but loads func.php during travel_core's own install
 * too, and calls its fn_settings_variants_addons_travel_core_* functions to
 * build the selectbox settings (CS-Cart 4.22.1 does so while saving each
 * setting's default). Without the autoloader there, any class those
 * functions use was a fatal error and the install stopped silently.
 * Guarded by FuncSelfSufficiencyTest.
 */
spl_autoload_register(static function (string $class): void {
    $prefix = 'Tygh\\Addons\\TravelCore\\';
    if (strncmp($prefix, $class, strlen($prefix)) !== 0) {
        return;
    }

    $file = __DIR__ . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (file_exists($file)) {
        require $file;
    }
});
