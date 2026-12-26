<?php

declare(strict_types=1);

/**
 * PHPUnit bootstrap for the eurosite addon.
 *
 * Registers PSR-4 autoloaders for the addon's own src/ AND the travel_core
 * src/ it depends on (TypeCoerce, ResiliencePolicy, ProviderNormalizerInterface),
 * plus a couple of CS-Cart procedural stubs the API layer touches. Keeps the
 * unit tests runnable standalone (no CS-Cart bootstrap).
 */

$addonRoot = dirname(__DIR__);
$repoRoot = dirname($addonRoot, 4); // addon-eurosite/app/addons/eurosite -> repo root

// Eurosite src/ + tests/
spl_autoload_register(static function (string $class) use ($addonRoot): void {
    foreach ([
        'Tygh\\Addons\\Eurosite\\Tests\\' => $addonRoot . '/tests/',
        'Tygh\\Addons\\Eurosite\\'        => $addonRoot . '/src/',
    ] as $prefix => $base) {
        if (strncmp($prefix, $class, strlen($prefix)) === 0) {
            $file = $base . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
            if (is_file($file)) {
                require $file;
            }
            return;
        }
    }
});

// travel_core src/ (shared helpers/contracts the addon depends on).
$travelCoreSrc = $repoRoot . '/addon-travel-core/app/addons/travel_core/src';
spl_autoload_register(static function (string $class) use ($travelCoreSrc): void {
    $prefix = 'Tygh\\Addons\\TravelCore\\';
    if (strncmp($prefix, $class, strlen($prefix)) !== 0) {
        return;
    }
    $file = $travelCoreSrc . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

// Minimal CS-Cart procedural stubs (only what the API layer references).
// fn_log_event records its calls in $GLOBALS['eurosite_logged_events'] so
// tests can assert what was logged.
if (!function_exists('fn_log_event')) {
    function fn_log_event(string $type, string $action, array $data = []): void
    {
        $GLOBALS['eurosite_logged_events'][] = [$type, $action, $data];
    }
}

// Label lookup: the "[default]" text with its placeholders filled, which is
// what a store without the label shows. Enough for code that builds messages.
// A test whose store has the labels puts them in $GLOBALS['eurosite_labels']
// (key => text).
if (!function_exists('__')) {
    function __(string $key, array $params = []): string
    {
        $text = $GLOBALS['eurosite_labels'][$key] ?? $params['[default]'] ?? $key;
        $text = is_string($text) ? $text : $key;
        unset($params['[default]']);

        return strtr($text, array_map(static fn ($v): string => is_scalar($v) ? (string) $v : '', $params));
    }
}

// db_quote with the placeholders the addon uses (?s ?l ?i ?d ?a ?n ?p),
// quoted the way CS-Cart does, so SQL-building code can be tested without a
// database. ?p is a ready SQL fragment, inserted as it is.
if (!function_exists('db_quote')) {
    function db_quote(string $pattern, mixed ...$args): string
    {
        $quote = static fn ($v): string => "'" . addslashes(is_scalar($v) ? (string) $v : '') . "'";

        return (string) preg_replace_callback('/\?([sliadnp])/', static function (array $m) use (&$args, $quote): string {
            $v = array_shift($args);

            return match ($m[1]) {
                's', 'l' => $quote($v),
                'i' => (string) (int) (is_scalar($v) ? $v : 0),
                'd' => (string) (float) (is_scalar($v) ? $v : 0),
                'a' => implode(', ', array_map($quote, (array) $v)),
                'n' => implode(', ', array_map(static fn ($x): string => (string) (int) (is_scalar($x) ? $x : 0), (array) $v)),
                'p' => is_scalar($v) ? (string) $v : '',
            };
        }, $pattern);
    }
}

// The other db_* helpers route through Tests\Support\DbStub: a test sets
// the closure it needs; without one they answer null / [] / 0.
if (!function_exists('db_query')) {
    function db_query(string $query, mixed ...$params): mixed
    {
        $fn = \Tygh\Addons\Eurosite\Tests\Support\DbStub::$query;

        return $fn !== null ? $fn($query, ...$params) : 0;
    }
}
if (!function_exists('db_get_field')) {
    function db_get_field(string $query, mixed ...$params): mixed
    {
        $fn = \Tygh\Addons\Eurosite\Tests\Support\DbStub::$getField;

        return $fn !== null ? $fn($query, ...$params) : null;
    }
}
if (!function_exists('db_get_row')) {
    function db_get_row(string $query, mixed ...$params): mixed
    {
        $fn = \Tygh\Addons\Eurosite\Tests\Support\DbStub::$getRow;

        return $fn !== null ? $fn($query, ...$params) : [];
    }
}
if (!function_exists('db_get_array')) {
    function db_get_array(string $query, mixed ...$params): mixed
    {
        $fn = \Tygh\Addons\Eurosite\Tests\Support\DbStub::$getArray;

        return $fn !== null ? $fn($query, ...$params) : [];
    }
}
if (!function_exists('db_get_fields')) {
    function db_get_fields(string $query, mixed ...$params): mixed
    {
        $fn = \Tygh\Addons\Eurosite\Tests\Support\DbStub::$getFields;

        return $fn !== null ? $fn($query, ...$params) : [];
    }
}
