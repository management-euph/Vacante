<?php

declare(strict_types=1);

namespace Tygh\Addons\Eurosite\Tests\Unit\Services;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tygh\Addons\Eurosite\Install\EurositeAliasSeeder;
use Tygh\Addons\Eurosite\Services\EurositeFeatureAssigner;
use Tygh\Addons\Eurosite\Tests\Support\DbStub;
use Tygh\Addons\TravelCore\Contracts\FeatureMapRepositoryInterface;
use Tygh\Addons\TravelCore\Contracts\PlaceRegionSourceInterface;
use Tygh\Addons\TravelCore\Services\FeatureMapper;
use Tygh\Addons\TravelCore\Services\FeatureValueWriter;
use Tygh\Addons\TravelCore\Services\PlaceRegions;

/**
 * Eurosite products get the shared travel features (Feature Mappings). These
 * pin what each feature type receives from a hotel row; FeatureMapper then
 * resolves the codes through the "eurosite" aliases.
 */
final class EurositeFeatureAssignerTest extends TestCase
{
    public function testFacilityKeysFoldCaseDiacriticsAndPunctuation(): void
    {
        self::assertSame('aer conditionat', EurositeFeatureAssigner::facilityKey(' Aer condiționat. '));
        self::assertSame('piscina exterioara', EurositeFeatureAssigner::facilityKey('Piscină  exterioară'));
        self::assertSame('wi-fi', EurositeFeatureAssigner::facilityKey('Wi-fi'));
        self::assertSame('', EurositeFeatureAssigner::facilityKey(' ; '));
    }

    /** @return array<string, array{0: string, 1: string|null}> the operator's words (real hotels) => the facility, null for none */
    public static function facilityWords(): array
    {
        return [
            'a remark in brackets' => ['Masaj (contra cost)', 'massage'],
            'one with a price' => ['Seif (contra cost: 5,5 euro/zi)', 'safe'],
            'one cut in the middle' => ['Seif la receptie (contra', 'safety_deposit_box'],
            'a price without brackets' => ['Telefon contracost', 'telephone'],
            'a count' => ['5 piscine exterioare', 'pool'],
            'both' => ['3 sali de conferinte (capacitate de pana la 130/40/30 locuri)', 'conference_rooms'],
            'the hotel\'s safe, not the room\'s' => ['Seif (la receptie)', 'safety_deposit_box'],
            'Wi-Fi, however written' => ['Wi - Fi', 'free_wifi'],
            'Wi-Fi that costs is not free' => ['Wifi (contra cost)', 'internet'],
            'Wi-Fi in the lobby is not the room\'s' => ['Wi-Fi in zonele publice (gratuit)', 'internet'],
            'parking that costs is not free' => ['Parcare (contra cost)', 'parking'],
            'parking that is free' => ['Parcare (gratuita)', 'free_parking'],
            'the opposite of a facility' => ['Nu se accepta animale de companie', null],
            'a sentence' => ['Hotelul are 6 etaje', null],
            'a bar\'s own name' => ['Lobby bar Cleopatra', null],
        ];
    }

    #[DataProvider('facilityWords')]
    public function testWhatTheOperatorAddsIsLeftOut(string $label, ?string $facility): void
    {
        self::assertSame($facility, EurositeAliasSeeder::FACILITIES[EurositeFeatureAssigner::facilityKey($label)] ?? null);
    }

    public function testAHotelRowGivesEveryFeatureItsCodes(): void
    {
        $codes = (new EurositeFeatureAssigner())->codes([
            'category' => 4,
            'hotel_class' => 'Vila',
            'name' => 'VILA MARIA',
            'meals' => 'Demipensiune|Mic dejun|Demipensiune',
            'rooms_json' => '{"5":"Apartament","2892":"Dubla","7":"Dubla sea view","8":"Premium room"}',
            'city_name' => 'Mamaia',
            'payload_json' => json_encode(['facilities' => ['Aer conditionat', 'Wi-fi', 'Parcare gratuita', 'aer condiționat']]),
        ]);

        self::assertSame(['4'], $codes['stars']);
        self::assertSame(['villa'], $codes['property_type']);
        self::assertSame(['HB', 'BB'], $codes['board']);
        self::assertSame(['APT', 'DBL'], $codes['room_type'], 'each type once; a name that says none is left out');
        self::assertSame(['aer conditionat', 'wi-fi', 'parcare gratuita'], array_keys($codes['facilities']));
        self::assertSame('Wi-fi', $codes['facilities']['wi-fi'], 'the operator label is kept for the Unmapped page');
    }

    public function testWithoutAClassTheNameDecidesThePropertyType(): void
    {
        $assigner = new EurositeFeatureAssigner();

        self::assertSame(['guest_house'], $assigner->codes(['name' => 'Pensiunea Casa Albă'])['property_type']);
        self::assertSame(['hotel'], $assigner->codes(['name' => 'Parc'])['property_type']);
    }

