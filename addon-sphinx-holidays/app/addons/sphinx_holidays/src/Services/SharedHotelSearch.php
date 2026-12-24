<?php

declare(strict_types=1);

namespace Tygh\Addons\SphinxHolidays\Services;

use Tygh\Addons\SphinxHolidays\SphinxApi;
use Tygh\Addons\TravelCore\Contracts\CacheServiceInterface;
use Tygh\Addons\TravelCore\Helpers\TypeCoerce;

/**
 * A shopper's live hotel search, shared by the hotels of its destination.
 *
 * Sphinx searches a whole destination whichever hotel was asked about, and
 * allows 10 searches a minute for the whole store, while reading a search's
 * results has a limit of its own (2,000 a minute) and can be done again from
 * the start. So the search is kept, not its results: for as long as the
 * store keeps search results, another hotel of the destination, for the same
 * dates and guests, reads the same search instead of starting one.
 *
 * With the limit reached no search can start: `wait` says for how long, and
 * the page's next poll tries again. A kept search Sphinx no longer has is
 * replaced by a new one.
 *
 * The state travels with the page's search, in the shopper's session.
 *
 * @phpstan-type SearchState array{token: string, started_at: int, shared: bool, total: int|null, seen: int}
 * @phpstan-type SearchTurn array{state: SearchState, wait: int, answer: array<string, mixed>|null}
 */
final class SharedHotelSearch
{
    /** The least time a hotel's results are kept: the guest who sees them books from them. */
    private const int MIN_KEEP = 300;

    /** @var \Closure(): int */
    private readonly \Closure $clock;

    /**
     * @param SphinxApi $api Sphinx's API
     * @param LiveSearchLimit $limit told what each search leaves
     * @param CacheServiceInterface|null $cache where searches are kept (null: never shared)
     * @param int $ttl for how long, in seconds: the store's search cache
     * @param (\Closure(): int)|null $clock the time now; tests pin it
     */
    public function __construct(
        private readonly SphinxApi $api,
        private readonly LiveSearchLimit $limit,
        private readonly ?CacheServiceInterface $cache,
        private readonly int $ttl,
        ?\Closure $clock = null,
    ) {
        $this->clock = $clock ?? static fn (): int => time();
    }

    /** As the store is set up: shared only while search results are cached. */
    public static function forStore(SphinxApi $api): self
    {
        $cache = Container::getCacheService();
        $ttl = ConfigProvider::getCacheTtlSearch();

        return new self($api, new LiveSearchLimit($cache), ConfigProvider::isApiCacheEnabled() && $ttl > 0 ? $cache : null, $ttl);
    }

    /**
     * The search to read for these parameters: a kept one, else a new one.
     * Without a token none could start: after `wait` seconds when the limit
     * is reached (0: Sphinx did not answer; `answer` is what it said).
     *
     * @param array<string, mixed> $params hotels/search
     * @param bool $fresh start a new one: the kept one's offers cannot be booked any more
     * @return SearchTurn
     */
    public function open(array $params, bool $fresh = false): array
    {
        $key = self::key($params);
        if ($fresh) {
            $this->cache?->delete($key);
        } else {
            $kept = TypeCoerce::toStringMap($this->cache?->get($key));
            $token = TypeCoerce::toString($kept['token'] ?? '');
            if ($token !== '') {
                return ['state' => [
                    'token' => $token,
                    'started_at' => TypeCoerce::toInt($kept['started_at'] ?? 0),
                    'shared' => true,
                    'total' => isset($kept['total']) ? TypeCoerce::toInt($kept['total']) : null,
                    'seen' => 0,
                ], 'wait' => 0, 'answer' => null];
            }
        }

        $answer = $this->api->searchHotelsNow($params);
        $client = $this->api->getHttpClient();
        $this->limit->note($client);
        $state = self::state(['token' => $answer['cursor'] ?? '', 'started_at' => ($this->clock)()]);
        // Offers that came with the answer are not read again from its token.
        if ($state['token'] !== '' && TypeCoerce::toRowList($answer['results'] ?? null) === []) {
            $this->keep($key, $state, null);
        }

        return ['state' => $state, 'wait' => $state['token'] === '' ? $client->waitSeconds() : 0, 'answer' => $answer];
    }

    /**
     * The next part of a search's results; `answer` null without one, when
     * the search still waits for the limit (`wait`) or Sphinx did not answer.
     *
     * @param array<string, mixed> $params hotels/search
     * @param SearchState $state
     * @param string $cursor where the page left off ('' at the start)
     * @return SearchTurn
     */
    public function read(array $params, array $state, string $cursor): array
    {
        if ($state['token'] === '') {
            $turn = $this->open($params);
            if ($turn['state']['token'] === '') {
                return ['state' => $state, 'wait' => $turn['wait'], 'answer' => null];
            }
            $state = $turn['state'];
        }

        $answer = $this->api->getHotelResults('', $cursor !== '' ? $cursor : $state['token']);
        if ($cursor === '' && $state['shared'] && self::isGone($answer, $state['total'])) {
            $turn = $this->open($params, true);
            if ($turn['state']['token'] === '') {
                return ['state' => self::state([]), 'wait' => $turn['wait'], 'answer' => null];
            }
            $state = $turn['state'];
            $answer = $this->api->getHotelResults('', $state['token']);
        }
        if ($answer === null) {
            return ['state' => $state, 'wait' => 0, 'answer' => null];
        }

        $state['seen'] += count(TypeCoerce::toRowList($answer['results'] ?? null));
        if (self::isEnd($answer) && $state['total'] === null) {
            $this->keep(self::key($params), $state, $state['seen']);
        }

        return ['state' => $state, 'wait' => 0, 'answer' => $answer];
    }

    /** How long a hotel's results from this search are kept: not much past the search itself. */
    public function keepFor(int $startedAt): int
    {
        return min($this->ttl, max(self::MIN_KEEP, $this->ttl - (($this->clock)() - $startedAt)));
    }

    /**
     * The state as the session gives it back.
     *
     * @param array<string, mixed> $stored
     * @return SearchState
     */
    public static function state(array $stored): array
    {
        return [
            'token' => TypeCoerce::toString($stored['token'] ?? ''),
            'started_at' => TypeCoerce::toInt($stored['started_at'] ?? 0),
            'shared' => TypeCoerce::toBool($stored['shared'] ?? false),
            'total' => isset($stored['total']) ? TypeCoerce::toInt($stored['total']) : null,
            'seen' => TypeCoerce::toInt($stored['seen'] ?? 0),
        ];
    }

    /** @param array<string, mixed> $answer */
    public static function isEnd(array $answer): bool
    {
        return TypeCoerce::toString($answer['cursor'] ?? '') === '';
    }

    /**
     * Whether Sphinx no longer has a kept search: no answer, or nothing at
     * all from one that had offers.
     *
     * @param array<string, mixed>|null $answer
     * @param int|null $total the offers it had when read to its end
     */
    private static function isGone(?array $answer, ?int $total): bool
    {
        return $answer === null
            || ((int) $total > 0 && self::isEnd($answer) && TypeCoerce::toRowList($answer['results'] ?? null) === []);
    }

    /** @param SearchState $state */
    private function keep(string $key, array $state, ?int $total): void
    {
        $left = $this->ttl - (($this->clock)() - $state['started_at']);
        if ($left > 0) {
            $this->cache?->set($key, ['token' => $state['token'], 'started_at' => $state['started_at'], 'total' => $total], $left);
        }
    }

    /** @param array<string, mixed> $params */
    private static function key(array $params): string
    {
        return 'shared_' . CacheService::buildSearchKey($params);
    }
}
