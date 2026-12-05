<?php

declare(strict_types=1);

namespace Tygh\Addons\NovotonHolidays\Tests\Unit\Services\Categories;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\NovotonHolidays\Services\Categories\CategoriesPage;
use Tygh\Addons\NovotonHolidays\Services\Categories\HotelCategoryResolver;
use Tygh\Addons\NovotonHolidays\Services\ConfigProvider;
use Tygh\Addons\NovotonHolidays\Services\DestinationScope;
use Tygh\Addons\NovotonHolidays\Tests\Support\CategoryMemoryTable;
use Tygh\Addons\NovotonHolidays\Tests\Support\CategoryTreeFake;
use Tygh\Registry;

/**
 * Novoton → Categories: the root category, three examples of where a hotel
 * goes, and what needs a look among the categories of the destinations sold,
 * as the next product run would see them (docs/novoton-category-mapping-plan.md,
 * phase 2). The store: Catalog #12 › Hotel #500 (the root), Oferte speciale
 * #300 elsewhere, and the old category BULGARIA › Litoral BULGARIA #90.
 */
final class CategoriesPageTest extends TestCase
{
    private const int ROOT = 500;

    private CategoryTreeFake $tree;

    private CategoryMemoryTable $memory;

    protected function setUp(): void
    {
        Registry::set('addons.novoton_holidays', []);
        ConfigProvider::reset();
        $this->tree = new CategoryTreeFake(['ro', 'en']);
        $this->tree->add(12, 0, ['ro' => 'Catalog', 'en' => 'Catalog']);
        $this->tree->add(self::ROOT, 12, ['ro' => 'Hotel', 'en' => 'Hotel']);
        $this->tree->add(300, 0, ['ro' => 'Oferte speciale', 'en' => 'Special offers']);
        $this->tree->add(89, 0, ['ro' => 'BULGARIA', 'en' => 'BULGARIA']);
        $this->tree->add(90, 89, ['ro' => 'Litoral BULGARIA', 'en' => 'Litoral BULGARIA']);
        $this->memory = new CategoryMemoryTable();
    }

    protected function tearDown(): void
    {
        Registry::set('addons.novoton_holidays', []);
        ConfigProvider::reset();
    }

    private function resolver(int $root = self::ROOT): HotelCategoryResolver
    {
        return new HotelCategoryResolver($root, true, $this->tree, $this->memory);
    }

    /**
     * Bulgaria's resorts, biggest first: SUNNY BEACH (74), ALBENA (21), then
     * St. Constantine & Elena (12), spelt two ways.
     *
     * @return array<string, list<array{resort: string, hotels: int, priced: int}>>
     */
    private static function sold(): array
    {
        return [
            'BULGARIA' => [
                ['resort' => 'ALBENA', 'hotels' => 21, 'priced' => 20],
                ['resort' => 'ST. CONSTANTINE AND ELENA', 'hotels' => 2, 'priced' => 2],
                ['resort' => 'SUNNY BEACH', 'hotels' => 74, 'priced' => 70],
                ['resort' => 'ST.CONSTANTINE & ELENA', 'hotels' => 10, 'priced' => 9],
            ],
            'EGYPT' => [
                ['resort' => 'HURGHADA', 'hotels' => 30, 'priced' => 0],
            ],
        ];
    }

    /**
     * @param array<string, list<array{resort: string, hotels: int, priced: int}>> $sold
     * @param list<array{product_id: int, country: string, resort: string, category_id: int}> $products
     *
     * @return array{root_id: int, root_problem: string, root_label: string, sold: bool, examples: list<array{where: string, path: string, category_id: int, kind: string}>, problems: list<array{where: string, level: array{state: string, category_id: int, name: string, path: string, status: string, lost: string, lost_id: int, lost_path: string, warn: bool}}>, to_move: list<array{name: string, n: int}>}
     */
    private function page(array $sold, array $products = [], int $root = self::ROOT): array
    {
        return CategoriesPage::build($this->resolver($root), $this->tree, $sold, $products, 'ro');
    }

