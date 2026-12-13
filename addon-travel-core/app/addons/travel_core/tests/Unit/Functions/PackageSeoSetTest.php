<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\Functions;

require_once dirname(__DIR__, 2) . '/Support/unitpack_addon.php';

use PHPUnit\Framework\TestCase;
use Tygh\Addons\TravelCore\Enums\SeoOverwriteMode;
use Tygh\Addons\TravelCore\Repository\PackageSeoRepository;
use Tygh\Addons\TravelCore\Tests\Support\DbStub;
use Tygh\Registry;

/**
 * A supplier's packages in the SEO engine (functions/seo.php): their set
 * writes only a hotel's page title, meta description and keywords, with no
 * overwrite mode, and while a hotel holds them (it has a departure ahead)
 * its Hotels templates leave those three fields alone.
 */
final class PackageSeoSetTest extends TestCase
{
    private const array STORAGE_KEYS = ['travel_core_seo_unitpack', 'travel_core_seo_unitpack_packages'];

    /** @var list<int> the products asked whether the Packages templates hold them */
    private array $askedHeld = [];

    protected function setUp(): void
    {
        DbStub::reset();
        PackageSeoRepository::resetEnsured();
        Registry::set('addons', ['unitpack' => []]);
        Registry::set('addons.unitpack', []);
        foreach (self::STORAGE_KEYS as $key) {
            fn_set_storage_data($key, '');
        }
        $this->askedHeld = [];
        // Product 501 is held; the others are not.
        DbStub::$getField = function (string $query, mixed ...$params): mixed {
            if (!str_contains($query, '?:travel_package_seo')) {
                return null;
            }
            $this->askedHeld[] = (int) $params[0];

            return $params[0] === 501 ? '1' : '0';
        };
    }

    protected function tearDown(): void
    {
        DbStub::reset();
        PackageSeoRepository::resetEnsured();
        foreach (self::STORAGE_KEYS as $key) {
            fn_set_storage_data($key, '');
        }
    }

    /** @param array<string, string> $values */
    private static function store(string $key, array $values): void
    {
        fn_set_storage_data($key, (string) json_encode($values));
    }

    /** @return array<string, mixed> */
    private static function package(): array
    {
        return [
            'name' => 'Serenis',
            'classification' => '5',
            'city' => 'Side',
            'transport' => static fn (string $lang): string => $lang === 'ro' ? 'cu avionul' : 'by plane',
            'departure_cities' => ['București', 'Cluj-Napoca'],
            'nights' => '7',
            'season' => static fn (string $lang): string => $lang === 'ro' ? 'mai – octombrie' : 'May – October',
        ];
    }

    public function testAPackagesSetWritesThreeFieldsAndHasNoMode(): void
    {
        self::assertSame(
            ['seo_field_page_title', 'seo_field_meta_description', 'seo_field_meta_keywords'],
            fn_travel_core_seo_set_fields('unitpack:packages'),
        );
        self::assertCount(6, fn_travel_core_seo_set_fields('unitpack'));
        self::assertFalse(fn_travel_core_seo_set_has_mode('unitpack:packages'));
        self::assertTrue(fn_travel_core_seo_set_has_mode('unitpack'));

        self::assertSame('{{name}} – sejur {{transport}}', fn_travel_core_seo_field_template('unitpack:packages', 'page_title', 'ro'));
        self::assertSame('{{name}} – holiday {{transport}}', fn_travel_core_seo_field_template('unitpack:packages', 'page_title', 'en'));
        self::assertSame('', fn_travel_core_seo_field_template('unitpack:packages', 'product', 'ro'), 'its built-in name is never used');
    }

    public function testItsFieldsAreWrittenWhateverModeIsStored(): void
    {
        self::store('travel_core_seo_unitpack_packages', ['seo_overwrite_mode' => 'fill_if_empty']);
        DbStub::$getRow = static fn (): array => self::fail('a package text replaces what is there: nothing is read');

        self::assertSame([
            'page_title' => 'Serenis – sejur cu avionul',
            'meta_description' => 'Sejur la Serenis, cu avionul din București, Cluj-Napoca: 7 nopți, mai – octombrie.',
        ], fn_travel_core_apply_seo_fields('unitpack:packages', self::package(), 501, '9001', 'ro'));
        self::assertSame([
            'page_title' => 'Serenis – holiday by plane',
            'meta_description' => 'Holiday at Serenis, by plane from București, Cluj-Napoca: 7 nights, May – October.',
        ], fn_travel_core_apply_seo_fields('unitpack:packages', self::package(), 501, '9001', 'en'));
        self::assertSame([], $this->askedHeld, 'only the Hotels templates ask');
    }

