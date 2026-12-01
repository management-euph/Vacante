<?php

declare(strict_types=1);
/***************************************************************************
 *                                                                          *
 *   (c) 2024-2026 VacanteLitoral.ro                                       *
 *                                                                          *
 *   Location: app/addons/novoton_holidays/autoload.php                    *
 *                                                                          *
 ***************************************************************************/

if (!defined('BOOTSTRAP')) {
    exit('Access denied');
}

/*
 * The PSR-4 autoloader of the Tygh\Addons\NovotonHolidays\* classes (src/, then the add-on root).
 *
 * Required (once) by both init.php and func.php. CS-Cart runs init.php only
 * for an ACTIVE add-on, but loads func.php while it installs the add-on and
 * runs its install functions and settings variants from there. On CS-Cart
 * 4.22.1 an install function that reached src/ died on "Class not found"
 * and the console installer stopped silently.
 */
spl_autoload_register(static function (string $class): void {
    $prefix = 'Tygh\\Addons\\NovotonHolidays\\';
    if (strncmp($prefix, $class, strlen($prefix)) !== 0) {
        return;
    }

    $relative = str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    $file = __DIR__ . '/src/' . $relative;
    if (file_exists($file)) {
        require $file;

        return;
    }

    // Fallback: the add-on root (Constants.php lives next to addon.xml).
    $file = __DIR__ . '/' . $relative;
    if (file_exists($file)) {
        require $file;
    }
});
