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
 * Novoton → Categories: every destination sold with the category its hotels
 * go to, as the next product run would do it (docs/novoton-category-mapping-plan.md,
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
     * @return array{root_id: int, root_problem: string, root_label: string, countries: list<array<string, mixed>>, tiles: array<string, int>, examples: list<array{where: string, path: string, category_id: int, kind: string}>, warnings: int}
     */
    private function page(array $sold, array $products = [], int $root = self::ROOT): array
    {
        return CategoriesPage::build($this->resolver($root), $this->tree, $sold, $products, 'ro');
    }

    /**
     * @param array{countries: list<array<string, mixed>>} $page
     *
     * @return array<string, mixed>
     */
    private static function country(array $page, string $key): array
    {
        foreach ($page['countries'] as $country) {
            if ($country['key'] === $key) {
                return $country;
            }
        }
        self::fail("no {$key}");
    }

    /**
     * @param array<string, mixed> $country
     *
     * @return list<string> "NAME: state path #id"
     */
    private static function rows(array $country): array
    {
        $out = [];
        /** @var list<array{name: string, same_as: string, level: array{state: string, path: string, category_id: int}}> $rows */
        $rows = $country['rows'];
        foreach ($rows as $row) {
            $out[] = "{$row['name']}: {$row['level']['state']} {$row['level']['path']} #{$row['level']['category_id']}" . ($row['same_as'] !== '' ? " = {$row['same_as']}" : '');
        }

        return $out;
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

    public function testAnEmptyRootShowsEveryCategoryAsNotYetWithItsFuturePath(): void
    {
        $page = $this->page(self::sold());

        self::assertSame(HotelCategoryResolver::ROOT_OK, $page['root_problem']);
        self::assertSame('Hotel', $page['root_label']);
        self::assertSame(['Bulgaria', 'Egipt'], array_column($page['countries'], 'name'), 'named in the admin language, by name');

        $bulgaria = self::country($page, 'BULGARIA');
        self::assertSame(['state' => 'new', 'path' => 'Hotel › Bulgaria'], array_intersect_key($bulgaria['level'], ['state' => 1, 'path' => 1]));
        self::assertSame([
            'SUNNY BEACH: new Hotel › Bulgaria › Sunny Beach #0',
            'ALBENA: new Hotel › Bulgaria › Albena #0',
            'ST.CONSTANTINE & ELENA: new Hotel › Bulgaria › St. Constantine & Elena #0',
            'ST. CONSTANTINE AND ELENA: new Hotel › Bulgaria › St. Constantine & Elena #0 = St. Constantine & Elena',
        ], self::rows($bulgaria), 'biggest first; a second spelling sits with its resort');
        self::assertSame(3, $bulgaria['resorts']);
        self::assertSame(107, $bulgaria['hotels']);

        self::assertSame(
            ['countries' => 2, 'resorts' => 4, 'ready_countries' => 0, 'ready_resorts' => 0, 'new_countries' => 2, 'new_resorts' => 4, 'products' => 0, 'to_move' => 0],
            $page['tiles'],
        );
        self::assertSame([], $this->tree->created, 'the page creates nothing');
        self::assertSame([], $this->memory->rows);
    }

    public function testCategoriesInUseAreShownWithTheirIdsAndProductsCounted(): void
    {
        $sunnyBeach = $this->resolver()->categoryFor('BULGARIA', 'SUNNY BEACH');
        $bulgariaId = $this->tree->parentOf($sunnyBeach);
        $page = $this->page(self::sold(), [
            ['product_id' => 1, 'country' => 'BULGARIA', 'resort' => 'SUNNY BEACH', 'category_id' => $sunnyBeach],
            ['product_id' => 2, 'country' => 'BULGARIA', 'resort' => 'Sunny Beach', 'category_id' => 90],
            ['product_id' => 3, 'country' => 'BULGARIA', 'resort' => 'ALBENA', 'category_id' => 90],
            ['product_id' => 4, 'country' => 'TURKEY', 'resort' => 'SIDE', 'category_id' => 90],
        ]);

        $bulgaria = self::country($page, 'BULGARIA');
        self::assertSame('remembered', $bulgaria['level']['state']);
        self::assertSame($bulgariaId, $bulgaria['level']['category_id']);
        self::assertSame("SUNNY BEACH: remembered Hotel › Bulgaria › Sunny Beach #{$sunnyBeach}", self::rows($bulgaria)[0]);
        self::assertSame('ALBENA: new Hotel › Bulgaria › Albena #0', self::rows($bulgaria)[1]);
        self::assertSame([2, 1], [$bulgaria['rows'][0]['products'], $bulgaria['rows'][0]['to_move']], 'one already in place');
        self::assertSame([1, 1], [$bulgaria['rows'][1]['products'], $bulgaria['rows'][1]['to_move']]);
        self::assertSame([3, 2], [$bulgaria['products'], $bulgaria['to_move']]);

        self::assertSame(1, $page['tiles']['ready_countries']);
        self::assertSame(1, $page['tiles']['ready_resorts']);
        self::assertSame(3, $page['tiles']['new_resorts']);
        self::assertSame(2, $page['tiles']['to_move'], 'Turkey is not sold: not counted');
        self::assertSame(['new' => 2, 'warn' => 0, 'to_move' => 1], $page['filters'], 'countries per filter');

        self::assertSame([
            ['where' => 'SUNNY BEACH, BULGARIA', 'path' => 'Hotel › Bulgaria › Sunny Beach', 'category_id' => $sunnyBeach, 'kind' => 'ready'],
            ['where' => 'ALBENA, BULGARIA', 'path' => 'Hotel › Bulgaria › Albena', 'category_id' => 0, 'kind' => 'new_resort'],
            ['where' => 'HURGHADA, EGYPT', 'path' => 'Hotel › Egipt › Hurghada', 'category_id' => 0, 'kind' => 'new_country'],
        ], $page['examples']);
    }

    public function testAHandMadeCategoryIsFoundAndAMovedOneShowsWhereItIs(): void
    {
        $this->tree->add(600, self::ROOT, ['ro' => 'Litoral', 'en' => 'Seaside']);
        $albena = $this->resolver()->categoryFor('BULGARIA', 'ALBENA');
        $this->tree->move($albena, 600);
        $this->tree->add(700, self::ROOT, ['ro' => 'Egipt', 'en' => 'Egypt']);

        $page = $this->page(self::sold());

        self::assertSame("ALBENA: remembered Hotel › Litoral › Albena #{$albena}", self::rows(self::country($page, 'BULGARIA'))[1], 'moved inside the root: still in use, shown where it is');
        $egypt = self::country($page, 'EGYPT');
        self::assertSame(['found', 700, 'Hotel › Egipt'], [$egypt['level']['state'], $egypt['level']['category_id'], $egypt['level']['path']]);
        self::assertSame(['HURGHADA: new Hotel › Egipt › Hurghada #0'], self::rows($egypt));
    }

    public function testDisabledDeletedAndMovedOutCategoriesAreWarnings(): void
    {
        $sunnyBeach = $this->resolver()->categoryFor('BULGARIA', 'SUNNY BEACH');
        $albena = $this->resolver()->categoryFor('BULGARIA', 'ALBENA');
        $hurghada = $this->resolver()->categoryFor('EGYPT', 'HURGHADA');
        $egypt = $this->tree->parentOf($hurghada);
        $this->tree->setStatus($sunnyBeach, 'D');
        $this->tree->delete($albena);
        $this->tree->move($egypt, 300);

        $page = $this->page(self::sold());
        $bulgaria = self::country($page, 'BULGARIA');

        $sunny = $bulgaria['rows'][0]['level'];
        self::assertSame(['remembered', 'D', true], [$sunny['state'], $sunny['status'], $sunny['warn']], 'disabled: still used, but warned about');
        $alb = $bulgaria['rows'][1]['level'];
        self::assertSame(['new', 'deleted', $albena, true], [$alb['state'], $alb['lost'], $alb['lost_id'], $alb['warn']]);

        $egyptRow = self::country($page, 'EGYPT');
        self::assertSame(['new', 'moved_out', $egypt, 'Oferte speciale › Egipt'], [$egyptRow['level']['state'], $egyptRow['level']['lost'], $egyptRow['level']['lost_id'], $egyptRow['level']['lost_path']]);
        self::assertSame(['moved_out', $hurghada], [$egyptRow['rows'][0]['level']['lost'], $egyptRow['rows'][0]['level']['lost_id']], 'its resort went with it');

        self::assertSame([2, 2], [$bulgaria['warn'], $egyptRow['warn']]);
        self::assertSame(4, $page['warnings']);
        self::assertSame(['new' => 2, 'warn' => 2, 'to_move' => 0], $page['filters']);
    }

    public function testWithNoRootNothingIsAddedAndNothingCanMove(): void
    {
        $page = $this->page(self::sold(), [['product_id' => 1, 'country' => 'BULGARIA', 'resort' => 'SUNNY BEACH', 'category_id' => 90]], 0);

        self::assertSame(HotelCategoryResolver::ROOT_NOT_CHOSEN, $page['root_problem']);
        self::assertSame('', $page['root_label']);
        $bulgaria = self::country($page, 'BULGARIA');
        self::assertSame('none', $bulgaria['level']['state']);
        self::assertSame(['none'], array_values(array_unique(array_map(static fn (array $r): string => $r['level']['state'], $bulgaria['rows']))));
        self::assertSame([1, 0], [$bulgaria['products'], $bulgaria['to_move']]);
        self::assertSame(['none', 'none', 'none'], array_column($page['examples'], 'kind'));
        self::assertSame(0, $page['tiles']['new_resorts']);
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

    public function testTheRootListAndTheCountriesNotSold(): void
    {
        self::assertSame(
            [['value' => 0, 'label' => 'None', 'selected' => false], ['value' => 500, 'label' => 'Catalog / Hotel', 'selected' => true]],
            CategoriesPage::rootOptions([0 => 'None', 500 => 'Catalog / Hotel'], 500),
        );
        self::assertSame(['Albania', 'Cipru', 'Grecia'], CategoriesPage::notSold(['ALBANIA', 'BULGARIA', 'CYPRUS', 'GREECE'], ['BULGARIA' => []], 'ro'));
    }

    /**
     * @return array{country: string, resort: string, hotels: int, priced: int, products: int, live: int, first_seen: string, last_seen: string}
     */
    private static function catalogRow(string $country, string $resort, int $hotels): array
    {
        return ['country' => $country, 'resort' => $resort, 'hotels' => $hotels, 'priced' => $hotels, 'products' => 0, 'live' => 0, 'first_seen' => '', 'last_seen' => ''];
    }
}
