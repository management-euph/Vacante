<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\ViewModels;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\TravelCore\Services\FeatureMappingChecks;
use Tygh\Addons\TravelCore\Services\FeatureUses;
use Tygh\Addons\TravelCore\Tests\Support\FeatureChecks;
use Tygh\Addons\TravelCore\Tests\Support\LabelStub;
use Tygh\Addons\TravelCore\ViewModels\FeatureTabView;

/**
 * What a Feature Mappings tab says of its checks, in the sentences the admin
 * reads: what a feature is used for already, "Needs attention", what
 * "Apply" writes and skips, and the number on each tab.
 */
final class FeatureTabViewTest extends TestCase
{
    protected function setUp(): void
    {
        LabelStub::use('en');
    }

    protected function tearDown(): void
    {
        LabelStub::reset();
    }

    /** The worked example of board E: Transport #21 for packages, City #10 for hotels, a single facility on #50. */
    private static function example(array $circuits = []): FeatureMappingChecks
    {
        return FeatureChecks::store(
            hotels: ['stars' => 9, 'city' => 10, 'hotel_facility' => 6, 'room_facility' => 4],
            circuits: $circuits,
            packages: ['features' => ['transport' => 21, 'departure_city' => 22], 'values' => ['transport' => ['bus' => 501, 'flight' => 502]]],
            hotelValues: [
                ['feature_type' => 'hotel_facility', 'feature_id' => 6, 'values' => 85, 'name' => ''],
                ['feature_type' => 'hotel_facility', 'feature_id' => 50, 'values' => 1, 'name' => 'Spa'],
            ],
        );
    }

    public function testTheListSaysWhatEachFeatureIsUsedForAndClosesWhatAnotherTabUses(): void
    {
        $choice = (new FeatureTabView(self::example(), FeatureUses::CIRCUITS))->choice('transport');

        self::assertSame(
            [
                9 => ['text' => 'Hotels › Stars / classification', 'count' => 1, 'blocked' => true],
                10 => ['text' => 'Hotels › City', 'count' => 1, 'blocked' => true],
                6 => ['text' => 'Hotels › Hotel facilities', 'count' => 1, 'blocked' => true],
                4 => ['text' => 'Hotels › Room facilities', 'count' => 1, 'blocked' => true],
                21 => ['text' => 'Packages › Transport', 'count' => 1, 'blocked' => true],
                22 => ['text' => 'Packages › Departure city', 'count' => 1, 'blocked' => true],
                50 => ['text' => 'Hotels › Hotel facilities: Spa', 'count' => 1, 'blocked' => true],
            ],
            $choice['uses'],
        );
        self::assertSame([0, 'Transport', '', 'list', 'S N E M', false, ''], [$choice['feature_id'], $choice['name'], $choice['style'], $choice['need'], $choice['styles'], $choice['facility'], $choice['values']]);
        self::assertSame([false, '', false, ''], [$choice['gone'], $choice['also'], $choice['misfit'], $choice['unlinked']], 'none chosen: nothing to say under the list');
    }

    /** Its rows and their hotel values: the script follows them as the choices change. */
    public function testWhatTheTabItselfUsesIsLeftToTheScript(): void
    {
        $hotels = new FeatureTabView(self::example(['features' => ['stars' => 9, 'transport' => 21]]), FeatureUses::HOTELS);

        self::assertSame(['text' => 'Circuits › Hotel stars', 'count' => 1, 'blocked' => true], $hotels->choice('board')['uses'][9], 'the stars row of this tab is the script\'s');
        self::assertSame([9, 21, 22], array_keys($hotels->choice('board')['uses']), 'only the other tabs\' features');
        self::assertSame(['text' => 'Circuits › Transport, Packages › Transport', 'count' => 2, 'blocked' => true], $hotels->choice('board')['uses'][21]);
        self::assertSame('{"6":"Hotel facilities (85 values)","50":"Hotel facilities: Spa"}', $hotels->choice('hotel_facility')['values'], 'each feature its values have, in words, without the tab\'s name');
        self::assertSame('', $hotels->choice('board')['values'], 'none has one');
        self::assertTrue($hotels->choice('beach_access')['facility']);
    }

