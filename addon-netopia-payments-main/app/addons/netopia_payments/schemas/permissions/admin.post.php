<?php

declare(strict_types=1);

/*
 * NETOPIA Payments — admin privileges per controller mode.
 *
 * CS-Cart lets every administrator open a backend controller the permission
 * schema does not name, whatever their user group allows. Without this file
 * an admin who may not edit orders could still refund an order through
 * NETOPIA (real money) or e-mail a customer a payment link.
 *
 * A STRING privilege for every mode, never a GET/POST map: the orders
 * context menu decides whether to show an item with
 * fn_check_permissions($controller, $mode, 'admin', 'post', ...) — lowercase
 * 'post' — and a method map has no 'post' key, so the lookup falls through
 * to "no permission checking" (see fgo_invoicing's schema).
 *
 *   netopia_refund        refunds through NETOPIA            edit_order
 *   netopia_payment_link  generate / e-mail a payment link   edit_order
 *   netopia_config        "Check settings" on the payment
 *                         method screen (reads saved keys)   manage_payments
 */

defined('BOOTSTRAP') or die('Access denied');

/** @var array<string, mixed> $schema */

$schema['netopia_refund'] = [
    'modes' => [
        'process' => ['permissions' => 'edit_order'],
    ],
    'permissions' => 'edit_order',
];

$schema['netopia_payment_link'] = [
    'modes' => [
        'generate' => ['permissions' => 'edit_order'],
        'send' => ['permissions' => 'edit_order'],
    ],
    'permissions' => 'edit_order',
];

$schema['netopia_config'] = [
    'modes' => [
        'test' => ['permissions' => 'manage_payments'],
    ],
    'permissions' => 'manage_payments',
];

return $schema;