    public function testAnEmptyRowAssignsNothing(): void
    {
        $codes = (new EurositeFeatureAssigner())->codes(['category' => 0]);

        self::assertSame([], $codes['stars']);
        self::assertSame([], $codes['board']);
        self::assertSame([], $codes['room_type']);
        self::assertSame([], $codes['facilities']);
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
        ];
    }

    /**
     * The styles Feature Mappings says can hold a hotel detail: a list, a
     * brand or checkboxes.
     *
     * @param list<string> $expected
     */
    #[DataProvider('styles')]
    public function testADetailIsWrittenInTheStylesThatHoldIt(string $style, array $expected): void
    {
        $repository = self::createStub(FeatureMapRepositoryInterface::class);
        $repository->method('findByAlias')->willReturnCallback(static fn (string $source, string $type): ?array => $type === 'stars'
            ? ['map_id' => 1, 'feature_type' => 'stars', 'cscart_feature_id' => 9, 'cscart_variant_id' => 481]
            : null);
        $writes = [];
        DbStub::$getField = static fn (string $q): mixed => match (true) {
            str_contains($q, 'SELECT feature_type FROM ?:product_features') => $style,
            str_contains($q, 'FROM ?:product_feature_variants WHERE variant_id = ?i') => 481,
            default => null,
        };
        DbStub::$getFields = static fn (string $q): array => str_contains($q, '?:languages') ? ['en'] : [];
        DbStub::$query = static function (string $q) use (&$writes): int {
            $writes[] = substr($q, 0, 11);

            return 1;
        };
        FeatureMapper::setRepository($repository);
        FeatureMapper::clearCache();

        try {
            $assigned = (new EurositeFeatureAssigner())->assign(5, ['category' => 4]);
        } finally {
            FeatureMapper::clearCache();
            FeatureMapper::setRepository(null);
            DbStub::reset();
        }

        self::assertSame($expected, $writes);
        self::assertSame(in_array($style, FeatureValueWriter::STYLES['list'], true) ? 1 : 0, $assigned, 'the styles the page says are fine');
    }

    /**
     * The city is Eurosite's, the region the one that city has at another
     * supplier; without one the hotel gets its city alone.
     */
    public function testAHotelGetsItsCityAndTheRegionAnotherSupplierKnows(): void
    {
        $source = new class () implements PlaceRegionSourceInterface {
            #[\Override]
            public function provider(): string
            {
                return 'sphinx';
            }

            #[\Override]
            public function citiesOf(string $countryCode): array
            {
                return $countryCode === 'RO' ? [
                    ['city' => 'Mamaia', 'region' => 'Judetul Constanta', 'hotels' => 0, 'latitude' => 44.25, 'longitude' => 28.62],
                    ['city' => 'Zarnesti', 'region' => 'Judetul Brasov', 'hotels' => 0, 'latitude' => 45.5667, 'longitude' => 25.3333],
                    ['city' => 'Zarnesti', 'region' => 'Judetul Buzau', 'hotels' => 0, 'latitude' => 45.1, 'longitude' => 26.8],
                ] : [];
            }
        };
        $asked = [];
        $repository = self::createStub(FeatureMapRepositoryInterface::class);
        $repository->method('findByAlias')->willReturnCallback(static function (string $supplier, string $type, string $value) use (&$asked): ?array {
            if (!in_array($type, ['city', 'region'], true)) {
                return null;
            }
            $asked[] = "{$type}: {$value}";

            return ['map_id' => 1, 'feature_type' => $type, 'canonical_code' => strtolower($value), 'cscart_feature_id' => $type === 'city' ? 9 : 10, 'cscart_variant_id' => 481];
        });
        DbStub::$getField = static fn (string $q): mixed => match (true) {
            str_contains($q, 'SELECT feature_type FROM ?:product_features') => 'S',
            str_contains($q, 'FROM ?:product_feature_variants WHERE variant_id = ?i') => 481,
            default => null,
        };
        DbStub::$getFields = static fn (string $q): array => str_contains($q, '?:languages') ? ['en'] : [];
        FeatureMapper::setRepository($repository);
        FeatureMapper::clearCache();
        $assigner = new EurositeFeatureAssigner(null, new PlaceRegions(['sphinx' => $source]));
        $assign = static function (array $hotel) use ($assigner, &$asked): array {
            $asked = [];
            FeatureMapper::clearCache();
            $assigned = $assigner->assign(5, $hotel);

            return [$assigned, array_values(array_unique($asked))];
        };

        try {
            self::assertSame([2, ['city: Mamaia', 'region: Judetul Constanta']], $assign(['city_name' => 'Mamaia', 'country_code' => 'RO']));
            $near = json_encode(['latitude' => '45.55', 'longitude' => '25.31']);
            self::assertSame([2, ['city: Zarnesti', 'region: Judetul Brasov']], $assign(['city_name' => 'Zarnesti', 'country_code' => 'RO', 'payload_json' => $near]));
            self::assertSame([1, ['city: Zarnesti']], $assign(['city_name' => 'Zarnesti', 'country_code' => 'RO']), 'two towns of that name, and nothing says which');
            self::assertSame([0, []], $assign(['city_name' => '', 'country_code' => 'RO']));
        } finally {
            FeatureMapper::clearCache();
            FeatureMapper::setRepository(null);
            DbStub::reset();
        }
    }
}
