<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\Services;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\TravelCore\Dto\Circuit\CircuitFeatureFacts;
use Tygh\Addons\TravelCore\Services\CircuitFeatureAssigner;
use Tygh\Addons\TravelCore\Services\CircuitFeatureConfig;
use Tygh\Addons\TravelCore\Tests\Support\DbStub;

/**
 * A mapped circuit detail is never silently skipped: assign() says, for
 * each one, that it was written or why not (no data, no departure, a
 * style that cannot hold values), and makes no stray values on a feature
 * that cannot hold them.
 */
final class CircuitFeatureAssignerReportTest extends TestCase
{
    /** @var list<string> */
    private array $queries = [];

    /** @var list<list<mixed>> */
    private array $params = [];

    protected function setUp(): void
    {
        DbStub::reset();
        $this->queries = [];
        $this->params = [];
        // feature 10: multiple checkboxes, 11: single checkbox (yes/no), 12: text, 13: number, 14: list (one value), 15: number list
        $types = [10 => 'M', 11 => 'C', 12 => 'T', 13 => 'O', 14 => 'S', 15 => 'N'];
        DbStub::$getField = static function (string $q, ...$p) use ($types): mixed {
            return str_contains($q, 'feature_type FROM') ? ($types[(int) ($p[0] ?? 0)] ?? '') : null;
        };
        // the values of feature 10, the ones that can be chosen
        DbStub::$getFields = static fn (string $q, mixed ...$p): array => $q === 'SELECT variant_id FROM ?:product_feature_variants WHERE feature_id = ?i' && ($p[0] ?? 0) === 10 ? ['501', '605'] : [];
        DbStub::$query = function (string $q, ...$p): int {
            $this->queries[] = $q;
            $this->params[] = $p;

            return str_contains($q, 'INSERT INTO ?:product_feature_variants') ? 99 : 1;
        };
    }

    protected function tearDown(): void
    {
        DbStub::reset();
    }

    /**
     * @param array<string, int> $features field => feature_id
     * @param array<string, array<array-key, int>> $values
     *
     * @return array{features: array<string, int>, values: array{transport: array<string, int>, month: array<int, int>}}
     */
    private static function config(array $features, array $values = []): array
    {
        return CircuitFeatureConfig::normalize(['features' => $features, 'values' => $values]);
    }

    private function createdVariants(): int
    {
        return count(array_filter($this->queries, static fn (string $q): bool => str_contains($q, 'INSERT INTO ?:product_feature_variants')));
    }

    public function testAFactWithNoFeatureChosenIsNotReported(): void
    {
        $assigner = new CircuitFeatureAssigner(self::config(['countries' => 10]));

        $assigner->assign(5, new CircuitFeatureFacts(transport: 'flight', nights: 7, countries: ['Malta']));

        self::assertSame(['countries' => CircuitFeatureAssigner::REPORT_WRITTEN], $assigner->report());
    }

    public function testMappedFactsWithNothingStoredSayNoData(): void
    {
        $assigner = new CircuitFeatureAssigner(self::config(['countries' => 10, 'departure_city' => 10, 'tags' => 10, 'included' => 10, 'duration' => 10, 'transport' => 10]));

        $written = $assigner->assign(5, new CircuitFeatureFacts());

        self::assertSame(0, $written);
        foreach (['countries', 'departure_city', 'tags', 'included', 'duration', 'transport'] as $field) {
            self::assertSame(CircuitFeatureAssigner::REPORT_NO_DATA, $assigner->report()[$field], $field);
        }
        self::assertSame(0, $this->createdVariants());
    }

    /** @return list<int> the values the product was given, each once */
    private function given(): array
    {
        $ids = [];
        foreach ($this->params as $p) {
            if (is_array($p[0] ?? null) && ($p[0]['variant_id'] ?? 0) > 0) {
                $ids[] = (int) $p[0]['variant_id'];
            }
        }

        return array_values(array_unique($ids));
    }

    /** @param array<string, int> $values the names of feature 10's values => variant_id */
    private static function named(array $values): void
    {
        DbStub::$getArray = static function (string $q) use ($values): array {
            $rows = [];
            foreach (str_contains($q, 'product_feature_variant_descriptions') ? $values : [] as $name => $id) {
                $rows[] = ['variant_id' => (string) $id, 'variant' => $name];
            }

            return $rows;
        };
    }

