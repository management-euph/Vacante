<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\ViewModels;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\TravelCore\Services\FeatureGroupChoice;
use Tygh\Addons\TravelCore\Services\HotelFeatureSettings;
use Tygh\Addons\TravelCore\Tests\Support\DbStub;
use Tygh\Addons\TravelCore\ViewModels\HotelFeaturesCardView;
use Tygh\Registry;

/**
 * Feature Mappings › Hotels, "CS-Cart features for hotel details": a row per
 * detail, the feature it is written to and where that feature stands against
 * the tab's group (docs/packages-features-seo-plan.md §2).
 */
final class HotelFeaturesCardViewTest extends TestCase
{
    private const array GROUPS = [10 => 'Hotels', 20 => 'Packages'];

    /**
     * @return array<int, array{name: string, type: string, style: string, group_id: int, group: string}>
     */
    private static function features(): array
    {
        return [
            5 => ['name' => 'City', 'type' => 'S', 'style' => 'S', 'group_id' => 0, 'group' => ''],
            1 => ['name' => 'Meal plan', 'type' => 'M', 'style' => 'M', 'group_id' => 10, 'group' => 'Hotels'],
            2 => ['name' => 'Stars', 'type' => 'N', 'style' => 'N', 'group_id' => 10, 'group' => 'Hotels'],
            7 => ['name' => 'Transport', 'type' => 'S', 'style' => 'S', 'group_id' => 20, 'group' => 'Packages'],
        ];
    }

    public function testEachDetailShowsItsFeatureAndWhereItStands(): void
    {
        $card = (new HotelFeaturesCardView())->build(
            ['stars' => 2, 'board' => 1, 'city' => 5, 'beach_access' => 7, 'room_type' => 66],
            10,
            self::features(),
            self::GROUPS,
            ['stars' => 5, 'board' => 9, 'travel_group' => 4],
        );

        self::assertSame(10, $card['group_id']);
        self::assertSame('Hotels', $card['group_name']);
        self::assertSame(array_keys(HotelFeatureSettings::FIELDS), array_column($card['rows'], 'type'), 'every detail, in the card order');
        self::assertSame(array_values(HotelFeatureSettings::FIELDS), array_column($card['rows'], 'setting'));

        $rows = array_column($card['rows'], null, 'type');
        self::assertSame(FeatureGroupChoice::OK, $rows['stars']['placement']);
        self::assertSame('N', $rows['stars']['style']);
        self::assertSame(5, $rows['stars']['values']);
        self::assertSame(FeatureGroupChoice::OUTSIDE, $rows['city']['placement'], 'in no group');
        self::assertSame(FeatureGroupChoice::OUTSIDE, $rows['beach_access']['placement']);
        self::assertSame(FeatureGroupChoice::MISSING, $rows['room_type']['placement']);
        self::assertSame('', $rows['room_type']['style']);
        self::assertSame(FeatureGroupChoice::NONE, $rows['resort']['placement']);
        self::assertSame(0, $rows['resort']['feature_id']);
        self::assertSame(2, $card['outside'], 'city and beach access; a deleted feature is not "outside"');
        self::assertSame(
            ['total' => 4, 'outside' => 2, 'home_id' => 0, 'home_name' => ''],
            $card['summary'],
            'the check beside the group: four chosen, two outside it, the deleted one in neither',
        );
    }

    public function testTheValuesNoteSaysHowAValueIsMadeWhenItIsNotMapped(): void
    {
        $card = (new HotelFeaturesCardView())->build([], 0, self::features(), self::GROUPS, []);
        $notes = array_column($card['rows'], 'note', 'type');

        self::assertSame(HotelFeaturesCardView::NOTE_DERIVED, $notes['travel_group']);
        self::assertSame(HotelFeaturesCardView::NOTE_BY_NAME, $notes['city']);
        self::assertSame(HotelFeaturesCardView::NOTE_BY_NAME, $notes['region']);
        self::assertSame('', $notes['board']);
    }

    public function testEachDetailSaysWhatIsNotLinkedYetAndWhichProvidersSendIt(): void
    {
        DbStub::reset();
        try {
            $card = HotelFeaturesCardView::load('en', [
                'stars' => ['total' => '5', 'unmapped' => '2', 'coverage' => [
                    ['provider' => 'novoton', 'label' => 'Novoton', 'state' => 'ok', 'count' => 7],
                    ['provider' => 'sphinx', 'label' => 'Sphinx', 'state' => 'missing', 'count' => 0],
                    ['provider' => 'eurosite', 'label' => 'Eurosite', 'state' => 'unused', 'count' => 0],
                    'broken',
                ]],
                'board' => ['total' => 8, 'unmapped' => -1],
            ]);
        } finally {
            DbStub::reset();
        }

        $rows = array_column($card['rows'], null, 'type');
        self::assertSame(2, $rows['stars']['unlinked']);
        self::assertSame([
            ['provider' => 'novoton', 'label' => 'Novoton', 'state' => 'ok', 'count' => 7],
            ['provider' => 'sphinx', 'label' => 'Sphinx', 'state' => 'missing', 'count' => 0],
        ], $rows['stars']['providers'], 'not a provider that maps no such detail');
        self::assertSame(0, $rows['board']['unlinked']);
        self::assertSame([], $rows['board']['providers']);
        self::assertSame(0, $rows['resort']['unlinked'], 'no values yet');
    }

    public function testWithoutAGroupNothingIsFlaggedAndEveryGroupIsListed(): void
    {
        $card = (new HotelFeaturesCardView())->build(['beach_access' => 7, 'city' => 5], 99, self::features(), self::GROUPS, []);

        self::assertSame(0, $card['group_id'], 'the stored group was deleted in CS-Cart');
        self::assertSame('', $card['group_name']);
        self::assertSame(0, $card['outside']);
        self::assertSame(['total' => 2, 'outside' => 0, 'home_id' => 0, 'home_name' => ''], $card['summary']);
        self::assertSame([10, 20, 0], array_column($card['optgroups'], 'group_id'));
        self::assertSame(self::GROUPS, $card['groups']);
    }

    public function testTheTabLoadsTheSavedSettingsAndTheDashboardCounts(): void
    {
        DbStub::reset();
        DbStub::$getArray = static fn (string $query): array => str_contains($query, 'f.feature_type <> ?s')
            ? [['feature_id' => '2', 'feature_type' => 'N', 'feature_name' => 'Stars', 'group_id' => '10', 'group_name' => 'Hotels']]
            : [['feature_id' => '10', 'feature_name' => 'Hotels']];
        Registry::set('addons.travel_core.feature_id_property_rating', '2');

        try {
            $card = HotelFeaturesCardView::load('en', ['stars' => ['total' => '4', 'active' => 3], 'board' => []]);
        } finally {
            Registry::del('addons.travel_core.feature_id_property_rating');
            DbStub::reset();
        }

        $rows = array_column($card['rows'], null, 'type');
        self::assertSame(2, $rows['stars']['feature_id']);
        self::assertSame(4, $rows['stars']['values']);
        self::assertSame(0, $rows['board']['values']);
        self::assertSame(FeatureGroupChoice::OK, $rows['stars']['placement'], 'no group saved: nothing is outside');
        self::assertSame([10 => 'Hotels'], $card['groups']);
    }
}
