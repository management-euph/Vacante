<?php

declare(strict_types=1);

namespace Tygh\Addons\SphinxHolidays\Services;

use Tygh\Addons\SphinxHolidays\Api\SphinxHttpClient;
use Tygh\Addons\TravelCore\Contracts\CacheServiceInterface;
use Tygh\Addons\TravelCore\Helpers\TypeCoerce;

/**
 * Sphinx's limit on live searches: 10 a minute for the whole store, hotels
 * and packages together (confirmed for production on 24 December 2026).
 *
 * What the last search said is left is kept for a minute, so a search
 * nobody asked for (the prices of the dates next to the chosen one) is made
 * only while enough are left for the shoppers. One that is refused waits on
 * the page, which says so and asks again by itself, at most MAX_WAITS times.
 */
final class LiveSearchLimit
{
    /** Times a page waits for a free search before it gives up. */
    public const int MAX_WAITS = 3;

    /** Searches that must be left in the minute before one nobody asked for. */
    private const int SPARE = 5;

    private const string KEY = 'live_search_limit:v1';

    private const int WINDOW = 60;

    /** @param CacheServiceInterface $cache where the last answer is kept */
    public function __construct(private readonly CacheServiceInterface $cache)
    {
    }

    /** Remember what the live search just sent says is left. */
    public function note(SphinxHttpClient $client): void
    {
        $wait = $client->waitSeconds();
        $left = $wait > 0 ? 0 : $client->getRateLimitRemaining();
        if ($left !== null) {
            $this->cache->set(self::KEY, ['left' => $left], $wait > 0 ? $wait : self::WINDOW);
        }
    }

    /** Whether a search nobody asked for may be made now. */
    public function hasSpare(): bool
    {
        $known = TypeCoerce::toStringMap($this->cache->get(self::KEY));

        return !isset($known['left']) || TypeCoerce::toInt($known['left']) > self::SPARE;
    }
}
