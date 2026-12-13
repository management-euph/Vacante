<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\Services;

require_once dirname(__DIR__, 2) . '/Support/unitpack_addon.php';

use PHPUnit\Framework\TestCase;
use Tygh\Addons\TravelCore\Contracts\PackageFeatureSourceInterface;
use Tygh\Addons\TravelCore\Contracts\PackageModesProviderInterface;
use Tygh\Addons\TravelCore\Contracts\PackageSeoSourceInterface;
use Tygh\Addons\TravelCore\Contracts\ProviderNormalizerInterface;
use Tygh\Addons\TravelCore\Dto\Package\PackageRoute;
use Tygh\Addons\TravelCore\Dto\Package\PackageRouteSet;
use Tygh\Addons\TravelCore\Repository\PackageSeoRepository;
use Tygh\Addons\TravelCore\Services\PackageSeo;
use Tygh\Addons\TravelCore\Services\TravelProviderRegistry;
use Tygh\Addons\TravelCore\Tests\Support\DbStub;
use Tygh\Registry;

/**
 * The Packages templates follow each hotel's departures: a hotel with one
 * ahead gets its page title, meta description and keywords from them (a
 * field whose template is empty keeps its Hotels text), only what changes
 * is written, and a hotel whose departures ended gets its Hotels texts
 * back: their render, or what the fields held before where the Hotels
 * templates would not write them.
 */
final class PackageSeoTest extends TestCase
{
    private const string TODAY = '2026-12-10';

    private const array HOTELS = [
        501 => ['name' => 'Serenis', 'classification' => '5', 'city' => 'Side'],
        502 => ['name' => 'Limak', 'classification' => '4', 'city' => 'Belek'],
    ];

    /** The Hotels texts of Serenis, in both languages (the Hotels templates are Romanian alone). */
    private const array SERENIS_HOTEL = ['page_title' => 'Serenis 5* Side', 'meta_description' => 'Rezervă Serenis în Side.', 'meta_keywords' => 'Serenis, Side'];

    private const array SERENIS_RO = ['page_title' => 'Serenis – sejur cu avionul', 'meta_description' => 'Sejur la Serenis, cu avionul din București: 7 nopți, iunie.', 'meta_keywords' => 'Serenis, Side'];

    private const array SERENIS_EN = ['page_title' => 'Serenis – holiday by plane', 'meta_description' => 'Holiday at Serenis, by plane from București: 7 nights, June.', 'meta_keywords' => 'Serenis, Side'];

    /** @var array<int, array<string, array<string, string>>> product => language => the three fields, in ?:product_descriptions */
    private array $current = [];

    /** @var array<int, array<string, array<string, string>>> product => its fields before, in ?:travel_package_seo */
    private array $held = [];

    /** @var list<array{0: string, 1: list<mixed>}> */
    private array $queries = [];

    protected function setUp(): void
    {
        TravelProviderRegistry::reset();
        DbStub::reset();
        PackageSeoRepository::resetEnsured();
        Registry::set('addons', ['unitpack' => []]);
        Registry::set('addons.unitpack', []);
        fn_set_storage_data('travel_core_seo_unitpack', '');
        fn_set_storage_data('travel_core_seo_unitpack_packages', '');
        $this->current = [];
        $this->held = [];
        $this->queries = [];
        DbStub::$getArray = function (string $query, mixed ...$params): array {
            $rows = [];
            if (str_contains($query, 'FROM ?:travel_package_seo')) {
                foreach ($this->held as $productId => $previous) {
                    $rows[] = ['product_id' => (string) $productId, 'previous' => (string) json_encode($previous)];
                }
            }
            if (str_contains($query, 'FROM ?:product_descriptions')) {
                foreach (array_intersect_key($this->current, array_flip((array) $params[0])) as $productId => $languages) {
                    foreach (array_intersect_key($languages, array_flip((array) $params[1])) as $lang => $fields) {
                        $rows[] = ['product_id' => (string) $productId, 'lang_code' => $lang] + $fields;
                    }
                }
            }

            return $rows;
        };
        DbStub::$getFields = fn (string $query): array => str_contains($query, 'FROM ?:travel_package_seo') ? array_map('strval', array_keys($this->held)) : [];
        DbStub::$query = function (string $query, mixed ...$params): int {
            if ($query !== PackageSeoRepository::CREATE_SQL) {
                $this->queries[] = [$query, array_values($params)];
            }

            return 1;
        };
    }

