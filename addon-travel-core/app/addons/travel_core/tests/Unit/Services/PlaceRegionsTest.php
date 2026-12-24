<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\Services;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\TravelCore\Contracts\FeatureMapRepositoryInterface;
use Tygh\Addons\TravelCore\Contracts\PlaceRegionSourceInterface;
use Tygh\Addons\TravelCore\Contracts\ProviderNormalizerInterface;
use Tygh\Addons\TravelCore\Services\FeatureMapper;
use Tygh\Addons\TravelCore\Services\PlaceRegions;
use Tygh\Addons\TravelCore\Services\TravelProviderRegistry;

/**
 * Eurosite sends a hotel's city without its region: it is the one the same
 * city has at Novoton, else at Sphinx, and none when they do not settle it.
 *
 * @phpstan-import-type Place from PlaceRegionSourceInterface
 */
final class PlaceRegionsTest extends TestCase
{
    protected function setUp(): void
    {
        TravelProviderRegistry::reset();
        FeatureMapper::setRepository(self::createStub(FeatureMapRepositoryInterface::class));
        FeatureMapper::clearCache();
    }

    protected function tearDown(): void
    {
        FeatureMapper::clearCache();
        FeatureMapper::setRepository(null);
        TravelProviderRegistry::reset();
    }

    /** @param array<string, list<array{0: string, 1: string, 2?: int, 3?: float, 4?: float}>> $byCountry the city, its region, the hotels, the coordinates */
    private static function source(string $provider, array $byCountry): PlaceRegionSourceInterface
    {
        return new class ($provider, $byCountry) implements PlaceRegionSourceInterface {
            /** @var list<string> the countries read */
            public array $read = [];

            /** @param array<string, list<array{0: string, 1: string, 2?: int, 3?: float, 4?: float}>> $byCountry */
            public function __construct(private readonly string $name, private readonly array $byCountry)
            {
            }

            #[\Override]
            public function provider(): string
            {
                return $this->name;
            }

            #[\Override]
            public function citiesOf(string $countryCode): array
            {
                $this->read[] = $countryCode;

                return array_map(
                    static fn (array $row): array => ['city' => $row[0], 'region' => $row[1], 'hotels' => $row[2] ?? 0, 'latitude' => $row[3] ?? null, 'longitude' => $row[4] ?? null],
                    $this->byCountry[$countryCode] ?? [],
                );
            }
        };
    }

    public function testNovotonIsAskedBeforeSphinxHoweverEachWritesTheCity(): void
    {
        $novoton = self::source('novoton', ['BG' => [['GOLDEN SANDS', 'VARNA', 80], ['BOROVETS', 'SOFIA', 9]]]);
        $sphinx = self::source('sphinx', ['BG' => [['Borovets', 'Kyustendil', 0, 42.26, 23.6], ['Obzor', 'Burgas', 0, 42.8, 27.8]], 'RO' => [['Mamaia', 'Judetul Constanta', 0, 44.2, 28.6]]]);
        $regions = new PlaceRegions(['novoton' => $novoton, 'sphinx' => $sphinx]);

        self::assertSame('Varna', $regions->regionOf('eurosite', 'BG', 'Nisipurile de Aur'));
        self::assertSame('Sofia', $regions->regionOf('eurosite', 'bg', 'Borovets'), 'where Novoton\'s hotels are, not where Sphinx\'s list puts it');
        self::assertSame('Burgas', $regions->regionOf('eurosite', 'BG', 'Obzor'), 'one only Sphinx has');
        self::assertSame('Judetul Constanta', $regions->regionOf('eurosite', 'RO', 'Mamaia'));
        self::assertSame('', $regions->regionOf('eurosite', 'BG', 'Mamaia'), 'a city of another country');
        self::assertSame('', $regions->regionOf('eurosite', 'BG', 'Arkutino'), 'one nobody has');
        self::assertSame(['', ''], [$regions->regionOf('eurosite', '', 'Obzor'), $regions->regionOf('eurosite', 'BG', '')]);
        self::assertSame([['BG', 'RO'], ['BG', 'RO']], [$novoton->read ?? null, $sphinx->read ?? null], 'a country is read once');
    }

