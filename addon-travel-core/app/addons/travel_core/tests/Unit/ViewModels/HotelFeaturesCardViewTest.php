<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\ViewModels;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\TravelCore\Services\HotelFeatureSettings;
use Tygh\Addons\TravelCore\Tests\Support\FeatureChecks;
use Tygh\Addons\TravelCore\ViewModels\HotelFeaturesCardView;

/**
 * Feature Mappings › Hotels, "CS-Cart features for hotel details": a row per
 * detail with the feature it is written to and what is wrong with it, its
 * values, and the lists of features (docs/packages-features-seo-plan.md §2).
 */
final class HotelFeaturesCardViewTest extends TestCase
{
    public function testEachDetailShowsItsFeature(): void
    {
        $card = HotelFeaturesCardView::build(
            FeatureChecks::store(
                hotels: ['stars' => 9, 'board' => 13, 'city' => 10, 'beach_access' => 21, 'room_type' => 66],
                packages: ['features' => ['transport' => 21]],
            ),
            ['stars' => ['total' => '5'], 'board' => ['total' => 9], 'travel_group' => ['total' => 4]],
        );

        self::assertSame(['Hotel', 'Package', 'Circuit', ''], array_column($card['optgroups'], 'name'), 'every feature, by CS-Cart group');
        self::assertSame(array_keys(HotelFeatureSettings::FIELDS), array_column($card['rows'], 'type'), 'every detail, in the card order');

        $rows = array_column($card['rows'], null, 'type');
        self::assertSame([9, 'M', 5], [$rows['stars']['choice']['feature_id'], $rows['stars']['choice']['style'], $rows['stars']['values']]);
        self::assertSame([21, 'travel_core.fgu_also_one'], [$rows['beach_access']['choice']['feature_id'], $rows['beach_access']['choice']['also']], 'the packages\' transport');
        self::assertSame([66, true, ''], [$rows['room_type']['choice']['feature_id'], $rows['room_type']['choice']['gone'], $rows['room_type']['choice']['style']]);
        self::assertSame([0, false], [$rows['resort']['choice']['feature_id'], $rows['resort']['choice']['gone']]);
        self::assertSame(['hotel_facility', 'room_facility', 'beach_access'], array_values(array_filter(array_keys($rows), static fn (string $type): bool => $rows[$type]['choice']['facility'])), 'the three that may share one feature');
        self::assertCount(8, $card['attention'], 'the six with none, the shared one and the deleted one');
    }

    public function testTheValuesNoteSaysHowAValueIsMadeWhenItIsNotMapped(): void
    {
        $notes = array_column(HotelFeaturesCardView::build(FeatureChecks::store(), [])['rows'], 'note', 'type');

        self::assertSame(HotelFeaturesCardView::NOTE_DERIVED, $notes['travel_group']);
        self::assertSame(HotelFeaturesCardView::NOTE_BY_NAME, $notes['city']);
        self::assertSame(HotelFeaturesCardView::NOTE_BY_NAME, $notes['region']);
        self::assertSame('', $notes['board']);
    }

    public function testEachDetailSaysWhatIsNotLinkedYetAndWhichProvidersSendIt(): void
    {
        $card = HotelFeaturesCardView::build(FeatureChecks::store(), [
            'stars' => ['total' => '5', 'unmapped' => '2', 'coverage' => [
                ['provider' => 'novoton', 'label' => 'Novoton', 'state' => 'ok', 'count' => 7],
                ['provider' => 'sphinx', 'label' => 'Sphinx', 'state' => 'missing', 'count' => 0],
                ['provider' => 'eurosite', 'label' => 'Eurosite', 'state' => 'unused', 'count' => 0],
                'broken',
            ]],
            'board' => ['total' => 8, 'unmapped' => -1],
        ]);

        $rows = array_column($card['rows'], null, 'type');
        self::assertSame(2, $rows['stars']['unlinked']);
        self::assertSame([
            ['provider' => 'novoton', 'label' => 'Novoton', 'state' => 'ok', 'count' => 7],
            ['provider' => 'sphinx', 'label' => 'Sphinx', 'state' => 'missing', 'count' => 0],
        ], $rows['stars']['providers'], 'not a provider that maps no such detail');
        self::assertSame([8, 0, []], [$rows['board']['values'], $rows['board']['unlinked'], $rows['board']['providers']]);
        self::assertSame([0, 0], [$rows['resort']['values'], $rows['resort']['unlinked']], 'no values yet');
    }

    /** The tile "Not linked yet" says that a sync links them, or that some wait for a feature first. */
    public function testSomeValuesWaitForAFeatureThatCanHoldThem(): void
    {
        $stats = ['stars' => ['total' => 5, 'unmapped' => 2], 'board' => ['total' => 9, 'unmapped' => 0]];
        $waiting = static fn (array $hotels): bool => HotelFeaturesCardView::build(FeatureChecks::store(hotels: $hotels), $stats)['waiting'];

        self::assertFalse($waiting(['stars' => 9]), 'the meal plans have no feature, but no value to link either');
        self::assertTrue($waiting(['board' => 13]), 'no feature is chosen for the stars');
        self::assertTrue($waiting(['stars' => 44]), 'a number cannot hold them');
        self::assertTrue($waiting(['stars' => 66]), 'the feature is gone');
        self::assertFalse(HotelFeaturesCardView::build(FeatureChecks::store(), [])['waiting'], 'no values');
    }
}
