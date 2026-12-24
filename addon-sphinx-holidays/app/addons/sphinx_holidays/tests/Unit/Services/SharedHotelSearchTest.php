<?php

declare(strict_types=1);

namespace Tygh\Addons\SphinxHolidays\Tests\Unit\Services;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Tygh\Addons\SphinxHolidays\Api\SphinxHttpClient;
use Tygh\Addons\SphinxHolidays\Services\LiveSearchLimit;
use Tygh\Addons\SphinxHolidays\Services\SharedHotelSearch;
use Tygh\Addons\SphinxHolidays\SphinxApi;
use Tygh\Addons\SphinxHolidays\Tests\Support\MemoryCache;

/**
 * One live search for all the hotels of a destination: five hotels opened in
 * Mamaia for the same dates used five of the ten searches Sphinx allows a
 * minute. What another hotel reads, when it starts a new one, and what the
 * page hears when the limit is reached.
 */
#[CoversClass(SharedHotelSearch::class)]
#[CoversClass(LiveSearchLimit::class)]
final class SharedHotelSearchTest extends TestCase
{
    private const array MAMAIA = ['check_in' => '2027-07-05', 'check_out' => '2027-07-12', 'destination_id' => 167551, 'occupancy' => [['adults' => 2, 'children_ages' => []]], 'currency' => 'EUR'];

    /** The offers of one read. */
    private const array TWO = [['hotel_id' => 1], ['hotel_id' => 2]];

    private MemoryCache $cache;

    private int $now = 1_000_000;

    /** @var list<array<string, mixed>> the searches started */
    private array $started = [];

    /** @var list<string> the tokens read */
    private array $read = [];

    protected function setUp(): void
    {
        $this->cache = new MemoryCache();
    }

    /**
     * @param list<string|int> $searches each search's token, or the seconds to wait when it is refused (0: no answer)
     * @param array<string, array<string, mixed>|null> $results token => its answer
     */
    private function search(array $searches, array $results = [], bool $shares = true): SharedHotelSearch
    {
        $wait = 0;
        $http = $this->createMock(SphinxHttpClient::class);
        $http->method('waitSeconds')->willReturnCallback(static function () use (&$wait): int {
            return $wait;
        });
        $api = $this->createMock(SphinxApi::class);
        $api->method('getHttpClient')->willReturn($http);
        $api->method('searchHotelsNow')->willReturnCallback(function (array $params) use (&$searches, &$wait): ?array {
            $this->started[] = $params;
            $next = array_shift($searches);
            self::assertNotNull($next, 'one search too many');
            $wait = is_int($next) ? $next : 0;

            return is_int($next) ? null : ['cursor' => $next];
        });
        $api->method('getHotelResults')->willReturnCallback(function (string $searchId, ?string $cursor) use ($results): ?array {
            $this->read[] = (string) $cursor;

            return $results[(string) $cursor] ?? null;
        });

        return new SharedHotelSearch($api, new LiveSearchLimit($this->cache), $shares ? $this->cache : null, 900, fn (): int => $this->now);
    }

    public function testTheNextHotelOfTheDestinationReadsTheSameSearch(): void
    {
        $search = $this->search(['s1'], ['s1' => ['results' => self::TWO, 'cursor' => 's1b'], 's1b' => ['results' => [['hotel_id' => 3]], 'cursor' => null]]);

        $first = $search->open(self::MAMAIA);
        self::assertSame(['token' => 's1', 'started_at' => 1_000_000, 'shared' => false, 'total' => null, 'seen' => 0], $first['state']);
        self::assertSame(0, $first['wait']);

        $this->now += 5; // the first shopper is still reading it
        $second = $search->open(self::MAMAIA);
        self::assertSame(['s1', 1_000_000, true, null], [$second['state']['token'], $second['state']['started_at'], $second['state']['shared'], $second['state']['total']]);

        // Each reads it from its start, at its own pace.
        $turn = $search->read(self::MAMAIA, $second['state'], '');
        self::assertSame(['results' => self::TWO, 'cursor' => 's1b'], $turn['answer']);
        self::assertSame(2, $turn['state']['seen']);
        $turn = $search->read(self::MAMAIA, $turn['state'], 's1b');
        self::assertSame(3, $turn['state']['seen']);
        self::assertNull($turn['state']['total'], 'the one who read it to its end records its prices');
        self::assertTrue(SharedHotelSearch::isEnd((array) $turn['answer']));

        self::assertSame(3, $search->open(self::MAMAIA)['state']['total'], 'now known whole');
        self::assertCount(1, $this->started);
    }

    public function testOtherDatesGuestsOrSuppliersAreAnotherSearch(): void
    {
        $search = $this->search(['s1', 's2', 's3', 's4']);

        $search->open(self::MAMAIA);
        self::assertSame('s2', $search->open(['check_in' => '2027-07-06'] + self::MAMAIA)['state']['token']);
        self::assertSame('s3', $search->open(['occupancy' => [['adults' => 2, 'children_ages' => [7]]]] + self::MAMAIA)['state']['token']);
        self::assertSame('s4', $search->open(['ignore_domains' => '12'] + self::MAMAIA)['state']['token']);
    }

