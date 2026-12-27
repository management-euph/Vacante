<?php

declare(strict_types=1);

namespace Tygh\Addons\Eurosite\Tests\Unit\Cron;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\Eurosite\Api\EurositeApiClient;
use Tygh\Addons\Eurosite\Cron\Commands\CompleteProductsCommand;
use Tygh\Addons\Eurosite\EurositeXmlBuilder;
use Tygh\Addons\Eurosite\EurositeXmlParser;
use Tygh\Addons\Eurosite\Services\Container;
use Tygh\Addons\Eurosite\Services\ProductCompleter;
use Tygh\Addons\Eurosite\Tests\Support\DbStub;
use Tygh\Addons\Eurosite\Tests\Support\ScriptedTransport;

/**
 * mode `complete_products`: which products it takes, how it links them, when
 * it asks Eurosite for a hotel's details, and when it stops.
 */
final class CompleteProductsCommandTest extends TestCase
{
    private const string DETAILS = '<Response ResponseType="getProductInfoResponse"><ResponseDetails><getProductInfoResponse><Product>'
        . '<ProductCode>X</ProductCode><ProductCategory>4</ProductCategory><Description>Langa plaja.</Description>'
        . '<Pictures><Picture>https://img.example/1.jpg</Picture></Pictures></Product></getProductInfoResponse></ResponseDetails></Response>';

    private const string REFUSED = '<Response ResponseType="Error"><ResponseDetails><Errors><Error><ErrorId>7</ErrorId>'
        . '<ErrorText>Unknown product</ErrorText></Error></Errors></ResponseDetails></Response>';

    /** @var list<string> hotels linked, "RO1=>14" */
    private array $links = [];

    /** @var array<string, array<string, mixed>> the saved details, by hotel code */
    private array $saved = [];

    /** @var list<array{0: array<string, mixed>, 1: int}> what the completer was given */
    private array $given = [];

    private string $output = '';

    private ScriptedTransport $transport;

    protected function tearDown(): void
    {
        Container::reset();
        DbStub::reset();
    }