    /**
     * What needs a look, one line each.
     *
     * @param array{problems: list<array{where: string, level: array{state: string, category_id: int, status: string, lost: string, lost_id: int}}>} $page
     *
     * @return list<array{0: string, 1: string, 2: int, 3: string, 4: string, 5: int}> where, state, category_id, status, lost, lost_id
     */
    private static function problems(array $page): array
    {
        return array_map(
            static fn (array $p): array => [$p['where'], $p['level']['state'], $p['level']['category_id'], $p['level']['status'], $p['level']['lost'], $p['level']['lost_id']],
            $page['problems'],
        );
    }

    public function testAProductRunsDestinationsAreTheOnesListed(): void
    {
        Registry::set('addons.novoton_holidays', ['excluded_resorts' => 'ALBENA']);
        ConfigProvider::reset();
        $catalog = [
            self::catalogRow('BULGARIA', 'ALBENA', 21),
            self::catalogRow('BULGARIA', 'GIFT VOUCHER', 1),
            self::catalogRow('BULGARIA', 'SUNNY BEACH', 74),
            self::catalogRow('GREECE', 'CRETE', 12),
            self::catalogRow('TURKEY', 'SIDE', 38),
        ];

        // No whitelist saved: the selected countries, minus the excluded and hidden resorts.
        $old = CategoriesPage::destinations(DestinationScope::fromRows([]), ['BULGARIA', 'GREECE', 'CYPRUS'], $catalog);
        self::assertSame(['BULGARIA', 'GREECE', 'CYPRUS'], array_keys($old));
        self::assertSame(['SUNNY BEACH'], array_column($old['BULGARIA'], 'resort'));
        self::assertSame([], $old['CYPRUS'], 'sold, nothing synced yet');

        // The whitelist: all of Bulgaria (the dashboard's exclusions no longer apply), only Crete in Greece.
        $scope = DestinationScope::fromRows([
            ['country' => 'BULGARIA', 'resort' => '', 'selection_type' => 'all'],
            ['country' => 'GREECE', 'resort' => '', 'selection_type' => 'specific'],
            ['country' => 'GREECE', 'resort' => 'CRETE', 'selection_type' => 'specific'],
        ]);
        $new = CategoriesPage::destinations($scope, $scope->countries(), $catalog);
        self::assertSame(['ALBENA', 'SUNNY BEACH'], array_column($new['BULGARIA'], 'resort'), 'the hidden GIFT VOUCHER never');
        self::assertSame(['CRETE'], array_column($new['GREECE'], 'resort'));
        self::assertArrayNotHasKey('TURKEY', $new);

        self::assertTrue(CategoriesPage::isSold($scope, $scope->countries(), 'greece', 'Crete'));
        self::assertFalse(CategoriesPage::isSold($scope, $scope->countries(), 'GREECE', 'RHODES'));
        self::assertFalse(CategoriesPage::isSold($scope, $scope->countries(), 'TURKEY', 'SIDE'));
    }

    public function testAnEmptyRootNeedsNoLookAndCreatesNothing(): void
    {
        $page = $this->page(self::sold());

        self::assertSame(HotelCategoryResolver::ROOT_OK, $page['root_problem']);
        self::assertSame([self::ROOT, 'Hotel', true], [$page['root_id'], $page['root_label'], $page['sold']]);
        self::assertSame(
            [['where' => 'SUNNY BEACH, BULGARIA', 'path' => 'Hotel › Bulgaria › Sunny Beach', 'category_id' => 0, 'kind' => 'new_country']],
            $page['examples'],
            'the biggest resort of the first country, named in the admin language; nothing exists yet',
        );
        self::assertSame([], $page['problems']);
        self::assertSame([], $page['to_move']);
        self::assertSame([], $this->tree->created, 'the page creates nothing');
        self::assertSame([], $this->memory->rows);
    }

    public function testNothingSoldGivesNoExamples(): void
    {
        $page = $this->page([]);
        self::assertSame([false, [], [], []], [$page['sold'], $page['examples'], $page['problems'], $page['to_move']]);

        $cyprus = $this->page(['CYPRUS' => []]);
        self::assertSame([true, []], [$cyprus['sold'], $cyprus['examples']], 'sold, no hotel synced yet');
    }

