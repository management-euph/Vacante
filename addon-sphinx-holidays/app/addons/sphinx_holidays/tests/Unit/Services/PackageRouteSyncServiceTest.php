<?php

declare(strict_types=1);

namespace Tygh\Addons\SphinxHolidays\Tests\Unit\Services;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Tygh\Addons\SphinxHolidays\Api\SphinxHttpClient;
use Tygh\Addons\SphinxHolidays\Services\PackageRouteSyncService;
use Tygh\Addons\SphinxHolidays\SphinxApi;
use Tygh\Addons\SphinxHolidays\Tests\Support\DbStub;

/**
 * The routes sync saves the routes that leave from a city. Sphinx lists each
 * one again from the city's county and its country ("Cluj-Napoca", "Judetul
 * Cluj", "Romania"): in December 2026, 10,713 of its 29,202 routes, each
 * the exact sum of its cities' routes. Those are left out, and the ones
 * saved by earlier syncs removed.
 */
#[CoversClass(PackageRouteSyncService::class)]
final class PackageRouteSyncServiceTest extends TestCase
{
    /** @var list<array{0: string, 1: list<mixed>}> */
    private array $queries = [];

    protected function setUp(): void
    {
        DbStub::reset();
        $this->queries = [];
    }

    protected function tearDown(): void
    {
        DbStub::reset();
    }

    /** @return array<string, mixed> a route as static/package-routes gives it */
    private static function route(int $from, string $name): array
    {
        return [
            'type' => 'flight',
            'departure' => ['id' => $from, 'name' => $name, 'iata_code' => 'CLJ'],
            'arrival' => ['id' => 167551, 'name' => 'Side', 'iata_code' => 'AYT'],
            'dates' => ['2027-06-05', '2027-06-12'],
            'duration' => 7,
        ];
    }

    /**
     * @param list<array<string, mixed>> $routes the API's one page
     * @param list<string> $output filled with the sync's lines
     *
     * @return array<string, mixed>
     */
    private function sync(array $routes, array &$output): array
    {
        $types = [201779 => 'destination', 2990 => 'region', 197 => 'country'];
        DbStub::$getField = static fn (string $q, mixed ...$p): string => match (true) {
            str_contains($q, 'FROM ?:sphinx_destination_whitelist') => '3',
            str_contains($q, 'SELECT country_code FROM ?:sphinx_destinations') => 'TR',
            str_contains($q, 'SELECT type FROM ?:sphinx_destinations') => $types[$p[0]] ?? '',
            default => '',
        };
        DbStub::$getFields = static fn (): array => ['TR'];
        DbStub::$query = function (string $q, mixed ...$p): int {
            $this->queries[] = [$q, $p];

            return str_starts_with($q, 'DELETE') ? 12 : 1;
        };
        $api = $this->createMock(SphinxApi::class);
        $api->method('getHttpClient')->willReturn($this->createMock(SphinxHttpClient::class));
        $api->method('getPackageRoutes')->willReturn(['data' => $routes, 'meta' => ['current_page' => 1, 'last_page' => 1, 'total' => count($routes)]]);

        $sync = new PackageRouteSyncService($api);
        $sync->setOutputCallback(static function (string $line) use (&$output): void {
            $output[] = $line;
        });

        return $sync->sync();
    }

    /** @return list<array{0: string, 1: list<mixed>}> */
    private function queriesWith(string $needle): array
    {
        return array_values(array_filter($this->queries, static fn (array $q): bool => str_contains($q[0], $needle)));
    }

    public function testOnlyTheRoutesFromACityAreSaved(): void
    {
        $output = [];
        $stats = $this->sync([self::route(201779, 'Cluj-Napoca'), self::route(2990, 'Judetul Cluj'), self::route(197, 'Romania')], $output);

        $inserted = $this->queriesWith('INSERT INTO ?:sphinx_package_routes');
        self::assertCount(1, $inserted);
        $row = $inserted[0][1][0];
        self::assertIsArray($row);
        self::assertSame([201779, 'Cluj-Napoca'], [$row['departure_id'], $row['departure_name']]);
        self::assertSame([1, 1], [$stats['total'], $stats['synced']]);
        self::assertStringEndsWith('1/1 synced, 0 failed, 2 left out (from a county or a country).', (string) end($output));
    }

    public function testTheRoutesFromAnAreaSavedBeforeAreRemoved(): void
    {
        $output = [];
        $this->sync([], $output);

        $deleted = $this->queriesWith('DELETE FROM ?:sphinx_package_routes');
        self::assertCount(1, $deleted, 'even on a night the API lists none');
        self::assertSame([['continent', 'country', 'region']], $deleted[0][1]);
        self::assertContains('Removed 12 saved routes that leave from a county or a country.', $output);
    }
}
