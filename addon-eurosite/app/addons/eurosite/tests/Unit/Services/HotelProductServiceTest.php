<?php

declare(strict_types=1);

namespace Tygh\Addons\Eurosite\Tests\Unit\Services;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use Tygh\Addons\Eurosite\Api\EurositeApiClient;
use Tygh\Addons\Eurosite\EurositeXmlBuilder;
use Tygh\Addons\Eurosite\EurositeXmlParser;
use Tygh\Addons\Eurosite\Repository\HotelRepository;
use Tygh\Addons\Eurosite\Repository\ProductInfoCacheRepository;
use Tygh\Addons\Eurosite\Services\ConfigProvider;
use Tygh\Addons\Eurosite\Services\EurositeProductFactory;
use Tygh\Addons\Eurosite\Services\HotelProductService;
use Tygh\Addons\Eurosite\Tests\Support\DbStub;
use Tygh\Addons\Eurosite\Tests\Support\ScriptedTransport;

/**
 * What "Add products" and the hotel list's "Create products" make of a
 * destination: one product per hotel Eurosite lists with and without CM.
 */
#[CoversClass(HotelProductService::class)]
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class HotelProductServiceTest extends TestCase
{
    /** @var list<array{0: string, 1: int}> hotel code => the product it was linked to */
    private array $linked = [];

    private ?ScriptedTransport $transport = null;

    #[\Override]
    protected function setUp(): void
    {
        eval('namespace Tygh; class Registry { public static function get($k) { return $k === "addons.eurosite" ? [] : null; } }');
        ConfigProvider::resetSettingsCache();
        DbStub::reset();
    }

    #[\Override]
    protected function tearDown(): void
    {
        DbStub::reset();
    }

    /** @return array<string, mixed> */
    private static function hotel(string $code, string $name, string $availability = 'IM', array $over = []): array
    {
        return $over + [
            'tourop_code' => 'LA', 'product_code' => $code, 'name' => $name, 'city_code' => 'ROMM', 'country_code' => 'RO',
            'sync_status' => 'active', 'availability' => $availability, 'product_id' => null, 'live_product_id' => null,
            'pictures_json' => '["http://img/' . $code . '.jpg"]', 'first_image' => '', 'info_fetched_at' => '2026-12-01 03:00:00',
        ];
    }

    /**
     * The service over a shop with these hotels and these products.
     *
     * @param list<array<string, mixed>> $hotels every entry of the destination
     * @param array<string, int> $products product code => id
     */
    private function service(array $hotels, array $products = []): HotelProductService
    {
        DbStub::$getArray = static fn (string $query): array => str_contains($query, 'live_product_id') ? $hotels : [];
        DbStub::$getFields = static fn (string $query): array => str_contains($query, 'FROM ?:products') ? array_keys($products) : [];
        DbStub::$getField = static fn (string $query, mixed ...$params): mixed => str_contains($query, 'FROM ?:products WHERE product_code')
            ? ($products[is_string($params[0]) ? $params[0] : ''] ?? null)
            : null;
        DbStub::$getRow = static function (string $query, mixed ...$params) use ($hotels): array {
            foreach ($hotels as $hotel) {
                if (str_contains($query, 'h.product_code = ?s') && $hotel['product_code'] === ($params[1] ?? '')) {
                    return $hotel;
                }
            }

            return [];
        };
        DbStub::$query = function (string $query, mixed ...$params): int {
            if (str_contains($query, 'SET product_id = ?i')) {
                self::assertIsInt($params[0]);
                self::assertIsString($params[3]);
                $this->linked[] = [$params[3], $params[0]];
            }

            return 1;
        };
        $this->transport = new ScriptedTransport(static fn (string $xml): string => '<?xml version="1.0" encoding="utf-8"?><Response ResponseType="getProductInfoResponse">'
            . '<ResponseDetails><getProductInfoResponse><Product><ProductCode>X</ProductCode></Product></getProductInfoResponse></ResponseDetails></Response>');
        $repo = new HotelRepository();

        return new HotelProductService(
            $repo,
            new ProductInfoCacheRepository(),
            new EurositeApiClient($this->transport, new EurositeXmlBuilder('u', 'p', 'RO'), new EurositeXmlParser(), 'LA'),
            new EurositeProductFactory($repo),
        );
    }

    /** The destination as Eurosite has it: Condor twice and selling both, Mamaia Riviera selling only through CM, Parc only with CM. */
    public function testOneProductPerHotel(): void
    {
        $condor = self::hotel('RO0142', 'CONDOR');
        $condorCm = self::hotel('RO0513', 'CONDOR CM');
        $riviera = self::hotel('RO0101', 'MAMAIA RIVIERA', 'NONE');
        $rivieraCm = self::hotel('RO0259', 'MAMAIA RIVIERA CM');
        $parcCm = self::hotel('RO0363', 'PARC CM');

        $lines = [];
        $result = $this->service([$condor, $condorCm, $riviera, $rivieraCm, $parcCm])->createFor(
            // getProductCandidates(): the Immediate ones, by name; the CM entry first here.
            [$condorCm, $condor, $rivieraCm, $parcCm],
            dryRun: true,
            output: static function (string $line) use (&$lines): void {
                $lines[] = trim($line);
            },
        );

        self::assertSame([
            'would create EUS-LA-RO0142 CONDOR',
            'would create EUS-LA-RO0259 MAMAIA RIVIERA',
            'would create EUS-LA-RO0363 PARC',
        ], $lines, 'each hotel once, by the name guests will see');
        self::assertSame(3, $result['would_create']);
        self::assertSame(['other_entry' => 1], $result['skipped']);
    }

    /** The product the shop imported from its old site is the hotel's: it is linked, and the CM entry adds no second one. */
    public function testAnImportedProductKeepsItsHotel(): void
    {
        $condor = self::hotel('RO0142', 'CONDOR');
        $condorCm = self::hotel('RO0513', 'CONDOR CM', over: ['info_fetched_at' => null, 'pictures_json' => null]);

        $result = $this->service([$condor, $condorCm], ['EUS-LA-RO0142' => 14])->createFor([$condorCm, $condor]);

        self::assertSame(['other_entry_product' => 1], $result['skipped']);
        self::assertSame(1, $result['linked']);
        self::assertSame([['RO0142', 14]], $this->linked);
        self::assertSame(0, $result['details_fetched']);
        self::assertSame([], $this->transport?->requests, 'no details asked of Eurosite for the entry left out');
    }

    /** The same the other way round: the CM entry was the one imported, because only it had offers then. */
    public function testAnImportedCmProductKeepsItsHotelToo(): void
    {
        $modern = self::hotel('RO0188', 'MODERN');
        $modernCm = self::hotel('RO0277', 'MODERN CM');

        $result = $this->service([$modern, $modernCm], ['EUS-LA-RO0277' => 15])->createFor([$modern, $modernCm]);

        self::assertSame(['other_entry_product' => 1], $result['skipped']);
        self::assertSame([['RO0277', 15]], $this->linked);
    }

    /** "Create products" for a ticked CM entry says no as the job does. */
    public function testATickedEntryIsLeftOutForTheSameReason(): void
    {
        $condorCm = self::hotel('RO0513', 'CONDOR CM');

        $result = $this->service([self::hotel('RO0142', 'CONDOR'), $condorCm])->createFor([$condorCm]);

        self::assertSame(['other_entry' => 1], $result['skipped']);
        self::assertSame(0, $result['added'] + $result['linked'] + $result['failed']);
    }
}
