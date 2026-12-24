<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\Services;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tygh\Addons\TravelCore\Contracts\FeatureMapRepositoryInterface;
use Tygh\Addons\TravelCore\Services\FeatureMapper;
use Tygh\Addons\TravelCore\Tests\Support\DbStub;
use Tygh\Registry;

/**
 * A hotel's value with its CS-Cart variant and the feature that variant is
 * in: Novoton's and Eurosite's syncs write what this returns, so a value
 * that gets its feature only now reaches the hotel in the same sync.
 */
final class FeatureMapperResolveWithVariantTest extends TestCase
{
    protected function setUp(): void
    {
        DbStub::reset();
        FeatureMapper::setVariantResolver(null);
        Registry::set('addons.travel_core.feature_id_location', 11);
        FeatureMapper::clearCache();
    }

    protected function tearDown(): void
    {
        Registry::del('addons.travel_core.feature_id_location');
        FeatureMapper::clearCache();
        FeatureMapper::setRepository(null);
        FeatureMapper::setVariantResolver(null);
        DbStub::reset();
    }

    /** @return array<string, array{0: int|null, 1: string, 2: int|null, 3: int|null}> the value's own feature, the style of every feature => the feature, the variant */
    public static function values(): array
    {
        return [
            'none of its own: the one chosen for its detail' => [null, 'M', 11, 99],
            'its own, whatever is chosen' => [30, 'M', 30, 99],
            'none, and the one chosen cannot hold it' => [null, 'T', null, null],
            'its own cannot hold it' => [30, 'T', 30, null],
        ];
    }

    #[DataProvider('values')]
    public function testTheFeatureComesWithTheVariant(?int $own, string $style, ?int $feature, ?int $variant): void
    {
        $repo = self::createStub(FeatureMapRepositoryInterface::class);
        $repo->method('findByAlias')->willReturn(['map_id' => 7, 'feature_type' => 'resort', 'display_name_en' => 'Side', 'cscart_feature_id' => $own, 'cscart_variant_id' => null]);
        FeatureMapper::setRepository($repo);
        DbStub::$getField = static fn (string $query): int|string|null => match (true) {
            str_starts_with($query, 'SELECT feature_type FROM ?:product_features') => $style,
            str_contains($query, 'vd.variant = ?s') => 99,
            default => null,
        };

        $mapping = FeatureMapper::resolveWithVariant('novoton', 'resort', 'SIDE');

        self::assertSame([$feature, $variant], [$mapping['cscart_feature_id'] ?? null, $mapping['cscart_variant_id'] ?? null]);
    }
}
