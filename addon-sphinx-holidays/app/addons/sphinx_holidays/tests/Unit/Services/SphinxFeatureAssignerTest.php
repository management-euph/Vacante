<?php

declare(strict_types=1);

namespace Tygh\Addons\SphinxHolidays\Tests\Unit\Services;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Tygh\Addons\SphinxHolidays\Api\SphinxNormalizer;
use Tygh\Addons\SphinxHolidays\Services\SphinxFeatureAssigner;
use Tygh\Addons\SphinxHolidays\Tests\Support\DbStub;
use Tygh\Addons\TravelCore\Contracts\FeatureMapRepositoryInterface;
use Tygh\Addons\TravelCore\Services\FeatureMapper;
use Tygh\Addons\TravelCore\Services\FeatureValueWriter;
use Tygh\Registry;

/**
 * Coverage for SphinxFeatureAssigner.
 *
 * Uses FeatureMapper's documented test-injection hooks
 * (setRepository / setVariantResolver) to control the static collaborators
 * from outside the SUT, per their docblock intent. Happy-path coverage
 * focuses on the trait-backed DB writes (assignSelectBoxValue); facility +
 * travel-group orchestration are exercised via short-circuit paths plus
 * the cache-reset behaviour of assignAll().
 */
#[CoversClass(SphinxFeatureAssigner::class)]
class SphinxFeatureAssignerTest extends TestCase
{
    /** @var FeatureMapRepositoryInterface&MockObject */
    private FeatureMapRepositoryInterface $repo;

    private SphinxFeatureAssigner $assigner;

    protected function setUp(): void
    {
        DbStub::reset();

        // Inject the mock FIRST so any clearCache() flush that batch-updates
        // last_used_at hits the mock rather than the lazy real repo.
        $this->repo = $this->createMock(FeatureMapRepositoryInterface::class);
        FeatureMapper::setRepository($this->repo);
        FeatureMapper::setVariantResolver(null);
        FeatureMapper::clearCache();

        // Clear any feature_id registry entries from prior tests. Keys
        // come from FeatureMapper::FEATURE_SETTING_KEYS (some feature types
        // remap — e.g. 'stars' → 'feature_id_property_rating').
        foreach ([
            'feature_id_property_rating',
            'feature_id_property_type',
            'feature_id_meals',
            'feature_id_region',
            'feature_id_city',
            'feature_id_travel_group',
            'feature_id_hotel_facility',
        ] as $key) {
            Registry::set('addons.travel_core.' . $key, null);
        }

        $this->assigner = new SphinxFeatureAssigner(new SphinxNormalizer());
    }

    protected function tearDown(): void
    {
        // Flush with the mock still active so batch-updates don't hit the
        // lazy real repo when setRepository(null) takes effect.
        FeatureMapper::clearCache();
        FeatureMapper::setRepository(null);
        FeatureMapper::setVariantResolver(null);
        DbStub::reset();
    }

    // ── Constructor ─────────────────────────────────────────────────────────

    public function testConstructorStoresNormalizerAsReadonlyProperty(): void
    {
        $normalizer = new SphinxNormalizer();
        $assigner = new SphinxFeatureAssigner($normalizer);

        $ref = new \ReflectionProperty($assigner, 'normalizer');
        $this->assertSame($normalizer, $ref->getValue($assigner));
    }

    // ── assignAll: all short-circuits, no DB writes ─────────────────────────

    public function testAssignAllPerformsNoDbWritesWhenNoFeaturesConfigured(): void
    {
        // No Registry feature_ids, no mappings from repo → every private
        // method short-circuits before hitting db_query.
        $this->repo->method('findByAlias')->willReturn(null);

        DbStub::$query = function () {
            $this->fail('db_query should not be called when no features are configured');
        };

        $this->assigner->assignAll(42, $this->fullHotel());

        $this->addToAssertionCount(1); // reached end without DbStub $query tripping
    }

