<?php

declare(strict_types=1);

namespace {
    if (!defined('BOOTSTRAP')) {
        define('BOOTSTRAP', true);
    }
    if (!defined('CONTROLLER_STATUS_NO_PAGE')) {
        define('CONTROLLER_STATUS_NO_PAGE', 'no_page');
    }

    require_once dirname(__DIR__, 3) . '/src/Services/ServiceLoader.php';

    if (!function_exists('_nvt_get_security_service')) {
        /** The main novoton_booking controller defines it before including a mode. */
        function _nvt_get_security_service(): \Tygh\Addons\NovotonHolidays\Services\SecurityServiceInterface
        {
            return _nvt_security_service();
        }
    }
}

namespace Tygh\Addons\NovotonHolidays\Tests\Unit\Schema {

    use PHPUnit\Framework\TestCase;
    use Tygh\Addons\NovotonHolidays\Services\Container;
    use Tygh\Addons\NovotonHolidays\Tests\Support\DbStub;

    /**
     * A hotel's results show on its page only (Travel Core · Design A): the
     * page's booking engine asks with design=a and moves the results under
     * its search bar. Novoton's own results page and its cards are gone, so a
     * hotel search without design=a has no page (no redirect for old links).
     * The search builds the room cards from the rows (one room), or groups
     * the rooms by their guests when every room has rates (several rooms,
     * boards 13c); else the results say which room has none. No rates: the
     * other dates found, on the hotel page, or the request to hear about
     * alternatives.
     */
    final class DesignAResultsWiringTest extends TestCase
    {
        private const string TPL = 'templates/addons/novoton_holidays/views/novoton_booking/search.tpl';

        private const string CONTROLLER = '/controllers/frontend/novoton_booking/search.php';

        /** @var array<string, mixed> */
        private array $requestBackup = [];

        protected function setUp(): void
        {
            $this->requestBackup = $_REQUEST;
            DbStub::reset();
            Container::getInstance()->reset();
        }

        protected function tearDown(): void
        {
            $_REQUEST = $this->requestBackup;
            DbStub::reset();
            Container::getInstance()->reset();
        }

        private static function addonRoot(): string
        {
            return dirname(__DIR__, 3);
        }

        private static function controller(): string
        {
            return (string) file_get_contents(self::addonRoot() . self::CONTROLLER);
        }

        private static function template(string $theme): string
        {
            return (string) file_get_contents(dirname(__DIR__, 6) . '/design/themes/' . $theme . '/' . self::TPL);
        }

        public function testAHotelSearchWithoutDesignAHasNoPage(): void
        {
            $_REQUEST = ['hotel_id' => '4535', 'check_in' => '2027-07-10', 'nights' => '7', 'adults' => '2'];

            $dbTouched = false;
            $spy = static function () use (&$dbTouched) {
                $dbTouched = true;
                return null;
            };
            DbStub::$getRow = $spy;
            DbStub::$getField = $spy;
            DbStub::$getArray = $spy;
            DbStub::$query = $spy;

            $path = self::addonRoot() . self::CONTROLLER;
            self::assertSame([CONTROLLER_STATUS_NO_PAGE], (static fn () => include $path)());
            self::assertFalse($dbTouched, 'answered before any search');
        }

        public function testTheGateComesBeforeTheSearchAndKeepsTheLandingSearch(): void
        {
            $controller = self::controller();

            $gate = strpos($controller, "if (TypeCoerce::toString(\$searchParams['hotel_id'] ?? '') !== '' && !DesignA::requested(\$_REQUEST)) {\n        return [CONTROLLER_STATUS_NO_PAGE];\n    }");
            self::assertIsInt($gate);
            self::assertLessThan((int) strpos($controller, '$normalizer->normalizeAsDto('), $gate);
            // A search without a hotel (the landing pages' bar) still goes on
            // to the product search.
            self::assertStringContainsString("return [CONTROLLER_STATUS_REDIRECT, 'products.search?' . http_build_query(\$redirect_params)];", $controller);
            // The hotel page has its own search bar.
            self::assertStringNotContainsString('booking_engine_html', $controller);
            self::assertStringNotContainsString('fn_travel_core_render_booking_engine', $controller);
        }