    public function testWhatIsWrongWithTheSavedFeatureIsSaidUnderItsList(): void
    {
        $circuits = new FeatureTabView(self::example(['features' => ['transport' => 21, 'countries' => 44, 'included' => 40, 'not_included' => 40, 'tags' => 99, 'month' => 24]]), FeatureUses::CIRCUITS);

        self::assertSame('Also used by Packages › Transport. Change one of the two.', $circuits->choice('transport')['also']);
        self::assertSame('None of its values is linked to flight or bus yet. Link them under Transport values.', $circuits->choice('transport')['unlinked']);
        self::assertSame('Also used by Not included in the price. Change one of the two.', $circuits->choice('included')['also'], 'a detail of the same tab, without its name');
        self::assertSame([true, '', 'O'], [$circuits->choice('countries')['misfit'], $circuits->choice('countries')['also'], $circuits->choice('countries')['style']]);
        self::assertSame([true, 99, ''], [$circuits->choice('tags')['gone'], $circuits->choice('tags')['feature_id'], $circuits->choice('tags')['style']]);
        self::assertSame('None of its values is linked to a month yet. Link them under Month values.', $circuits->choice('month')['unlinked']);

        $packages = new FeatureTabView(self::example(['features' => ['transport' => 21, 'stars' => 21]]), FeatureUses::PACKAGES);
        self::assertSame('Also used by Circuits › Transport, Hotel stars. Each detail needs a feature of its own.', $packages->choice('transport')['also']);
    }

    public function testNeedsAttentionOnCircuits(): void
    {
        self::assertSame(
            ['None of the 11 circuit details is written to circuits yet. “Apply to all circuits” writes nothing until one is.'],
            (new FeatureTabView(self::example(), FeatureUses::CIRCUITS))->attention(),
        );

        $some = new FeatureTabView(self::example(['features' => ['transport' => 21, 'duration' => 44, 'countries' => 44, 'departure_city' => 50, 'included' => 40], 'values' => ['transport' => ['flight' => 502]]]), FeatureUses::CIRCUITS);
        self::assertSame(
            [
                'No CS-Cart feature yet: Departure month, Tags, Not included in the price, Difficulty, Group size, Hotel stars.',
                'Transport: Also used by Packages › Transport. Change one of the two.',
                'Duration (nights): Also used by Countries visited. Change one of the two.',
                'Countries visited: Also used by Duration (nights). Change one of the two. Cannot hold this detail: choose a list feature (one value or checkboxes).',
                'Departure city: Also used by Hotels › Hotel facilities: Spa. Change one of the two.',
            ],
            $some->attention(),
        );
    }

    public function testNeedsAttentionOnHotelsAndPackages(): void
    {
        $checks = FeatureChecks::store(
            hotels: ['stars' => 9, 'board' => 13, 'room_type' => 99, 'property_type' => 23, 'region' => 50, 'city' => 10, 'travel_group' => 40, 'hotel_facility' => 6, 'room_facility' => 4],
            packages: ['features' => ['departure_city' => 10]],
            hotelValues: [['feature_type' => 'beach_access', 'feature_id' => 4, 'values' => 4, 'name' => '']],
        );

        self::assertSame(
            [
                'Location has no CS-Cart feature, so its values reach no hotel.',
                'Beach access has no CS-Cart feature, so its values may not reach the hotels. Values that keep a feature of their own: 4.',
                'Room type: Feature #99 no longer exists. Choose another one.',
                'Property type: Cannot hold this detail: choose a list feature (one value or checkboxes).',
                'City: Also used by Packages › Departure city. Change one of the two.',
            ],
            (new FeatureTabView($checks, FeatureUses::HOTELS))->attention(),
        );
        self::assertSame(
            [
                'No CS-Cart feature yet: Transport, Nights, Departure month, Package available, Departure airport, Arrival airport.',
                'Departure city: Also used by Hotels › City. Change one of the two.',
            ],
            (new FeatureTabView($checks, FeatureUses::PACKAGES))->attention(),
        );
        self::assertSame(
            ['None of the 7 package details is written to hotels yet. “Apply to all hotels with packages” writes nothing until one is.'],
            (new FeatureTabView(FeatureChecks::store(), FeatureUses::PACKAGES))->attention(),
        );
    }

    public function testWhatApplyWritesAndSkips(): void
    {
        $apply = static fn (array $circuits): array => (new FeatureTabView(self::example($circuits), FeatureUses::CIRCUITS))->apply();

        self::assertSame(['count' => 0, 'lines' => ['Writes nothing yet.', 'Skips all 11: no feature chosen.']], $apply([]));
        self::assertSame(
            ['count' => 1, 'lines' => ['Writes 1 of 11: Transport #41.', 'Skips the other 10: no feature chosen.']],
            $apply(['features' => ['transport' => 41], 'values' => ['transport' => ['flight' => 701, 'bus' => 702]]]),
        );
        self::assertSame(
            ['count' => 0, 'lines' => ['Writes nothing yet.', "Skips Transport: none of the feature's values is linked.", 'Skips the other 10: no feature chosen.']],
            $apply(['features' => ['transport' => 41]]),
        );
        self::assertSame(
            ['count' => 8, 'lines' => [
                'Writes 8 of 11: Transport #41, Group size #44, Departure month #24, City #10, Included #40.',
                'Duration (nights), Difficulty, Group size are written to one feature (#44), so a product keeps at most one of them.',
                'Included in the price, Not included in the price are written to one feature (#40), so a product keeps at most one of them.',
                "Skips Countries visited: the chosen feature's style cannot hold it.",
                'Skips Tags: the chosen feature no longer exists.',
                'Skips Hotel stars: no feature chosen.',
                'Transport: flight is linked, bus is not, so bus is skipped.',
                'Departure month: months linked: 1 of 12; the others are skipped.',
            ]],
            $apply([
                'features' => ['transport' => 41, 'duration' => 44, 'countries' => 42, 'month' => 24, 'departure_city' => 10, 'tags' => 99, 'included' => 40, 'not_included' => 40, 'difficulty' => 44, 'group_size' => 44],
                'values' => ['transport' => ['flight' => 701, 'bus' => 501], 'month' => [5 => 605]],
            ]),
            'in the order of the rows; a feature two circuit details share is named once, then said to keep one of them',
        );
    }

