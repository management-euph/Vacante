<?php

declare(strict_types=1);

namespace Tygh\Addons\NovotonHolidays\Tests\Unit\Services\Categories;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\NovotonHolidays\Services\Categories\HotelCategoryResolver;
use Tygh\Addons\NovotonHolidays\Tests\Support\CategoryMemoryTable;
use Tygh\Addons\NovotonHolidays\Tests\Support\CategoryTreeFake;

/**
 * Every hotel goes to {root} › {country} › {resort}: the root chosen by
 * hand, the levels below it created on demand and remembered by ID, so they
 * can be renamed or moved inside the root (docs/novoton-category-mapping-plan.md).
 * The store: Catalog #12 › Hotel #500 (the root chosen), and Oferte
 * speciale #300 elsewhere.
 */
final class HotelCategoryResolverTest extends TestCase
{
    private const int ROOT = 500;

    private CategoryTreeFake $tree;

    private CategoryMemoryTable $memory;

    protected function setUp(): void
    {
        $this->tree = new CategoryTreeFake(['ro', 'en']);
        $this->tree->add(12, 0, ['ro' => 'Catalog', 'en' => 'Catalog']);
        $this->tree->add(self::ROOT, 12, ['ro' => 'Hotel', 'en' => 'Hotel']);
        $this->tree->add(300, 0, ['ro' => 'Oferte speciale', 'en' => 'Special offers']);
        $this->memory = new CategoryMemoryTable();
    }

    /** One product run: a resolver of its own, on the same store. */
    private function newRun(int $root = self::ROOT, bool $countryNamesPerLanguage = true): HotelCategoryResolver
    {
        return new HotelCategoryResolver($root, $countryNamesPerLanguage, $this->tree, $this->memory);
    }

    public function testWithNoRootChosenNoHotelGetsACategory(): void
    {
        $run = $this->newRun(0);

        self::assertSame(HotelCategoryResolver::ROOT_NOT_CHOSEN, $run->rootProblem());
        self::assertSame(0, $run->categoryFor('BULGARIA', 'SUNNY BEACH'));
        self::assertSame([], $this->tree->created);
        self::assertSame([], $this->memory->rows);
        self::assertStringStartsWith('WARNING: No root category for hotels is chosen', $run->summaryLine());
    }

    public function testADeletedRootCountsAsNoRoot(): void
    {
        $this->tree->delete(self::ROOT);
        $run = $this->newRun();

        self::assertSame(HotelCategoryResolver::ROOT_MISSING, $run->rootProblem());
        self::assertSame(0, $run->categoryFor('BULGARIA', 'SUNNY BEACH'));
        self::assertSame([], $this->tree->created);
        self::assertStringContainsString('(#500) no longer exists', $run->summaryLine());
    }

    public function testTheFirstHotelCreatesItsCountryAndResortBelowTheRoot(): void
    {
        $run = $this->newRun();
        self::assertSame(HotelCategoryResolver::ROOT_OK, $run->rootProblem());
        self::assertStringContainsString('root category #500 › {country} › {resort}', $run->summaryLine());

        $resort = $run->categoryFor('BULGARIA', 'SUNNY BEACH');
        $country = $this->tree->parentOf($resort);

        self::assertSame([$country, $resort], $this->tree->created);
        self::assertSame(self::ROOT, $this->tree->parentOf($country));
        self::assertSame(['ro' => 'Bulgaria', 'en' => 'Bulgaria'], $this->tree->namesOf($country));
        self::assertSame(['ro' => 'Sunny Beach', 'en' => 'Sunny Beach'], $this->tree->namesOf($resort));
        self::assertSame(["BULGARIA\n" => $country, "BULGARIA\nSUNNY BEACH" => $resort], $this->memory->rows);
    }

    public function testCountriesAreNamedInEachLanguageUnlessTurnedOff(): void
    {
        $greece = $this->tree->parentOf($this->newRun()->categoryFor('GREECE', 'CRETE'));
        self::assertSame(['ro' => 'Grecia', 'en' => 'Greece'], $this->tree->namesOf($greece));

        $turkey = $this->tree->parentOf($this->newRun(self::ROOT, false)->categoryFor('TURKEY', 'ANTALYA'));
        self::assertSame(['ro' => 'Turkey', 'en' => 'Turkey'], $this->tree->namesOf($turkey));
    }

    public function testLaterHotelsAndLaterRunsReuseTheCategories(): void
    {
        $first = $this->newRun()->categoryFor('BULGARIA', 'SUNNY BEACH');
        $run = $this->newRun();

        self::assertSame($first, $run->categoryFor('BULGARIA', 'SUNNY BEACH'));
        self::assertSame($first, $run->categoryFor('bulgaria', ' Sunny Beach '));
        self::assertCount(2, $this->tree->created);

        $albena = $run->categoryFor('BULGARIA', 'ALBENA');
        self::assertCount(3, $this->tree->created, 'only the new resort is created');
        self::assertSame($this->tree->parentOf($first), $this->tree->parentOf($albena));
    }

    public function testSpellingsOfOneResortShareOneCategory(): void
    {
        $run = $this->newRun();
        $resort = $run->categoryFor('BULGARIA', 'ST.CONSTANTINE & ELENA');

        self::assertSame($resort, $run->categoryFor('BULGARIA', 'ST. CONSTANTINE AND ELENA'));
        self::assertSame($resort, $this->newRun()->categoryFor('BULGARIA', 'ST CONSTANTINE AND ELENA'));
        self::assertSame(['ro' => 'St. Constantine & Elena', 'en' => 'St. Constantine & Elena'], $this->tree->namesOf($resort));
        self::assertSame(
            HotelCategoryResolver::key('St. Constantine & Elena'),
            HotelCategoryResolver::key('ST.CONSTANTINE AND ELENA'),
        );
    }