        public function testTheSearchBuildsTheCardsForOneRoom(): void
        {
            $controller = self::controller();

            self::assertStringContainsString("if (\$results !== [] && !\$searchResult['is_multi_room']) {", $controller);
            // While a booking is being changed, the option it has is marked (Unit\Booking\ChosenNowTest).
            self::assertStringContainsString("\$view->assign('travel_design_a_results', fn_travel_core_mark_current_choice(DesignARates::view(\$results, \$novotonParams), [", $controller);
            self::assertLessThan(
                strpos($controller, 'DesignARates::view('),
                (int) strpos($controller, '$formatter->assignToView('),
                'after the other view variables',
            );
        }

        public function testSeveralRoomsAreGroupedWhenEveryRoomHasRates(): void
        {
            $controller = self::controller();

            self::assertStringContainsString("} elseif (\$searchResult['is_multi_room']\n            && DesignARates::everyRoomPriced(\$searchResult['all_room_results'], \$novotonParams)) {", $controller);
            self::assertStringContainsString("\$view->assign('travel_design_a_groups', DesignARates::groupsView(\$searchResult['all_room_results'], \$novotonParams));", $controller);
            self::assertStringContainsString("\$view->assign('travel_design_a_book', DesignARates::bookForm(\$novotonParams, TypeCoerce::toString(Registry::get('config.current_location'))));", $controller);
            self::assertStringContainsString('use Tygh\\Registry;', $controller);
        }

        public function testOtherDatesAreSearchedOnTheHotelPage(): void
        {
            $controller = self::controller();

            self::assertStringContainsString("\$view->assign('novoton_alternative_url', HotelPageUrl::forStay(\$query->productId, [", $controller);
            self::assertStringContainsString("'check_in' => \$altResult['check_in'],", $controller);
            self::assertStringContainsString("'rooms_data' => \$novotonParams['rooms_data'],", $controller);
        }

        public function testTheTemplateIsTheHotelPagesResultsOnly(): void
        {
            $src = self::template('responsive');
            self::assertSame($src, self::template('nova_theme'), 'nova_theme must match (composer mirror)');

            // The engine keeps what follows the wrapper: an empty wrapper
            // first, then everything shown (the debug lines too).
            $wrapper = strpos($src, '<div class="travel-search-form-wrapper novoton-search-form-wrapper"></div>');
            self::assertIsInt($wrapper);
            self::assertGreaterThan($wrapper, (int) strpos($src, '{if $novoton_debug}'));

            $at = [];
            foreach ([
                'groups' => '{if $travel_design_a_groups}',
                'cards' => '{elseif $travel_design_a_results}',
                'rooms' => '{elseif $is_multi_room_search && !$no_availability_message}',
                'dates' => '{elseif $no_availability_message && $alternative_results && $alternative_results|count > 0}',
                'nothing' => '{elseif $no_availability_message}',
            ] as $name => $needle) {
                $pos = strpos($src, $needle);
                self::assertIsInt($pos, $name);
                $at[$name] = $pos;
            }
            self::assertSame(array_values($at), array_values(array_unique($at)));
            $sorted = $at;
            asort($sorted);
            self::assertSame(array_keys($at), array_keys($sorted), 'several rooms first, then one room, then what has no rates');
            self::assertStringContainsString('{include file="addons/travel_core/components/design_a_groups.tpl" groups=$travel_design_a_groups book=$travel_design_a_book}', $src);
            self::assertStringContainsString('{include file="addons/travel_core/components/design_a_results.tpl" results=$travel_design_a_results}', $src);
        }

