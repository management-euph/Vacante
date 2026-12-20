<?php

/**
 * CS-Cart's fn_log_event(), recording what it is given. Loaded only by
 * CsCartLoggerTest, in its own PHP process.
 */

declare(strict_types=1);

/** @var list<array{type: string, action: string, data: array<string, mixed>}> $GLOBALS['netopia_log_events'] */
$GLOBALS['netopia_log_events'] = [];

/**
 * @param array<string, mixed> $data
 */
function fn_log_event(string $type, string $action, array $data = []): void
{
    $GLOBALS['netopia_log_events'][] = ['type' => $type, 'action' => $action, 'data' => $data];
}
