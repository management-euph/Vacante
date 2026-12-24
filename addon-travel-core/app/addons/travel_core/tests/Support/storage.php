<?php

declare(strict_types=1);

/**
 * CS-Cart's ?:storage_data in memory, for a test file that saves to it and
 * is run alone. In the whole suite an earlier test's stand-in is there
 * already (AppearanceColorsTest), and works the same way.
 */
if (!function_exists('fn_set_storage_data')) {
    /** @var array<string, string> $GLOBALS['travel_core_storage'] */
    $GLOBALS['travel_core_storage'] = [];

    function fn_get_storage_data(string $key): string
    {
        return $GLOBALS['travel_core_storage'][$key] ?? '';
    }

    function fn_set_storage_data(string $key, string $value): void
    {
        $GLOBALS['travel_core_storage'][$key] = $value;
    }
}
