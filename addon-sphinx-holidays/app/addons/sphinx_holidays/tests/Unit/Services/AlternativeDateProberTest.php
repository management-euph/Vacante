<?php
declare(strict_types=1);

namespace Tygh\Addons\SphinxHolidays\Tests\Unit\Services;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\SphinxHolidays\Repository\LiveHotelPriceRepository;
use Tygh\Addons\SphinxHolidays\Services\AlternativeDateProber;
use Tygh\Addons\SphinxHolidays\Services\LiveHotelPrices;
use Tygh\Addons\SphinxHolidays\Services\SavedHotelOffers;
use Tygh\Addons\SphinxHolidays\Services\StayFromPrice;

final class AlternativeDateProberTest extends TestCase
{
    public function testCandidateWindowsShiftAroundTheRequestedDate(): void
    {
        $windows = AlternativeDateProber::candidateWindows('2026-07-14', 7, '2026-07-01');

        self::assertSame(
            [
                ['check_in' => '2026-07-07', 'check_out' => '2026-07-14'],
                ['check_in' => '2026-07-11', 'check_out' => '2026-07-18'],
                ['check_in' => '2026-07-17', 'check_out' => '2026-07-24'],
                ['check_in' => '2026-07-21', 'check_out' => '2026-07-28'],
                ['check_in' => '2026-07-28', 'check_out' => '2026-08-04'],
            ],
            $windows,
        );
    }

    public function testCandidateWindowsSkipPastCheckIns(): void
    {
        // Requested check-in only 2 days out: the -7 and -3 shifts land in the
        // past and must be skipped.
        $windows = AlternativeDateProber::candidateWindows('2026-07-03', 7, '2026-07-01');

        self::assertSame(
            ['2026-07-06', '2026-07-10', '2026-07-17'],
            array_column($windows, 'check_in'),
        );
    }

    public function testCandidateWindowsRejectInvalidInput(): void
    {
        self::assertSame([], AlternativeDateProber::candidateWindows('not-a-date', 7));
        self::assertSame([], AlternativeDateProber::candidateWindows('2026-07-14', 0));
    }

    public function testProbeAsksForTheSearchedRoomAndStopsAtThreeDates(): void
    {
        $asked = [];
        $saved = $this->createStub(SavedHotelOffers::class);
        $saved->method('forStay')->willReturnCallback(static function (array $where, string $checkIn, int $nights, array $room) use (&$asked): array {
            $asked[] = [$where, $checkIn, $nights, $room];

            // No saved offer on the second date.
            return ['outdated' => 0, 'offers' => $checkIn === '2026-07-11' ? [] : [
                61992 => ['price' => 900.0 + count($asked), 'currency' => 'RON', 'updated_at' => '2026-06-30 10:00:00'],
            ]];
        });
        $room = ['adults' => 2, 'children_ages' => [8]];

        // Pinned clock: without it the -7/-3 windows silently drop off as the
        // real date approaches 2026-07-14 (this test failed in CI on
        // 2026-07-11 with 2 alternatives instead of 3).
        $alternatives = (new AlternativeDateProber(self::prices($saved)))->probe('61992', '2026-07-14', 7, [$room], '2026-07-01');

        self::assertSame([
            ['check_in' => '2026-07-07', 'check_out' => '2026-07-14', 'price' => 901.0, 'currency' => 'RON'],
            ['check_in' => '2026-07-17', 'check_out' => '2026-07-24', 'price' => 903.0, 'currency' => 'RON'],
            ['check_in' => '2026-07-21', 'check_out' => '2026-07-28', 'price' => 904.0, 'currency' => 'RON'],
        ], $alternatives);
        self::assertSame([['hotel_ids' => [61992]], '2026-07-07', 7, $room], $asked[0]);
        self::assertCount(4, $asked, 'the fifth date is not asked about');
    }

    /** The saved offers' prices; no live search found anything. */
    private static function prices(SavedHotelOffers $saved): StayFromPrice
    {
        return new StayFromPrice($saved, new LiveHotelPrices(new LiveHotelPriceRepository(), static fn (): bool => true));
    }

    public function testProbeAsksNothingWithoutAHotelOrForSeveralRooms(): void
    {
        $saved = $this->createMock(SavedHotelOffers::class);
        $saved->expects($this->never())->method('forStay');
        $prober = new AlternativeDateProber(self::prices($saved));
        $room = ['adults' => 2, 'children_ages' => []];

        self::assertSame([], $prober->probe('', '2026-07-14', 7, [$room], '2026-07-01'));
        self::assertSame([], $prober->probe('61992', '2026-07-14', 7, [], '2026-07-01'));
        self::assertSame([], $prober->probe('61992', '2026-07-14', 7, [$room, $room], '2026-07-01'), 'the price would be one room\'s');
    }
}