    public function testProductsNotInTheirCategoryAreCountedByCountry(): void
    {
        $sunnyBeach = $this->resolver()->categoryFor('BULGARIA', 'SUNNY BEACH');
        $page = $this->page(self::sold(), [
            ['product_id' => 1, 'country' => 'BULGARIA', 'resort' => 'SUNNY BEACH', 'category_id' => $sunnyBeach],
            ['product_id' => 2, 'country' => 'BULGARIA', 'resort' => 'Sunny Beach', 'category_id' => 90],
            ['product_id' => 3, 'country' => 'BULGARIA', 'resort' => 'ALBENA', 'category_id' => 90],
            ['product_id' => 4, 'country' => 'BULGARIA', 'resort' => 'ST. CONSTANTINE AND ELENA', 'category_id' => 90],
            ['product_id' => 5, 'country' => 'TURKEY', 'resort' => 'SIDE', 'category_id' => 90],
        ]);

        self::assertSame(
            [['name' => 'Bulgaria', 'n' => 3]],
            $page['to_move'],
            'one Sunny Beach in place; Albena and the second spelling have no category yet; Turkey is not sold',
        );
        self::assertSame([], $page['problems']);
        self::assertSame([
            ['where' => 'SUNNY BEACH, BULGARIA', 'path' => 'Hotel › Bulgaria › Sunny Beach', 'category_id' => $sunnyBeach, 'kind' => 'ready'],
            ['where' => 'ALBENA, BULGARIA', 'path' => 'Hotel › Bulgaria › Albena', 'category_id' => 0, 'kind' => 'new_resort'],
            ['where' => 'HURGHADA, EGYPT', 'path' => 'Hotel › Egipt › Hurghada', 'category_id' => 0, 'kind' => 'new_country'],
        ], $page['examples']);
    }

    public function testAMoveInsideTheRootIsFineAndAHiddenFoundCategoryNeedsALook(): void
    {
        $this->tree->add(600, self::ROOT, ['ro' => 'Litoral', 'en' => 'Seaside']);
        $albena = $this->resolver()->categoryFor('BULGARIA', 'ALBENA');
        $this->tree->move($albena, 600);
        $this->tree->add(700, self::ROOT, ['ro' => 'Egipt', 'en' => 'Egypt'], 'H');

        $page = $this->page(self::sold());

        self::assertSame(
            ['where' => 'ALBENA, BULGARIA', 'path' => 'Hotel › Litoral › Albena', 'category_id' => $albena, 'kind' => 'ready'],
            $page['examples'][0],
            'moved inside the root: still in use, shown where it is',
        );
        self::assertSame([['EGYPT', 'found', 700, 'H', '', 0]], self::problems($page), 'the first hotel goes to the hidden Egipt');
        self::assertSame('Hotel › Egipt', $page['problems'][0]['level']['path']);
    }

    public function testDisabledDeletedAndMovedOutCategoriesNeedALook(): void
    {
        $sunnyBeach = $this->resolver()->categoryFor('BULGARIA', 'SUNNY BEACH');
        $albena = $this->resolver()->categoryFor('BULGARIA', 'ALBENA');
        $constantine = $this->resolver()->categoryFor('BULGARIA', 'ST.CONSTANTINE & ELENA');
        $hurghada = $this->resolver()->categoryFor('EGYPT', 'HURGHADA');
        $egypt = $this->tree->parentOf($hurghada);
        $this->tree->setStatus($sunnyBeach, 'D');
        $this->tree->delete($albena);
        $this->tree->setStatus($constantine, 'H');
        $this->tree->move($egypt, 300);

        $page = $this->page(self::sold());

        self::assertSame([
            ['SUNNY BEACH, BULGARIA', 'remembered', $sunnyBeach, 'D', '', 0],
            ['ALBENA, BULGARIA', 'new', 0, '', 'deleted', $albena],
            ['ST.CONSTANTINE & ELENA, BULGARIA', 'remembered', $constantine, 'H', '', 0],
            ['EGYPT', 'new', 0, '', 'moved_out', $egypt],
            ['HURGHADA, EGYPT', 'new', 0, '', 'moved_out', $hurghada],
        ], self::problems($page), 'by country, then biggest resort first; a resort spelt two ways once, by its main spelling');

        self::assertSame('Hotel › Bulgaria › Albena', $page['problems'][1]['level']['path'], 'where the next hotel goes');
        self::assertSame('Oferte speciale › Egipt', $page['problems'][3]['level']['lost_path']);
        self::assertSame('Oferte speciale › Egipt › Hurghada', $page['problems'][4]['level']['lost_path'], 'its resort went with it');
        self::assertSame([], $page['to_move']);
    }