    public function testACityInTwoRegionsGoesByTheHotels(): void
    {
        $regions = new PlaceRegions(['novoton' => self::source('novoton', ['BG' => [
            ['PAMPOROVO', 'SMOLYAN', 12], ['PAMPOROVO', 'PLOVDIV', 27], ['CHEPELARE', 'PLOVDIV', 1], ['CHEPELARE', 'SMOLYAN', 1], ['KITEN', 'BURGAS', 3], ['KITEN', 'Burgas', 1],
        ]])]);

        self::assertSame('Plovdiv', $regions->regionOf('eurosite', 'BG', 'Pamporovo'), 'where most of them are');
        self::assertSame('', $regions->regionOf('eurosite', 'BG', 'Chepelare'), 'as many in each: none is better than a guess');
        self::assertSame('Burgas', $regions->regionOf('eurosite', 'BG', 'Kiten'), 'one region, written twice');
    }

    /** Romania has several towns of one name; the hotel's coordinates say which. */
    public function testCoordinatesTellCitiesOfOneNameApart(): void
    {
        $regions = new PlaceRegions(['sphinx' => self::source('sphinx', ['RO' => [
            ['Zarnesti', 'Judetul Brasov', 0, 45.5667, 25.3333], ['Zarnesti', 'Judetul Buzau', 0, 45.1, 26.8], ['Paltinis', 'Judetul Caras-Severin', 0, 45.4, 22.2],
        ]])]);

        self::assertSame('Judetul Brasov', $regions->regionOf('eurosite', 'RO', 'Zărnești', 45.55, 25.31));
        self::assertSame('Judetul Buzau', $regions->regionOf('eurosite', 'RO', 'Zărnești', 45.12, 26.79));
        self::assertSame('', $regions->regionOf('eurosite', 'RO', 'Zărnești'), 'no coordinates: it could be either');
        self::assertSame('', $regions->regionOf('eurosite', 'RO', 'Păltiniș', 45.66, 23.93), 'the resort near Sibiu is 130 km from the village Sphinx has');
        self::assertSame('Judetul Caras-Severin', $regions->regionOf('eurosite', 'RO', 'Păltiniș'), 'without coordinates there is only that one');
    }

    /** Two names the admin gave the same CS-Cart value are one city here too. */
    public function testACityTheAdminJoinedWithAnother(): void
    {
        $repository = self::createStub(FeatureMapRepositoryInterface::class);
        $repository->method('findByAlias')->willReturnCallback(static fn (string $source, string $type, string $value): ?array => [$source, $type, $value] === ['eurosite', 'city', 'Agia Napa']
            ? ['map_id' => 5, 'canonical_code' => 'agia_napa', 'cscart_variant_id' => 300]
            : null);
        $repository->method('codesOfVariant')->willReturnCallback(static fn (string $type, int $variantId): array => [$type, $variantId] === ['city', 300] ? ['agia_napa', 'ayia_napa'] : []);
        FeatureMapper::setRepository($repository);

        $regions = new PlaceRegions(['sphinx' => self::source('sphinx', ['CY' => [['Ayia Napa', 'Famagusta']]])]);

        self::assertSame('Famagusta', $regions->regionOf('eurosite', 'CY', 'Agia Napa'));
    }

    public function testTheSuppliersAreAskedInTheOrderTheyRegistered(): void
    {
        $normalizer = self::createStub(ProviderNormalizerInterface::class);
        TravelProviderRegistry::setPlaceRegionSource('novoton', self::source('novoton', []));
        self::assertSame([], TravelProviderRegistry::placeRegionSources(), 'a source without its supplier');

        foreach (['novoton', 'sphinx', 'eurosite'] as $provider) {
            TravelProviderRegistry::register($provider, ucfirst($provider), $normalizer);
        }
        TravelProviderRegistry::setPlaceRegionSource('sphinx', self::source('sphinx', ['BG' => [['Borovets', 'Kyustendil']]]));
        TravelProviderRegistry::setPlaceRegionSource('novoton', self::source('novoton', ['BG' => [['BOROVETS', 'SOFIA', 9]]]));
        TravelProviderRegistry::setPlaceRegionSource('eurosite', self::source('sphinx', []));

        self::assertSame(['novoton', 'sphinx'], array_keys(TravelProviderRegistry::placeRegionSources()), 'and none that speaks for another');
        self::assertSame('Sofia', (new PlaceRegions())->regionOf('eurosite', 'BG', 'Borovets'));
    }
}