    protected function tearDown(): void
    {
        TravelProviderRegistry::reset();
        DbStub::reset();
        PackageSeoRepository::resetEnsured();
        fn_set_storage_data('travel_core_seo_unitpack', '');
        fn_set_storage_data('travel_core_seo_unitpack_packages', '');
    }

    private static function translate(): \Closure
    {
        $words = [
            'travel_core.seo_transport_flight' => ['ro' => 'cu avionul', 'en' => 'by plane'],
            'travel_core.seo_transport_bus' => ['ro' => 'cu autocarul', 'en' => 'by coach'],
            'travel_core.seo_transport_or' => ['ro' => '[a] sau [b]', 'en' => '[a] or [b]'],
        ];

        return static fn (string $key, array $params, string $lang): string => strtr($words[$key][$lang] ?? $key, $params);
    }

    private static function routes(string $date): PackageRouteSet
    {
        return new PackageRouteSet([], [new PackageRoute('flight', 'București', 'OTP', 'Antalya', '3713', [7], [$date])]);
    }

    /**
     * @param list<array{product_ids: list<int>, routes: PackageRouteSet}> $groups
     * @param array<int, array<string, mixed>> $hotels
     */
    private static function source(array $groups, array $hotels = self::HOTELS): PackageModesProviderInterface&PackageSeoSourceInterface
    {
        return new class ($groups, $hotels) implements PackageModesProviderInterface, PackageSeoSourceInterface {
            /** @var list<list<int>|null> */
            public array $askedRoutes = [];

            /**
             * @param list<array{product_ids: list<int>, routes: PackageRouteSet}> $groups
             * @param array<int, array<string, mixed>> $hotels
             */
            public function __construct(private readonly array $groups, private readonly array $hotels)
            {
            }

            #[\Override]
            public function packageModes(string $hotelId): array
            {
                return [];
            }

            #[\Override]
            public function productRoutes(string $today, ?array $productIds = null): iterable
            {
                $this->askedRoutes[] = $productIds;
                foreach ($this->groups as $group) {
                    $ids = $productIds === null ? $group['product_ids'] : array_values(array_intersect($group['product_ids'], $productIds));
                    if ($ids !== []) {
                        yield ['product_ids' => $ids, 'routes' => $group['routes']];
                    }
                }
            }

            #[\Override]
            public function packageFeatureFields(): array
            {
                return [];
            }

            #[\Override]
            public function seoAddon(): string
            {
                return 'unitpack';
            }

            #[\Override]
            public function hotelSeoPlaceholders(array $productIds): array
            {
                return array_intersect_key($this->hotels, array_flip($productIds));
            }
        };
    }

    private function register(PackageModesProviderInterface $provider): void
    {
        TravelProviderRegistry::register('packer', 'Packer', $this->createStub(ProviderNormalizerInterface::class));
        TravelProviderRegistry::setPackageModesProvider('packer', $provider);
    }

    /** @param list<string> $lines */
    private static function seo(array &$lines = []): PackageSeo
    {
        return new PackageSeo(new PackageSeoRepository(), static function (string $line) use (&$lines): void {
            $lines[] = $line;
        }, self::translate(), ['ro', 'en']);
    }

    /**
     * The writes to ?:product_descriptions: [product, language, fields].
     *
     * @return list<array{0: int, 1: string, 2: array<string, string>}>
     */
    private function writes(): array
    {
        $writes = [];
        foreach ($this->queries as [$query, $params]) {
            if (str_starts_with($query, 'UPDATE ?:product_descriptions')) {
                $writes[] = [$params[1], $params[2], $params[0]];
            }
        }

        return $writes;
    }

    /** @return list<string> the statements on ?:travel_package_seo */
    private function holding(): array
    {
        $statements = [];
        foreach ($this->queries as [$query, $params]) {
            if (str_contains($query, '?:travel_package_seo')) {
                $statements[] = $query . ' ' . (string) json_encode($params, JSON_UNESCAPED_UNICODE);
            }
        }

        return $statements;
    }