        public function testWhatHasNoRatesStaysOnTheHotelPage(): void
        {
            $src = self::template('responsive');

            // The room without rates: up to the page's own search bar (no
            // history.back(), which left the hotel page).
            self::assertStringContainsString('<a href="#travel-booking-root" class="travel-offer-book-btn">', $src);
            self::assertStringNotContainsString('history.back', $src);
            self::assertStringContainsString('{__("novoton_holidays.mr_room", ["[num]" => $problem_room.num])}', $src);
            // Other dates: the hotel page with them.
            self::assertStringContainsString('<a href="{$novoton_alternative_url|fn_url}" class="novoton-alt-cta">', $src);
            // The request sends the rooms searched (rooms, not num_rooms: the
            // sanitiser reads rooms) so the guest comes back to them.
            self::assertStringContainsString('<input type="hidden" name="rooms" value="{$novoton_params.num_rooms}">', $src);
            self::assertStringContainsString('<input type="hidden" name="children_ages" value="{$novoton_params.children_ages}">', $src);
            self::assertStringContainsString('<input type="hidden" name="rooms_data" value="{$novoton_params.rooms_data_json|escape:\'html\'}">', $src);
            self::assertStringNotContainsString('name="num_rooms"', $src);
        }

        public function testTheOldResultsPageIsGone(): void
        {
            $src = self::template('responsive');
            foreach ([
                'novoton_booking.search', 'booking_engine_html', 'travel-offer-card', 'multi-room-selection',
                'multi-room-booking-form', 'info-modal', 'openInfoModal', 'novoton-early-banner',
                'search-results.js', 'dob-validation.js', 'travel_i18n.tpl', 'travel-hotel-header',
            ] as $old) {
                self::assertStringNotContainsString($old, $src, $old);
            }

            $repo = dirname(__DIR__, 7);
            self::assertFileDoesNotExist($repo . '/addon-novoton-holidays/js/addons/novoton_holidays/search-results.js');
            self::assertFileDoesNotExist($repo . '/addon-travel-core/js/addons/travel_core/multiroom-booking.js');
            foreach (['responsive', 'nova_theme'] as $theme) {
                $nvtHook = (string) file_get_contents($repo . "/addon-novoton-holidays/design/themes/{$theme}/templates/addons/novoton_holidays/hooks/index/scripts.post.tpl");
                self::assertStringNotContainsString('search-results.js', $nvtHook, $theme);
                $coreHook = (string) file_get_contents($repo . "/addon-travel-core/design/themes/{$theme}/templates/addons/travel_core/hooks/index/scripts.post.tpl");
                self::assertStringNotContainsString('multiroom-booking.js', $coreHook, $theme);
            }
        }

        public function testTheBookingConfigSkipsTheHotelPage(): void
        {
            $repo = dirname(__DIR__, 7);
            foreach (['responsive', 'nova_theme'] as $theme) {
                $hook = (string) file_get_contents($repo . "/addon-novoton-holidays/design/themes/{$theme}/templates/addons/novoton_holidays/hooks/index/scripts.post.tpl");
                self::assertStringContainsString(
                    '{if $_nvt_dispatch|substr:0:8 == \'novoton_\' || $_nvt_dispatch|substr:0:8 == \'checkout\' || $_nvt_dispatch == \'\'}',
                    $hook,
                    $theme,
                );
                // A flag nothing assigned kept a dead hotel-page branch.
                self::assertStringNotContainsString('$is_hotel_product', $hook, $theme);
            }
        }

        public function testTheFormatterAssignsOnlyWhatTheResultsShow(): void
        {
            $php = (string) file_get_contents(self::addonRoot() . '/src/Services/SearchResultFormatter.php');

            foreach (['assignCurrency', 'assignHotelDisplay', 'assignMeta', 'assignCalendarPrices', "assign('hotel_url'", "assign('page_title'"] as $old) {
                self::assertStringNotContainsString($old, $php, $old);
            }
            self::assertStringContainsString("assign('hotel_season_from'", $php);
            self::assertStringContainsString("assign('is_multi_room_search', true)", $php);
        }
    }
}