    // ── assignBoards: JSON guard paths ──────────────────────────────────────

    public function testAssignBoardsSkipsWhenBoardsJsonMissingOrEmpty(): void
    {
        DbStub::$query = function () {
            $this->fail('db_query should not be called when boards_json is empty');
        };

        $this->assigner->assignAll(42, ['boards_json' => null]);
        $this->assigner->assignAll(42, ['boards_json' => '']);
        $this->assigner->assignAll(42, []);

        $this->addToAssertionCount(1);
    }

    public function testAssignBoardsSkipsWhenBoardsJsonIsMalformed(): void
    {
        Registry::set('addons.travel_core.feature_id_board', 10);
        // Even with feature_id configured, malformed JSON decodes to null →
        // !is_array → short-circuit before touching repo or DB.
        $this->repo->expects($this->never())->method('findByAlias');

        DbStub::$query = function () {
            $this->fail('db_query should not be called for malformed boards JSON');
        };

        $this->assigner->assignAll(42, ['boards_json' => '{not valid']);

        $this->addToAssertionCount(1);
    }

    // ── assignFacilities: JSON guard path ───────────────────────────────────

    public function testAssignFacilitiesSkipsWhenFacilitiesJsonMissing(): void
    {
        // With facilities_json missing, resolveHotelFacilities returns [] →
        // both assignFacilities and getHotelFacilityCodes (used by
        // assignTravelGroup) short-circuit.
        DbStub::$query = function () {
            $this->fail('db_query should not be called when facilities_json is missing');
        };

        $this->assigner->assignAll(42, []);

        $this->addToAssertionCount(1);
    }

    // ── City and Region ─────────────────────────────────────────────────────

    /**
     * By the names of the hotel's row, as every supplier's: the number of its
     * region says nothing to the others.
     */
    public function testCityAndRegionGoByTheirNames(): void
    {
        Registry::set('addons.travel_core.feature_id_region', 20);
        Registry::set('addons.travel_core.feature_id_city', 21);
        $asked = [];
        $this->repo->method('findByAlias')->willReturnCallback(static function (string $source, string $type, string $value) use (&$asked): array {
            $asked[] = [$source, $type, $value];

            return ['map_id' => 1, 'feature_type' => $type, 'cscart_feature_id' => $type === 'city' ? 21 : 20, 'cscart_variant_id' => $type === 'city' ? 8 : 7];
        });
        DbStub::$getField = self::listFeature(static fn (string $query, mixed ...$params): ?int => str_contains($query, 'variant_id = ?i AND feature_id = ?i') ? (int) $params[0] : null);
        DbStub::$getFields = static fn (string $query): array => str_contains($query, '?:languages') ? ['en'] : [];
        $written = self::writtenTo();

        $this->assigner->assignAll(42, ['region_id' => '55', 'region_name' => 'Varna', 'destination_name' => 'Nisipurile de Aur']);
        $this->assigner->assignAll(43, ['region_id' => '55', 'region_name' => '', 'destination_name' => null]);

        $this->assertSame([['sphinx', 'region', 'Varna'], ['sphinx', 'city', 'Nisipurile de Aur']], $asked);
        $this->assertSame([[42, 20, 7], [42, 21, 8]], $written->getArrayCopy(), 'a hotel that names none keeps what it has');
    }

    /** Not to the number of the region, and not twice for a name only the capitals of which differ. */
    public function testANewPlaceIsRegisteredByItsName(): void
    {
        $this->repo->method('findByAlias')->willReturn(null);
        $registered = [];
        $this->repo->method('insertMapping')->willReturnCallback(static function (string $type, string $code, string $en, string $ro) use (&$registered): int {
            $registered[] = [$type, $code, $en, $ro];

            return 1;
        });

        $this->assigner->assignAll(42, ['region_id' => '55', 'region_name' => 'Judetul Constanta', 'destination_name' => 'Nisipurile de Aur']);

        $this->assertSame([['region', 'judetul_constanta', 'Judetul Constanta', 'Judetul Constanta'], ['city', 'golden_sands', 'Golden Sands', 'Nisipurile de Aur']], $registered);
    }

