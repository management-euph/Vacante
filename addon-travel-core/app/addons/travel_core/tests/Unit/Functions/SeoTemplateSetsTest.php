<?php

declare(strict_types=1);

namespace {
    if (!defined('BOOTSTRAP')) {
        define('BOOTSTRAP', true);
    }
    if (!defined('CART_LANGUAGE')) {
        define('CART_LANGUAGE', 'en');
    }

    // A supplier that sells two types: its hotels and its circuits, each with
    // its own built-in templates and placeholders (the type is passed for a
    // type's set). Its page names its types, one twice and one malformed.
    if (!function_exists('fn_unitsets_seo_defaults')) {
        /** @return array<string, string> */
        function fn_unitsets_seo_defaults(string $type = 'hotels'): array
        {
            return $type === 'circuits'
                ? [
                    'seo_product_name'        => 'Circuit {{name}}',
                    'seo_page_title'          => '{{name}} {{months}}',
                    'seo_name_slug'           => '{{name}}',
                    'seo_field_meta_keywords' => 'N',
                ]
                : [
                    'seo_product_name' => 'Hotel {{name}}',
                    'seo_page_title'   => '{{name}} - {{city}}',
                ];
        }

        /** @return array<string, array<int|string, string>> */
        function fn_unitsets_seo_placeholders(string $type = 'hotels'): array
        {
            return $type === 'circuits'
                ? ['circuit' => ['name' => 'travel_core.seo_ph_circuit_name', 'months']]
                : ['hotel' => ['name'], 'location' => ['city']];
        }

        /** @return array{name: string, dispatch: string, types: list<string>} */
        function fn_unitsets_seo_page(): array
        {
            return ['name' => 'Sets', 'dispatch' => 'unitsets.seo', 'types' => ['hotels', 'circuits', 'circuits', 'Bad-Type']];
        }

        // A supplier of hotels alone, as every add-on was before types: its
        // functions take no type, and its page names none.
        /** @return array<string, string> */
        function fn_unitflat_seo_defaults(): array
        {
            return ['seo_product_name' => 'Flat {{name}}'];
        }

        /** @return array{name: string, dispatch: string} */
        function fn_unitflat_seo_page(): array
        {
            return ['name' => 'Flat', 'dispatch' => 'unitflat.seo?mode=manage'];
        }
    }

    // ?:storage_data stand-ins. Whichever test file binds them first wins the
    // suite (AppearanceColorsTest, alphabetically); this file reads and
    // clears the store only through the two functions, so any of them does.
    if (!function_exists('fn_get_storage_data')) {
        /** @var array<string, string> $GLOBALS['unit_storage_data'] */
        $GLOBALS['unit_storage_data'] = [];

        function fn_get_storage_data(string $key): string
        {
            return $GLOBALS['unit_storage_data'][$key] ?? '';
        }

        function fn_set_storage_data(string $key, string $value): void
        {
            $GLOBALS['unit_storage_data'][$key] = $value;
        }
    }

    require_once dirname(__DIR__, 3) . '/functions/seo.php';
}

namespace Tygh\Addons\TravelCore\Tests\Unit\Functions {

    use PHPUnit\Framework\TestCase;
    use Tygh\Addons\TravelCore\Tests\Support\DbStub;
    use Tygh\Registry;

    /**
     * The SEO engine's template sets (functions/seo.php, "Template sets"):
     * each supplier's hotels and each other type it sells (its circuits)
     * have their own templates, store, built-in defaults and placeholders,
     * and its SEO Templates page a tab per type.
     */
    final class SeoTemplateSetsTest extends TestCase
    {
        private const array STORAGE_KEYS = [
            'travel_core_seo_unitsets',
            'travel_core_seo_unitsets_circuits',
            'travel_core_seo_unitflat',
        ];

        protected function setUp(): void
        {
            DbStub::reset();
            Registry::set('addons', ['unitsets' => [], 'unitflat' => []]);
            Registry::set('addons.unitsets', []);
            Registry::set('addons.unitflat', []);
            foreach (self::STORAGE_KEYS as $key) {
                fn_set_storage_data($key, '');
            }
        }

        protected function tearDown(): void
        {
            DbStub::reset();
        }