    public function testAHotelWithADepartureAheadGetsThePackagesTexts(): void
    {
        $this->register(self::source([['product_ids' => [501, 502], 'routes' => self::routes('2027-06-04')]]));
        $this->current = [
            501 => ['ro' => self::SERENIS_HOTEL, 'en' => self::SERENIS_HOTEL],
            502 => ['ro' => ['page_title' => 'Limak 4* Belek', 'meta_description' => '', 'meta_keywords' => '']],   // no English description
        ];
        $lines = [];

        $result = self::seo($lines)->applyProvider('packer', self::TODAY);

        self::assertSame(['held' => 2, 'written' => 2, 'reverted' => 0], $result);
        self::assertSame([
            [501, 'ro', array_diff_assoc(self::SERENIS_RO, self::SERENIS_HOTEL)],
            [501, 'en', array_diff_assoc(self::SERENIS_EN, self::SERENIS_HOTEL)],
            [502, 'ro', ['page_title' => 'Limak – sejur cu avionul', 'meta_description' => 'Sejur la Limak, cu avionul din București: 7 nopți, iunie.', 'meta_keywords' => 'Limak, Belek']],
        ], $this->writes(), 'only what changes; an empty Packages template keeps the Hotels text');
        $holding = $this->holding();
        self::assertCount(1, $holding);
        self::assertStringStartsWith('INSERT IGNORE INTO ?:travel_package_seo', $holding[0]);
        self::assertStringContainsString('(501, \'packer\', \'{\"ro\":{\"page_title\":\"Serenis 5* Side\"', $holding[0], 'held with its fields as they were');
        self::assertStringContainsString('(502, \'packer\', \'{\"ro\":{\"page_title\":\"Limak 4* Belek\"', $holding[0]);
        self::assertStringStartsWith('INSERT IGNORE', $this->queries[0][0], 'held before its texts are written');
        self::assertSame(['packer: 2 hotels with packages (2 written), 0 given their Hotels texts back'], $lines);
    }

    public function testOnlyTheTextsThatChangeAreWritten(): void
    {
        $this->register(self::source([['product_ids' => [501], 'routes' => self::routes('2027-06-04')]]));
        $this->held = [501 => ['ro' => self::SERENIS_HOTEL]];
        $this->current = [501 => ['ro' => self::SERENIS_RO, 'en' => self::SERENIS_EN]];

        self::assertSame(['held' => 1, 'written' => 0, 'reverted' => 0], self::seo()->applyProvider('packer', self::TODAY));
        self::assertSame([], $this->queries, 'held already, nothing changed');
    }

    public function testAHotelWhoseDeparturesEndedGetsItsHotelsTextsBack(): void
    {
        $this->register(self::source([
            ['product_ids' => [501], 'routes' => self::routes('2026-12-01')],
            ['product_ids' => [502], 'routes' => self::routes('2027-06-04')],
        ]));
        $this->held = [
            501 => ['ro' => ['page_title' => 'An old Hotels text', 'meta_description' => '', 'meta_keywords' => '']],
            502 => [],
        ];
        $this->current = [
            501 => ['ro' => self::SERENIS_RO, 'en' => self::SERENIS_EN],
            502 => ['ro' => ['page_title' => 'Limak – sejur cu avionul', 'meta_description' => 'Sejur la Limak, cu avionul din București: 7 nopți, iunie.', 'meta_keywords' => 'Limak, Belek']],
        ];

        self::assertSame(['held' => 1, 'written' => 0, 'reverted' => 1], self::seo()->applyProvider('packer', self::TODAY));
        self::assertSame([
            [501, 'ro', ['page_title' => 'Serenis 5* Side', 'meta_description' => 'Rezervă Serenis în Side.']],
            [501, 'en', ['page_title' => 'Serenis 5* Side', 'meta_description' => 'Rezervă Serenis în Side.']],
        ], $this->writes(), 'the Hotels templates write them as they read today');
        self::assertSame(['DELETE FROM ?:travel_package_seo WHERE product_id IN (?n) [[501]]'], $this->holding());
    }

    public function testUnderFillOnlyEmptyFieldsTheyGetBackWhatTheyHeld(): void
    {
        fn_set_storage_data('travel_core_seo_unitpack', (string) json_encode(['seo_overwrite_mode' => 'fill_if_empty']));
        $this->register(self::source([]));
        $this->held = [501 => ['ro' => ['page_title' => 'Serenis – my own title', 'meta_description' => '', 'meta_keywords' => 'my, own, words']]];
        $this->current = [501 => ['ro' => self::SERENIS_RO]];

        self::assertSame(['held' => 0, 'written' => 0, 'reverted' => 1], self::seo()->applyProvider('packer', self::TODAY));
        self::assertSame([
            [501, 'ro', ['page_title' => 'Serenis – my own title', 'meta_description' => 'Rezervă Serenis în Side.', 'meta_keywords' => 'my, own, words']],
        ], $this->writes(), 'an empty field is filled, as the Hotels templates fill it');
    }