    // ── assignAll: per-hotel cache reset ────────────────────────────────────

    public function testAssignAllResetsResolvedFacilitiesCacheBetweenCalls(): void
    {
        $ref = new \ReflectionProperty($this->assigner, 'resolvedFacilitiesCache');

        // Prime the cache via reflection to look non-empty.
        $ref->setValue($this->assigner, [['id' => 'old', 'name' => 'cached', 'mapping' => null]]);

        $this->assigner->assignAll(1, []);

        // First line of assignAll resets the cache to null.
        $this->assertNull($ref->getValue($this->assigner));
    }

    // ── assignMappedSelectBox: happy-path DB branches ───────────────────────

    public function testAssignStarRatingSkipsDbWritesWhenVariantAlreadyCorrect(): void
    {
        Registry::set('addons.travel_core.feature_id_property_rating', 10);

        // Mapping returned with cscart_variant_id=50.
        $this->repo->method('findByAlias')->willReturn([
            'cscart_variant_id' => 50,
            'map_id' => 1,
        ]);

        // assignSelectBoxValue reads the existing variant — returns 50, so
        // skip-if-same optimisation should bail out without any db_query.
        DbStub::$getField = self::listFeature(static fn (): int => 50);
        DbStub::$query = function () {
            $this->fail('db_query should not be called when variant is already correct');
        };

        $this->assigner->assignAll(42, ['classification' => 4]);

        $this->addToAssertionCount(1);
    }

    public function testAssignStarRatingWritesDeleteAndInsertWhenVariantDiffers(): void
    {
        Registry::set('addons.travel_core.feature_id_property_rating', 10);

        $this->repo->method('findByAlias')->willReturn([
            'cscart_variant_id' => 77,
            'map_id' => 1,
        ]);

        // Existing variant (25) differs from wanted (77) → DELETE + INSERT
        // per active language (just 'en' in our getFields stub).
        DbStub::$getField = self::listFeature(static fn (): int => 25);
        DbStub::$getFields = static fn (): array => ['en'];

        $queries = [];
        DbStub::$query = static function (string $query) use (&$queries): int {
            $queries[] = $query;
            return 1;
        };

        $this->assigner->assignAll(42, ['classification' => 4]);

        $this->assertCount(2, $queries);
        $this->assertStringContainsString('DELETE FROM', $queries[0]);
        $this->assertStringContainsString('INSERT INTO', $queries[1]);
    }

    // ── assignTravelGroup: empty-groups path ────────────────────────────────

    public function testAssignTravelGroupSyncsEmptyWhenNoGroupCodesDerived(): void
    {
        // travel_group feature configured but no facility codes means the
        // group resolver produces []. The SUT still syncs checkbox values
        // with [] to clear stale assignments — that routes through
        // syncCheckboxValues which reads current state via db_get_fields.
        Registry::set('addons.travel_core.feature_id_travel_group', 99);

        // No mappings for any facility lookup.
        $this->repo->method('findByAlias')->willReturn(null);

        // syncCheckboxValues with wanted=[] reads current variants —
        // stub returns [] so toRemove is empty, toAdd is empty, no writes.
        $read = [];
        DbStub::$getField = self::listFeature(static fn (): mixed => null, 'M');
        DbStub::$getFields = static function (string $query, mixed ...$params) use (&$read): array {
            $read[] = $params;
            return [];
        };
        DbStub::$query = function () {
            $this->fail('db_query should not be called when there is nothing to add or remove');
        };

        $this->assigner->assignAll(42, []);

        $this->assertSame([[99, 42]], $read, 'the feature\'s values on the product were read');
    }

    // ── The feature's style: Feature Mappings' rule ─────────────────────────

