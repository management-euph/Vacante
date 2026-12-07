<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\Services;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Tygh\Addons\TravelCore\Contracts\PackageModesProviderInterface;
use Tygh\Addons\TravelCore\Contracts\PackageRoutesProviderInterface;
use Tygh\Addons\TravelCore\Contracts\ProviderNormalizerInterface;
use Tygh\Addons\TravelCore\Dto\Package\PackageRoute;
use Tygh\Addons\TravelCore\Dto\Package\PackageRouteSet;
use Tygh\Addons\TravelCore\Services\TravelProviderRegistry;

/**
 * The admin product page's Packages tab (docs/packages-features-seo-plan.md
 * §5) shows for a hotel whose provider sells packages and lists its routes:
 * its package modes provider also implements PackageRoutesProviderInterface.
 * Any other product gets no tab.
 */
#[CoversClass(TravelProviderRegistry::class)]
final class TravelProviderRegistryPackageRoutesTest extends TestCase
{
    protected function setUp(): void
    {
        TravelProviderRegistry::reset();
    }

    protected function tearDown(): void
    {
        TravelProviderRegistry::reset();
    }

    private function registerProvider(string $name): void
    {
        TravelProviderRegistry::register($name, ucfirst($name), $this->createStub(ProviderNormalizerInterface::class));
    }

    /**
     * @param list<array{0: string, 1: string}> $asked filled with each hotel and day asked about
     */
    private static function provider(PackageRouteSet $set, array &$asked): PackageModesProviderInterface&PackageRoutesProviderInterface
    {
        return new class ($set, $asked) implements PackageModesProviderInterface, PackageRoutesProviderInterface {
            /** @param list<array{0: string, 1: string}> $asked */
            public function __construct(private readonly PackageRouteSet $set, private array &$asked)
            {
            }

            #[\Override]
            public function packageModes(string $hotelId): array
            {
                return [];
            }

            #[\Override]
            public function packageRoutes(string $hotelId, string $today): PackageRouteSet
            {
                $this->asked[] = [$hotelId, $today];

                return $this->set;
            }
        };
    }

    public function testTheHotelsProviderListsItsRoutes(): void
    {
        $set = new PackageRouteSet(
            [['name' => 'Thassos', 'type' => 'region', 'routes' => 1]],
            [new PackageRoute(PackageRoute::FLIGHT, 'Bucuresti', 'OTP', 'Thassos', 'KVA', [7], ['2027-06-05'])],
            '2026-12-05 03:10:00',
        );
        $asked = [];
        $this->registerProvider('sphinx');
        TravelProviderRegistry::setPackageModesProvider('sphinx', self::provider($set, $asked));

        self::assertSame($set, TravelProviderRegistry::packageRoutes('sphinx', '61768', '2026-12-06'));
        self::assertSame([['61768', '2026-12-06']], $asked);
        self::assertNull(TravelProviderRegistry::packageRoutes('sphinx', '', '2026-12-06'), 'no hotel');
        self::assertNull(TravelProviderRegistry::packageRoutes('novoton', '61768', '2026-12-06'), 'a provider without packages: no tab');
    }

    public function testAProviderThatDoesNotListItsRoutesGetsNoTab(): void
    {
        $this->registerProvider('eurosite');
        TravelProviderRegistry::setPackageModesProvider('eurosite', new class implements PackageModesProviderInterface {
            #[\Override]
            public function packageModes(string $hotelId): array
            {
                return [['transport' => 'bus', 'departures' => [['id' => 1, 'name' => 'Bucuresti']]]];
            }
        });

        self::assertNull(TravelProviderRegistry::packageRoutes('eurosite', 'ABC123', '2026-12-06'));
    }

    public function testOnlyARegisteredProvider(): void
    {
        $asked = [];
        TravelProviderRegistry::setPackageModesProvider('sphinx', self::provider(new PackageRouteSet([], []), $asked));
        self::assertNull(TravelProviderRegistry::packageRoutes('sphinx', '61768', '2026-12-06'), 'register() first');
        self::assertSame([], $asked);
    }
}
