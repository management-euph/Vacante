<?php

declare(strict_types=1);

namespace Tygh\Addons\Eurosite\Tests\Unit\Services;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Tygh\Addons\Eurosite\Repository\HotelRepository;
use Tygh\Addons\Eurosite\Services\HotelEntries;
use Tygh\Addons\Eurosite\Tests\Support\DbStub;

/**
 * One product per hotel: from the entry without CM; from the CM one only
 * when the other is missing or has no Immediate offer.
 */
#[CoversClass(HotelEntries::class)]
#[CoversClass(HotelRepository::class)]
final class HotelEntriesTest extends TestCase
{
    #[\Override]
    protected function setUp(): void
    {
        DbStub::reset();
    }

    #[\Override]
    protected function tearDown(): void
    {
        DbStub::reset();
    }

    /**
     * An entry of the rule, which is also the hotel row asked about.
     *
     * @return array{tourop_code: string, product_code: string, city_code: string, name: string, listed: bool, availability: string, has_product: bool}
     */
    private static function entry(string $name, string $availability, bool $hasProduct = false, bool $listed = true, string $city = 'ROMM', string $tourop = 'LA'): array
    {
        return [
            'tourop_code' => $tourop, 'product_code' => 'RO' . crc32($tourop . $city . $name), 'city_code' => $city, 'name' => $name,
            'listed' => $listed, 'availability' => $availability, 'has_product' => $hasProduct,
        ];
    }

    public function testTheEntryWithoutCmIsTheOneSold(): void
    {
        $condor = self::entry('CONDOR', 'IM');
        $cm = self::entry('CONDOR CM', 'IM');
        $entries = new HotelEntries([$condor, $cm]);

        self::assertSame('', $entries->skipReason($condor));
        self::assertSame('other_entry', $entries->skipReason($cm));
    }

    public function testTheCmEntryIsUsedWhenItIsTheOnlyOne(): void
    {
        $cm = self::entry('PARC CM', 'IM');

        self::assertSame('', (new HotelEntries([$cm, self::entry('CONDOR', 'IM')]))->skipReason($cm));
        self::assertSame('', (new HotelEntries([]))->skipReason($cm));
    }

    public function testTheCmEntryIsUsedWhenTheOtherHasNoImmediateOffer(): void
    {
        $cm = self::entry('MAMAIA RIVIERA CM', 'IM');

        foreach (['OR' => 'on request', 'ST' => 'stop sale', 'NONE' => 'no offer'] as $availability => $what) {
            self::assertSame('', (new HotelEntries([self::entry('MAMAIA RIVIERA', $availability), $cm]))->skipReason($cm), $what);
        }
        self::assertSame('', (new HotelEntries([self::entry('MAMAIA RIVIERA', 'IM', listed: false), $cm]))->skipReason($cm), 'no longer listed: not sold');
    }

    /** Not checked yet says nothing about its offers: a product made now could not be taken back. */
    public function testTheCmEntryWaitsForTheOtherToBeChecked(): void
    {
        $cm = self::entry('CONDOR CM', 'IM');

        self::assertSame('other_entry', (new HotelEntries([self::entry('CONDOR', ''), $cm]))->skipReason($cm));
    }

    /** Whichever entry is a product keeps the hotel, whatever the offers do later. */
    public function testAHotelThatIsAProductGetsNoSecondOne(): void
    {
        $condor = self::entry('CONDOR', 'IM');
        $cm = self::entry('CONDOR CM', 'IM');

        self::assertSame('other_entry_product', (new HotelEntries([$condor, ['has_product' => true] + $cm]))->skipReason($condor), 'made from the CM entry while it was the only one selling');
        self::assertSame('other_entry_product', (new HotelEntries([self::entry('CONDOR', 'NONE', true), $cm]))->skipReason($cm), 'the other sells nothing now');
        self::assertSame('other_entry_product', (new HotelEntries([self::entry('CONDOR', '', true, false), $cm]))->skipReason($cm), 'no longer listed, but its page is there');
    }

    /** A product imported for this entry, not linked to it yet: Add products gives it the link. */
    public function testAnEntryWithItsOwnProductGetsLinkedToIt(): void
    {
        $condor = self::entry('CONDOR', 'IM');
        $cm = self::entry('CONDOR CM', 'IM', true);

        self::assertSame('', (new HotelEntries([$condor, $cm]))->skipReason($cm), 'though the other entry sells');
        $both = new HotelEntries([['has_product' => true] + $condor, $cm]);
        self::assertSame(['', ''], [$both->skipReason($condor), $both->skipReason($cm)], 'both imported: both are there already');
    }