    public function testASearchIsKeptAsLongAsTheStoreKeepsResultsFromItsStart(): void
    {
        $search = $this->search(['s1'], ['s1' => ['results' => self::TWO, 'cursor' => null]]);

        $state = $search->open(self::MAMAIA)['state'];
        self::assertSame([900], array_values($this->cache->ttls));
        $this->now += 40;
        $search->read(self::MAMAIA, $state, '');
        self::assertSame([860], array_values($this->cache->ttls), 'read to its end 40 seconds later');

        self::assertSame(860, $search->keepFor(1_000_000), 'a hotel\'s results from it: as long');
        $this->now += 800;
        self::assertSame(300, $search->keepFor(1_000_000), 'but the guest has five minutes to book from them');
    }

    public function testRefreshStartsANewSearch(): void
    {
        $search = $this->search(['s1', 's2']);

        $search->open(self::MAMAIA);
        self::assertSame('s2', $search->open(self::MAMAIA, true)['state']['token'], 'the offers seen cannot be booked any more');
        self::assertSame('s2', $search->open(self::MAMAIA)['state']['token'], 'and the next hotel reads the new one');
    }

    public function testNothingIsSharedWhenTheStoreKeepsNoResults(): void
    {
        $search = $this->search(['s1', 's2'], [], false);

        self::assertSame('s1', $search->open(self::MAMAIA)['state']['token']);
        self::assertSame('s2', $search->open(self::MAMAIA)['state']['token']);
    }

    public function testWithTheLimitReachedThePollStartsTheSearch(): void
    {
        $search = $this->search([53, 12, 's1'], ['s1' => ['results' => [], 'cursor' => 's1b']]);

        $opened = $search->open(self::MAMAIA);
        self::assertSame(['', 53], [$opened['state']['token'], $opened['wait']]);

        $turn = $search->read(self::MAMAIA, $opened['state'], '');
        self::assertSame([12, null], [$turn['wait'], $turn['answer']], 'others were faster: wait again');

        $turn = $search->read(self::MAMAIA, $turn['state'], '');
        self::assertSame([0, 's1', 's1b'], [$turn['wait'], $turn['state']['token'], $turn['answer']['cursor'] ?? '']);
    }

    public function testAnotherShoppersSearchEndsTheWait(): void
    {
        $search = $this->search([53, 's1'], ['s1' => ['results' => self::TWO, 'cursor' => null]]);

        $waiting = $search->open(self::MAMAIA)['state'];
        $search->open(self::MAMAIA); // another hotel of the destination, once a search was free
        $turn = $search->read(self::MAMAIA, $waiting, '');

        self::assertSame(self::TWO, $turn['answer']['results'] ?? null);
        self::assertCount(2, $this->started, 'none of its own');
    }

    public function testNoAnswerIsNeitherASearchNorAWait(): void
    {
        $opened = $this->search([0])->open(self::MAMAIA);

        self::assertSame(['', 0, null], [$opened['state']['token'], $opened['wait'], $opened['answer']]);
        self::assertSame([], $this->cache->values);
    }

    /** Sphinx no longer has the kept search: no answer, or nothing at all from one that had offers. */
    public function testAKeptSearchThatIsGoneIsReplaced(): void
    {
        foreach ([null, ['results' => [], 'cursor' => null]] as $gone) {
            $this->cache = new MemoryCache();
            $this->read = [];
            $results = ['s1' => ['results' => self::TWO, 'cursor' => null]];
            $first = $this->search(['s1'], $results);
            $first->read(self::MAMAIA, $first->open(self::MAMAIA)['state'], '');

            $later = $this->search(['s2'], ['s1' => $gone, 's2' => ['results' => self::TWO, 'cursor' => null]]);
            $turn = $later->read(self::MAMAIA, $later->open(self::MAMAIA)['state'], '');

            self::assertSame(['s1', 's1', 's2'], $this->read);
            self::assertSame(self::TWO, $turn['answer']['results'] ?? null);
            self::assertSame(['s2', false, null], [$turn['state']['token'], $turn['state']['shared'], $turn['state']['total']], 'its prices are recorded');
        }
    }

    public function testADestinationWithNoRoomIsNotSearchedAgain(): void
    {
        $search = $this->search(['s1'], ['s1' => ['results' => [], 'cursor' => null]]);

        $search->read(self::MAMAIA, $search->open(self::MAMAIA)['state'], '');
        $turn = $search->read(self::MAMAIA, $search->open(self::MAMAIA)['state'], '');

        self::assertSame(0, $turn['state']['total']);
        self::assertCount(1, $this->started);
    }

    public function testTheStateSurvivesTheSession(): void
    {
        $state = ['token' => 's1', 'started_at' => 1_000_000, 'shared' => true, 'total' => 0, 'seen' => 4];

        self::assertSame($state, SharedHotelSearch::state((array) json_decode((string) json_encode($state), true)));
        self::assertSame(['token' => '', 'started_at' => 0, 'shared' => false, 'total' => null, 'seen' => 0], SharedHotelSearch::state([]));
    }

    public function testWhatIsLeftIsRememberedForAMinute(): void
    {
        $limit = new LiveSearchLimit($this->cache);
        self::assertTrue($limit->hasSpare(), 'nothing known: a search tells');

        foreach ([[0, 6, true, 60], [0, 5, false, 60], [53, 0, false, 53]] as [$wait, $left, $spare, $ttl]) {
            $http = $this->createMock(SphinxHttpClient::class);
            $http->method('waitSeconds')->willReturn($wait);
            $http->method('getRateLimitRemaining')->willReturn($left);
            $limit->note($http);
            self::assertSame($spare, $limit->hasSpare(), "{$left} left");
            self::assertSame([$ttl], array_values($this->cache->ttls));
        }
    }
}