    /**
     * @param list<array{0: string, 1: int, 2: int, 3: int|null}> $products hotel code, product id, incomplete, the product its hotel is linked to (null: no such hotel)
     * @param array<string, mixed> $params
     * @param array<string, string> $savedOn hotel code => when its details were saved
     * @param array<string, string> $answers hotel code => what Eurosite answers ('' : no answer)
     * @param list<string> $lacking hotels saved without a description or pictures
     *
     * @return array<string, mixed>
     */
    private function complete(array $products, array $params = [], array $savedOn = [], array $answers = [], array $lacking = [], ?\Closure $clock = null): array
    {
        $this->links = $this->given = $this->saved = [];
        $this->output = '';
        foreach ($savedOn as $code => $day) {
            $empty = in_array($code, $lacking, true);
            $this->saved[$code] = [
                'description' => $empty ? '' : 'Un text.', 'pictures_json' => $empty ? '[]' : '["https://img.example/1.jpg"]',
                'payload_json' => '{"category":3}', 'info_fetched_at' => $day,
            ];
        }
        $row = static fn (array $p): array => ['tourop_code' => 'LA', 'product_code' => $p[0], 'name' => 'HOTEL ' . $p[0], 'city_code' => $p[1] < 20 ? 'ROMM' : 'ROCNS', 'product_id' => $p[3]];
        DbStub::$getArray = static function (string $q, mixed ...$args) use ($products, $row): array {
            if (str_contains($q, 'FROM ?:products p')) {
                self::assertStringContainsString('p.product_code LIKE ?l', $q);

                return array_map(static fn (array $p): array => ['product_id' => $p[1], 'product_code' => 'EUS-LA-' . $p[0], 'incomplete' => $p[2]], $products);
            }
            self::assertStringContainsString('FROM ?:eurosite_hotels', $q);
            self::assertStringNotContainsString('availability', $q, 'with or without an offer');

            return array_map($row, array_values(array_filter($products, static fn (array $p): bool => $p[3] !== null)));
        };
        DbStub::$getRow = function (string $q, mixed ...$args) use ($products, $row): array {
            foreach ($products as $p) {
                if ($p[0] === $args[1]) {
                    return $row($p) + ['category' => 0, 'country_code' => 'RO'] + ($this->saved[$p[0]] ?? []);
                }
            }

            return [];
        };
        // Product 99 is another product that exists.
        DbStub::$getField = fn (string $q, mixed ...$args): mixed => match (true) {
            str_contains($q, 'FROM ?:products WHERE') => $args[0] === 99 ? 99 : null,
            str_contains($q, 'fetched_at') => $this->saved[(string) $args[1]]['info_fetched_at'] ?? null,
            default => null,
        };
        DbStub::$query = function (string $q, mixed ...$args): int {
            if (str_contains($q, 'SET product_id = ?i')) {
                $this->links[] = "{$args[3]}=>{$args[0]}";
            }
            if (str_contains($q, 'INSERT INTO ?:eurosite_product_info_cache')) {
                $this->saved[(string) $args[1]] = ['payload_json' => $args[4], 'description' => $args[5], 'pictures_json' => $args[6], 'info_fetched_at' => date('Y-m-d H:i:s')];
            }

            return 1;
        };

        $this->transport = new ScriptedTransport(static function (string $xml) use ($answers): string {
            preg_match('#<ProductCode>(\w+)</ProductCode>#', $xml, $m);
            $answer = $answers[$m[1] ?? ''] ?? self::DETAILS;

            return $answer !== '' ? $answer : throw new \RuntimeException('Eurosite: timed out');
        });
        Container::reset();
        (new \ReflectionProperty(Container::class, 'api'))->setValue(
            null,
            new EurositeApiClient($this->transport, new EurositeXmlBuilder('u', 'p', 'RO'), new EurositeXmlParser(), 'EU'),
        );

        $completer = $this->createStub(ProductCompleter::class);
        $completer->method('incompleteSql')->willReturn('(1)');
        $completer->method('complete')->willReturnCallback(function (array $hotel, int $productId): array {
            $this->given[] = [$hotel, $productId];

            return ['filled' => ['page_title', 'images'], 'missing' => ($hotel['description'] ?? '') === '' ? ['full_description'] : []];
        });
        $command = new CompleteProductsCommand();
        $command->useServices($completer, $clock);
        $command->setOutputCallback(function (string $message, bool $newline = true): void {
            $this->output .= $message . ($newline ? "\n" : '');
        });
        $result = $command->execute($params);
        self::assertIsArray($result['stats']);

        return ['success' => $result['success']] + $result['stats'];
    }

    private static function ago(int $days): string
    {
        return date('Y-m-d H:i:s', time() - $days * 86400);
    }

    public function testImportedProductsAreLinkedAndFilledAndCompleteOnesLeftAlone(): void
    {
        $stats = $this->complete([['RO1', 14, 1, 0], ['RO2', 15, 0, 15], ['RO3', 16, 0, 0], ['RO9', 17, 1, null]]);

        self::assertSame(['RO1=>14', 'RO3=>16'], $this->links, 'an unlinked hotel is linked even when nothing is empty');
        self::assertSame([14, 16], array_column($this->given, 1));
        self::assertSame([2, 2, 1, 0], [$stats['synced'], $stats['completed'], $stats['unknown'], $stats['left']]);
        self::assertStringContainsString('EUS-LA-RO9', $this->output);
        self::assertStringNotContainsString('[RO2]', $this->output);
        self::assertStringContainsString('filled: page title, pictures', $this->output);
    }