        public function testASetNamesItsAddOnAndType(): void
        {
            self::assertSame(['sphinx_holidays', 'hotels'], fn_travel_core_seo_set_parts('sphinx_holidays'));
            self::assertSame(['sphinx_holidays', 'circuits'], fn_travel_core_seo_set_parts('sphinx_holidays:circuits'));
            self::assertSame(['sphinx_holidays', 'circuits'], fn_travel_core_seo_set_parts('sphinx_holidays:Circuits'));
            self::assertSame(['sphinx_holidays', 'hotels'], fn_travel_core_seo_set_parts('sphinx_holidays:'));

            // The hotels' set is the add-on's own name, as before types came.
            self::assertSame('sphinx_holidays', fn_travel_core_seo_set('sphinx_holidays', 'hotels'));
            self::assertSame('sphinx_holidays', fn_travel_core_seo_set('sphinx_holidays', ''));
            self::assertSame('sphinx_holidays:circuits', fn_travel_core_seo_set('sphinx_holidays', 'circuits'));
        }

        public function testTheTypesAreThoseThePageNamesAndTheHotelsByDefault(): void
        {
            self::assertSame(['hotels', 'circuits'], fn_travel_core_seo_types('unitsets'), 'once each, a malformed one left out');
            self::assertSame(['hotels'], fn_travel_core_seo_types('unitflat'));
            self::assertSame(['hotels'], fn_travel_core_seo_types('no_such_addon'));
        }

        public function testThePageShowsTheTypeAskedForOnlyWhenTheAddOnHasIt(): void
        {
            self::assertSame('circuits', fn_travel_core_seo_page_type('unitsets', ['type' => 'circuits']));
            self::assertSame('circuits', fn_travel_core_seo_page_type('unitsets', ['type' => 'CIRCUITS']));
            self::assertSame('hotels', fn_travel_core_seo_page_type('unitsets', ['type' => 'packages']));
            self::assertSame('hotels', fn_travel_core_seo_page_type('unitsets', []));
            self::assertSame('hotels', fn_travel_core_seo_page_type('unitflat', ['type' => 'circuits']));
        }

        public function testATypeGetsItsOwnDefaultsAndATypeNotNamedGetsNone(): void
        {
            self::assertSame('Hotel {{name}}', _travel_core_seo_defaults_of('unitsets')['seo_product_name']);
            self::assertSame('Circuit {{name}}', _travel_core_seo_defaults_of('unitsets:circuits')['seo_product_name']);
            self::assertSame('Flat {{name}}', _travel_core_seo_defaults_of('unitflat')['seo_product_name']);

            // Never the hotels' templates for a type the add-on does not sell,
            // and a function that takes no type is never given one.
            self::assertSame([], _travel_core_seo_defaults_of('unitsets:packages'));
            self::assertSame([], _travel_core_seo_defaults_of('unitflat:circuits'));
            self::assertNull(_travel_core_seo_call('unitflat:circuits', 'defaults'));
            self::assertNull(_travel_core_seo_call(':circuits', 'defaults'));
            self::assertNull(_travel_core_seo_call('unitflat', 'placeholders'), 'no such function');
        }

        public function testEachSetHasItsOwnPlaceholders(): void
        {
            self::assertSame(['name', 'city'], fn_travel_core_seo_placeholder_keys('unitsets'));
            self::assertSame(['name', 'months'], fn_travel_core_seo_placeholder_keys('unitsets:circuits'));
            self::assertSame(
                ['circuit' => ['name' => 'travel_core.seo_ph_circuit_name', 'months' => 'travel_core.seo_ph_months']],
                fn_travel_core_seo_placeholder_groups('unitsets:circuits'),
            );
            self::assertSame([], fn_travel_core_seo_placeholder_groups('unitsets:packages'));
        }

        public function testEachSetIsStoredOnItsOwn(): void
        {
            fn_travel_core_seo_save_lang_templates('unitsets:circuits', ['en' => ['seo_product_name' => 'Tour {{name}}']]);

            self::assertSame(
                ['seo_product_name__en' => 'Tour {{name}}'],
                json_decode((string) fn_get_storage_data('travel_core_seo_unitsets_circuits'), true),
            );
            self::assertSame('', (string) fn_get_storage_data('travel_core_seo_unitsets'), 'the hotels keep theirs');
            self::assertSame('Tour {{name}}', fn_travel_core_seo_settings('unitsets:circuits')['seo_product_name__en']);
            self::assertArrayNotHasKey('seo_product_name__en', fn_travel_core_seo_settings('unitsets'));
        }

