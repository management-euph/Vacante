<?php

declare(strict_types=1);

namespace Tygh\Addons\NovotonHolidays\Tests\Unit\Services\Categories;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\NovotonHolidays\Services\Categories\HotelCategoryResolver;
use Tygh\Addons\NovotonHolidays\Tests\Support\CategoryMemoryTable;
use Tygh\Addons\NovotonHolidays\Tests\Support\CategoryTreeFake;

/**
 * The Categories page and "Test a hotel" ask where a hotel would go
 * (preview()): the same steps as categoryFor(), creating and remembering
 * nothing. The store: Catalog #12 › Hotel #500 (the root), and Oferte
 * speciale #300 elsewhere.
 */
final class HotelCategoryPreviewTest extends TestCase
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

    private function newRun(int $root = self::ROOT): HotelCategoryResolver
    {
        return new HotelCategoryResolver($root, true, $this->tree, $this->memory);
    }

    /**
     * @param list<array{level: string, key: string, names: array<string, string>, category_id: int, state: string, lost: string, lost_id: int}> $levels
     *
     * @return list<string> "state #id" per level, with "lost #id" when one was
     */
    private static function brief(array $levels): array
    {
        return array_map(
            static fn (array $l): string => $l['state'] . ' #' . $l['category_id'] . ($l['lost'] !== '' ? " ({$l['lost']} #{$l['lost_id']})" : ''),
            $levels,
        );
    }

    /**
     * What the next hotel does, after preview() said what it would do: the
     * levels found are used as they are, the new ones are created.
     */
    private function assertPreviewIsWhatHappens(string $country, ?string $resort): void
    {
        $before = $this->memory->rows;
        $levels = $this->newRun()->preview($country, $resort);
        self::assertSame($before, $this->memory->rows, 'preview remembers nothing');
        self::assertSame([], $this->tree->created, 'preview creates nothing');

        $categoryId = $this->newRun()->categoryFor($country, $resort);

        $expected = [];
        $created = $this->tree->created;
        foreach ($levels as $level) {
            $expected[] = $level['state'] === HotelCategoryResolver::LEVEL_NEW ? array_shift($created) : $level['category_id'];
        }
        self::assertSame([], $created, 'only the new levels were created');
        self::assertSame(end($expected), $categoryId);
        $parents = [];
        foreach ($expected as $id) {
            $parents[] = $this->tree->parentOf((int) $id);
        }
        self::assertSame(self::ROOT, $parents[0], 'the country is right below the root');
    }

    public function testWithNoRootThereIsNothingToShow(): void
    {
        self::assertSame([], $this->newRun(0)->preview('BULGARIA', 'SUNNY BEACH'));

        $this->tree->delete(self::ROOT);
        self::assertSame([], $this->newRun()->preview('BULGARIA', 'SUNNY BEACH'));
    }

    public function testAnEmptyRootShowsBothLevelsAsNewWithTheirNames(): void
    {
        $levels = $this->newRun()->preview('GREECE', 'CRETE');

        self::assertSame(['new #0', 'new #0'], self::brief($levels));
        self::assertSame(['country', 'resort'], array_column($levels, 'level'));
        self::assertSame(['ro' => 'Grecia', 'en' => 'Greece'], $levels[0]['names']);
        self::assertSame(['ro' => 'Crete', 'en' => 'Crete'], $levels[1]['names']);
        self::assertSame(['', 'CRETE'], array_column($levels, 'key'));
        $this->assertPreviewIsWhatHappens('GREECE', 'CRETE');
    }

    public function testRememberedLevelsAreShownWithTheirIds(): void
    {
        $resort = $this->newRun()->categoryFor('BULGARIA', 'SUNNY BEACH');
        $country = $this->tree->parentOf($resort);

        self::assertSame(["remembered #{$country}", "remembered #{$resort}"], self::brief($this->newRun()->preview('BULGARIA', 'SUNNY BEACH')));
        self::assertSame(["remembered #{$country}", 'new #0'], self::brief($this->newRun()->preview('BULGARIA', 'ALBENA')));
        self::assertSame(["remembered #{$country}"], self::brief($this->newRun()->preview('BULGARIA', '')));
        $this->assertPreviewIsWhatHappensAfterReset('BULGARIA', 'ALBENA');
    }

    public function testCategoriesMadeByHandAreFoundByName(): void
    {
        $this->tree->add(501, self::ROOT, ['ro' => 'Grecia', 'en' => 'Grecia']);
        $this->tree->add(502, 501, ['ro' => 'CRETA', 'en' => 'crete']);

        self::assertSame(['found #501', 'found #502'], self::brief($this->newRun()->preview('GREECE', 'CRETE')));
        self::assertSame(['found #501', 'new #0'], self::brief($this->newRun()->preview('GREECE', 'RHODES')));
        $this->assertPreviewIsWhatHappens('GREECE', 'RHODES');
    }

    public function testADeletedCategoryIsShownAsLostAndNew(): void
    {
        $resort = $this->newRun()->categoryFor('BULGARIA', 'SUNNY BEACH');
        $country = $this->tree->parentOf($resort);
        $this->tree->delete($resort);

        self::assertSame(["remembered #{$country}", "new #0 (deleted #{$resort})"], self::brief($this->newRun()->preview('BULGARIA', 'SUNNY BEACH')));
        $this->assertPreviewIsWhatHappensAfterReset('BULGARIA', 'SUNNY BEACH');
    }

    public function testACategoryMovedOutOfTheRootIsShownAsLost(): void
    {
        $resort = $this->newRun()->categoryFor('BULGARIA', 'SUNNY BEACH');
        $country = $this->tree->parentOf($resort);
        $this->tree->move($country, 300);

        self::assertSame(
            ["new #0 (moved_out #{$country})", "new #0 (moved_out #{$resort})"],
            self::brief($this->newRun()->preview('BULGARIA', 'SUNNY BEACH')),
            'a new country is made, so the resort below it is new too',
        );
        $this->assertPreviewIsWhatHappensAfterReset('BULGARIA', 'SUNNY BEACH');
    }

    public function testAResortMovedAnywhereInsideTheRootStaysInUseEvenIfItsCountryGoes(): void
    {
        $resort = $this->newRun()->categoryFor('BULGARIA', 'SUNNY BEACH');
        $country = $this->tree->parentOf($resort);
        $this->tree->move($resort, self::ROOT);
        $this->tree->delete($country);

        self::assertSame(["new #0 (deleted #{$country})", "remembered #{$resort}"], self::brief($this->newRun()->preview('BULGARIA', 'SUNNY BEACH')));
        $this->assertPreviewIsWhatHappensAfterReset('BULGARIA', 'SUNNY BEACH');
    }

    public function testSpellingsOfOneResortPreviewTheSameCategory(): void
    {
        $resort = $this->newRun()->categoryFor('BULGARIA', 'ST.CONSTANTINE & ELENA');
        $run = $this->newRun();

        self::assertSame($resort, $run->preview('BULGARIA', 'ST. CONSTANTINE AND ELENA')[1]['category_id'] ?? null);
        self::assertSame($run->preview('BULGARIA', 'ST.CONSTANTINE & ELENA')[1]['key'] ?? null, $run->preview('BULGARIA', 'ST CONSTANTINE AND ELENA')[1]['key'] ?? null);
    }

    public function testACountryIsLookedAtOncePerResolver(): void
    {
        $run = $this->newRun();
        self::assertSame('new', $run->preview('TURKEY', 'SIDE')[0]['state'] ?? null);

        $this->tree->add(777, self::ROOT, ['ro' => 'Turcia', 'en' => 'Turkey']);

        self::assertSame('new', $run->preview('TURKEY', 'KEMER')[0]['state'] ?? null, 'the page builds from one look at the store');
        self::assertSame('found', $this->newRun()->preview('TURKEY', 'KEMER')[0]['state'] ?? null);
    }

    /** As assertPreviewIsWhatHappens(), for a store that already had a run. */
    private function assertPreviewIsWhatHappensAfterReset(string $country, ?string $resort): void
    {
        $this->tree->created = [];
        $this->assertPreviewIsWhatHappens($country, $resort);
    }
}
