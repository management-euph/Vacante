<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\Services;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tygh\Addons\TravelCore\Services\AirportNames;

/** An airport is known by its code; its name is the city it serves, not the resort sold. */
final class AirportNamesTest extends TestCase
{
    /** @return array<string, array{0: string, 1: array{code: string, en: string, ro: string}|null}> */
    public static function names(): array
    {
        $antalya = ['code' => 'AYT', 'en' => 'AYT – Antalya', 'ro' => 'AYT – Antalya'];

        return [
            'its code' => ['AYT', $antalya],
            'with the resort sold, as values were made before' => ['AYT – Side', $antalya],
            'a value the admin renamed' => ['Aeroport Antalya (AYT)', $antalya],
            'its city in each language' => ['OTP', ['code' => 'OTP', 'en' => 'OTP – Bucharest', 'ro' => 'OTP – București']],
            'an airport that is not listed' => ['XCR', ['code' => 'XCR', 'en' => 'XCR', 'ro' => 'XCR']],
            'no code' => ['Antalya', null],
            'a word in capitals is no code' => ['SIDE', null],
            'nothing' => ['', null],
        ];
    }

    /** @param array{code: string, en: string, ro: string}|null $airport */
    #[DataProvider('names')]
    public function testAnAirportIsKnownByItsCode(string $name, ?array $airport): void
    {
        self::assertSame($airport, AirportNames::identify($name));
    }
}
