<?php

declare(strict_types=1);

namespace Tygh\Addons\NovotonHolidays\Tests\Unit\Services;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\NovotonHolidays\Repository\HotelSearchRepository;
use Tygh\Addons\NovotonHolidays\Services\Categories\WaitingHotels;
use Tygh\Addons\NovotonHolidays\Services\ConfigProvider;
use Tygh\Addons\NovotonHolidays\Services\DestinationScope;
use Tygh\Addons\NovotonHolidays\Tests\Support\DbStub;
use Tygh\Registry;

/**
 * "Also add hotels without prices": off by default, only in the destinations
 * saved, only hotels Novoton still lists, and the same for every creator.
 */
final class AddHotelsWithoutPricesTest extends TestCase
{
    private const array BULGARIA = [['country' => 'BULGARIA', 'resort' => '', 'selection_type' => 'all']];

    protected function setUp(): void
    {
        DbStub::reset();
    }

    protected function tearDown(): void
    {
        DbStub::reset();
        self::setting(null);
    }

    private static function setting(?string $value): void
    {
        Registry::set('addons.novoton_holidays', $value === null ? [] : ['add_hotels_without_prices' => $value]);
        ConfigProvider::reset();
    }

    public function testItNeedsTheSettingAndASavedWhitelist(): void
    {
        self::setting(null);
        self::assertFalse(DestinationScope::fromRows(self::BULGARIA)->addsHotelsWithoutPrices(), 'off by default');
        self::setting('Y');
        self::assertTrue(DestinationScope::fromRows(self::BULGARIA)->addsHotelsWithoutPrices());
        self::assertFalse(DestinationScope::fromRows([])->addsHotelsWithoutPrices(), 'no whitelist: it would mean every hotel');
    }

    public function testTheSameListedHotelsAreFoundAndCounted(): void
    {
        self::setting('Y');
        $queries = [];
        DbStub::$getArray = static function (string $q) use (&$queries): array {
            $queries[] = $q;

            return [];
        };
        DbStub::$getField = static function (string $q) use (&$queries): int {
            $queries[] = $q;

            return 4;
        };
        $repository = new HotelSearchRepository();
        $repository->findUnlinkedWithPrices('BULGARIA', ['GIFT VOUCHER'], 100, null, true);
        self::assertSame(4, $repository->countUnlinkedWithPrices('BULGARIA', ['GIFT VOUCHER'], null, true));
        self::assertSame(4, WaitingHotels::count(DestinationScope::fromRows(self::BULGARIA), $repository, ['BULGARIA']));

        self::assertStringEndsWith("ORDER BY (has_room_price = 'Y') DESC, hotel_name LIMIT 100", $queries[0], 'priced hotels first');
        $where = static fn (string $q): string => explode(' ORDER BY ', explode(' FROM ?:novoton_hotels WHERE ', $q, 2)[1])[0];
        self::assertSame($where($queries[0]), $where($queries[1]));
        self::assertStringContainsString("(has_room_price = 'Y' OR hotel_list_synced_at >= (", $queries[0]);
        self::assertStringContainsString("listed.country = 'BULGARIA'", $queries[0]);
        self::assertStringContainsString("AND country = 'BULGARIA' AND (product_id IS NULL OR product_id = 0)", $queries[0]);
        self::assertStringContainsString('hotel_list_synced_at >= (', $queries[2], 'the warning counts them too');
    }

    public function testEveryCreatorAsksTheScope(): void
    {
        $root = dirname(__DIR__, 3);
        foreach (['src/Cron/Commands/AddProductsCommand.php', 'src/Cron/Commands/OffersUpdateCommand.php', 'src/Services/AdminCronService.php'] as $file) {
            self::assertStringContainsString('$scope->addsHotelsWithoutPrices()', (string) file_get_contents("{$root}/{$file}"), $file);
        }
    }

    public function testTheSettingIsOffByDefaultAndNamedInBothLanguages(): void
    {
        $root = dirname(__DIR__, 3);
        $xml = simplexml_load_file($root . '/addon.xml');
        self::assertNotFalse($xml);
        $items = $xml->xpath('//settings//item[@id="add_hotels_without_prices"]') ?: [];
        self::assertCount(1, $items);
        self::assertSame(['checkbox', 'N'], [trim((string) $items[0]->type), trim((string) $items[0]->default_value)]);
        foreach (['en', 'ro'] as $lang) {
            $po = (string) file_get_contents(dirname($root, 3) . "/var/langs/{$lang}/addons/novoton_holidays.po");
            self::assertStringContainsString('msgctxt "SettingsOptions::novoton_holidays::add_hotels_without_prices"', $po);
            self::assertStringContainsString('msgctxt "SettingsTooltips::novoton_holidays::add_hotels_without_prices"', $po);
        }
    }
}
