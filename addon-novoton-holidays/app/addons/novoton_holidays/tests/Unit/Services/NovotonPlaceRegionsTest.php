<?php

declare(strict_types=1);

namespace Tygh\Addons\NovotonHolidays\Tests\Unit\Services;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\NovotonHolidays\Constants;
use Tygh\Addons\NovotonHolidays\Services\NovotonPlaceRegions;
use Tygh\Addons\NovotonHolidays\Tests\Support\DbStub;

/**
 * Which region Novoton's hotels say a city is in, for Eurosite's.
 */
final class NovotonPlaceRegionsTest extends TestCase
{
    protected function tearDown(): void
    {
        DbStub::reset();
    }

    public function testEveryCountryNovotonSellsHasItsIsoCode(): void
    {
        self::assertSame(Constants::COUNTRIES, array_values(NovotonPlaceRegions::COUNTRIES));
        foreach (array_keys(NovotonPlaceRegions::COUNTRIES) as $code) {
            self::assertMatchesRegularExpression('/^[A-Z]{2}$/', $code);
        }
    }

    public function testItCountsTheHotelsOfEachCityAndRegion(): void
    {
        $asked = [];
        DbStub::$getArray = static function (string $query, mixed ...$params) use (&$asked): array {
            $asked[] = $params;

            return [['city' => 'PAMPOROVO', 'region' => 'PLOVDIV', 'hotels' => '27']];
        };
        $source = new NovotonPlaceRegions();

        self::assertSame('novoton', $source->provider());
        self::assertSame([['city' => 'PAMPOROVO', 'region' => 'PLOVDIV', 'hotels' => 27, 'latitude' => null, 'longitude' => null]], $source->citiesOf('BG'));
        self::assertSame([], $source->citiesOf('RO'), 'a country Novoton does not sell');
        self::assertSame([['BULGARIA']], $asked);
    }
}