    public function testApplyToHotelsNeverWritesAFeatureTheHotelsUse(): void
    {
        $checks = FeatureChecks::store(
            hotels: ['city' => 10],
            packages: ['features' => ['transport' => 21, 'departure_city' => 10, 'nights' => 23, 'month' => 24, 'available' => 25, 'departure_airport' => 50, 'arrival_airport' => 22], 'values' => ['transport' => ['bus' => 501, 'flight' => 502], 'month' => array_fill(1, 12, 605)]],
            hotelValues: [['feature_type' => 'hotel_facility', 'feature_id' => 50, 'values' => 1, 'name' => 'Spa']],
        );

        self::assertSame(
            ['count' => 5, 'lines' => [
                'Writes 5 of 7: Transport #21, Nights #23, Departure month #24, Package available #25, Departure city #22.',
                'Skips Departure city, Departure airport: the chosen feature holds a hotel detail.',
            ]],
            (new FeatureTabView($checks, FeatureUses::PACKAGES))->apply(),
        );
    }

    public function testTheNumberOnEachTab(): void
    {
        $store = FeatureChecks::store(
            hotels: ['stars' => 9, 'board' => 13, 'room_type' => 12, 'property_type' => 8, 'region' => 11, 'city' => 10, 'travel_group' => 7, 'hotel_facility' => 6, 'room_facility' => 4, 'beach_access' => 5],
            packages: ['features' => ['transport' => 21, 'departure_city' => 22, 'nights' => 23, 'month' => 24, 'available' => 25], 'values' => ['transport' => ['bus' => 501], 'month' => [5 => 605]]],
        );
        self::assertSame(['hotels' => 6, 'circuits' => 11, 'packages' => 2], FeatureTabView::counts($store, []), 'five of the features are not in this store, and Location has none');
        self::assertSame(
            ['hotels' => 7, 'circuits' => 11, 'packages' => 2],
            FeatureTabView::counts($store, ['novoton' => ['board' => 7, 'room_type' => 3, 'property_type' => 2]]),
            'Novoton sends no stars: one more detail to check, once',
        );
    }

    /** A hotel value's Edit page: the other details' rows are not there, so the list names them. */
    public function testTheListOfOneHotelValue(): void
    {
        $spa = FeatureTabView::valueChoice(self::example(), 'hotel_facility', 50);

        self::assertSame([50, '', false], [$spa['feature_id'], $spa['also'], $spa['misfit']]);
        self::assertSame(['text' => 'Stars / classification', 'count' => 1, 'blocked' => false], $spa['uses'][9], 'another hotel detail: said, not closed');
        self::assertSame(['text' => 'Packages › Transport', 'count' => 1, 'blocked' => true], $spa['uses'][21]);
        self::assertArrayNotHasKey(4, $spa['uses'], 'the room facilities may share');
        self::assertSame('', $spa['values'], 'the page has no other row to tell');

        $city = FeatureTabView::valueChoice(self::example(), 'resort', 10);
        self::assertSame('Also used by City. Change one of the two.', $city['also']);
        self::assertSame(['', false], [FeatureTabView::valueChoice(self::example(), 'resort', 0)['also'], FeatureTabView::valueChoice(self::example(), 'resort', 0)['gone']]);
    }

    public function testInRomanian(): void
    {
        LabelStub::use('ro');
        $view = new FeatureTabView(self::example(['features' => ['transport' => 21, 'countries' => 41], 'values' => ['transport' => ['flight' => 502]]]), FeatureUses::CIRCUITS);

        self::assertSame('Folosită și de Pachete › Transport. Schimbați una dintre cele două.', $view->choice('transport')['also']);
        self::assertSame(
            ['Scrie 2 din 11: Transport #21, Transport #41.', 'Omite celelalte 9: nicio caracteristică aleasă.', 'Transport: flight este legat, bus nu, deci bus se omite.'],
            $view->apply()['lines'],
        );
        self::assertSame('{"6":"Facilități hotel (valori: 85)","50":"Facilități hotel: Spa"}', (new FeatureTabView(self::example(), FeatureUses::HOTELS))->choice('hotel_facility')['values']);
    }
}
