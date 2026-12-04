<?php

declare(strict_types=1);

namespace {
    // The procedural hook functions, in the GLOBAL namespace as CS-Cart loads
    // them (pattern: CalculateCartItemsTest).
    if (!defined('BOOTSTRAP')) {
        define('BOOTSTRAP', true);
    }

    require_once dirname(__DIR__, 3) . '/src/Services/ServiceLoader.php';
    require_once dirname(__DIR__, 3) . '/functions/formatting.php';
    require_once dirname(__DIR__, 3) . '/hooks/cart_hooks.php';

    if (!function_exists('fn_set_notification')) {
        /** Records CS-Cart notifications (same shape as CalculateCartItemsTest's). */
        function fn_set_notification(string $type, string $title, string $message = ''): void
        {
            $GLOBALS['__nvt_test_notifications'][] = [$type, $title, $message];
        }
    }

    if (!function_exists('fn_url')) {
        function fn_url(string $url = ''): string
        {
            return 'admin.php?dispatch=' . $url;
        }
    }
}

namespace Tygh\Addons\NovotonHolidays\Tests\Unit\Hooks {

    use PHPUnit\Framework\TestCase;
    use Tygh\Addons\NovotonHolidays\Services\ConfigProvider;
    use Tygh\Addons\NovotonHolidays\Services\Container;
    use Tygh\Addons\NovotonHolidays\Tests\Support\DbStub;
    use Tygh\Registry;

    /**
     * While no root category is chosen for hotels (or the chosen one was
     * deleted), no hotel becomes a product: every Novoton admin page and the
     * add-on's settings page say so, other pages do not.
     */
    final class RootCategoryNoticeTest extends TestCase
    {
        /** @var list<string> */
        private array $counted = [];

        private ?string $method = null;

        protected function setUp(): void
        {
            DbStub::reset();
            Container::getInstance()->reset();
            Registry::set('addons.novoton_holidays', []);
            ConfigProvider::reset();
            $GLOBALS['__nvt_test_notifications'] = [];
            $this->method = isset($_SERVER['REQUEST_METHOD']) && is_string($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : null;
            $_SERVER['REQUEST_METHOD'] = 'GET';

            // Hotel #500 exists (below Catalog #12); every country has 2 hotels waiting.
            DbStub::$getField = function (string $query, mixed ...$params): ?string {
                if (str_contains($query, 'SELECT id_path FROM ?:categories')) {
                    return ($params[0] ?? null) === 500 ? '12/500' : null;
                }
                if (str_starts_with($query, 'SELECT COUNT(*) FROM ?:novoton_hotels')) {
                    $this->counted[] = $query;

                    return '2';
                }

                return null;
            };
        }

        protected function tearDown(): void
        {
            DbStub::reset();
            Container::getInstance()->reset();
            Registry::set('addons.novoton_holidays', []);
            ConfigProvider::reset();
            unset($GLOBALS['__nvt_test_notifications'], $_REQUEST['addon']);
            if ($this->method === null) {
                unset($_SERVER['REQUEST_METHOD']);
            } else {
                $_SERVER['REQUEST_METHOD'] = $this->method;
            }
        }

        private static function chooseRoot(int $categoryId): void
        {
            Registry::set('addons.novoton_holidays', ['hotels_category_id' => (string) $categoryId]);
            ConfigProvider::reset();
        }

        /** @return list<array{0: string, 1: string, 2: string}> */
        private static function notices(): array
        {
            /** @var list<array{0: string, 1: string, 2: string}> $notices */
            $notices = $GLOBALS['__nvt_test_notifications'] ?? [];

            return $notices;
        }

        public function testEveryNovotonPageWarnsWhileNoRootIsChosen(): void
        {
            fn_novoton_holidays_root_category_notice('novoton_holidays.manage');

            self::assertCount(1, self::notices());
            self::assertSame('W', self::notices()[0][0]);
            self::assertSame('novoton_holidays.categories_no_root', self::notices()[0][2]);
            self::assertNotSame([], $this->counted, 'it counts the hotels waiting');
        }

        public function testADeletedRootIsNamedAsSuch(): void
        {
            self::chooseRoot(777);

            fn_novoton_holidays_root_category_notice('novoton_hotels.manage');

            self::assertSame('novoton_holidays.categories_root_missing', self::notices()[0][2] ?? '');
        }

        public function testNothingIsSaidOnceARootIsChosen(): void
        {
            self::chooseRoot(500);

            fn_novoton_holidays_root_category_notice('novoton_holidays.manage');

            self::assertSame([], self::notices());
            self::assertSame([], $this->counted);
        }

        public function testTheSettingsPageWarnsOnlyForNovoton(): void
        {
            $_REQUEST['addon'] = 'novoton_holidays';
            fn_novoton_holidays_root_category_notice('addons.update');
            self::assertCount(1, self::notices());

            $_REQUEST['addon'] = 'eurosite';
            fn_novoton_holidays_root_category_notice('addons.update');
            self::assertCount(1, self::notices());
        }

        /** The Categories page says it in its own words; the notice elsewhere links to that page. */
        public function testTheCategoriesPageHasItsOwnWarningAndTheOthersLinkToIt(): void
        {
            fn_novoton_holidays_root_category_notice('novoton_categories.manage');

            self::assertSame([], self::notices());
            self::assertSame([], $this->counted);

            $hook = (string) file_get_contents(dirname(__DIR__, 3) . '/hooks/cart_hooks.php');
            self::assertStringContainsString("'[link]' => fn_url('novoton_categories.manage')", $hook);
        }

        public function testOtherPagesAndPostsSayNothing(): void
        {
            fn_novoton_holidays_root_category_notice('products.manage');
            fn_novoton_holidays_root_category_notice('index.index');

            $_SERVER['REQUEST_METHOD'] = 'POST';
            fn_novoton_holidays_root_category_notice('novoton_holidays.manage');

            self::assertSame([], self::notices());
        }
    }
}
