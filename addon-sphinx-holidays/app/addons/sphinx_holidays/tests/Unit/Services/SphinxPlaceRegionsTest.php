<?php

declare(strict_types=1);

namespace Tygh\Addons\SphinxHolidays\Tests\Unit\Services;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\SphinxHolidays\Services\SphinxPlaceRegions;
use Tygh\Addons\SphinxHolidays\Tests\Support\DbStub;

/**
 * Which region a city is in by Sphinx's destination list, for Eurosite's hotels.
 */
final class SphinxPlaceRegionsTest extends TestCase
{
    protected function tearDown(): void
    {
        DbStub::reset();
    }

    public function testEachCityComesWithItsRegionAndWhereItIs(): void
    {
        $asked = [];
        DbStub::$getArray = static function (string $query, mixed ...$params) use (&$asked): array {
            $asked[] = $params;

            return [
                ['city' => 'Mamaia', 'region' => 'Judetul Constanta', 'latitude' => '44.25000000', 'longitude' => '28.62000000'],
                ['city' => 'Venus', 'region' => 'Judetul Constanta', 'latitude' => null, 'longitude' => null],
            ];
        };
        $source = new SphinxPlaceRegions();

        self::assertSame('sphinx', $source->provider());
        self::assertSame([
            ['city' => 'Mamaia', 'region' => 'Judetul Constanta', 'hotels' => 0, 'latitude' => 44.25, 'longitude' => 28.62],
            ['city' => 'Venus', 'region' => 'Judetul Constanta', 'hotels' => 0, 'latitude' => null, 'longitude' => null],
        ], $source->citiesOf('RO'));
        self::assertSame([['RO', ['city', 'destination', 'resort']]], $asked);
    }
}
