<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\Services;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\TravelCore\Contracts\PackageFeatureSourceInterface;
use Tygh\Addons\TravelCore\Contracts\PackageModesProviderInterface;
use Tygh\Addons\TravelCore\Contracts\ProviderNormalizerInterface;
use Tygh\Addons\TravelCore\Dto\Package\PackageRoute;
use Tygh\Addons\TravelCore\Dto\Package\PackageRouteSet;
use Tygh\Addons\TravelCore\Services\PackageFeatureAssigner;
use Tygh\Addons\TravelCore\Services\PackageFeatureConfig;
use Tygh\Addons\TravelCore\Services\PackageFeatures;
use Tygh\Addons\TravelCore\Services\TravelProviderRegistry;
use Tygh\Addons\TravelCore\Tests\Support\DbStub;

/**
 * The hotels' package features are written from each supplier's routes: a
 * hotel sold with transport gets its facts, the hotels with no departure
 * ahead are cleared together, and why a mapped fact was not written is
 * counted, never silent. Only a supplier whose routes can be read in bulk
 * takes part (PackageFeatureSourceInterface).
 */
final class PackageFeaturesTest extends TestCase
{
    private const string TODAY = '2026-12-06';

    /** @var list<int> the products that hold a package feature, for clear() */
    private array $holding = [];

    protected function setUp(): void
    {
        TravelProviderRegistry::reset();
        DbStub::reset();
        $this->holding = [];
        // 10: the transport checkboxes, 50: "Package available" (a single checkbox)
        DbStub::$getField = static fn (string $q, mixed ...$p): mixed => str_contains($q, 'feature_type FROM') ? ([10 => 'M', 50 => 'C'][(int) ($p[0] ?? 0)] ?? '') : null;
        DbStub::$getFields = fn (string $q): array => match (true) {
            str_contains($q, 'FROM ?:languages') => ['en'],
            str_contains($q, 'SELECT variant_id FROM ?:product_feature_variants') => [501],
            str_contains($q, 'SELECT DISTINCT product_id') => $this->holding,
            default => [],
        };
        DbStub::$query = static fn (): int => 1;
    }

    protected function tearDown(): void
    {
        TravelProviderRegistry::reset();
        DbStub::reset();
    }

    /** Transport mapped (the coach linked, the plane not), and "Package available". */
    private static function assigner(): PackageFeatureAssigner
    {
        return new PackageFeatureAssigner(
            PackageFeatureConfig::normalize(['features' => ['transport' => 10, 'available' => 50], 'values' => ['transport' => ['bus' => 501]]]),
            null,
            [],
        );
    }

    private static function routes(string $transport, string $date): PackageRouteSet
    {
        return new PackageRouteSet([], [new PackageRoute($transport, 'București', 'OTP', 'Antalya', 'AYT', [7], [$date])]);
    }