    public function testAValueTheFeatureHasIsFoundByItsNameInEitherLanguage(): void
    {
        self::named(['avion' => 511, 'Mai' => 512, 'June' => 513]);
        $assigner = new CircuitFeatureAssigner(self::config(['transport' => 10, 'month' => 10]));

        self::assertSame(2, $assigner->assign(5, new CircuitFeatureFacts(transport: 'flight', months: [6, 5])));
        self::assertSame([511, 512, 513], $this->given());
        self::assertSame(0, $this->createdVariants(), 'nothing is added beside them');
    }

    public function testAMissingTransportOrMonthIsAddedOnceInBothLanguages(): void
    {
        DbStub::$getFields = static fn (): array => ['en', 'ro'];
        $assigner = new CircuitFeatureAssigner(self::config(['transport' => 10, 'month' => 10]));

        $assigner->assign(5, new CircuitFeatureFacts(transport: 'bus', months: [1]));
        $assigner->assign(6, new CircuitFeatureFacts(transport: 'bus', months: [1]));

        self::assertSame([['en', 'Coach'], ['ro', 'Autocar'], ['en', 'January'], ['ro', 'Ianuarie']], $this->variantNamesMade(), 'the second circuit uses the values made for the first');
    }

    public function testAOneValueListGetsTheFirstMonthAndMakesNoOther(): void
    {
        DbStub::$getFields = static fn (): array => ['en'];
        (new CircuitFeatureAssigner(self::config(['month' => 14])))->assign(5, new CircuitFeatureFacts(months: [9, 5]));

        self::assertSame([['en', 'May']], $this->variantNamesMade());
    }

    public function testATransportWithNoNameMakesNoValue(): void
    {
        $assigner = new CircuitFeatureAssigner(self::config(['transport' => 10]));

        self::assertSame(0, $assigner->assign(5, new CircuitFeatureFacts(transport: 'ferry')));
        self::assertSame(['transport' => CircuitFeatureAssigner::REPORT_UNKNOWN], $assigner->report());
        self::assertSame([], $this->queries);
    }

    public function testTheValuesTheAdminChoseAreWritten(): void
    {
        $assigner = new CircuitFeatureAssigner(self::config(['transport' => 10, 'month' => 10], ['transport' => ['flight' => 501], 'month' => [5 => 605]]));

        $written = $assigner->assign(5, new CircuitFeatureFacts(transport: 'flight', months: [5]));

        self::assertSame(2, $written);
        self::assertSame(CircuitFeatureAssigner::REPORT_WRITTEN, $assigner->report()['transport']);
        self::assertSame(CircuitFeatureAssigner::REPORT_WRITTEN, $assigner->report()['month']);
    }

    /** The feature was changed: 301 and 401 are values of the one it had before. */
    public function testAValueChosenWhileTheFactHadAnotherFeatureIsNotWritten(): void
    {
        self::named(['Flight' => 511, 'May' => 512]);
        $assigner = new CircuitFeatureAssigner(self::config(['transport' => 10, 'month' => 10], ['transport' => ['flight' => 301], 'month' => [5 => 401, 6 => 605]]));

        self::assertSame(2, $assigner->assign(5, new CircuitFeatureFacts(transport: 'flight', months: [5, 6])));
        self::assertSame([511, 512, 605], $this->given(), 'the new feature\'s own, by name; June as chosen');
    }

    public function testNoDepartureOnSaleClearsTheMonths(): void
    {
        $assigner = new CircuitFeatureAssigner(self::config(['month' => 10], ['month' => [5 => 605]]));

        self::assertSame(0, $assigner->assign(5, new CircuitFeatureFacts()));
        self::assertSame(['month' => CircuitFeatureAssigner::REPORT_NO_MONTHS], $assigner->report());
        self::assertSame(['DELETE FROM ?:product_features_values WHERE feature_id = ?i AND product_id = ?i'], $this->queries);
    }

    public function testAFeatureStyleThatCannotHoldValuesMakesNoStrayValues(): void
    {
        $assigner = new CircuitFeatureAssigner(self::config(['countries' => 11, 'included' => 11], ['transport' => []]));

        $written = $assigner->assign(5, new CircuitFeatureFacts(countries: ['Malta'], included: ['Zbor']));

        self::assertSame(0, $written);
        self::assertSame(CircuitFeatureAssigner::REPORT_STYLE, $assigner->report()['countries']);
        self::assertSame(CircuitFeatureAssigner::REPORT_STYLE, $assigner->report()['included']);
        self::assertSame(0, $this->createdVariants(), 'no value is made on a single checkbox');
    }