    /** @return array<string, array{0: string}> */
    public static function styles(): array
    {
        return [
            'a list of one value' => ['S'],
            'a brand' => ['E'],
            'checkboxes' => ['M'],
            'a number list: "4 Stars" is no number' => ['N'],
            'a number' => ['O'],
            'a text' => ['T'],
            'a single checkbox' => ['C'],
            'a feature that is gone' => [''],
        ];
    }

    /**
     * Every detail of a hotel, on features of one style: all written in the
     * styles the page says are fine, and in the others none, with no value
     * made there either.
     */
    #[DataProvider('styles')]
    public function testEveryDetailIsWrittenOnlyInAStyleThatHoldsIt(string $style): void
    {
        foreach (['property_rating' => 10, 'property_type' => 11, 'meals' => 13, 'region' => 14, 'city' => 15, 'travel_group' => 16] as $setting => $featureId) {
            Registry::set('addons.travel_core.feature_id_' . $setting, $featureId);
        }
        // Values not linked yet, so they are made. A facility names its own feature.
        $this->repo->method('findByAlias')->willReturnCallback(static fn (string $source, string $type): array => [
            'map_id' => 1,
            'feature_type' => $type,
            'canonical_code' => $type,
            'display_name_en' => 'A value',
            'cscart_feature_id' => $type === 'hotel_facility' ? 17 : 0,
            'cscart_variant_id' => 0,
        ]);
        DbStub::$getField = self::listFeature(static fn (string $query): ?int => str_contains($query, 'SELECT COUNT(*) FROM ?:travel_feature_map') ? 1 : null, $style);
        DbStub::$getFields = static fn (string $query): array => str_contains($query, '?:languages') ? ['en'] : [];
        $made = [];
        $written = [];
        DbStub::$query = static function (string $query, mixed ...$params) use (&$made, &$written): int {
            $featureId = is_array($params[0] ?? null) ? $params[0]['feature_id'] ?? 0 : 0;
            if (str_contains($query, 'INSERT INTO ?:product_feature_variants ?e')) {
                $made[] = $featureId;
            } elseif (str_contains($query, 'INSERT INTO ?:product_features_values')) {
                $written[] = $featureId;
            }
            return 900;
        };

        $this->assigner->assignAll(42, [
            'classification' => 4,
            'property_type' => 'hotel',
            'destination_name' => 'Sunny Beach',
            'facilities_json' => '[{"id":"5","name":"Pool"}]',
            'boards_json' => '["AI"]',
            'region_name' => 'Burgas',
            'is_adults_only' => 'Y',
        ]);

        $fits = in_array($style, FeatureValueWriter::STYLES['list'], true);
        $this->assertEqualsCanonicalizing($fits ? [10, 11, 13, 14, 15, 16, 17] : [], $written);
        $this->assertEqualsCanonicalizing($fits ? [10, 11, 13, 14, 15, 16, 17] : [], $made);
    }

    /** @return array<string, array{0: int|null, 1: list<string>}> the feature chosen for the facilities => what the log says */
    public static function chosenForTheFacilities(): array
    {
        return [
            'a number, which the page flags' => [30, []],
            'one that fits: the pool keeps the number, which the page does not show' => [17, ['Sphinx: product 42 has 2 unmapped facilities: 5:Pool, 7:Gym']],
            'none' => [null, ['Sphinx: product 42 has 2 unmapped facilities: 5:Pool, 7:Gym']],
        ];
    }

