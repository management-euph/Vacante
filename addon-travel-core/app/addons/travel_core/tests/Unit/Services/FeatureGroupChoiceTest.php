<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\Services;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\TravelCore\Services\FeatureGroupChoice;

/**
 * How a Feature Mappings tab lists the CS-Cart features by its group, which
 * chosen features it marks, and the check beside the group
 * (docs/packages-features-seo-plan.md §2).
 */
final class FeatureGroupChoiceTest extends TestCase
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

    public function testTheTabsGroupComesFirstThenTheOthersByNameThenNoGroup(): void
    {
        $optgroups = FeatureGroupChoice::optgroups(self::features(), self::GROUPS, 20);

        self::assertSame([20, 30, 10, 0], array_column($optgroups, 'group_id'));
        self::assertSame(['Packages', 'Circuits', 'Hotels', ''], array_column($optgroups, 'name'));
        self::assertSame([true, false, false, false], array_column($optgroups, 'chosen'));
        self::assertSame([2, 0, 1, 3], array_column($optgroups, 'sort'), 'each group\'s place with no group chosen: the script puts it back there');
        self::assertSame([1, 2], array_keys($optgroups[2]['features']), 'each group keeps the features in name order');
        self::assertSame([5], array_keys($optgroups[3]['features']));
    }

    public function testWithNoGroupChosenEveryGroupIsListedByName(): void
    {
        $optgroups = FeatureGroupChoice::optgroups(self::features(), self::GROUPS, 0);

        self::assertSame([30, 10, 20, 0], array_column($optgroups, 'group_id'));
        self::assertSame([false, false, false, false], array_column($optgroups, 'chosen'));
        self::assertSame([0, 1, 2, 3], array_column($optgroups, 'sort'));
    }

    public function testAGroupWithNoFeatureIsLeftOut(): void
    {
        $features = self::features();
        unset($features[7]);

        $optgroups = FeatureGroupChoice::optgroups($features, self::GROUPS, 20);

        self::assertSame([30, 10, 0], array_column($optgroups, 'group_id'), 'the chosen group is empty: nothing to put first');
        self::assertSame([0, 1, 2], array_column($optgroups, 'sort'));
        self::assertSame([], FeatureGroupChoice::optgroups([], self::GROUPS, 10));
    }

    public function testAChosenFeatureIsFlaggedOnlyOutsideTheTabsGroup(): void
    {
        $features = self::features();

        self::assertSame(FeatureGroupChoice::NONE, FeatureGroupChoice::placement(0, $features, 10));
        self::assertSame(FeatureGroupChoice::OK, FeatureGroupChoice::placement(2, $features, 10));
        self::assertSame(FeatureGroupChoice::OUTSIDE, FeatureGroupChoice::placement(9, $features, 10), 'a circuits feature on the hotels tab');
        self::assertSame(FeatureGroupChoice::OUTSIDE, FeatureGroupChoice::placement(5, $features, 10), 'a feature in no group');
        self::assertSame(FeatureGroupChoice::OK, FeatureGroupChoice::placement(9, $features, 0), 'no group chosen: nothing is outside');
        self::assertSame(FeatureGroupChoice::MISSING, FeatureGroupChoice::placement(44, $features, 10), 'deleted in CS-Cart');
        self::assertSame(FeatureGroupChoice::MISSING, FeatureGroupChoice::placement(44, $features, 0));
    }

    public function testTheCheckCountsTheChosenFeaturesOutsideTheGroup(): void
    {
        $features = self::features();

        self::assertSame(
            ['total' => 4, 'outside' => 2, 'home_id' => 0, 'home_name' => ''],
            FeatureGroupChoice::summary(['stars' => 2, 'board' => 1, 'transport' => 9, 'city' => 5, 'resort' => 0, 'room' => 44], $features, 10),
            'a circuits feature and one in no group; nothing chosen and a deleted feature count in neither',
        );
        self::assertSame(['total' => 2, 'outside' => 0, 'home_id' => 0, 'home_name' => ''], FeatureGroupChoice::summary([2, 1], $features, 10));
        self::assertSame(['total' => 2, 'outside' => 0, 'home_id' => 0, 'home_name' => ''], FeatureGroupChoice::summary([1, 9], $features, 0), 'no group chosen: nothing is outside');
        self::assertSame(['total' => 0, 'outside' => 0, 'home_id' => 0, 'home_name' => ''], FeatureGroupChoice::summary([0, 0, 44], $features, 10));
        self::assertSame(['total' => 0, 'outside' => 0, 'home_id' => 0, 'home_name' => ''], FeatureGroupChoice::summary([], $features, 10));
    }

    public function testWhenEveryChosenFeatureSitsInOneOtherGroupTheCheckOffersIt(): void
    {
        $features = self::features();

        self::assertSame(['total' => 2, 'outside' => 2, 'home_id' => 10, 'home_name' => 'Hotels'], FeatureGroupChoice::summary([1, 2], $features, 20));
        self::assertSame(['total' => 1, 'outside' => 1, 'home_id' => 10, 'home_name' => 'Hotels'], FeatureGroupChoice::summary([1, 44], $features, 20), 'a deleted feature aside');
        self::assertSame(0, FeatureGroupChoice::summary([1, 9], $features, 20)['home_id'], 'two other groups: none to offer');
        self::assertSame(0, FeatureGroupChoice::summary([1, 7], $features, 20)['home_id'], 'one is in the group already');
        self::assertSame(0, FeatureGroupChoice::summary([5], $features, 10)['home_id'], 'in no group: not a group to choose');
    }

    public function testADeletedGroupCountsAsNoGroup(): void
    {
        self::assertSame(10, FeatureGroupChoice::groupOf(10, self::GROUPS));
        self::assertSame(0, FeatureGroupChoice::groupOf(99, self::GROUPS), 'else every feature would be flagged');
        self::assertSame(0, FeatureGroupChoice::groupOf(0, self::GROUPS));
        self::assertSame(0, FeatureGroupChoice::groupOf(-3, self::GROUPS));
    }
}
