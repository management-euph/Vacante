<?php

declare(strict_types=1);

namespace {
    if (!defined('BOOTSTRAP')) {
        define('BOOTSTRAP', true);
    }
    if (!defined('CONTROLLER_STATUS_NO_PAGE')) {
        define('CONTROLLER_STATUS_NO_PAGE', 'no_page');
    }
}

namespace Tygh\Addons\SphinxHolidays\Tests\Unit\Schema {

    use PHPUnit\Framework\TestCase;
    use Tygh\Addons\SphinxHolidays\Tests\Support\DbStub;

    /**
     * A hotel's results show on its page only (Travel Core · Design A): the
     * page's booking engine asks with design=a and moves them under its search
     * bar. Sphinx's own results page is gone (its offer list and the cards its
     * poll script drew, the terms pop-up, the search bar it rendered): a search
     * without design=a has no page. Every number of rooms gets the room cards
     * (several rooms: one offer books them all, a card per combination of
     * rooms), at once from the cache or a finished search, else as the poll
     * (design=a) brings them; the cards' terms come from offer_terms
     * (design=a). No rooms: the nearby dates and the request to hear about
     * alternatives.
     */
    final class DesignAResultsWiringTest extends TestCase
    {
        /** @var array<string, mixed> */
        private array $requestBackup = [];

        protected function setUp(): void
        {
            $this->requestBackup = $_REQUEST;
            DbStub::reset();
        }

        protected function tearDown(): void
        {
            $_REQUEST = $this->requestBackup;
            DbStub::reset();
        }

        private static function source(string $path): string
        {
            return (string) file_get_contents(dirname(__DIR__, 3) . '/' . $path);
        }

        private static function theme(string $path): string
        {
            return (string) file_get_contents(dirname(__DIR__, 6) . '/design/themes/responsive/templates/addons/sphinx_holidays/' . $path);
        }

        private static function script(): string
        {
            return (string) file_get_contents(dirname(__DIR__, 6) . '/js/addons/sphinx_holidays/search-results.js');
        }

        public function testASearchWithoutDesignAHasNoPage(): void
        {
            $_REQUEST = ['hotel_id' => '59833', 'product_id' => '112', 'check_in' => '2027-07-10', 'check_out' => '2027-07-17', 'adults' => '2'];

            $touched = false;
            $spy = static function () use (&$touched) {
                $touched = true;

                return null;
            };
            DbStub::$getRow = $spy;
            DbStub::$getField = $spy;
            DbStub::$getArray = $spy;
            DbStub::$query = $spy;

            $path = dirname(__DIR__, 3) . '/controllers/frontend/sphinx_booking/search.php';
            self::assertSame([CONTROLLER_STATUS_NO_PAGE], (static fn () => include $path)());
            self::assertFalse($touched, 'answered before the hotel is looked up');
        }

        public function testTheGateComesFirstAndThePageHasNoSearchBarOfItsOwn(): void
        {
            $search = self::source('controllers/frontend/sphinx_booking/search.php');

            $gate = strpos($search, "if (!DesignA::requested(\$_REQUEST)) {\n    return [CONTROLLER_STATUS_NO_PAGE];\n}");
            self::assertIsInt($gate);
            self::assertLessThan((int) strpos($search, 'try {'), $gate);
            foreach ([
                'fn_travel_core_render_booking_engine', 'booking_engine_html', 'calendar_prices',
                'sphinx_client_params_json', 'sphinx_client_config_json', '$sxLbl',
                'count($occupancy) === 1', "'sphinx_search_results'", "'sphinx_search_id'",
                'OfferLocation', 'HotelHeaderFactory', "assign('travel_hotel_header'",
            ] as $old) {
                self::assertStringNotContainsString($old, $search, $old);
            }
            // The no-results request form still posts the hotel's name.
            self::assertStringContainsString("\$view->assign('sphinx_hotel_name', \$hotel_name);", $search);
        }

