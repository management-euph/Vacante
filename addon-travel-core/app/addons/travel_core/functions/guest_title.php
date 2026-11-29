<?php

declare(strict_types=1);

/**
 * Travel Core — a guest's title (see Services\GuestTitle).
 *
 * The procedural face for the booking-form templates and the order displays
 * of every provider, e.g.
 *   {$_t_opts = fn_travel_core_guest_title_options('adult', $_t_now)}
 *   {fn_travel_core_guest_title_label($guest.title)} {$guest.name}
 *
 * A value a template reads may be null (a guest stored before titles): it
 * reads as no title instead of stopping the page.
 *
 * @package TravelCore
 */

use Tygh\Addons\TravelCore\Helpers\TypeCoerce;
use Tygh\Addons\TravelCore\Services\GuestTitle;

defined('BOOTSTRAP') or die('Access denied');

/**
 * The title select's options, code => label in the current language:
 * $type 'child' a child's (boy, girl), anything else an adult's (Mr, Mrs,
 * Ms, Miss). $current, the guest's code, stays the value of a label it
 * shares with others ("Dna.").
 *
 * @return array<string, string>
 */
function fn_travel_core_guest_title_options(string $type, mixed $current = ''): array
{
    return GuestTitle::options(
        $type,
        TypeCoerce::toString($current),
        static fn (string $key): string => TypeCoerce::toString(__($key)),
    );
}

/** One code's label, '' for no code: in $lang, or in the current language when ''. */
function fn_travel_core_guest_title_label(mixed $code, string $lang = ''): string
{
    $translate = $lang === ''
        ? static fn (string $key): string => TypeCoerce::toString(__($key))
        : static fn (string $key): string => TypeCoerce::toString(__($key, [], $lang));

    return GuestTitle::label(TypeCoerce::toString($code), $translate);
}
