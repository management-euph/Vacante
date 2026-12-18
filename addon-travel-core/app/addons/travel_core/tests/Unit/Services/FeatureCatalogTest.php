<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\Services;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\TravelCore\Services\FeatureCatalog;
use Tygh\Addons\TravelCore\Tests\Support\DbStub;

/**
 * The CS-Cart features the Feature Mappings tabs offer: every feature now,
 * each with the group it sits in, where the Circuits tab used to list only
 * its group's (docs/packages-features-seo-plan.md §2). Each is named as
 * Products › Features names it: by its admin Name, else its storefront name.
 */
final class FeatureCatalogTest extends TestCase
{
    private const string ADMIN_NAME = "COALESCE(NULLIF(d.internal_name, ''), d.description)";

    #[\Override]
    protected function setUp(): void
    {
        DbStub::reset();
        FeatureCatalog::clearCache();
    }

    #[\Override]
    protected function tearDown(): void
    {
        DbStub::reset();
        FeatureCatalog::clearCache();
    }

    /** The store's feature descriptions have the admin Name (CS-Cart 4.13+). */
    private static function withAdminName(int &$looked = 0): void
    {
        DbStub::$getField = static function (string $query) use (&$looked): ?string {
            if (str_contains($query, 'SHOW COLUMNS FROM ?:product_features_descriptions')) {
                ++$looked;

                return 'internal_name';
            }

            return null;
        };
    }

    public function testEveryFeatureComesWithItsGroup(): void
    {
        $queries = [];
        DbStub::$getArray = static function (string $query, mixed ...$params) use (&$queries): array {
            $queries[] = [$query, $params];

            return [
                ['feature_id' => '5', 'feature_type' => 'S', 'feature_name' => 'City', 'group_id' => null, 'group_name' => null],
                ['feature_id' => '2', 'feature_type' => 'N', 'feature_name' => 'Stars', 'group_id' => '10', 'group_name' => 'Hotels'],
                ['feature_id' => '8', 'feature_type' => 'R', 'feature_name' => 'Odd style', 'group_id' => '10', 'group_name' => 'Hotels'],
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
        self::assertStringContainsString('ORDER BY feature_name, group_name, f.feature_id', $query);
        self::assertSame(['ro', 'G', 'ro', 'G'], $params);
    }

    public function testTheGroupsAreTheGroupFeatures(): void
    {
        DbStub::$getArray = static fn (string $query, mixed ...$params): array => str_contains($query, 'f.feature_type = ?s') && $params === ['en', 'G']
            ? [['feature_id' => '30', 'feature_name' => 'Circuits'], ['feature_id' => '10', 'feature_name' => 'Hotels']]
            : [];

        self::assertSame([30 => 'Circuits', 10 => 'Hotels'], FeatureCatalog::groups('en'));
    }

    public function testFeaturesAndGroupsAreNamedByTheirAdminName(): void
    {
        self::withAdminName();
        $queries = [];
        DbStub::$getArray = static function (string $query) use (&$queries): array {
            $queries[] = $query;

            return [];
        };

        FeatureCatalog::features('en');
        FeatureCatalog::groups('en');

        self::assertStringContainsString(self::ADMIN_NAME . ' AS feature_name', $queries[0], 'several features may share a storefront name');
        self::assertStringContainsString("COALESCE(NULLIF(g.internal_name, ''), g.description) AS group_name", $queries[0]);
        self::assertStringContainsString(self::ADMIN_NAME . ' AS feature_name', $queries[1]);
    }

    public function testAStoreWithoutTheAdminNameUsesTheStorefrontName(): void
    {
        self::assertSame('d.description', FeatureCatalog::nameSql('d'));
        self::assertSame('fd.description', FeatureCatalog::nameSql('fd'));
    }

    public function testTheTableIsLookedAtOnce(): void
    {
        $looked = 0;
        self::withAdminName($looked);

        self::assertSame(self::ADMIN_NAME, FeatureCatalog::nameSql('d'));
        self::assertSame("COALESCE(NULLIF(fd.internal_name, ''), fd.description)", FeatureCatalog::nameSql('fd'));
        self::assertSame(1, $looked);
    }
}