    /**
     * The log names the facilities a hotel does not get, unless Feature
     * Mappings says why: it flags the feature chosen for them, and lists a
     * facility it does not know (the bar) under Unmapped values.
     *
     * @param list<string> $expected
     */
    #[DataProvider('chosenForTheFacilities')]
    public function testTheLogNamesTheFacilitiesNoPageFlags(?int $chosen, array $expected): void
    {
        Registry::set('addons.travel_core.feature_id_hotel_facility', $chosen);
        $features = ['5' => 30, '6' => 17, '7' => 0];
        $this->repo->method('findByAlias')->willReturnCallback(static fn (string $source, string $type, string $value): ?array => isset($features[$value]) ? [
            'map_id' => 1,
            'feature_type' => 'hotel_facility',
            'canonical_code' => $value,
            'cscart_feature_id' => $features[$value],
            'cscart_variant_id' => 70,
        ] : null);
        DbStub::$getField = static fn (string $query, mixed ...$params): ?string => str_contains($query, 'SELECT feature_type FROM ?:product_features') ? ($params === [30] ? 'O' : 'M') : null;
        DbStub::$getFields = static fn (string $query): array => str_contains($query, '?:languages') ? ['en'] : [];
        $logged = [];
        DbStub::$logEvent = static function (string $type, string $action, array $data) use (&$logged): void {
            $logged[] = $data['message'];
        };

        $this->assigner->assignAll(42, ['facilities_json' => '[{"id":"5","name":"Pool"},{"id":"6","name":"Spa"},{"id":"7","name":"Gym"},{"id":"8","name":"Bar"}]']);

        $this->assertSame($expected, $logged);
    }

    // ── A value with no feature of its own ──────────────────────────────────

    /**
     * One met while the chosen feature could not hold it, or a standard one
     * no hotel had yet: it takes the feature chosen for its detail and keeps
     * it, so the next hotel finds it there. The variant it had may be in
     * another feature, so it does not count.
     */
    #[DataProvider('valuesWithNoFeature')]
    public function testAValueWithNoFeatureOfItsOwnTakesTheOneChosen(string $type, array $hotel): void
    {
        Registry::set('addons.travel_core.feature_id_' . $type, 20);
        $value = ['map_id' => 1, 'feature_type' => $type, 'display_name_en' => 'A value'];
        $this->repo->method('findByAlias')->willReturnOnConsecutiveCalls($value + ['cscart_feature_id' => null, 'cscart_variant_id' => 300], $value + ['cscart_feature_id' => 20, 'cscart_variant_id' => 7]);
        $this->repo->expects($this->once())->method('updateFeatureId')->with(1, 20);
        $this->repo->expects($this->once())->method('updateVariantId')->with(1, 7, 'auto');
        DbStub::$getField = self::listFeature(static fn (string $query, mixed ...$params): ?int => match (true) {
            str_contains($query, 'vd.variant = ?s') => 7,
            str_contains($query, 'variant_id = ?i AND feature_id = ?i') => $params === [7, 20] ? 7 : null,
            default => null,
        }, 'M');
        DbStub::$getFields = static fn (string $query): array => str_contains($query, '?:languages') ? ['en'] : [];
        $written = self::writtenTo();

        $this->assigner->assignAll(42, $hotel);
        $this->assigner->assignAll(43, $hotel);

        $this->assertSame([[42, 20, 7], [43, 20, 7]], $written->getArrayCopy());
    }

    /** @return array<string, array{0: string, 1: array<string, mixed>}> */
    public static function valuesWithNoFeature(): array
    {
        return [
            'a facility' => ['hotel_facility', ['facilities_json' => '[{"id":"5","name":"Pool"}]']],
            'a region' => ['region', ['region_name' => 'Burgas']],
        ];
    }

    /** Every meal plan goes to checkboxes; a list or a brand holds one, the first. */
    #[DataProvider('mealPlansByStyle')]
    public function testMealPlansFitTheFeaturesStyle(string $style, int $expected): void
    {
        Registry::set('addons.travel_core.feature_id_meals', 20);
        $this->repo->method('findByAlias')->willReturnCallback(static fn (string $source, string $type, string $code): array => ['map_id' => 1, 'feature_type' => 'board', 'cscart_feature_id' => 20, 'cscart_variant_id' => $code === 'BB' ? 7 : 8]);
        DbStub::$getField = self::listFeature(static fn (): ?int => null, $style);
        DbStub::$getFields = static fn (string $query): array => str_contains($query, '?:languages') ? ['en'] : [];
        $written = self::writtenTo();

        $this->assigner->assignAll(42, ['boards_json' => '["BB","HB"]']);

        $this->assertSame(array_slice([[42, 20, 7], [42, 20, 8]], 0, $expected), $written->getArrayCopy());
    }

