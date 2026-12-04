<?php

declare(strict_types=1);

namespace Tygh\Addons\NovotonHolidays\Tests\Unit\Schema;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\NovotonHolidays\Repository\CategoryMemoryRepository;
use Tygh\Addons\NovotonHolidays\Services\ConfigProvider;
use Tygh\Registry;

/**
 * Hotels go to {root} › {country} › {resort}: one root category chosen from
 * a list, replacing the "Country → Category mapping" textarea, which a new
 * install no longer gets and an existing store loses (Travel Core's
 * SettingsMigrator). Every product creator goes through the resolver.
 */
final class HotelCategorySettingsTest extends TestCase
{
    private const array PRODUCT_CREATORS = [
        'src/Cron/Commands/AddProductsCommand.php',
        'src/Cron/Commands/OffersUpdateCommand.php',
        'src/Services/AdminCronService.php',
    ];

    protected function tearDown(): void
    {
        Registry::set('addons.novoton_holidays', []);
        ConfigProvider::reset();
    }

    private static function addonRoot(): string
    {
        return dirname(__DIR__, 3);
    }

    private static function addonXml(): \SimpleXMLElement
    {
        $xml = simplexml_load_file(self::addonRoot() . '/addon.xml');
        self::assertNotFalse($xml);

        return $xml;
    }

    public function testTheRootIsADropdownOfEveryCategoryAndNoneByDefault(): void
    {
        $items = self::addonXml()->xpath('//settings//item[@id="hotels_category_id"]') ?: [];
        self::assertCount(1, $items);
        self::assertSame(['selectbox', '0'], [trim((string) $items[0]->type), trim((string) $items[0]->default_value)]);

        $func = (string) file_get_contents(self::addonRoot() . '/func.php');
        self::assertMatchesRegularExpression(
            '/function fn_settings_variants_addons_novoton_holidays_hotels_category_id\(\): array\s*\{\s*return \\\\Tygh\\\\Addons\\\\TravelCore\\\\Helpers\\\\CategoryOptions::build\(\);/',
            $func,
        );
    }

    public function testCountryNamesPerLanguageIsOnByDefault(): void
    {
        $items = self::addonXml()->xpath('//settings//item[@id="country_names_per_language"]') ?: [];
        self::assertCount(1, $items);
        self::assertSame(['checkbox', 'Y'], [trim((string) $items[0]->type), trim((string) $items[0]->default_value)]);
    }

    public function testTheCountryToCategoryTextareaIsGone(): void
    {
        self::assertSame([], self::addonXml()->xpath('//settings//item[@id="country_category_map"]') ?: []);

        $migrator = (string) file_get_contents(dirname(self::addonRoot(), 4) . '/addon-travel-core/app/addons/travel_core/src/Install/SettingsMigrator.php');
        self::assertMatchesRegularExpression(
            "/'novoton_holidays' => \[[^\]]*'country_category_map',[^\]]*\]/s",
            $migrator,
            'an existing store loses the row too',
        );
    }

    public function testBothLanguagesHaveTheLabelsAndWarnings(): void
    {
        foreach (['en', 'ro'] as $lang) {
            $po = (string) file_get_contents(dirname(self::addonRoot(), 3) . "/var/langs/{$lang}/addons/novoton_holidays.po");
            foreach ([
                'SettingsOptions::novoton_holidays::hotels_category_id',
                'SettingsTooltips::novoton_holidays::hotels_category_id',
                'SettingsOptions::novoton_holidays::country_names_per_language',
                'SettingsTooltips::novoton_holidays::country_names_per_language',
                'Languages::novoton_holidays.categories_no_root',
                'Languages::novoton_holidays.categories_root_missing',
            ] as $context) {
                self::assertStringContainsString('msgctxt "' . $context . '"', $po, "{$lang} {$context}");
            }
            self::assertStringNotContainsString('country_category_map', $po, $lang);
        }
    }

    public function testTheSettingsAreReadWithTheirDefaults(): void
    {
        Registry::set('addons.novoton_holidays', []);
        ConfigProvider::reset();
        self::assertSame(0, ConfigProvider::getHotelsCategoryId());
        self::assertTrue(ConfigProvider::isCountryNamesPerLanguage());

        Registry::set('addons.novoton_holidays', ['hotels_category_id' => '500', 'country_names_per_language' => 'N']);
        ConfigProvider::reset();
        self::assertSame(500, ConfigProvider::getHotelsCategoryId());
        self::assertFalse(ConfigProvider::isCountryNamesPerLanguage());

        Registry::set('addons.novoton_holidays', ['hotels_category_id' => '-3']);
        ConfigProvider::reset();
        self::assertSame(0, ConfigProvider::getHotelsCategoryId());
    }

    public function testANewInstallAndAnExistingStoreGetTheSameTable(): void
    {
        $install = '';
        foreach (self::addonXml()->xpath('//queries/item') ?: [] as $item) {
            if (str_contains((string) $item, '?:novoton_categories` (')) {
                $install = (string) $item;
            }
        }
        self::assertNotSame('', $install, 'addon.xml creates ?:novoton_categories');

        $shape = static function (string $sql): array {
            $body = (string) preg_replace('/^[^(]*\(|\)[^)]*$/s', '', trim($sql));
            $lines = array_map(
                static fn (string $line): string => (string) preg_replace(['/\s+/', "/ COMMENT '[^']*'/"], [' ', ''], trim($line, " \t\n,")),
                explode("\n", $body),
            );

            return array_values(array_filter($lines, static fn (string $line): bool => $line !== ''));
        };
        self::assertSame($shape($install), $shape(str_replace('?:novoton_categories', '`?:novoton_categories`', CategoryMemoryRepository::CREATE_TABLE)));
    }

    public function testEveryProductCreatorUsesTheResolver(): void
    {
        foreach (self::PRODUCT_CREATORS as $file) {
            $src = (string) file_get_contents(self::addonRoot() . '/' . $file);
            self::assertStringContainsString('HotelCategoryResolver::fromSettings()', $src, $file);
            self::assertStringContainsString('->categoryFor(', $src, $file);
            foreach (['getCategoryForCountry', 'PRODUCT_CATEGORY_TEMPLATE', 'get_or_create_category', 'Litoral'] as $gone) {
                self::assertStringNotContainsString($gone, $src, "{$file}: {$gone}");
            }
        }
    }
}