    public function testWithNoPackagesTemplateEveryHeldHotelGetsItsHotelsTextsBack(): void
    {
        fn_set_storage_data('travel_core_seo_unitpack_packages', (string) json_encode([
            'seo_field_page_title' => 'N',
            'seo_field_meta_description' => 'N',
            'seo_field_meta_keywords' => 'Y',
        ]));
        $source = self::source([['product_ids' => [501], 'routes' => self::routes('2027-06-04')]]);
        $this->register($source);
        $this->held = [501 => ['ro' => self::SERENIS_HOTEL]];
        $this->current = [501 => ['ro' => self::SERENIS_RO]];

        self::assertSame(['held' => 0, 'written' => 0, 'reverted' => 1], self::seo()->applyProvider('packer', self::TODAY));
        self::assertSame([], $source->askedRoutes, 'no routes to read');
        self::assertSame([[501, 'ro', array_diff_assoc(self::SERENIS_HOTEL, self::SERENIS_RO)]], $this->writes());
    }

    public function testAHeldHotelThatIsNoLongerStoredGetsWhatItHadBefore(): void
    {
        $this->register(self::source([['product_ids' => [503], 'routes' => self::routes('2027-06-04')]]));
        $this->held = [503 => ['ro' => ['page_title' => 'Gone 3* Kemer']]];
        $this->current = [503 => ['ro' => ['page_title' => 'Gone – sejur cu avionul', 'meta_description' => 'Sejur la Gone', 'meta_keywords' => '']]];

        self::assertSame(['held' => 0, 'written' => 0, 'reverted' => 1], self::seo()->applyProvider('packer', self::TODAY));
        self::assertSame([[503, 'ro', ['page_title' => 'Gone 3* Kemer']]], $this->writes(), 'what is not known is left as it is');
    }

    public function testAHotelProductJustMade(): void
    {
        $source = self::source([['product_ids' => [501, 502], 'routes' => self::routes('2027-06-04')]]);
        $this->register($source);
        $this->current = [501 => ['ro' => self::SERENIS_HOTEL]];
        $asked = [];
        $inner = DbStub::$getArray;
        DbStub::$getArray = static function (string $query, mixed ...$params) use (&$asked, $inner): array {
            if (str_contains($query, 'FROM ?:travel_package_seo')) {
                $asked[] = $params;
            }

            return $inner($query, ...$params);
        };

        self::assertSame(['held' => 1, 'written' => 1, 'reverted' => 0], self::seo()->applyProvider('packer', self::TODAY, [501]));
        self::assertSame([[501]], $source->askedRoutes);
        self::assertSame([['packer', 'AND product_id IN (501)']], $asked, 'only its own row is read');
    }

    public function testASupplierWithNoPackagesTemplatesIsLeftAlone(): void
    {
        $this->register(new class implements PackageModesProviderInterface, PackageFeatureSourceInterface {
            #[\Override]
            public function packageModes(string $hotelId): array
            {
                return [];
            }

            #[\Override]
            public function productRoutes(string $today, ?array $productIds = null): iterable
            {
                return [];
            }

            #[\Override]
            public function packageFeatureFields(): array
            {
                return [];
            }
        });

        self::assertNull(TravelProviderRegistry::packageSeoSource('packer'));
        self::assertNull(TravelProviderRegistry::packageSeoSource('nobody'));
        self::assertSame(['held' => 0, 'written' => 0, 'reverted' => 0], self::seo()->applyProvider('packer', self::TODAY));
        self::assertSame(['held' => 0, 'written' => 0, 'reverted' => 0], self::seo()->applyProvider('nobody', self::TODAY));
        self::assertSame([], $this->queries);
    }

    public function testTheSampleIsAHotelWithADepartureAhead(): void
    {
        $source = self::source([
            ['product_ids' => [502], 'routes' => self::routes('2026-12-01')],
            ['product_ids' => [501], 'routes' => self::routes('2027-06-04')],
        ]);
        $this->register($source);
        $this->held = [502 => []];

        $sample = self::seo()->sample('packer', self::TODAY);

        self::assertNotNull($sample);
        self::assertSame([[502], null], $source->askedRoutes, 'a hotel held first, then any');
        self::assertSame('Serenis', $sample['name']);
        self::assertSame('7', $sample['nights']);
        self::assertInstanceOf(\Closure::class, $sample['transport']);
        self::assertNull(self::seo()->sample('nobody', self::TODAY));
    }
}