    public function testTheDetailsAreFetchedFirstWithTheStarsTheyGive(): void
    {
        $this->complete([['RO1', 14, 1, 0]]);

        self::assertCount(1, $this->transport->requests);
        self::assertStringContainsString('<TourOpCode>LA</TourOpCode>', $this->transport->requests[0], 'the hotel\'s own tour operator');
        self::assertSame('Langa plaja.', $this->given[0][0]['description']);
        self::assertSame(4, $this->given[0][0]['category'], 'the hotel has no offer to bring its stars');
    }

    public function testSavedDetailsAreUsedAndIncompleteOnesAskedAgainAfterAWeek(): void
    {
        $products = [['RO1', 14, 1, 14]];

        $this->complete($products, [], ['RO1' => self::ago(20)]);
        self::assertSame([], $this->transport->requests);
        self::assertSame(3, $this->given[0][0]['category']);
        $this->complete($products, [], ['RO1' => self::ago(31)]);
        self::assertCount(1, $this->transport->requests);

        $stats = $this->complete($products, [], ['RO1' => self::ago(2)], [], ['RO1']);
        self::assertSame([], $this->transport->requests, 'Eurosite had no text two days ago');
        self::assertSame([1, 0], [$stats['incomplete'], $stats['completed']]);
        self::assertStringContainsString('still empty: description', $this->output);
        $this->complete($products, [], ['RO1' => self::ago(8)], [], ['RO1']);
        self::assertCount(1, $this->transport->requests);
        $this->complete($products, ['hotel_id' => 'RO1'], ['RO1' => self::ago(2)], [], ['RO1']);
        self::assertCount(1, $this->transport->requests, 'asked for by name');
    }

    public function testAHotelLinkedToAnotherLiveProductIsSkipped(): void
    {
        $stats = $this->complete([['RO1', 14, 1, 99], ['RO2', 15, 1, 98]]);

        self::assertSame(['RO2=>15'], $this->links, 'product 98 is gone, 99 is not');
        self::assertSame(1, $stats['skipped']);
        self::assertStringContainsString('linked to product 99', $this->output);
    }

    public function testWithoutDetailsNothingIsFilledAndThreeSilentHotelsEndTheRun(): void
    {
        $products = [['RO1', 11, 1, 11], ['RO2', 12, 1, 12], ['RO3', 13, 1, 13], ['RO4', 14, 1, 14]];

        $down = $this->complete($products, [], [], ['RO1' => '', 'RO2' => '', 'RO3' => '']);
        self::assertSame([], $this->given);
        self::assertSame([3, 1], [$down['failed'], $down['left']]);
        self::assertFalse($down['success']);
        self::assertStringContainsString('did not answer for 3 hotels in a row', $this->output);

        // An error Eurosite answers with is that hotel's alone.
        $refused = $this->complete($products, [], [], ['RO1' => self::REFUSED, 'RO2' => self::REFUSED, 'RO3' => self::REFUSED]);
        self::assertSame([3, 1, 0], [$refused['failed'], $refused['completed'], $refused['left']]);
        self::assertTrue($refused['success']);
        self::assertStringContainsString('Unknown product', (string) $refused['error']);
    }

    public function testStatusCityLimitAndTheTimeBudget(): void
    {
        $products = [['RO1', 11, 1, 11], ['RO2', 12, 1, 12], ['RO3', 33, 1, 33]];

        $status = $this->complete($products, ['status' => '1']);
        self::assertSame([[], []], [$this->given, $this->links]);
        self::assertSame(3, $status['left']);
        $this->complete($products, ['limit' => '2']);
        self::assertSame([11, 12], array_column($this->given, 1));
        $this->complete($products, ['city' => 'rocns']);
        self::assertSame([33], array_column($this->given, 1));
        $this->complete($products, ['hotel_id' => 'EUS-LA-RO2']);
        self::assertSame([12], array_column($this->given, 1));

        $now = 0.0;
        $clock = static function () use (&$now): float {
            return $now += 40.0;
        };
        self::assertSame(1, $this->complete($products, ['max_time' => '1'], clock: $clock)['synced']);
        self::assertStringContainsString('the time budget is used up', $this->output);
    }
}