    public function testOnlyTheSameHotelCounts(): void
    {
        $cm = self::entry('BULEVARD CM', 'IM');
        $entries = new HotelEntries([
            self::entry('BULEVARD', 'IM', true, city: 'ROCNS'),
            self::entry('BULEVARD', 'IM', true, tourop: 'EU'),
            self::entry('BULEVARD PALACE', 'IM', true),
            $cm,
            self::entry('Bulevard Cm', 'IM', true),
        ]);

        self::assertSame('', $entries->skipReason($cm), 'another resort, operator or name; and two CM entries are not a pair');
    }

    // ── What the shop's database says ───────────────────────────────────

    /**
     * @param list<array<string, mixed>> $rows eurosite_hotels rows, with the linked product when it still exists
     * @param list<string> $productCodes the products with a Eurosite code
     *
     * @return list<string> the queries asked
     */
    private function store(array $rows, array $productCodes = []): \ArrayObject
    {
        $asked = new \ArrayObject();
        DbStub::$getArray = static function (string $query, mixed ...$params) use ($rows, $asked): array {
            $asked->append([$query, $params]);

            return $rows;
        };
        DbStub::$getFields = static function (string $query, mixed ...$params) use ($productCodes, $asked): array {
            $asked->append([$query, $params]);

            return $productCodes;
        };

        return $asked;
    }

    /** @return array<string, mixed> */
    private static function row(string $code, string $name, string $availability, ?string $liveProduct = null): array
    {
        return ['tourop_code' => 'LA', 'product_code' => $code, 'name' => $name, 'city_code' => 'ROMM', 'sync_status' => 'active', 'availability' => $availability, 'live_product_id' => $liveProduct];
    }

    public function testTheDestinationsEntriesAreReadOnce(): void
    {
        $condor = self::row('RO0142', 'CONDOR', 'IM');
        $cm = self::row('RO0513', 'CONDOR CM', 'IM');
        $asked = $this->store([$condor, $cm]);

        $entries = (new HotelRepository())->entriesFor([$cm, $condor, ['city_code' => 'ROEFN'] + $cm, ['city_code' => '']]);

        self::assertSame('other_entry', $entries->skipReason($cm));
        self::assertSame('', $entries->skipReason($condor));
        self::assertCount(2, $asked, 'one read of the products, one of the entries');
        self::assertSame(['EUS-%'], $asked[0][1]);
        self::assertStringContainsString('WHERE h.city_code IN (?a)', $asked[1][0]);
        self::assertStringNotContainsString("sync_status = 'active'", $asked[1][0], 'a product of an entry no longer listed counts too');
        self::assertSame([['ROMM', 'ROEFN']], $asked[1][1]);
    }

    public function testAProductCountsByItsLinkOrByItsCode(): void
    {
        $condor = self::row('RO0142', 'CONDOR', 'NONE');
        $cm = self::row('RO0513', 'CONDOR CM', 'IM');
        $repo = new HotelRepository();

        $this->store([$condor, $cm]);
        self::assertSame('', $repo->entriesFor([$cm])->skipReason($cm), 'no product: the CM entry is used');

        $this->store([['live_product_id' => '14'] + $condor, $cm]);
        self::assertSame('other_entry_product', $repo->entriesFor([$cm])->skipReason($cm), 'linked');

        $this->store([$condor, $cm], ['eus-la-ro0142']);
        self::assertSame('other_entry_product', $repo->entriesFor([$cm])->skipReason($cm), 'imported, not linked yet');

        $this->store([$condor, $cm], ['EUS-LA-RO0999', 'EUS-LA-RO0513']);
        self::assertSame('', $repo->entriesFor([$cm])->skipReason($cm), 'its own product is not the other entry\'s');
    }

    public function testNoDestinationAsksNothing(): void
    {
        $asked = $this->store([]);

        self::assertSame('', (new HotelRepository())->entriesFor([])->skipReason(self::row('RO0513', 'CONDOR CM', 'IM')));
        self::assertCount(0, $asked);
    }

    /** The dashboard's "Immediate, no product yet": what Add products would still take. */
    public function testTheDashboardCountsOnlyWhatCanBecomeAProduct(): void
    {
        $this->store([
            self::row('RO0142', 'CONDOR', 'IM'),
            self::row('RO0513', 'CONDOR CM', 'IM'),
            self::row('RO0363', 'PARC CM', 'IM'),
        ]);

        self::assertSame(2, (new HotelRepository())->countImmediateWithoutProduct(), 'Condor and Parc; not Condor again');
    }
}
