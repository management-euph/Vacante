<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\Services;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\TravelCore\Services\FeatureOptgroups;

/**
 * How every Feature Mappings list offers the CS-Cart features: by their
 * CS-Cart group (docs/packages-features-seo-plan.md §2).
 */
final class FeatureOptgroupsTest extends TestCase
{
    /** @var array<int, string> by name, as FeatureCatalog::groups() */
    private const array GROUPS = [30 => 'Circuits', 10 => 'Hotels', 20 => 'Packages'];

    /**
     * @return array<int, array{name: string, type: string, style: string, group_id: int, group: string}>
     */
    private static function features(): array
    {
        $feature = static fn (string $name, int $groupId): array => [
            'name' => $name,
            'type' => 'S',
            'style' => 'S',
            'group_id' => $groupId,
            'group' => self::GROUPS[$groupId] ?? '',
        ];

        return [
            5 => $feature('City', 0),
            1 => $feature('Meal plan', 10),
            7 => $feature('Nights', 20),
            2 => $feature('Stars', 10),
            9 => $feature('Transport', 30),
        ];
    }

    public function testTheGroupsAreListedByNameThenTheFeaturesInNoGroup(): void
    {
        $optgroups = FeatureOptgroups::build(self::features(), self::GROUPS);

        self::assertSame([30, 10, 20, 0], array_column($optgroups, 'group_id'));
        self::assertSame(['Circuits', 'Hotels', 'Packages', ''], array_column($optgroups, 'name'));
        self::assertSame([1, 2], array_keys($optgroups[1]['features']), 'each group keeps the features in name order');
        self::assertSame([5], array_keys($optgroups[3]['features']));
    }

    public function testAGroupWithNoFeatureIsLeftOut(): void
    {
        $features = self::features();
        unset($features[7], $features[5]);

        self::assertSame([30, 10], array_column(FeatureOptgroups::build($features, self::GROUPS), 'group_id'));
        self::assertSame([], FeatureOptgroups::build([], self::GROUPS));
    }

    public function testAFeatureWhoseGroupTheListLacksIsStillOffered(): void
    {
        $optgroups = FeatureOptgroups::build(self::features(), [10 => 'Hotels', 20 => 'Packages']);

        self::assertSame([10, 20, 30, 0], array_column($optgroups, 'group_id'));
        self::assertSame('', $optgroups[2]['name']);
        self::assertSame([9], array_keys($optgroups[2]['features']));
    }

    public function testAChosenFeatureIsMissingOnlyWhenTheStoreNoLongerHasIt(): void
    {
        self::assertTrue(FeatureOptgroups::isMissing(44, self::features()), 'deleted in CS-Cart');
        self::assertFalse(FeatureOptgroups::isMissing(5, self::features()));
        self::assertFalse(FeatureOptgroups::isMissing(0, self::features()), 'none chosen');
    }
}