        public function testEveryNumberOfRoomsGetsTheCards(): void
        {
            $search = self::source('controllers/frontend/sphinx_booking/search.php');

            // The room of a booking being changed is marked on what this guest
            // sees, never in the rows kept for everybody.
            self::assertSame(1, substr_count($search, "\$view->assign('travel_design_a_results', fn_travel_core_mark_current_choice(DesignARates::view(\$cachedResults, \$templateParams), \$templateParams));"), 'the cache hit');
            self::assertSame(1, substr_count($search, "\$view->assign('travel_design_a_results', fn_travel_core_mark_current_choice(DesignARates::view(\$initialResults, \$templateParams), \$templateParams));"), 'the finished search');
            self::assertStringContainsString("'design_a' => \$templateParams,", $search, 'the poll builds the cards for the same search');
            self::assertStringContainsString("\$view->assign('sphinx_design_a_live', [", $search);
            self::assertStringContainsString('DesignA::PARAM => DesignA::VALUE,', $search);
            // The rooms as the page searched them ride the cards' links, so a
            // way back to the hotel page finds each room's guests.
            self::assertStringContainsString("'rooms_data' => RequestCoerce::string(\$_REQUEST, 'rooms_data'),", $search);
            self::assertStringContainsString("'rooms_data' => TypeCoerce::toString(\$this->search['rooms_data'] ?? ''),", self::source('src/Services/DesignARates.php'));
        }

        public function testThePollAnswersOnlyTheCards(): void
        {
            $poll = self::source('controllers/frontend/sphinx_booking/search_poll.php');

            $gate = strpos($poll, "if (\$searchId === '' || !DesignA::requested(\$_REQUEST)) {");
            $expired = strpos($poll, "if (\$designASearch === []) {");
            $api = strpos($poll, '$sharedSearch->read(');
            foreach ([$gate, $expired, $api] as $at) {
                self::assertIsInt($at);
            }
            self::assertLessThan($api, $gate, 'refused before the API is polled');
            self::assertLessThan($api, $expired, 'an expired search stops the page before the API is polled');
            self::assertStringContainsString("\$designASearch = TypeCoerce::toStringMap(\$searchMeta['design_a'] ?? null);", $poll);
            self::assertSame(4, substr_count($poll, "echo json_encode(['status' => 'error', 'done' => true, 'html' => '']);"), 'no design=a, expired, no answer, an error');
            self::assertStringContainsString('$cards = fn_travel_core_mark_current_choice(DesignARates::view($accumulated, $designASearch), $designASearch);', $poll);
            self::assertStringContainsString("\$html = \$view->fetch('addons/travel_core/components/design_a_results.tpl');", $poll);
            self::assertStringContainsString("'done' => \$terminal,", $poll);
            // The old list's answer is gone.
            self::assertStringNotContainsString("'next_cursor' =>", $poll);
            self::assertStringNotContainsString("'results' => \$slimResults", $poll);
            self::assertStringNotContainsString('OfferLocation', $poll);

            // The rows keep what the cards and the offer snapshots read (they
            // ride the session buffer and the cache), and only that.
            $start = (int) strpos($poll, '$templateFields = array_values(array_unique(array_merge([');
            self::assertGreaterThan(0, $start);
            $fields = substr($poll, $start, (int) strpos($poll, '], ', $start) - $start);
            self::assertStringContainsString('], \\Tygh\\Addons\\SphinxHolidays\\Services\\OfferSnapshotStore::SOURCE_FIELDS)));', $poll, 'the snapshot\'s fields ride along');
            foreach (["'offer_id'", "'hotel_name'", "'room_lines'", "'room_code'", "'marketing_price'", "'deal_label'", "'free_cancellation'", "'original_price'"] as $field) {
                self::assertStringContainsString($field, $fields);
            }
            foreach (["'hotel_image'", "'star_rating'", "'destination'"] as $field) {
                self::assertStringNotContainsString($field, $fields);
            }
            self::assertStringContainsString("\$result['marketing_price'] = \$cartService->applyCommission(", $poll, 'the struck price on the price\'s scale');
            self::assertStringContainsString("\$result['marketing_price'] = \$cartService->applyCommission(", self::source('controllers/frontend/sphinx_booking/search.php'));
        }

