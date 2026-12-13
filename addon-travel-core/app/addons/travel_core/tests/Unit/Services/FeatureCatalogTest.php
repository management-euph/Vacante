<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\Services;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\TravelCore\Services\FeatureCatalog;
use Tygh\Addons\TravelCore\Tests\Support\DbStub;

/**
 * The CS-Cart features the Feature Mappings tabs offer: every feature now,
 * each with the group it sits in, where the Circuits tab used to list only
 * its group's (docs/packages-features-seo-plan.md §2).
 */
final class FeatureCatalogTest extends TestCase
{
    #[\Override]
    protected function setUp(): void
    {
        DbStub::reset();
    }

    #[\Override]
    protected function tearDown(): void
    {
        DbStub::reset();
    }

    public function testEveryFeatureComesWithItsGroup(): void
    {
        $queries = [];
        DbStub::$getArray = static function (string $query, mixed ...$params) use (&$queries): array {
            $queries[] = [$query, $params];

            return [
                ['feature_id' => '5', 'feature_type' => 'S', 'description' => 'City', 'group_id' => null, 'group_name' => null],
                ['feature_id' => '2', 'feature_type' => 'N', 'description' => 'Stars', 'group_id' => '10', 'group_name' => 'Hotels'],
                ['feature_id' => '8', 'feature_type' => 'R', 'description' => 'Odd style', 'group_id' => '10', 'group_name' => 'Hotels'],
            ];
        };

        $features = FeatureCatalog::features('ro');

        self::assertSame([5, 2, 8], array_keys($features), 'in the order the query sorts them (by name)');
        self::assertSame(['name' => 'City', 'type' => 'S', 'style' => 'S', 'group_id' => 0, 'group' => ''], $features[5]);
        self::assertSame(['name' => 'Stars', 'type' => 'N', 'style' => 'N', 'group_id' => 10, 'group' => 'Hotels'], $features[2]);
        self::assertSame('other', $features[8]['style'], 'a style the pages do not name');

        self::assertCount(1, $queries);
        [$query, $params] = $queries[0];
        self::assertStringContainsString('WHERE f.feature_type <> ?s', $query, 'the groups themselves are not features to map');
        self::assertStringNotContainsString('f.parent_id = ?i', $query, 'no longer limited to one group');
        self::assertStringContainsString("gf.feature_type = ?s", $query, 'the group a feature names must be a group');
        self::assertSame(['ro', 'G', 'ro', 'G'], $params);
    }

    public function testTheGroupsAreTheGroupFeatures(): void
    {
        DbStub::$getArray = static fn (string $query, mixed ...$params): array => str_contains($query, 'f.feature_type = ?s') && $params === ['en', 'G']
            ? [['feature_id' => '30', 'description' => 'Circuits'], ['feature_id' => '10', 'description' => 'Hotels']]
            : [];

        self::assertSame([30 => 'Circuits', 10 => 'Hotels'], FeatureCatalog::groups('en'));
    }
}
