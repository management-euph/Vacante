<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Install;

use Tygh\Addons\TravelCore\Helpers\TypeCoerce;

/**
 * Labels nothing asks for any more, deleted from the store's database.
 *
 * The add-ons' language seeders (LanguageDelivery) add and update labels,
 * never delete them, so a label removed from an add-on's language files
 * (lang_keys.php, the .po files, addon.xml) stays in every store that had
 * it. These went with the pages that used them (Dec 2026): the classic
 * hotel page ("Travel Core Template" and its Reserve button) and the
 * suppliers' own results pages (Novoton's offer list and its multi-room
 * selection, Sphinx's offer cards, availability badge and terms pop-up,
 * Eurosite's offer list).
 *
 * A label removed later goes on the list too, and VERSION changes, so every
 * store deletes it once. Runs from init.php in the admin area, once per
 * VERSION (the self-heal stamp): an unused label harms no page meanwhile.
 */
final class RetiredLabels
{
    /** The self-heal stamp: change it whenever NAMES grows. */
    public const string VERSION = '1';

    /** @var list<string> */
    public const array NAMES = [
        // The classic hotel page: its name in the template dropdown, its button.
        'travelcore_template',
        'travel_core.reserve_now',
        // Novoton's results page and its multi-room selection.
        'novoton_holidays.mr_prices_note',
        'novoton_holidays.mr_not_chosen',
        'novoton_holidays.mr_progress',
        'novoton_holidays.mr_rooms_left',
        'novoton_holidays.mr_book_all',
        'novoton_holidays.mr_same_guests',
        'novoton_holidays.mr_next_room',
        'novoton_holidays.mr_your_selection',
        'novoton_holidays.mr_savings',
        'novoton_holidays.mr_guest_details_next',
        'novoton_holidays.mr_room_unnamed',
        'novoton_holidays.mr_whole_stay',
        'novoton_holidays.additional_information',
        'novoton_holidays.select_room_types',
        'novoton_holidays.select_room_type_for_each',
        'novoton_holidays.total_for_all_rooms',
        'novoton_holidays.price_for_stay',
        'novoton_holidays.payment_terms_apply',
        'novoton_holidays.cancellation_terms_apply',
        'novoton_holidays.payment_and_cancellation_terms_apply',
        'novoton_holidays.includes_taxes',
        'novoton_holidays.book',
        'novoton_holidays.room_details',
        'novoton_holidays.no_rooms_available',
        'novoton_holidays.available_rooms',
        'novoton_holidays.reservation_on_request',
        'novoton_holidays.confirmation_48h',
        'novoton_holidays.free_cancellation_until',
        'novoton_holidays.go_back',
        'novoton_holidays.note',
        'novoton_holidays.nearby_dates_available',
        'novoton_holidays.rooms_short',
        'novoton_holidays.cancellation_and_payment_terms',
        'novoton_holidays.off',
        // Sphinx's results page: its cards, availability badge and terms pop-up.
        'sphinx_holidays.available',
        'sphinx_holidays.offer',
        'sphinx_holidays.offers',
        'sphinx_holidays.instant_confirmation',
        'sphinx_holidays.includes_taxes',
        'sphinx_holidays.stars_rating',
        'sphinx_holidays.cancellation_and_payment_terms',
        'sphinx_holidays.terms_due_by',
        'sphinx_holidays.terms_penalty',
        'sphinx_holidays.terms_non_refundable',
        'sphinx_holidays.sx_room',
        'sphinx_holidays.sx_adults_one',
        'sphinx_holidays.sx_adults_many',
        'sphinx_holidays.sx_children_one',
        'sphinx_holidays.sx_children_many',
        'sphinx_holidays.sx_total_for_rooms',
        'sphinx_holidays.terms_loading',
        // Eurosite's results page: its offer list.
        'eurosite.cancellation_and_payment_terms',
        'eurosite.book_now',
        'eurosite.stop_sale',
        'eurosite.total_for_rooms',
    ];

    /** @param string $tablePrefix the store's table prefix (config.table_prefix) */
    public static function run(string $tablePrefix): void
    {
        db_query('DELETE FROM ?:language_values WHERE name IN (?a)', self::NAMES);
        // The source texts CS-Cart keeps for its translations, where it keeps them.
        if (self::tableExists($tablePrefix . 'original_values')) {
            db_query(
                'DELETE FROM ?:original_values WHERE msgctxt IN (?a)',
                array_map(static fn (string $name): string => 'Languages::' . $name, self::NAMES),
            );
        }
    }

    private static function tableExists(string $name): bool
    {
        return TypeCoerce::toString(db_get_field('SHOW TABLES LIKE ?s', addcslashes($name, '_%\\'))) !== '';
    }
}