        /** Sphinx's limit on searches reached: the page says so and starts the search by itself, a few times. */
        public function testTheLimitOnSearchesIsAWaitNotAnError(): void
        {
            $search = self::source('controllers/frontend/sphinx_booking/search.php');
            $poll = self::source('controllers/frontend/sphinx_booking/search_poll.php');
            $page = self::theme('views/sphinx_booking/search.tpl');

            self::assertStringContainsString("if (\$searchState['token'] === '' && \$searchWait === 0) {", $search, 'an error only when Sphinx did not answer');
            self::assertStringContainsString("'wait' => \$searchWait,", $search);
            self::assertStringContainsString("\$givesUp = \$searchMeta['waits'] > LiveSearchLimit::MAX_WAITS;", $poll);
            self::assertStringContainsString("'status' => \$givesUp ? 'error' : 'waiting',", $poll);
            self::assertStringContainsString("'message' => __('sphinx_holidays.search_waiting'),", $poll);
            self::assertStringContainsString('data-travel-live-wait="{$sphinx_design_a_live.wait}"', $page);
            self::assertStringContainsString('data-travel-live-text="{$_sx_searching|escape:html}"', $page);
            // A search that did not finish is not "no availability".
            self::assertStringContainsString('data-unfinished="{__("sphinx_holidays.search_unfinished")|escape:html}"', $page);
            self::assertStringContainsString("{if \$sphinx_search_status == 'error'}{__(\"sphinx_holidays.search_unfinished\")|escape:html}{else}", $page);
        }

        /** Two hotels read one search: each page has an id of its own, and what a search brought is recorded once. */
        public function testTheDestinationsSearchIsShared(): void
        {
            $search = self::source('controllers/frontend/sphinx_booking/search.php');
            $poll = self::source('controllers/frontend/sphinx_booking/search_poll.php');

            self::assertStringContainsString('$opened = $sharedSearch->open($apiSearchParams, $forceRefresh);', $search);
            self::assertStringContainsString('$searchIdStr = bin2hex(random_bytes(16));', $search);
            self::assertStringNotContainsString('searchHotels(', $search);
            self::assertStringNotContainsString('getHotelResults(', $poll);
            $once = (int) strpos($poll, "if (\$searchState['total'] === null) {");
            self::assertGreaterThan(0, $once);
            foreach (['->searchFound($results,', '$livePrices->found($results,', '$livePrices->ended('] as $record) {
                self::assertGreaterThan($once, strpos($poll, $record), $record);
            }
            self::assertLessThan((int) strpos($search, 'new StayFromPrice('), (int) strpos($search, '$sharedSearch->open('), 'the search first: the page waits for it');
        }

        public function testTheTermsEndpointAnswersTheCardOnly(): void
        {
            $terms = self::source('controllers/frontend/sphinx_booking/offer_terms.php');

            self::assertStringContainsString("if (!DesignA::requested(\$_REQUEST)) {\n    echo json_encode(['sections' => []]);", $terms);
            self::assertStringContainsString("echo json_encode(['sections' => DesignARates::termsSections(\$answer, [", $terms);
            self::assertSame(5, substr_count($terms, '$respond(['), 'every answer goes through $respond');
            // The verify-backed lines the card shows.
            foreach (['verifyHotelOffer', 'TermsFormatter::lines', 'freeCancellationUntil'] as $needle) {
                self::assertStringContainsString($needle, $terms);
            }
            // What only the pop-up's timeline and debug panel read is gone.
            foreach (["'payment_rules'", "'cancellation_rules'", "'schedule_total'", 'TermsFormatter::rules', 'TermsFormatter::increments', "'debug' =>"] as $old) {
                self::assertStringNotContainsString($old, $terms, $old);
            }
        }

        public function testTheTemplateIsTheHotelPagesResultsOnly(): void
        {
            $src = self::theme('views/sphinx_booking/search.tpl');

            $at = [];
            foreach ([
                'wrapper' => '<div class="travel-search-form-wrapper"></div>',
                'cards' => '{if $travel_design_a_results}',
                'include' => '{include file="addons/travel_core/components/design_a_results.tpl" results=$travel_design_a_results}',
                'live' => '{elseif $sphinx_design_a_live}',
                'none' => 'id="sphinx-no-results"',
            ] as $name => $needle) {
                $pos = strpos($src, $needle);
                self::assertIsInt($pos, $name);
                $at[$name] = $pos;
            }
            $sorted = $at;
            asort($sorted);
            self::assertSame(array_keys($at), array_keys($sorted), 'an empty search bar wrapper, then the cards or the live ones, then no rooms');
            foreach (['data-travel-live', 'data-travel-live-url="{$sphinx_design_a_live.url|escape:html}"', 'data-travel-live-status', 'data-travel-live-results'] as $hook) {
                self::assertStringContainsString($hook, $src);
            }
            // No rooms: shown at once when the search ended empty, else kept
            // hidden for the live cards to show.
            self::assertStringContainsString("{\$_sx_show_empty = !\$travel_design_a_results && (\$sphinx_search_status == 'completed' || \$sphinx_search_status == 'error')}", $src);
            self::assertStringContainsString('id="sphinx-no-results"{if !$_sx_show_empty} hidden{/if}', $src);
            // The request comes back to the rooms searched.
            self::assertStringContainsString('<input type="hidden" name="rooms_data" value="{$sphinx_search_params.rooms_data|escape:html}">', $src);
        }

