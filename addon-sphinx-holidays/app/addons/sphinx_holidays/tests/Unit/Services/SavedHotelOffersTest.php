<?php

declare(strict_types=1);

namespace Tygh\Addons\SphinxHolidays\Tests\Unit\Services;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\SphinxHolidays\Api\SphinxHttpClient;
use Tygh\Addons\SphinxHolidays\Services\SavedHotelOffers;
use Tygh\Addons\SphinxHolidays\SphinxApi;

/**
 * Sphinx's saved offers, against the real client and an answer it really
 * gave (Fixtures/api/cache_hotels.json, 24 Dec 2026).
 */
final class SavedHotelOffersTest extends TestCase
{
    /** @var list<array<string, mixed>> the request bodies sent */
    private array $sent = [];

    public function testAsksInTheFormSphinxAccepts(): void
    {
        self::assertSame(
            [
                'destination_ids' => [167551, 168566],
                'check_in' => '2027-01-13',
                'nights' => [7],
                'occupancy' => ['a,a'],
                'pagination' => ['page' => 1, 'size' => 500],
            ],
            SavedHotelOffers::request(['destination_ids' => [167551, 168566]], '2027-01-13', 7, SavedHotelOffers::TWO_ADULTS),
        );
        self::assertSame(
            ['a,a,8,0'],
            SavedHotelOffers::request([], '2027-01-13', 7, ['adults' => 2, 'children_ages' => [8, '0']])['occupancy'],
            'a child is its age, a baby 0',
        );
    }

    public function testReadsTheStayPriceAndItsOwnCurrencyFromARealAnswer(): void
    {
        $stay = $this->saved([$this->realAnswer()], '2026-12-19')->forStay(['destination_ids' => [167551]], '2027-01-13', 7);

        self::assertSame(
            ['offers' => [58652 => ['price' => 543.0, 'currency' => 'EUR', 'updated_at' => '2026-12-18 12:16:45']], 'outdated' => 0],
            $stay,
        );
        self::assertSame([167551], $this->sent[0]['destination_ids'] ?? null);
    }

    public function testAnOfferOlderThanTwoDaysIsLeftOutAndCounted(): void
    {
        $stay = $this->saved([$this->realAnswer()], '2026-12-24')->forStay(['destination_ids' => [167551]], '2027-01-13', 7);

        self::assertSame(['offers' => [], 'outdated' => 1], $stay);

        $updated = '2026-12-18 12:16:45';
        self::assertTrue(SavedHotelOffers::isFresh($updated, (int) strtotime('2026-12-20 12:16:45')));
        self::assertFalse(SavedHotelOffers::isFresh($updated, (int) strtotime('2026-12-20 12:16:46')));
        self::assertFalse(SavedHotelOffers::isFresh('', time()));
        self::assertFalse(SavedHotelOffers::isFresh('soon', time()));
    }

    public function testReadsEveryPageAndKeepsTheCheapestOfAHotel(): void
    {
        $saved = $this->saved([
            self::answer([self::row(1, 500), self::row(2, 900, 'RON')], 3),
            self::answer([self::row(1, 450), self::row(2, 100, 'EUR')], 3),
            self::answer([self::row(3, 700)], 3),
        ]);

        $offers = $saved->forStay(['destination_ids' => [5]], '2027-01-13', 7)['offers'];

        self::assertSame([1 => 450.0, 2 => 900.0, 3 => 700.0], array_map(static fn (array $offer): float => $offer['price'], $offers));
        self::assertSame('RON', $offers[2]['currency'], 'offers in two currencies are not compared');
        self::assertSame([1, 2, 3], array_map(static function (array $body): mixed {
            $pagination = $body['pagination'] ?? null;

            return is_array($pagination) ? $pagination['page'] ?? null : null;
        }, $this->sent));
    }

    public function testSkipsOffersOfAnotherStayAndRowsWithoutAPrice(): void
    {
        $noPrice = self::row(4, 0);
        $noCurrency = self::row(5, 300, '');
        $saved = $this->saved([self::answer([
            ['nights' => 2] + self::row(1, 120),
            ['check_in' => '2027-07-05'] + self::row(2, 800),
            ['id' => ''] + self::row(3, 500),
            $noPrice,
            $noCurrency,
        ])]);

        self::assertSame(['offers' => [], 'outdated' => 0], $saved->forStay(['destination_ids' => [5]], '2027-01-13', 7));
    }

    public function testARefusalIsAnErrorWithSphinxsReason(): void
    {
        $saved = $this->saved([['code' => 422, 'body' => '{"message":"Each occupancy must be a string like \"a,a\""}']]);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionCode(422);
        $this->expectExceptionMessage('Each occupancy must be a string');
        $saved->forStay(['destination_ids' => [5]], '2027-01-13', 7);
    }

    /** @return array{code: int, body: string} */
    private function realAnswer(): array
    {
        return ['code' => 200, 'body' => (string) file_get_contents(dirname(__DIR__, 2) . '/Fixtures/api/cache_hotels.json')];
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return array{code: int, body: string}
     */
    private static function answer(array $rows, int $pages = 1): array
    {
        return ['code' => 200, 'body' => (string) json_encode(['data' => $rows, 'meta' => ['pagination' => ['page' => 1, 'size' => 500, 'total' => $pages]]])];
    }

    /** @return array<string, mixed> */
    private static function row(int $id, float $price, string $currency = 'EUR'): array
    {
        return [
            'id' => $id,
            'check_in' => '2027-01-13',
            'nights' => 7,
            'seller_price' => ['selling_price' => $price, 'currency' => $currency],
            'updated_at' => '2026-12-23 10:00:00',
        ];
    }

    /** @param list<array{code: int, body: string}> $answers one per request, in order */
    private function saved(array $answers, string $now = '2026-12-24'): SavedHotelOffers
    {
        $client = new SphinxHttpClient('https://sphinx.test', 'key', 0, 0, exec: function (string $method, string $url, array $headers, ?string $body) use (&$answers): array {
            $decoded = json_decode((string) $body, true);
            $request = [];
            foreach (is_array($decoded) ? $decoded : [] as $key => $value) {
                $request[(string) $key] = $value;
            }
            $this->sent[] = $request;

            return array_shift($answers) ?? ['code' => 500, 'body' => ''];
        });

        return new SavedHotelOffers(new SphinxApi($client), static fn (): int => (int) strtotime($now));
    }
}
