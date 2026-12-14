<?php

declare(strict_types=1);

/**
 * The template variables of a hotel's results (search.tpl), which its page
 * (Travel Core · Design A) shows under its search bar: the rows and the
 * search, the rooms of a search of several rooms, the other dates found and,
 * when nothing is free, the hotel's season. Also the safe defaults of an
 * empty or failed search.
 *
 * @package NovotonHolidays
 * @since   3.6.0
 */

namespace Tygh\Addons\NovotonHolidays\Services;

use Tygh\Addons\NovotonHolidays\Helpers\SeasonDates;
use Tygh\Addons\TravelCore\Helpers\TypeCoerce;

class SearchResultFormatter implements SearchResultFormatterInterface
{
    /**
     * Assign all search-result template variables.
     *
     * @param list<array<string, mixed>> $results Primary result rows
     * @param array<string, mixed> $novotonParams Template params (from normalizer)
     * @param array<string, mixed> $searchResult Output from HotelAvailabilitySearcher::search()
     * @param array<string, mixed> $altResult Output from AlternativeDateSearcher::search()
     * @param array<string, mixed> $searchParams Raw (sanitized) request params
     * @param array<string, mixed> $debugLog Debug lines (empty when debug is off)
     */
    #[\Override]
    public function assignToView(
        array $results,
        array $novotonParams,
        array $searchResult,
        array $altResult,
        array $searchParams,
        array $debugLog,
    ): void {
        $view = fn_novoton_holidays_get_view();

        // ── Core results ─────────────────────────────────────────────
        $view->assign('novoton_results', $results);
        $view->assign('novoton_params', $novotonParams);

        // ── Several rooms: which of them has no rates ────────────────
        if (TypeCoerce::toBool($searchResult['is_multi_room'])) {
            $view->assign('all_room_results', $searchResult['all_room_results']);
            $view->assign('is_multi_room_search', true);
        }

        $view->assign('max_room_capacity', $searchResult['max_room_capacity'] ?? [
            'adults' => 2, 'children' => 2, 'total' => 4,
        ]);

        // ── Alternative dates ────────────────────────────────────────
        $noAvailability = TypeCoerce::toBool($searchResult['no_availability'] ?? empty($results));
        $view->assign('alternative_results', $altResult['results'] ?? []);
        $view->assign('alternative_check_in', $altResult['check_in'] ?? '');
        $view->assign('alternative_check_out', $altResult['check_out'] ?? '');
        $view->assign('no_availability_message', $noAvailability);
        $view->assign('flex_days', $novotonParams['flex_days'] ?? 0);

        // ── Nothing free: when the hotel takes guests ────────────────
        $hotelId = PriceInfoFormatter::toScalar($novotonParams['hotel_id'] ?? '');
        if ($noAvailability && $hotelId !== '') {
            $this->assignSeasonPeriod($view, Container::getInstance()->hotelPackageRepository()->findByHotelIdFull($hotelId));
        }

        // ── Debug ────────────────────────────────────────────────────
        if (!empty($debugLog)) {
            $view->assign('novoton_debug', $debugLog);
        }
    }

    /**
     * Assign safe defaults so the template renders without secondary errors.
     * Used on early-return (no check-in) and in the error boundary.
     */
    #[\Override]
    public function assignDefaults(?string $warningLangKey = null): void
    {
        $view = fn_novoton_holidays_get_view();

        $view->assign('novoton_results', []);
        $view->assign('novoton_params', [
            'check_in' => '', 'check_out' => '', 'nights' => 7,
            'adults' => 2, 'children' => [], 'children_count' => 0,
            'children_ages' => '', 'children_ages_str' => '',
            'children_ages_array' => [], 'num_rooms' => 1,
            'rooms_data' => [], 'rooms_data_json' => '[]',
            'flex_days' => 0,
            'meal_plan' => __('novoton_holidays.all_boards') ?: 'All Boards',
            'hotel_id' => '', 'product_id' => 0,
        ]);
        $view->assign('alternative_results', []);
        $view->assign('alternative_check_in', '');
        $view->assign('alternative_check_out', '');
        $view->assign('no_availability_message', true);

        if ($warningLangKey !== null && $warningLangKey !== '') {
            fn_set_notification(
                'W',
                __('warning'),
                __($warningLangKey) ?: 'Please fill in required search fields',
            );
        }
    }

    // =====================================================================
    // Internal helpers
    // =====================================================================

    /**
     * The "this hotel offers accommodation from … to …" note: the current or
     * next season window across every package (SeasonDates), empty once all
     * seasons are over. It used to read only the nested seasons.season shape
     * — not the flat list the API sends — and only the first package.
     *
     * @param \Smarty $view
     * @param list<array<string, mixed>> $packages
     */
    private function assignSeasonPeriod($view, array $packages): void
    {
        $priceinfos = [];
        foreach ($packages as $pkg) {
            if (empty($pkg['priceinfo_data'])) {
                continue;
            }
            $pi = json_decode(PriceInfoFormatter::toScalar($pkg['priceinfo_data']), true);
            if (is_array($pi)) {
                $priceinfos[] = $pi;
            }
        }
        $window = SeasonDates::window($priceinfos, date('Y-m-d'));

        $view->assign('hotel_season_from', $window['from'] ?? '');
        $view->assign('hotel_season_to', $window['to'] ?? '');
    }
}