    /** @return array<string, array{0: string, 1: int}> */
    public static function mealPlansByStyle(): array
    {
        return ['checkboxes' => ['M', 2], 'a list of one value' => ['S', 1], 'a brand' => ['E', 1]];
    }

    /** @return array<string, array{0: string, 1: int|null, 2: array<string, mixed>}> the detail's setting, the value's own feature, the hotel */
    public static function valuesKeptAsNotMapped(): array
    {
        return [
            'the stars' => ['property_rating', null, ['classification' => 4]],
            'the property type' => ['property_type', 20, ['property_type' => 'hotel']],
            'a meal plan' => ['meals', null, ['boards_json' => '["AI"]']],
            'a travel group' => ['travel_group', 20, ['is_adults_only' => 'Y']],
            'a facility' => ['hotel_facility', null, ['facilities_json' => '[{"id":"5","name":"Casino"}]']],
            'a region' => ['region', 20, ['region_name' => 'Burgas']],
            'a facility with a feature of its own' => ['hotel_facility', 20, ['facilities_json' => '[{"id":"5","name":"Casino"}]']],
        ];
    }

    /**
     * "Not mapped" and "Keep this variant" on the value's page: the hotels
     * do not get it, though the feature has a variant of its name.
     * @param array<string, mixed> $hotel
     */
    #[DataProvider('valuesKeptAsNotMapped')]
    public function testAValueKeptAsNotMappedStaysOff(string $setting, ?int $ownFeature, array $hotel): void
    {
        Registry::set('addons.travel_core.feature_id_' . $setting, 20);
        $this->repo->method('findByAlias')->willReturnCallback(static fn (string $source, string $type): array => ['map_id' => 1, 'feature_type' => $type, 'display_name_en' => 'A value', 'cscart_feature_id' => $ownFeature, 'cscart_variant_id' => null, 'variant_source' => 'manual']);
        $this->repo->expects($this->never())->method('updateFeatureId');
        $this->repo->expects($this->never())->method('updateVariantId');
        DbStub::$getField = self::listFeature(static fn (string $query): ?int => match (true) {
            str_contains($query, 'vd.variant = ?s') => 7,
            default => null,
        }, 'M');
        DbStub::$query = fn (string $query): int => $this->fail('nothing is written: ' . $query);

        $this->assigner->assignAll(42, $hotel);
    }

    /**
     * A new store with Sphinx alone: the feature the admin made has no value
     * yet, and nobody else's sync will make the first one.
     */
    public function testTheFirstFacilityOfAnEmptyFeatureIsMade(): void
    {
        Registry::set('addons.travel_core.feature_id_hotel_facility', 20);
        $this->repo->method('findByAlias')->willReturn(['map_id' => 1, 'feature_type' => 'hotel_facility', 'display_name_en' => 'Pool', 'display_name_ro' => 'Piscină', 'cscart_feature_id' => null]);
        $this->repo->expects($this->once())->method('updateFeatureId')->with(1, 20);
        $this->repo->expects($this->once())->method('updateVariantId')->with(1, 900, 'auto');
        DbStub::$getField = self::listFeature(static fn (): ?int => null, 'M');
        DbStub::$getFields = static fn (string $query): array => str_contains($query, '?:languages') ? ['ro'] : [];
        $made = [];
        $written = [];
        DbStub::$query = static function (string $query, mixed ...$params) use (&$made, &$written): int {
            if (str_contains($query, 'INSERT INTO ?:product_feature_variant_descriptions')) {
                $made[] = $params[2];
            } elseif (str_contains($query, 'INSERT INTO ?:product_features_values') && is_array($params[0])) {
                $written[] = [$params[0]['product_id'], $params[0]['feature_id'], $params[0]['variant_id']];
            }

            return 900;
        };
        DbStub::$logEvent = fn (string $type, string $action, array $data): bool => $this->fail('the hotel got it: ' . $data['message']);

        $this->assigner->assignAll(42, ['facilities_json' => '[{"id":"5","name":"Pool"}]']);

        $this->assertSame(['Piscină'], $made);
        $this->assertSame([[42, 20, 900]], $written);
    }