    public function testTheHotelsTemplatesLeaveAHeldHotelsThreeFieldsAlone(): void
    {
        $hotel = ['name' => 'Serenis', 'classification' => '5', 'city' => 'Side'];

        self::assertSame(
            ['product' => 'Serenis', 'seo_name' => 'serenis-side'],
            fn_travel_core_apply_seo_fields('unitpack', $hotel, 501, '9001', 'ro'),
        );
        self::assertSame(
            ['product' => 'Limak', 'page_title' => 'Limak 5* Side', 'meta_description' => 'Rezervă Limak în Side.', 'meta_keywords' => 'Limak, Side', 'seo_name' => 'limak-side'],
            fn_travel_core_apply_seo_fields('unitpack', ['name' => 'Limak'] + $hotel, 502, '9002', 'ro'),
        );
        self::assertCount(5, fn_travel_core_apply_seo_fields('unitpack', $hotel, 0, '9003', 'ro'), 'a new product writes them all');
        self::assertSame([501, 502], $this->askedHeld, 'a new product is never held');
    }

    public function testThePackagesTabShowsItsThreeFieldsWithoutAMode(): void
    {
        $data = fn_travel_core_seo_page_data('unitpack:packages', self::package(), ['save' => 's', 'apply' => 'a']);

        self::assertSame(['seo_page_title', 'seo_meta_description', 'seo_meta_keywords'], array_keys($data['fields']));
        self::assertFalse($data['show_mode']);
        self::assertSame('travel_core.seo_templates_hint_packages', $data['text']['hint']);
        self::assertSame('travel_core.seo_bulk_apply_desc_packages', $data['text']['apply_desc']);
        self::assertSame('travel_core.seo_bulk_apply_confirm_packages', $data['text']['apply_confirm']);
        self::assertSame('travel_core.seo_group_package', $data['groups'][0]['label'], 'its own placeholders first');
        self::assertSame('travel_core.seo_type_packages', $data['types'][1]['label']);
        self::assertSame('Serenis', $data['sample_name']);

        $hotels = fn_travel_core_seo_page_data('unitpack', null, ['save' => 's', 'apply' => 'a']);
        self::assertTrue($hotels['show_mode']);
        self::assertCount(6, $hotels['fields']);
        self::assertSame('travel_core.seo_bulk_apply_desc', $hotels['text']['apply_desc']);
    }

    public function testItsSaveKeepsItsTicksAndNoMode(): void
    {
        fn_travel_core_seo_page_save('unitpack:packages', [
            'seo' => ['seo_overwrite_mode' => 'fill_if_empty', 'seo_field_page_title' => 'Y', 'seo_field_product_name' => 'Y'],
            'seo_lang' => ['ro' => ['seo_page_title' => 'Sejur la {{name}}']],
        ], false);

        self::assertSame([
            'seo_field_page_title' => 'Y',
            'seo_field_meta_description' => 'N',
            'seo_field_meta_keywords' => 'N',
            'seo_page_title__ro' => 'Sejur la {{name}}',
        ], json_decode(fn_get_storage_data('travel_core_seo_unitpack_packages'), true));
        self::assertSame('', fn_get_storage_data('travel_core_seo_unitpack'), 'the hotels keep theirs');
    }

    public function testTheHotelsMode(): void
    {
        self::assertSame(SeoOverwriteMode::OverrideAll, fn_travel_core_seo_overwrite_mode('unitpack'));

        self::store('travel_core_seo_unitpack', ['seo_overwrite_mode' => 'fill_if_empty']);
        self::assertSame(SeoOverwriteMode::FillIfEmpty, fn_travel_core_seo_overwrite_mode('unitpack'));
    }
}