    public function testWithNoRootNothingNeedsALookAndNothingCanMove(): void
    {
        $sunnyBeach = $this->resolver()->categoryFor('BULGARIA', 'SUNNY BEACH');
        $this->tree->setStatus($sunnyBeach, 'D');
        $page = $this->page(self::sold(), [['product_id' => 1, 'country' => 'BULGARIA', 'resort' => 'SUNNY BEACH', 'category_id' => 90]], 0);

        self::assertSame(HotelCategoryResolver::ROOT_NOT_CHOSEN, $page['root_problem']);
        self::assertSame('', $page['root_label']);
        self::assertSame(['none', 'none', 'none'], array_column($page['examples'], 'kind'));
        self::assertSame([], $page['problems'], 'no hotel is added: the page says so once, above');
        self::assertSame([], $page['to_move']);
    }

    public function testTestAHotelShowsEachLevelAndWhereItsProductIsNow(): void
    {
        $sunnyBeach = $this->resolver()->categoryFor('BULGARIA', 'SUNNY BEACH');
        $hotel = ['hotel_id' => '10482', 'hotel_name' => 'Sea View', 'country' => 'BULGARIA', 'resort' => 'SUNNY BEACH', 'product_id' => 77, 'category_id' => 90];

        $probe = CategoriesPage::probe($this->resolver(), $this->tree, $hotel, true, 'ro');

        self::assertSame(['country', 'resort'], array_column($probe['levels'], 'level'));
        self::assertSame(['remembered', 'remembered'], array_map(static fn (array $l): string => $l['view']['state'], $probe['levels']));
        self::assertSame([$sunnyBeach, 'Hotel › Bulgaria › Sunny Beach'], [$probe['target']['category_id'], $probe['target']['path']]);
        self::assertSame('BULGARIA › Litoral BULGARIA', $probe['product_path']);
        self::assertFalse($probe['in_place']);

        $hotel['category_id'] = $sunnyBeach;
        self::assertTrue(CategoriesPage::probe($this->resolver(), $this->tree, $hotel, true, 'ro')['in_place']);

        $none = CategoriesPage::probe($this->resolver(0), $this->tree, $hotel, true, 'ro');
        self::assertSame([[], 'none'], [$none['levels'], $none['target']['state']]);
        $new = CategoriesPage::probe($this->resolver(), $this->tree, ['resort' => 'OBZOR', 'product_id' => 0, 'category_id' => 0] + $hotel, true, 'ro');
        self::assertSame(['new', 'Hotel › Bulgaria › Obzor', ''], [$new['target']['state'], $new['target']['path'], $new['product_path']]);
    }

    public function testTheRootList(): void
    {
        self::assertSame(
            [['value' => 0, 'label' => 'None', 'selected' => false], ['value' => 500, 'label' => 'Catalog / Hotel', 'selected' => true]],
            CategoriesPage::rootOptions([0 => 'None', 500 => 'Catalog / Hotel'], 500),
        );
    }

    /**
     * @return array{country: string, resort: string, hotels: int, priced: int, products: int, live: int, first_seen: string, last_seen: string}
     */
    private static function catalogRow(string $country, string $resort, int $hotels): array
    {
        return ['country' => $country, 'resort' => $resort, 'hotels' => $hotels, 'priced' => $hotels, 'products' => 0, 'live' => 0, 'first_seen' => '', 'last_seen' => ''];
    }
}
