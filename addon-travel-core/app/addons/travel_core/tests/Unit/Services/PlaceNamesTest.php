<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\Services;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tygh\Addons\TravelCore\Services\PlaceNames;

/**
 * One name per place: the spellings are the ones Novoton (English and
 * Bulgarian lists), Sphinx and Eurosite really send.
 */
final class PlaceNamesTest extends TestCase
{
    /** @return array<string, array{0: list<string>, 1: string, 2: string, 3: string}> the suppliers' spellings => the code, the name, the Romanian name */
    public static function places(): array
    {
        return [
            'a resort Romanians have a name for' => [['GOLDEN SANDS', 'Golden Sands', 'Nisipurile de Aur', 'NISIPURILE DE AUR', 'ЗЛАТНИ ПЯСЪЦИ'], 'golden_sands', 'Golden Sands', 'Nisipurile de Aur'],
            'one they call as everybody does' => [['SUNNY BEACH', ' Sunny  Beach ', 'СЛЪНЧЕВ БРЯГ'], 'sunny_beach', 'Sunny Beach', 'Sunny Beach'],
            'one written with "St.", "&" or "and"' => [['ST.CONSTANTINE & ELENA', 'St. Constantine and Elena', 'Sf. Constantin si Elena', 'Sf. Constantin și Elena'], 'st_constantine_and_elena', 'St. Constantine and Elena', 'Sf. Constantin și Elena'],
            'one letter more' => [['NESSEBAR', 'Nesebar', 'НЕСЕБЪР'], 'nessebar', 'Nessebar', 'Nessebar'],
            'a town that is a region too' => [['BURGAS', 'Bourgas', 'БУРГАС'], 'burgas', 'Burgas', 'Burgas'],
            'a Turkish one Novoton sends in Bulgarian' => [['АНТАЛИЯ', 'Antalya', 'ANTALYA'], 'antalya', 'Antalya', 'Antalya'],
            'where trips leave from' => [['Bucuresti', 'București', 'Bucureşti', 'Bucharest', 'BUCHAREST'], 'bucharest', 'Bucharest', 'București'],
            'a Romanian town sent without its letters' => [['Timisoara', 'TIMISOARA', 'Timișoara'], 'timisoara', 'Timișoara', 'Timișoara'],
            'one with a hyphen, or without' => [['Targu-Mures', 'Targu Mures', 'Târgu Mureș'], 'targu_mures', 'Târgu Mureș', 'Târgu Mureș'],
            'a word ending in "ия"' => [['СОФИЯ', 'SOFIA', 'Sofia'], 'sofia', 'Sofia', 'Sofia'],
        ];
    }

    /** @param list<string> $spellings */
    #[DataProvider('places')]
    public function testEverySpellingIsTheSamePlace(array $spellings, string $code, string $name, string $romanian): void
    {
        foreach ($spellings as $spelling) {
            self::assertSame(['code' => $code, 'en' => $name, 'ro' => $romanian], PlaceNames::identify($spelling), $spelling);
        }
    }

    public function testAPlaceNoListKnowsKeepsItsName(): void
    {
        self::assertSame(['code' => 'sf_gheorghe_delta', 'en' => 'Sf. Gheorghe Deltă', 'ro' => 'Sf. Gheorghe Deltă'], PlaceNames::identify('Sf. Gheorghe Deltă'));
        self::assertSame('sf_gheorghe_delta', PlaceNames::identify('SF. GHEORGHE DELTA')['code'] ?? '', 'diacritics and capitals make no second place');
        self::assertNotSame(PlaceNames::identify('Mamaia')['code'] ?? '', PlaceNames::identify('Mamaia Nord')['code'] ?? '');
        self::assertNull(PlaceNames::identify(''));
        self::assertNull(PlaceNames::identify(' - '));
    }

    /** A spelling listed for two places would give one of them the other's value. */
    public function testNoSpellingMeansTwoPlaces(): void
    {
        $places = (new \ReflectionClassConstant(PlaceNames::class, 'PLACES'))->getValue();
        $romania = (new \ReflectionClassConstant(PlaceNames::class, 'ROMANIA'))->getValue();
        self::assertIsArray($places);
        self::assertIsArray($romania);
        $seen = [];
        foreach ([...$places, ...array_map(static fn (string $name): array => [$name, $name, []], $romania)] as [$en, $ro, $others]) {
            foreach (array_unique(array_map(PlaceNames::code(...), [$en, $ro, ...$others])) as $code) {
                self::assertArrayNotHasKey($code, $seen, "{$en}: also {$code}");
                $seen[$code] = $en;
            }
        }
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function names(): array
    {
        return [
            'in capitals' => ['GOLDEN SANDS', 'Golden Sands'],
            'in small letters' => ['golden sands', 'Golden Sands'],
            'with a small word' => ['PALMA DE MALLORCA', 'Palma de Mallorca'],
            'that starts with one' => ['DE PANNE', 'De Panne'],
            'with a hyphen' => ['CLUJ-NAPOCA', 'Cluj-Napoca'],
            'with an apostrophe' => ["LLORET D'AMUNT", "Lloret D'amunt"],
            'with diacritics' => ['ȘTEFĂNEȘTI', 'Ștefănești'],
            'someone\'s own spelling' => ['Sharm el-Sheikh', 'Sharm el-Sheikh'],
        ];
    }

    #[DataProvider('names')]
    public function testANameInCapitalsIsWrittenAsAName(string $sent, string $shown): void
    {
        self::assertSame($shown, PlaceNames::cased($sent));
    }
}
