<?php

declare(strict_types=1);

namespace Tygh\Addons\NovotonHolidays\Tests\Unit\Services;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tygh\Addons\NovotonHolidays\Api\NovotonNormalizer;
use Tygh\Addons\NovotonHolidays\Services\FeatureMapper;
use Tygh\Addons\NovotonHolidays\Tests\Support\DbStub;
use Tygh\Addons\TravelCore\Contracts\FeatureMapRepositoryInterface;
use Tygh\Addons\TravelCore\Services\FeatureMapper as CoreFeatureMapper;
use Tygh\Addons\TravelCore\Services\FeatureValueWriter;
use Tygh\Registry;

/**
 * A hotel detail is written to its CS-Cart feature in each style Feature
 * Mappings says can hold it: a list, a brand or checkboxes. In any other it
 * is not written, and no value is made there.
 */
final class FeatureMapperTest extends TestCase
{
    /** @var list<string> the SQL of each write */
    private array $writes = [];

    public static function setUpBeforeClass(): void
    {
        // The store's language, for the class under test only: ProviderFreeTextTest needs none set
        $language = 'Tygh\Addons\NovotonHolidays\Services\CART_LANGUAGE';
        if (!defined($language)) {
            define($language, 'en');
        }
    }

    protected function setUp(): void
    {
        $this->writes = [];
        DbStub::reset();
        $repository = self::createStub(FeatureMapRepositoryInterface::class);
        $repository->method('findByAlias')->willReturn(['map_id' => 1, 'feature_type' => 'stars', 'cscart_feature_id' => 9, 'cscart_variant_id' => 481]);
        CoreFeatureMapper::setRepository($repository);
        CoreFeatureMapper::setVariantResolver(null);
        CoreFeatureMapper::clearCache();
        Registry::set('addons.travel_core.feature_id_city', 9);
    }

    protected function tearDown(): void
    {
        Registry::set('addons.travel_core.feature_id_city', null);
        CoreFeatureMapper::clearCache();
        CoreFeatureMapper::setVariantResolver(null);
        CoreFeatureMapper::setRepository(null);
        DbStub::reset();
    }

    /** @return array<string, array{0: string, 1: list<string>}> feature style => what is written */
    public static function styles(): array
    {
        $oneValue = ['DELETE FROM', 'INSERT INTO'];

        return [
            'a list of one value' => ['S', $oneValue],
            'a number list: "4 Stars" is no number' => ['N', []],
            'a brand' => ['E', $oneValue],
            'checkboxes' => ['M', ['INSERT INTO']],
            'a number' => ['O', []],
            'a text' => ['T', []],
            'a single checkbox' => ['C', []],
            'a feature that is gone' => ['', []],
        ];
    }

    /** @param list<string> $expected */
    #[DataProvider('styles')]
    public function testADetailIsWrittenInTheStylesThatHoldIt(string $style, array $expected): void
    {
        $this->storeWithAFeatureOfStyle($style);

        $written = (new FeatureMapper())->assignFeatureViaCore(5, 'stars', '4');

        self::assertSame($expected !== [], $written);
        self::assertSame($expected, array_map(static fn (string $q): string => substr($q, 0, 11), $this->writes));
        self::assertSame(in_array($style, FeatureValueWriter::STYLES['list'], true), $written, 'the styles the page says are fine');
    }

    /** A hotel that goes from 4 to 5 stars does not keep both in a checkbox feature. */
    public function testTheEarlierValueLeavesACheckboxFeature(): void
    {
        $this->storeWithAFeatureOfStyle('M');
        $removed = [];
        DbStub::$getFields = static fn (string $q): array => str_contains($q, '?:languages') ? ['en'] : [480];
        DbStub::$query = static function (string $q, mixed ...$params) use (&$removed): int {
            if (str_starts_with($q, 'DELETE')) {
                $removed[] = $params;
            }

            return 1;
        };

        self::assertTrue((new FeatureMapper())->assignFeatureViaCore(5, 'stars', '5'));
        self::assertSame([[9, 5, 480]], $removed);
    }