    /** The feature may have a variant of that name: the admin's, another supplier's, or the previous hotel's. */
    public function testAValueIsLinkedToTheVariantOfItsNameBeforeOneIsMade(): void
    {
        Registry::set('addons.travel_core.feature_id_region', 20);
        // The first hotel of a region registers it, and gets it in the same sync
        $this->repo->method('insertMapping')->willReturn(1);
        $kos = ['map_id' => 1, 'feature_type' => 'region', 'display_name_en' => 'Kos', 'cscart_feature_id' => 20, 'cscart_variant_id' => null];
        $this->repo->method('findByAlias')->willReturnOnConsecutiveCalls(null, $kos, ['cscart_variant_id' => 900] + $kos);
        $this->repo->expects($this->once())->method('updateVariantId')->with(1, 900, 'auto');
        $made = [];
        $written = [];
        DbStub::$query = static function (string $query, mixed ...$params) use (&$made, &$written): int {
            if (str_contains($query, 'INSERT INTO ?:product_feature_variant_descriptions')) {
                $made[] = $params[2];
            } elseif (str_contains($query, 'INSERT INTO ?:product_features_values') && is_array($params[0])) {
                $written[] = [$params[0]['product_id'], $params[0]['feature_id'], $params[0]['variant_id']];
            }

            return 900;
        };
        DbStub::$getField = self::listFeature(static function (string $query) use (&$made): ?int {
            return $made !== [] && (str_contains($query, 'variant = ?s') || str_contains($query, 'variant_id = ?i AND feature_id = ?i')) ? 900 : null;
        });
        DbStub::$getFields = static fn (string $query): array => str_contains($query, '?:languages') ? ['en'] : [];

        $this->assigner->assignAll(41, ['region_name' => 'Kos']);
        $this->assigner->assignAll(42, ['region_name' => 'Kos']);

        $this->assertSame(['Kos'], $made, 'one, for both');
        $this->assertSame([[41, 20, 900], [42, 20, 900]], $written);
    }

    /** @return \ArrayObject<int, array{0: mixed, 1: mixed, 2: mixed}> the product, the feature and the variant of each value written */
    private static function writtenTo(): \ArrayObject
    {
        $written = new \ArrayObject();
        DbStub::$query = static function (string $query, mixed ...$params) use ($written): int {
            if (str_contains($query, 'INSERT INTO ?:product_features_values') && is_array($params[0])) {
                $written->append([$params[0]['product_id'], $params[0]['feature_id'], $params[0]['variant_id']]);
            }

            return 1;
        };

        return $written;
    }

    /**
     * Every feature is of one style (a list of one value unless told); $field
     * answers the other questions.
     */
    private static function listFeature(callable $field, string $style = 'S'): \Closure
    {
        return static fn (string $query, mixed ...$params): mixed => str_contains($query, 'SELECT feature_type FROM ?:product_features')
            ? $style
            : $field($query, ...$params);
    }

    /**
     * @return array<string, mixed>
     */
    private function fullHotel(): array
    {
        return [
            'classification' => 4,
            'property_type' => 'hotel',
            'destination_name' => 'Sunny Beach',
            'facilities_json' => '[]',
            'boards_json' => '[]',
            'is_adults_only' => 'N',
        ];
    }
}