        public function testTheOldResultsPageIsGone(): void
        {
            $src = self::theme('views/sphinx_booking/search.tpl');
            foreach ([
                'booking_engine_html', 'sphinx-results-container', 'sphinx-loading-skeleton', 'travel-offer-card',
                'sphinx-offer-card', 'sphinx-terms-modal', 'sphinx-terms-link', 'data-client-params',
                'data-client-config', '{script src=', 'travel-hotel-header', 'hotel_header.tpl',
                'travel-availability-', 'style="display: none',
            ] as $old) {
                self::assertStringNotContainsString($old, $src, $old);
            }

            $js = self::script();
            foreach (['armPoll', 'renderCard', 'sphinx_booking.search_poll', 'sphinx_booking.offer_terms', 'travel:results-swapped', 'SphinxSearch', 'sphinx-terms-modal', 'innerHTML'] as $old) {
                self::assertStringNotContainsString($old, $js, $old);
            }

            $root = dirname(__DIR__, 3);
            self::assertFileDoesNotExist($root . '/src/Helpers/OfferLocation.php');
            self::assertFileDoesNotExist($root . '/src/Helpers/TermsDebug.php');
            self::assertStringNotContainsString('function findCountryNames(', self::source('src/Repository/HotelRepository.php'));
        }

        public function testTheScriptShowsNoRoomsWhenTheLiveCardsEndEmpty(): void
        {
            $js = self::script();

            self::assertStringContainsString("document.addEventListener('travel:live-done', function (event) {", $js);
            self::assertStringContainsString('if (detail.shown) return;', $js);
            self::assertStringContainsString('noResults.hidden = false;', $js);
            self::assertStringContainsString('renderAlternatives(noResults, (detail.data && detail.data.alternatives) || []);', $js);

            // The hotel page loads it.
            $hook = self::theme('hooks/index/scripts.post.tpl');
            self::assertStringContainsString('{script src="js/addons/sphinx_holidays/search-results.js"}', $hook);
            self::assertStringContainsString("substr:0:9 == 'products.'", $hook);
        }

        public function testTheBookingConfigIsSetOnSphinxPagesOnly(): void
        {
            $hook = self::theme('hooks/index/scripts.post.tpl');
            self::assertStringContainsString('{if $_sph_dispatch|substr:0:7 == \'sphinx_\'}' . "\n<script>", $hook);
            // A flag nothing assigned kept a dead hotel-page branch.
            self::assertStringNotContainsString('$is_sphinx_hotel', $hook);
        }

        public function testEveryWayBackLeadsToTheHotelPage(): void
        {
            $form = self::source('controllers/frontend/sphinx_booking/booking_form.php');
            self::assertStringContainsString('\\Tygh\\Addons\\SphinxHolidays\\Services\\HotelPageUrl::forHotel($hotel_id, $product_id, [', $form);
            self::assertStringContainsString("'rooms_data' => RequestCoerce::string(\$_REQUEST, 'rooms_data'),", $form);

            $cart = self::source('controllers/frontend/sphinx_booking/add_to_cart.php');
            self::assertStringContainsString('\\Tygh\\Addons\\SphinxHolidays\\Services\\HotelPageUrl::forProduct(TypeCoerce::toInt($product_id), [', $cart);

            $request = self::source('controllers/frontend/sphinx_booking/request_alternatives.php');
            self::assertStringContainsString("\$back_url = \\Tygh\\Addons\\SphinxHolidays\\Services\\HotelPageUrl::forHotel(\$hotel_id, RequestCoerce::int(\$_REQUEST, 'product_id'), [", $request);

            foreach ([$form, $cart, $request] as $controller) {
                self::assertStringNotContainsString('sphinx_booking.search?', $controller);
                self::assertStringNotContainsString("'sphinx_booking.search'", $controller);
            }
        }
    }
}
