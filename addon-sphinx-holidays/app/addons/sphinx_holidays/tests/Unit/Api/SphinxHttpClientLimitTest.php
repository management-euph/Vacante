<?php

declare(strict_types=1);

namespace Tygh\Addons\SphinxHolidays\Tests\Unit\Api;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Tygh\Addons\SphinxHolidays\Api\SphinxHttpClient;

/**
 * Sphinx's limits: 10 live searches a minute, hotels and packages together,
 * for the whole store; 2,000 a minute for each other endpoint. A shopper's
 * search never waits for the limit inside the page (it used to hang up to a
 * minute); a job's waits, and leaves the last searches to the shoppers.
 */
#[CoversClass(SphinxHttpClient::class)]
final class SphinxHttpClientLimitTest extends TestCase
{
    private const string SEARCH = '/api/v1/hotels/search';
    private const string PACKAGES = '/api/v1/packages/search';
    private const string RESULTS = '/api/v1/hotels/results';

    /** @var list<int> the pauses, in seconds */
    private array $slept = [];

    private int $sent = 0;

    /** @param list<array{code: int, headers?: list<string>}> $answers one per exchange, in order */
    private function client(array $answers): SphinxHttpClient
    {
        $this->slept = [];
        $this->sent = 0;

        return new SphinxHttpClient(
            baseUrl: 'https://api.example.com',
            apiKey: 'test-key',
            retryDelayMs: 0,
            exec: function () use (&$answers): array {
                $this->sent++;
                $answer = array_shift($answers);
                self::assertNotNull($answer, 'more requests than answers');

                return ['body' => $answer['code'] === 200 ? '{"cursor":"c-1"}' : '{"message":"Too Many Attempts."}'] + $answer;
            },
            sleep: function (int $seconds): void {
                $this->slept[] = $seconds;
            },
        );
    }

    /** @return array{code: int, headers: list<string>} an answer that says how many are left */
    private static function left(int $remaining): array
    {
        return ['code' => 200, 'headers' => ['X-RateLimit-Limit: 10', 'X-RateLimit-Remaining: ' . $remaining]];
    }

    public function testAShoppersSearchRefusedForTheLimitComesBackAtOnce(): void
    {
        $client = $this->client([['code' => 429, 'headers' => ['Retry-After: 53', 'X-RateLimit-Remaining: 0']], self::left(9)]);

        self::assertNull($client->postNow(self::SEARCH, []));
        self::assertSame(53, $client->waitSeconds());
        self::assertSame([1, []], [$this->sent, $this->slept], 'asked once, not a second waited');

        self::assertSame(['cursor' => 'c-1'], $client->postNow(self::SEARCH, []), 'near the limit it does not pause either');
        self::assertSame(0, $client->waitSeconds());
        self::assertSame([], $this->slept);
    }

    public function testAJobsSearchWaitsAndIsSentAgain(): void
    {
        $client = $this->client([['code' => 429, 'headers' => ['Retry-After: 53']], self::left(9)]);

        self::assertSame(['cursor' => 'c-1'], $client->post(self::SEARCH, []));
        self::assertSame([53], $this->slept);
        self::assertSame(0, $client->waitSeconds());
    }

    public function testAJobLeavesTheLastSearchesOfTheMinuteToTheShoppers(): void
    {
        $client = $this->client([self::left(5), self::left(4), self::left(9), self::left(8)]);

        $client->post(self::SEARCH, []);
        $client->post(self::PACKAGES, []);
        self::assertSame([], $this->slept, '5 left: one more may go');

        $client->post(self::SEARCH, []);
        self::assertCount(1, $this->slept, '4 left, of hotels and packages together: wait for a new minute');
        self::assertEqualsWithDelta(60, $this->slept[0], 2);

        $client->post(self::SEARCH, []);
        self::assertCount(1, $this->slept, 'a new minute');
    }

    public function testReadingResultsDoesNotWaitForTheSearchesLimit(): void
    {
        $client = $this->client([self::left(0), self::left(1999), self::left(2), self::left(1999)]);

        $client->post(self::SEARCH, []);
        $client->get(self::RESULTS, ['cursor' => 'a']);
        self::assertSame([], $this->slept, 'no search left, but results have a limit of their own');

        $client->get(self::RESULTS, ['cursor' => 'b']);
        $client->get(self::RESULTS, ['cursor' => 'c']);
        self::assertSame([5], $this->slept, 'their own is nearly used up');
    }
}
