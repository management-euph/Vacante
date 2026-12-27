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

namespace Tygh\Addons\Eurosite\Tests\Unit {

    use PHPUnit\Framework\TestCase;

    /**
     * A hotel's results show on its page only (Travel Core · Design A; board
     * 13b, docs/hotel-page-design-a-plan.md): the page's booking engine asks
     * with design=a and moves them under its search bar. Eurosite's own
     * results page is gone (its offer list, the terms pop-up, the search bar
     * it rendered): a search without design=a has no page. Every number of
     * rooms gets the room cards (several rooms: a card per combination of
     * rooms); the cards' terms come from offer_terms (design=a).
     */
    final class DesignAResultsWiringTest extends TestCase
    {
        /** @var array<string, mixed> */
        private array $requestBackup = [];

        protected function setUp(): void
        {
            $this->requestBackup = $_REQUEST;
        }

        protected function tearDown(): void
        {
            $_REQUEST = $this->requestBackup;
        }

        private static function addonRoot(): string
        {
            return dirname(__DIR__, 2);
        }

        private static function source(string $path): string
        {
            return (string) file_get_contents(self::addonRoot() . '/' . $path);
        }

        private static function template(): string
        {
            return (string) file_get_contents(dirname(self::addonRoot(), 3) . '/design/themes/responsive/templates/addons/eurosite/views/eurosite_booking/search.tpl');
        }

        public function testASearchWithoutDesignAHasNoPage(): void
        {
            $_REQUEST = ['hotel_id' => 'RO0099', 'product_id' => '292', 'check_in' => '2027-07-10', 'check_out' => '2027-07-17', 'adults' => '2'];

            $path = self::addonRoot() . '/controllers/frontend/eurosite_booking/search.php';
            self::assertSame([CONTROLLER_STATUS_NO_PAGE], (static fn () => include $path)());

            $search = self::source('controllers/frontend/eurosite_booking/search.php');
            self::assertLessThan(
                (int) strpos($search, 'Container::hotels()->findByProductCode('),
                (int) strpos($search, "if (!DesignA::requested(\$_REQUEST)) {\n    return [CONTROLLER_STATUS_NO_PAGE];\n}"),
                'answered before the hotel is looked up',
            );
        }

        public function testEveryNumberOfRoomsGetsTheCards(): void
        {
            $search = self::source('controllers/frontend/eurosite_booking/search.php');

            self::assertStringContainsString("\$designOffers[] = ['offer' => \$offer, 'key' => OfferContextStore::keyFor(\$offer)];", $search);
            self::assertStringContainsString('$designA = DesignARates::view($designOffers, $cartProductId, $checkIn, $checkOut, $occupancy);', $search);
            self::assertStringContainsString("if ((\$designA['rooms'] ?? []) !== []) {", $search, 'nothing bookable (all stop sale): no offers');
            self::assertStringContainsString("\$view->assign('travel_design_a_results', \$designAResults);", $search);
            self::assertStringNotContainsString('$roomCount === 1', $search);
            foreach (['fn_travel_core_render_booking_engine', 'booking_engine_html', "'eurosite_results'", 'eurosite_return_product_id', 'LocationLine', 'Container::countries()', 'productInfoCache()'] as $old) {
                self::assertStringNotContainsString($old, $search, $old);
            }
        }

        public function testTheTemplateIsTheHotelPagesResultsOnly(): void
        {
            $src = self::template();

            $at = [];
            foreach ([
                'wrapper' => '<div class="travel-search-form-wrapper"></div>',
                'error' => '{if $eurosite_search_error}',
                'cards' => '{include file="addons/travel_core/components/design_a_results.tpl" results=$travel_design_a_results}',
                'none' => '{elseif $eurosite_searched}',
            ] as $name => $needle) {
                $pos = strpos($src, $needle);
                self::assertIsInt($pos, $name);
                $at[$name] = $pos;
            }
            $sorted = $at;
            asort($sorted);
            self::assertSame(array_keys($at), array_keys($sorted), 'an empty search bar wrapper, then why none, the cards, or no offers');

            foreach (['booking_engine_html', 'eurosite_results', 'info-modal', 'travel_i18n.tpl', '{script', 'travel-offer-card', 'eurosite-hotel-group'] as $old) {
                self::assertStringNotContainsString($old, $src, $old);
            }
            self::assertFileDoesNotExist(dirname(self::addonRoot(), 3) . '/js/addons/eurosite/search-results.js');
        }

        public function testTheTermsEndpointAnswersTheCardOnly(): void
        {
            $terms = self::source('controllers/frontend/eurosite_booking/offer_terms.php');

            self::assertStringContainsString("\$snapshot = \$offerKey !== '' && DesignA::requested(\$_REQUEST) ? OfferContextStore::get(\$offerKey) : null;", $terms);
            self::assertStringContainsString("echo json_encode(['sections' => [], 'error' => 'offer_expired']);", $terms);
            self::assertSame(1, substr_count($terms, "echo json_encode(['sections' => DesignARates::termsSections(\$fees, \$paymentLines, \$currency, \$texts, TravelCoreConfig::getDateFormat())], JSON_UNESCAPED_UNICODE);"));
            self::assertStringContainsString("    // The fees are confirmed at booking; the payment terms still show.\n    \$fees = [];", $terms, 'Eurosite down');
            foreach (["'success'", "'cancellation'  =>", "'payment_lines'", "'unavailable'   => true"] as $old) {
                self::assertStringNotContainsString($old, $terms, $old);
            }
        }
    }
}