    /** Transport, the numbers and the months too, before anything is read or made. */
    public function testTheStyleIsCheckedFirstForEveryFact(): void
    {
        $assigner = new CircuitFeatureAssigner(self::config(['transport' => 13, 'duration' => 11, 'stars' => 11, 'month' => 12, 'tags' => 15], ['transport' => ['flight' => 501], 'month' => [5 => 605]]));

        self::assertSame(0, $assigner->assign(5, new CircuitFeatureFacts(transport: 'flight', nights: 7, months: [5], tags: ['City break'])));
        self::assertSame(array_fill_keys(['transport', 'duration', 'month', 'tags', 'stars'], CircuitFeatureAssigner::REPORT_STYLE), $assigner->report(), 'the stars too, though the circuit has none');
        self::assertSame([], $this->queries);

        self::assertSame(['duration', 'difficulty', 'group_size', 'stars'], array_values(array_filter(CircuitFeatureConfig::FIELDS, static fn (string $field): bool => CircuitFeatureAssigner::need($field) === 'number')));
        self::assertSame('list', CircuitFeatureAssigner::need('transport'));
    }

    public function testAnOpenListWritesAndIsReportedWritten(): void
    {
        $assigner = new CircuitFeatureAssigner(self::config(['countries' => 10]));

        $written = $assigner->assign(5, new CircuitFeatureFacts(countries: ['Malta']));

        self::assertSame(1, $written);
        self::assertSame(CircuitFeatureAssigner::REPORT_WRITTEN, $assigner->report()['countries']);
        self::assertSame(1, $this->createdVariants(), 'the missing value Malta is made');
    }

    /**
     * The names given to the values made, in order: [en, ro] per value.
     *
     * @return list<list<mixed>>
     */
    private function variantNamesMade(): array
    {
        $names = [];
        foreach ($this->queries as $i => $q) {
            if (str_contains($q, 'INSERT INTO ?:product_feature_variant_descriptions')) {
                $names[] = [$this->params[$i][1], $this->params[$i][2]];
            }
        }

        return $names;
    }

    public function testDifficultyGroupAndStarsWithNothingStoredSayNoData(): void
    {
        $assigner = new CircuitFeatureAssigner(self::config(['difficulty' => 10, 'group_size' => 13, 'stars' => 10]));

        self::assertSame(0, $assigner->assign(5, new CircuitFeatureFacts(difficulty: 7, stars: [0, 6])));
        self::assertSame(
            ['difficulty' => CircuitFeatureAssigner::REPORT_NO_DATA, 'group_size' => CircuitFeatureAssigner::REPORT_NO_DATA, 'stars' => CircuitFeatureAssigner::REPORT_NO_DATA],
            $assigner->report(),
            'a level or stars outside 1–5 are not data',
        );
    }

    public function testEveryStarOfTheRouteBecomesACheckboxValue(): void
    {
        DbStub::$getFields = static fn (): array => ['en', 'ro'];
        $assigner = new CircuitFeatureAssigner(self::config(['stars' => 10, 'difficulty' => 14]));

        $written = $assigner->assign(5, new CircuitFeatureFacts(difficulty: 3, stars: [4, 3, 4]));

        self::assertSame(2, $written);
        self::assertSame(['difficulty' => CircuitFeatureAssigner::REPORT_WRITTEN, 'stars' => CircuitFeatureAssigner::REPORT_WRITTEN], $assigner->report());
        self::assertSame(
            [['en', '3 – Moderate'], ['ro', '3 – Moderat'], ['en', '3 stars'], ['ro', '3 stele'], ['en', '4 stars'], ['ro', '4 stele']],
            $this->variantNamesMade(),
            'the missing values are made, lowest first, in both languages',
        );
    }

    public function testANumberFeatureGetsTheGroupSize(): void
    {
        DbStub::$getFields = static fn (): array => ['en'];
        $assigner = new CircuitFeatureAssigner(self::config(['group_size' => 13]));

        self::assertSame(1, $assigner->assign(5, new CircuitFeatureFacts(groupSize: 24)));

        $insert = array_search('INSERT INTO ?:product_features_values ?e', $this->queries, true);
        self::assertIsInt($insert);
        self::assertSame(['feature_id' => 13, 'product_id' => 5, 'variant_id' => 0, 'lang_code' => 'en', 'value' => '', 'value_int' => 24], $this->params[$insert][0]);
        self::assertSame(0, $this->createdVariants());
    }
}