        public function testOnlyTheHotelsReadAndMirrorTheAddOnsSettings(): void
        {
            // The add-on's settings hold its hotels' templates (where they lived before the store).
            Registry::set('addons.unitsets', ['seo_page_title__en' => 'Old hotel row']);
            self::assertSame('Old hotel row', fn_travel_core_seo_settings('unitsets')['seo_page_title__en']);
            self::assertArrayNotHasKey('seo_page_title__en', fn_travel_core_seo_settings('unitsets:circuits'));

            fn_travel_core_seo_save_lang_templates('unitsets:circuits', ['en' => ['seo_page_title' => 'Circuit {{name}}']]);
            self::assertSame(['seo_page_title__en' => 'Old hotel row'], Registry::get('addons.unitsets'), 'not mirrored');

            fn_travel_core_seo_save_lang_templates('unitsets', ['en' => ['seo_page_title' => 'Hotel {{name}}']]);
            self::assertSame(['seo_page_title__en' => 'Hotel {{name}}'], Registry::get('addons.unitsets'), 'mirrored for this request');
        }

        public function testTheEngineRendersEachSetWithItsOwnTemplates(): void
        {
            $hotel = fn_travel_core_apply_seo_fields('unitsets', ['name' => 'Parc', 'city' => 'Mamaia'], 0, null, 'en');
            self::assertSame('Hotel Parc', $hotel['product']);
            self::assertSame('Parc - Mamaia', $hotel['page_title']);

            fn_travel_core_seo_save_lang_templates('unitsets:circuits', ['en' => ['seo_product_name' => 'Tour {{name}}']]);
            $circuit = fn_travel_core_apply_seo_fields('unitsets:circuits', ['name' => 'Turcia', 'months' => 'May'], 0, null, 'en');
            self::assertSame('Tour Turcia', $circuit['product'], 'the saved template wins');
            self::assertSame('Turcia May', $circuit['page_title'], 'the type\'s built-in one');
            self::assertArrayNotHasKey('meta_keywords', $circuit, 'its default tick N is respected');

            // A type the add-on does not sell has no templates: no text is written.
            $none = fn_travel_core_apply_seo_fields('unitsets:packages', ['name' => 'Turcia'], 0, null, 'en');
            self::assertArrayNotHasKey('product', $none);
            self::assertArrayNotHasKey('page_title', $none);
        }

        public function testAnAddressAnotherProductHoldsGetsTheCircuitsId(): void
        {
            DbStub::$getField = static fn (string $query): ?string => str_contains($query, 'FROM ?:seo_names') ? '7' : null;

            $fields = fn_travel_core_apply_seo_fields('unitsets:circuits', ['name' => 'Turcia', 'months' => 'May'], 0, '196|EU', 'en');

            self::assertSame('turcia-196eu', $fields['seo_name']);
        }

        /** What a supplier's sync asks before it rewrites a field the templates may own. */
        public function testTheTemplateASetWritesAFieldWith(): void
        {
            self::assertSame('', fn_travel_core_seo_field_template('unitsets:circuits', 'full_description', 'en'), 'no template: the supplier\'s text');
            self::assertSame('{{name}} {{months}}', fn_travel_core_seo_field_template('unitsets:circuits', 'page_title', 'en'), 'built in');
            self::assertSame('', fn_travel_core_seo_field_template('unitsets:circuits', 'meta_keywords', 'en'), 'its tick is off');
            self::assertSame('', fn_travel_core_seo_field_template('unitsets:circuits', 'no_such_field', 'en'));

            fn_travel_core_seo_save_lang_templates('unitsets:circuits', ['ro' => ['seo_full_description' => '{{description}} Plecări lunar.']]);
            self::assertSame('{{description}} Plecări lunar.', fn_travel_core_seo_field_template('unitsets:circuits', 'full_description', 'ro'));
            self::assertSame('', fn_travel_core_seo_field_template('unitsets:circuits', 'full_description', 'en'), 'per language');
            self::assertSame('', fn_travel_core_seo_field_template('unitsets', 'full_description', 'ro'), 'per set');

            fn_travel_core_seo_page_save('unitsets:circuits', ['seo' => [], 'seo_lang' => []], false);
            self::assertSame('', fn_travel_core_seo_field_template('unitsets:circuits', 'full_description', 'ro'), 'unticked on the page');
        }

        public function testAClosureIsReadInTheLanguageRendered(): void
        {
            $months = static fn (string $lc): string => $lc === 'ro' ? 'mai' : 'May';
            $placeholders = ['name' => 'Turcia', 'months' => $months, 'days' => 8];

            self::assertSame(
                ['name' => 'Turcia', 'months' => 'mai', 'days' => 8],
                fn_travel_core_seo_placeholders_in($placeholders, 'ro'),
            );
            self::assertSame('Turcia mai', fn_travel_core_apply_seo_fields('unitsets:circuits', $placeholders, 0, null, 'ro')['page_title']);
            self::assertSame('Turcia May', fn_travel_core_apply_seo_fields('unitsets:circuits', $placeholders, 0, null, 'en')['page_title']);
        }

