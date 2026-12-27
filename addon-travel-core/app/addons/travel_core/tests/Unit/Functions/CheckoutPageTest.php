<?php

declare(strict_types=1);

namespace {
    if (!defined('BOOTSTRAP')) {
        define('BOOTSTRAP', true);
    }

    require_once dirname(__DIR__, 3) . '/functions/booking_change.php';
    require_once dirname(__DIR__, 3) . '/functions/checkout_page.php';
}

namespace Tygh\Addons\TravelCore\Tests\Unit\Functions {

    use PHPUnit\Framework\Attributes\CoversNothing;
    use PHPUnit\Framework\Attributes\RunInSeparateProcess;
    use PHPUnit\Framework\TestCase;
    use Tygh\Addons\TravelCore\Tests\Support\BookingLines;
    use Tygh\Addons\TravelCore\ViewModels\CheckoutPageFactory;

    /**
     * fn_travel_core_checkout_page() answers once: the hook that prints it
     * runs for every line of the order summary, and the page needs one step
     * bar. "Once" lasts as long as the process, so each case has its own.
     */
    #[CoversNothing]
    final class CheckoutPageTest extends TestCase
    {
        /** @param array<array-key, mixed> $lines */
        private static function cart(array $lines): void
        {
            $_SESSION = ['auth' => ['user_id' => 0], 'cart' => ['products' => $lines]];
        }

        #[RunInSeparateProcess]
        public function testTheFirstLineOfTheSummaryPrintsThePageAndTheOthersNothing(): void
        {
            $lines = [3044526915 => BookingLines::novoton(), 11 => BookingLines::product()];
            self::cart($lines);

            $page = \fn_travel_core_checkout_page();

            self::assertSame(CheckoutPageFactory::build($lines), $page, 'made from the whole cart, not from the line');
            self::assertSame(['first' => 'Ion', 'last' => 'Popescu'], $page['contact'] ?? null);
            self::assertSame([], \fn_travel_core_checkout_page(), 'the second line');
            self::assertSame([], \fn_travel_core_checkout_page(), 'and any other');
        }

        #[RunInSeparateProcess]
        public function testACartWithoutABookingPrintsNothing(): void
        {
            self::cart([11 => BookingLines::product(), 12 => BookingLines::balance()]);

            self::assertSame([], \fn_travel_core_checkout_page());
        }

        #[RunInSeparateProcess]
        public function testASessionWithoutACartPrintsNothing(): void
        {
            $_SESSION = [];

            self::assertSame([], \fn_travel_core_checkout_page());
        }
    }
}
