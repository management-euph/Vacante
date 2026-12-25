<?php

declare(strict_types=1);

namespace Tygh\Addons\NovotonHolidays\Tests\Unit\Helpers;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use Tygh\Addons\NovotonHolidays\Helpers\ProductFactory;

/**
 * City, region and country in the SEO texts are written as each language
 * writes them; the address keeps Novoton's names.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class PlacePlaceholdersTest extends TestCase
{
    protected function setUp(): void
    {
        defined('BOOTSTRAP') || define('BOOTSTRAP', true);
        require_once dirname(__DIR__, 7) . '/addon-travel-core/app/addons/travel_core/functions/seo.php';
        eval('function fn_novoton_holidays_seo_defaults(): array { return [
            "seo_page_title" => "{{name}} - {{city}}, {{country}}",
            "seo_name_slug" => "{{name}}-{{city}}-{{country}}",
        ]; }');
    }

    /** @return iterable<string, array{string, string, string, string}> */
    public static function places(): iterable
    {
        yield 'Golden Sands' => ['GOLDEN SANDS', 'BULGARIA', 'Golden Sands, Bulgaria', 'Nisipurile de Aur, Bulgaria'];
        yield 'a spelling of St. Constantine' => ['ST.CONSTANTINE & ELENA', 'BULGARIA', 'St. Constantine and Elena, Bulgaria', 'Sf. Constantin și Elena, Bulgaria'];
        yield 'a country with its own name' => ['PARALIA KATERINI', 'GREECE', 'Paralia Katerini, Greece', 'Paralia Katerini, Grecia'];
        yield 'no resort' => ['', 'GREECE', 'Greece', 'Grecia'];
    }

    #[DataProvider('places')]
    public function testEachLanguageReadsItsOwnNames(string $city, string $country, string $en, string $ro): void
    {
        $placeholders = ProductFactory::buildNovotonPlaceholders(['city' => $city, 'country' => $country], 'Admiral');

        foreach (['en' => $en, 'ro' => $ro] as $lang => $expected) {
            $title = fn_travel_core_apply_seo_fields('novoton_holidays', $placeholders, 0, '476', $lang)['page_title'];
            self::assertSame('Admiral - ' . $expected, is_string($title) ? str_replace('Admiral, ', 'Admiral - ', $title) : '');
        }
    }

    public function testTheAddressDoesNotMove(): void
    {
        $placeholders = ProductFactory::buildNovotonPlaceholders(['city' => 'GOLDEN SANDS', 'country' => 'BULGARIA'], 'Admiral');

        foreach (['en', 'ro'] as $lang) {
            self::assertSame('admiral-golden-sands-bulgaria', fn_travel_core_apply_seo_fields('novoton_holidays', $placeholders, 0, '476', $lang)['seo_name']);
        }
    }
}