    public function testARenamedCategoryStaysInUse(): void
    {
        $resort = $this->newRun()->categoryFor('BULGARIA', 'SUNNY BEACH');
        $this->tree->rename($resort, 'ro', 'Slănchev Briag');
        $this->tree->rename($resort, 'en', 'Slanchev Bryag');
        $this->tree->rename($this->tree->parentOf($resort), 'en', 'Bulgaria (all resorts)');

        self::assertSame($resort, $this->newRun()->categoryFor('BULGARIA', 'SUNNY BEACH'));
        self::assertCount(2, $this->tree->created);
    }

    public function testACategoryMovedInsideTheRootStaysInUse(): void
    {
        $resort = $this->newRun()->categoryFor('BULGARIA', 'SUNNY BEACH');
        $this->tree->add(600, self::ROOT, ['ro' => 'Litoral', 'en' => 'Seaside']);
        $this->tree->move($resort, 600);

        self::assertSame($resort, $this->newRun()->categoryFor('BULGARIA', 'SUNNY BEACH'));
        self::assertCount(2, $this->tree->created);
    }

    public function testADeletedCategoryIsCreatedAgainInsideTheRoot(): void
    {
        $old = $this->newRun()->categoryFor('BULGARIA', 'SUNNY BEACH');
        $country = $this->tree->parentOf($old);
        $this->tree->delete($old);

        $new = $this->newRun()->categoryFor('BULGARIA', 'SUNNY BEACH');

        self::assertNotSame($old, $new);
        self::assertSame($country, $this->tree->parentOf($new));
        self::assertSame($new, $this->memory->find('BULGARIA', 'SUNNY BEACH'));
    }

    public function testACategoryMovedOutOfTheRootIsCreatedAgainInsideIt(): void
    {
        $oldResort = $this->newRun()->categoryFor('BULGARIA', 'SUNNY BEACH');
        $oldCountry = $this->tree->parentOf($oldResort);
        $this->tree->move($oldCountry, 300);

        $newResort = $this->newRun()->categoryFor('BULGARIA', 'SUNNY BEACH');
        $newCountry = $this->tree->parentOf($newResort);

        self::assertNotSame($oldCountry, $newCountry);
        self::assertSame(self::ROOT, $this->tree->parentOf($newCountry));
        self::assertSame(300, $this->tree->parentOf($oldCountry), 'the moved one is left where it was put');
        self::assertSame($oldCountry, $this->tree->parentOf($oldResort));
    }

    public function testCategoriesMadeByHandBelowTheRootAreUsedNotDuplicated(): void
    {
        // Named in Romanian only, in both languages, and in another case.
        $this->tree->add(501, self::ROOT, ['ro' => 'Grecia', 'en' => 'Grecia']);
        $this->tree->add(502, 501, ['ro' => 'CRETA', 'en' => 'crete']);

        self::assertSame(502, $this->newRun()->categoryFor('GREECE', 'CRETE'));
        self::assertSame([], $this->tree->created);
        self::assertSame(["GREECE\n" => 501, "GREECE\nCRETE" => 502], $this->memory->rows);
    }

    public function testAHotelWithNoResortGoesToItsCountry(): void
    {
        $run = $this->newRun();
        $country = $run->categoryFor('ALBANIA', '');

        self::assertSame(self::ROOT, $this->tree->parentOf($country));
        self::assertSame($country, $run->categoryFor('ALBANIA', null));
        self::assertSame($country, $this->tree->parentOf($run->categoryFor('ALBANIA', 'DURRES')));
    }

    public function testACategoryTheStoreRefusesIsNotRememberedAndTheNextRunTriesAgain(): void
    {
        $this->tree->refuseCreate = true;
        $run = $this->newRun();

        self::assertSame(0, $run->categoryFor('BULGARIA', 'SUNNY BEACH'));
        self::assertSame(0, $run->categoryFor('BULGARIA', 'ALBENA'));
        self::assertSame([], $this->memory->rows);

        $this->tree->refuseCreate = false;
        self::assertGreaterThan(0, $this->newRun()->categoryFor('BULGARIA', 'SUNNY BEACH'));
    }

    public function testAnotherRootGetsItsOwnLevelsAndTheOldOnesAreFoundAgainByName(): void
    {
        $underHotel = $this->newRun()->categoryFor('BULGARIA', 'SUNNY BEACH');

        $underOffers = $this->newRun(300)->categoryFor('BULGARIA', 'SUNNY BEACH');
        self::assertNotSame($underHotel, $underOffers);
        self::assertSame(300, $this->tree->parentOf($this->tree->parentOf($underOffers)));

        self::assertSame($underHotel, $this->newRun()->categoryFor('BULGARIA', 'SUNNY BEACH'), 'back under Hotel: found by name, not duplicated');
        self::assertCount(4, $this->tree->created);
    }

    public function testTheRootItselfIsNeverUsedAsALevelBelowIt(): void
    {
        // The country category of a previous setup was chosen as the root.
        $this->memory->remember('BULGARIA', '', self::ROOT);

        $resort = $this->newRun()->categoryFor('BULGARIA', 'SUNNY BEACH');

        self::assertSame(self::ROOT, $this->tree->parentOf($this->tree->parentOf($resort)));
    }
}