    /** @param list<string> $expected */
    #[DataProvider('styles')]
    public function testMealsFacilitiesAndPlacesFollowTheSameRule(string $style, array $expected): void
    {
        $this->storeWithAFeatureOfStyle($style);
        $mapper = new FeatureMapper();
        $fits = $expected !== [];

        foreach ([
            'meals' => static fn (): bool => $mapper->assignMultipleViaCore(5, 'board', ['AI']) === 1,
            'facilities' => static fn (): bool => $mapper->assignFacilitiesViaCore(5, ['pool']) === 1,
            'the city and the region' => function () use ($mapper, $expected): bool {
                $mapper->assignPlaces(5, ['city' => 'SUNNY BEACH', 'region' => 'BURGAS']);

                return $expected !== [] && count($this->writes) === 2 * count($expected);
            },
        ] as $detail => $write) {
            $this->writes = [];

            self::assertSame($fits, $write(), $detail);
            self::assertSame($fits, $this->writes !== [], $detail);
        }
    }

    /** @return array<string, array{0: mixed, 1: list<string>}> hotelinfo's rooms (real hotels) => the room types */
    public static function roomLists(): array
    {
        $room = static fn (string $name, string $type): array => ['IdRoom' => $name, 'Type' => $type, 'RB' => '2'];

        return [
            'each type once' => [[$room('DBL 2+0', 'DBL'), $room('DBL 2+1 SEA', 'DBL'), $room('TRP 2+1 SEA', 'TRP'), $room('SGL', 'SGL')], ['DBL', 'TRP', 'SGL']],
            'Novoton\'s own words' => [[$room('QUAD 3+1 SEA', 'QUADRUPLE'), $room('QUAT 2+2', 'QUATRIPLE'), $room('1-BR APP 2+2', 'APP')], ['QUAD', 'APT']],
            'the types beside the usual ones' => [[$room('FAM 2+2', 'FAMILY'), $room('MAISONETTE 4+1', 'MAISONETTE'), $room('VILLA 4+1', 'VILLA')], ['FAMILY', 'MAISONETTE', 'VILLA']],
            'a studio or a suite sold to one person is no single room' => [
                [$room('SGL STUDIO', 'SGL'), $room('SGL JUNIOR SUITE', 'SGL'), $room('SGL 1-BR SUITE DELUXE', 'SGL'), $room('STUDIO 2+1', 'STUDIO')],
                ['STUDIO'],
            ],
            'a single room with a view is one' => [[$room('SGL PARTIAL SEA', 'SGL')], ['SGL']],
            'the only room arrives as itself, not a list' => [$room('DBL 2+2', 'DBL'), ['DBL']],
            'a type Novoton adds shows on Unmapped values' => [[$room('BUNGALOW 2+2', 'BUNGALOW')], ['BUNGALOW']],
            'no room list' => [null, []],
            'an empty one' => ['', []],
        ];
    }

    /** @param list<string> $types */
    #[DataProvider('roomLists')]
    public function testTheRoomTypesComeFromTheHotelsRoomList(mixed $rooms, array $types): void
    {
        self::assertSame($types, FeatureMapper::roomTypes(['rooms' => $rooms], new NovotonNormalizer()));
    }

    /** Written beside the meals wherever a hotel gets its details; a hotel without a room list keeps what it has. */
    public function testRoomTypesAreWrittenWithTheOtherDetails(): void
    {
        $this->storeWithAFeatureOfStyle('M');
        $mapper = new FeatureMapper();

        self::assertSame(0, $mapper->assignRoomTypes(5, [], new NovotonNormalizer()));
        self::assertSame([], $this->writes);
        self::assertSame(1, $mapper->assignRoomTypes(5, ['rooms' => ['IdRoom' => 'DBL 2+0', 'Type' => 'DBL']], new NovotonNormalizer()));
        self::assertNotSame([], $this->writes);

        foreach (['AddProductsCommand', 'ReassignFeaturesCommand'] as $command) {
            $code = (string) file_get_contents(dirname(__DIR__, 3) . "/src/Cron/Commands/{$command}.php");
            self::assertSame(1, substr_count($code, '$featureMapper->assignRoomTypes($productId, $hotelData, $normalizer);'), $command);
        }
    }

    private function storeWithAFeatureOfStyle(string $style): void
    {
        DbStub::$getField = static fn (string $q): mixed => match (true) {
            str_contains($q, 'SELECT feature_type FROM ?:product_features') => $style,
            str_contains($q, 'FROM ?:product_feature_variants WHERE variant_id = ?i') => 481,
            default => null,
        };
        DbStub::$getFields = static fn (string $q): array => str_contains($q, '?:languages') ? ['en'] : [];
        DbStub::$query = function (string $q): int {
            $this->writes[] = $q;

            return 1;
        };
    }
}