        public function testTheTypeTabsOpenThePageOnEachType(): void
        {
            self::assertSame([
                ['type' => 'hotels', 'label' => 'travel_core.seo_type_hotels', 'url' => 'unitsets.seo?type=hotels', 'current' => false],
                ['type' => 'circuits', 'label' => 'travel_core.seo_type_circuits', 'url' => 'unitsets.seo?type=circuits', 'current' => true],
            ], fn_travel_core_seo_page_types('unitsets', 'circuits'));

            self::assertSame(
                ['unitflat.seo?mode=manage&type=hotels'],
                array_column(fn_travel_core_seo_page_types('unitflat', 'hotels'), 'url'),
            );
        }

        public function testATypesPageNamesItsSetAndShowsItsOwnWords(): void
        {
            $data = fn_travel_core_seo_page_data(
                'unitsets:circuits',
                ['name' => 'Turcia', 'months' => static fn (string $lc): string => $lc === 'ro' ? 'mai' : 'May'],
                ['save' => 'unitsets.seo.save', 'apply' => 'unitsets.seo.apply'],
            );

            self::assertSame(['unitsets', 'unitsets:circuits', 'circuits'], [$data['addon'], $data['set'], $data['type']]);
            self::assertTrue($data['show_types']);
            self::assertSame([false, true], array_column($data['types'], 'current'));
            self::assertSame([
                'hint'           => 'travel_core.seo_templates_hint_circuits',
                'tip_1'          => 'travel_core.seo_tip_1_circuits',
                'preview_sample' => 'travel_core.seo_preview_sample_circuits',
                'preview_none'   => 'travel_core.seo_preview_none_circuits',
                'apply_desc'     => 'travel_core.seo_bulk_apply_desc_circuits',
                'apply_confirm'  => 'travel_core.seo_bulk_apply_confirm_circuits',
            ], $data['text']);
            self::assertTrue($data['show_mode']);
            self::assertCount(6, $data['fields'], 'a circuit writes every field');
            self::assertSame('Turcia', $data['sample_name']);
            self::assertSame('Circuit {{name}}', $data['defaults']['en']['seo_product_name']);
            self::assertSame('N', $data['values']['seo_field_meta_keywords']);

            $config = json_decode((string) $data['config_json'], true);
            self::assertIsArray($config);
            self::assertSame(['name', 'months'], $config['keys']);
            // The preview reads each language's own sample: a closure is resolved per language.
            self::assertSame(['name' => 'Turcia', 'months' => 'May'], $config['sample']);
            self::assertSame(['en' => ['name' => 'Turcia', 'months' => 'May']], $config['samples']);
            self::assertSame('travel_core.seo_counter_title_circuits', $config['labels']['counter_title']);
        }

        public function testTheHotelsPageKeepsItsWordsAndOneTypeShowsNoTabs(): void
        {
            $hotels = fn_travel_core_seo_page_data('unitsets', null, ['save' => 's', 'apply' => 'a']);
            self::assertSame('hotels', $hotels['type']);
            self::assertSame('travel_core.seo_templates_hint', $hotels['text']['hint']);
            self::assertSame('travel_core.seo_preview_sample', $hotels['text']['preview_sample']);
            $config = json_decode((string) $hotels['config_json'], true);
            self::assertIsArray($config);
            self::assertNull($config['samples']);
            self::assertSame('travel_core.seo_counter_title', $config['labels']['counter_title']);

            $flat = fn_travel_core_seo_page_data('unitflat', null, ['save' => 's', 'apply' => 'a']);
            self::assertFalse($flat['show_types']);
            self::assertCount(1, $flat['types']);
            self::assertTrue($flat['show_providers'], 'two suppliers have a page');
        }

        public function testTheSaveKeepsEachSetsModeAndTicks(): void
        {
            fn_travel_core_seo_page_save('unitsets:circuits', [
                'seo' => ['seo_overwrite_mode' => 'fill_if_empty', 'seo_field_product_name' => 'Y'],
                'seo_lang' => [],
            ], false);

            $circuits = fn_travel_core_seo_page_data('unitsets:circuits', null, ['save' => 's', 'apply' => 'a']);
            self::assertSame('fill_if_empty', $circuits['values']['seo_overwrite_mode']);
            self::assertSame('N', $circuits['values']['seo_field_page_title']);

            $hotels = fn_travel_core_seo_page_data('unitsets', null, ['save' => 's', 'apply' => 'a']);
            self::assertSame('override_all', $hotels['values']['seo_overwrite_mode'], 'the hotels keep theirs');
            self::assertSame('Y', $hotels['values']['seo_field_page_title']);
        }
    }
}
