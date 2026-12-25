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
 * hotel page ("Travel Core Template" and its Reserve button), the
 * suppliers' own results pages (Novoton's offer list and its multi-room
 * selection, Sphinx's offer cards, availability badge and terms pop-up,
 * Eurosite's offer list), and Feature Mappings' old dashboard and list
 * (their tiles and columns, the "With selected" buttons and their notices),
 * then the delete dialog's lines about a fixed list, whose values can't be
 * deleted any more, the feature group each Feature Mappings tab chose, with
 * all that measured the chosen features against it, the Packages tab's own
 * words for what every tab checks now, and the Circuits tab's two rows for
 * what the price includes and does not include.
 *
 * A label removed later goes on the list too, and VERSION changes, so every
 * store deletes it once. Runs from init.php in the admin area, once per
 * VERSION (the self-heal stamp): an unused label harms no page meanwhile.
 */
final class RetiredLabels
{
    /** The self-heal stamp: change it whenever NAMES grows. */
    public const string VERSION = '9';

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
        // Feature Mappings' old list: its "With selected" buttons and their notices.
        'travel_core.fm_activate',
        'travel_core.fm_deactivate',
        'travel_core.fm_delete_confirm',
        'travel_core.fm_mappings_activated',
        'travel_core.fm_mappings_deactivated',
        'travel_core.fm_mappings_deleted',
        // Its old Re-seed Codes and Auto-resolve Variants buttons.
        'travel_core.fm_reseed',
        'travel_core.fm_reseed_confirm',
        'travel_core.fm_reseeded',
        'travel_core.fm_resolve_variants',
        'travel_core.fm_resolve_confirm',
        'travel_core.fm_variants_resolved',
        // Its old dashboard: the grid's columns, chips and tiles, the list's header.
        'travel_core.fm_col_mapped',
        'travel_core.fm_col_no_variant',
        'travel_core.fm_col_auto',
        'travel_core.fm_col_cs_feature',
        'travel_core.fm_col_provider_aliases',
        'travel_core.fm_chip_unused',
        'travel_core.fm_derived',
        'travel_core.fm_auto_hint',
        'travel_core.fm_tile_mappings',
        'travel_core.fm_tile_mappings_hint',
        'travel_core.fm_tile_no_variant',
        'travel_core.fm_tile_no_variant_hint',
        'travel_core.fm_tile_aliases',
        'travel_core.fm_tile_raw_hint',
        'travel_core.fm_list_count',
        'travel_core.fm_list_assigned',
        'travel_core.fm_list_no_variant',
        'travel_core.fm_no_variant',
        'travel_core.fm_not_configured',
        'travel_core.fm_attention_no_feature',
        'travel_core.fmh_intro',
        // A fixed list's Delete: its "Delete [count]" button and its dialog's lines.
        'travel_core.fml_delete_count',
        'travel_core.fml_del_fixed_one',
        'travel_core.fml_del_fixed',
        'travel_core.fml_del_hotels_keep_one',
        'travel_core.fml_del_hotels_keep',
        'travel_core.fml_del_hotels_lose_one',
        'travel_core.fml_del_hotels_lose',
        'travel_core.fml_del_kept_one',
        'travel_core.fml_del_kept',
        // Feature Mappings' feature group per tab: its list, the check of the chosen
        // features against it, and what marked one outside it.
        'travel_core.fm_outside_group',
        'travel_core.fm_outside_group_none',
        'travel_core.fmc_group',
        'travel_core.fmc_group_any',
        'travel_core.fmh_group',
        'travel_core.fmp_group',
        'travel_core.fm_group_hint',
        'travel_core.fmh_attention_outside',
        'travel_core.fm_optgroup_chosen',
        'travel_core.fm_change_group',
        'travel_core.fg_check_any',
        'travel_core.fg_check_empty',
        'travel_core.fg_check_all_in',
        'travel_core.fg_check_one_in',
        'travel_core.fg_check_out',
        'travel_core.fg_check_out_one',
        'travel_core.fg_check_one_out',
        'travel_core.fg_home_all',
        'travel_core.fg_home_one',
        'travel_core.fg_use',
        'travel_core.fg_tag_out',
        'travel_core.fg_tag_out_none',
        'travel_core.fg_change',
        // Feature Mappings › Packages' own words for a single checkbox and for a
        // feature that holds a hotel detail: every tab says both the same way now.
        'travel_core.fmp_style_checkbox',
        'travel_core.fmp_hotel_detail',
        // Transport and month values linked by hand: a sync finds or makes them by
        // name now (FeatureValueWriter::knownVariants()).
        'travel_core.fmc_not_linked',
        'travel_core.fmc_month_hint',
        'travel_core.fgu_not_linked_transport',
        'travel_core.fgu_not_linked_month',
        'travel_core.fga_skips_not_linked',
        'travel_core.fga_partly',
        'travel_core.fga_months',
        // The hotel detail Location, and the note that Region and City were
        // written by name: they have values and suppliers like the others now.
        'travel_core.fmh_field_resort',
        'travel_core.fmh_note_by_name',
        'travel_core.fmd_by_name_providers',
        // What a circuit's price includes and does not: on its page, no feature
        'travel_core.fmc_field_included',
        'travel_core.fmc_field_not_included',
        'travel_core.fmc_rule_included',
        'travel_core.fmc_rule_not_included',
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