    /**
     * @param list<array{product_ids: list<int>, routes: PackageRouteSet}> $groups
     * @param list<string> $fields
     */
    private static function source(array $groups, array $fields = PackageFeatureConfig::FIELDS): PackageModesProviderInterface&PackageFeatureSourceInterface
    {
        return new class ($groups, $fields) implements PackageModesProviderInterface, PackageFeatureSourceInterface {
            /** @var list<list<int>|null> the products each call asked for */
            public array $asked = [];

            /**
             * @param list<array{product_ids: list<int>, routes: PackageRouteSet}> $groups
             * @param list<string> $fields
             */
            public function __construct(private readonly array $groups, private readonly array $fields)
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
                $this->asked[] = $productIds;

                return $this->groups;
            }

            #[\Override]
            public function packageFeatureFields(): array
            {
                return $this->fields;
            }
        };
    }

    private function register(string $name, PackageModesProviderInterface $provider): void
    {
        TravelProviderRegistry::register($name, ucfirst($name), $this->createStub(ProviderNormalizerInterface::class));
        TravelProviderRegistry::setPackageModesProvider($name, $provider);
    }

    public function testASuppliersHotelsAreWrittenOrCleared(): void
    {
        $source = self::source([
            ['product_ids' => [101, 102], 'routes' => self::routes('bus', '2027-06-12')],
            ['product_ids' => [103], 'routes' => self::routes('flight', '2027-06-12')],     // the plane is not linked
            ['product_ids' => [104, 105], 'routes' => self::routes('bus', '2026-11-01')],   // its last departure has passed
            ['product_ids' => [106], 'routes' => new PackageRouteSet([], [])],
        ]);
        $this->register('sphinx', $source);
        $this->holding = [105];
        $lines = [];

        $result = (new PackageFeatures(self::assigner(), static function (string $line) use (&$lines): void {
            $lines[] = $line;
        }))->applyProvider('sphinx', self::TODAY);

        self::assertSame(['written' => 3, 'cleared' => 1, 'notes' => ['transport: value not linked (1 hotel)']], $result);
        self::assertSame([null], $source->asked, 'every hotel product');
        self::assertSame(['sphinx: 3 hotels with packages written, 1 cleared'], $lines);
    }

    public function testOnlyTheProductsAsked(): void
    {
        $source = self::source([['product_ids' => [101], 'routes' => self::routes('bus', '2027-06-12')]]);
        $this->register('eurosite', $source);

        $features = new PackageFeatures(self::assigner());
        self::assertSame(['written' => 1, 'cleared' => 0, 'notes' => []], $features->applyProvider('eurosite', self::TODAY, [101]));
        self::assertSame(['written' => 0, 'cleared' => 0, 'notes' => []], $features->applyProvider('eurosite', self::TODAY, []));
        self::assertSame([[101]], $source->asked, 'no product asked: the supplier is not asked either');
        self::assertSame(['written' => 0, 'cleared' => 0, 'notes' => []], $features->applyProvider('novoton', self::TODAY), 'a supplier with no package routes');
    }

    public function testNothingMappedReadsNoRoute(): void
    {
        $source = self::source([['product_ids' => [101], 'routes' => self::routes('bus', '2027-06-12')]]);
        $this->register('sphinx', $source);

        $result = (new PackageFeatures(new PackageFeatureAssigner(PackageFeatureConfig::normalize([]), null, [])))->applyAll(self::TODAY);

        self::assertSame(['written' => 0, 'cleared' => 0, 'notes' => []], $result);
        self::assertSame([], $source->asked);
    }

    public function testEverySupplierWhoseRoutesCanBeRead(): void
    {
        $sphinx = self::source([['product_ids' => [101], 'routes' => self::routes('bus', '2027-06-12')]]);
        $eurosite = self::source([['product_ids' => [201, 202], 'routes' => self::routes('flight', '2027-06-12')]], ['transport', 'available']);
        $this->register('sphinx', $sphinx);
        $this->register('eurosite', $eurosite);
        $this->register('novoton', new class () implements PackageModesProviderInterface {
            #[\Override]
            public function packageModes(string $hotelId): array
            {
                return [];
            }
        });

        self::assertSame(
            ['sphinx' => ['label' => 'Sphinx', 'fields' => PackageFeatureConfig::FIELDS], 'eurosite' => ['label' => 'Eurosite', 'fields' => ['transport', 'available']]],
            TravelProviderRegistry::packageFeatureProviders(),
            'a supplier that cannot read its routes in bulk is left out',
        );

        $result = (new PackageFeatures(self::assigner()))->applyAll(self::TODAY);

        self::assertSame(['written' => 3, 'cleared' => 0, 'notes' => ['transport: value not linked (2 hotels)']], $result);
        self::assertSame([[null], [null]], [$sphinx->asked, $eurosite->asked]);
        self::assertSame([], iterator_to_array((static fn (): iterable => yield from TravelProviderRegistry::packageProductRoutes('novoton', self::TODAY))(), false));
    }
}
