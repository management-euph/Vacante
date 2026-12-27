<?php

declare(strict_types=1);

namespace Tygh\Addons\Eurosite\Cron\Commands;

use Tygh\Addons\Eurosite\Exception\EurositeApiException;
use Tygh\Addons\Eurosite\Services\Container;
use Tygh\Addons\Eurosite\Services\EurositeProductFactory;
use Tygh\Addons\Eurosite\Services\ProductCompleter;
use Tygh\Addons\TravelCore\Helpers\TypeCoerce;

/**
 * mode `complete_products` — products that already exist under a Eurosite
 * code (EUS-LA-RO0363), with or without an offer, get what they are missing.
 *
 * add_products fills a product when it makes it, and only links one that is
 * already there, and only while its hotel has an Immediate offer. So a
 * product imported from an old store with its code and SEO name alone stayed
 * without a text or a picture. This job links it to its hotel, fetches the
 * hotel's details when they are missing or older than 30 days, and fills the
 * empty fields (ProductCompleter: nothing written is changed, the SEO name
 * never). It never makes a product.
 *
 * Details without a description or pictures are asked for again after
 * RETRY_DAYS, not every night. SILENT_STOP hotels in a row without any
 * answer end the run; no hotel is started after MAX_MINUTES.
 *
 * `&limit=N` products this run · `&hotel_id=RO0363` one hotel ·
 * `&city=CODE` one destination · `&max_time=MINUTES` · `&status=1` the
 * backlog only
 */
final class CompleteProductsCommand extends AbstractSyncCommand
{
    public const int MAX_MINUTES = 30;

    public const int RETRY_DAYS = 7;

    public const int SILENT_STOP = 3;

    private const int FRESH_DAYS = 30;

    private const array LABELS = [
        'product' => 'name', 'page_title' => 'page title', 'meta_description' => 'meta description',
        'meta_keywords' => 'meta keywords', 'full_description' => 'description', ProductCompleter::IMAGES => 'pictures',
    ];

    private ?ProductCompleter $completer = null;

    /** @var (\Closure(): float)|null */
    private ?\Closure $clock = null;

    #[\Override]
    public static function getModes(): array
    {
        return ['complete_products'];
    }

    #[\Override]
    public static function getDescription(): string
    {
        return 'Fill what existing EUS products are missing (texts, category, pictures, features), with or without offers; nothing written is changed (&city=CODE, &hotel_id=CODE, &limit=N, &status=1)';
    }

    /**
     * For tests: the service that fills a product and a clock (seconds).
     *
     * @param ProductCompleter $completer fills one product
     * @param (\Closure(): float)|null $clock seconds, for the time budget
     */
    public function useServices(ProductCompleter $completer, ?\Closure $clock = null): void
    {
        $this->completer = $completer;
        $this->clock = $clock;
    }

    #[\Override]
    public function execute(array $params = []): array
    {
        if (!empty($params['status'])) {
            return $this->wrapResult(['success' => true] + $this->backlog($params)['stats']);
        }

        return $this->runLogged('complete_products', fn (): array => $this->run($params));
    }

    /**
     * @param array<string, mixed> $params
     *
     * @return array<string, mixed>
     */
    private function run(array $params): array
    {
        $clock = $this->clock ?? static fn (): float => microtime(true);
        $started = $clock();
        ['work' => $work, 'stats' => $stats] = $this->backlog($params);

        $limit = TypeCoerce::toInt($params['limit'] ?? 0);
        if ($limit > 0) {
            $work = array_slice($work, 0, $limit);
        }
        $minutes = TypeCoerce::toInt($params['max_time'] ?? 0);
        $maxSeconds = 60 * max(1, min(240, $minutes > 0 ? $minutes : self::MAX_MINUTES));
        $named = self::onlyHotel($params) !== '';
        $errors = [];
        $silent = 0;
        $stopped = '';
        foreach ($work as [$hotel, $productId]) {
            if ($clock() - $started >= $maxSeconds) {
                $stopped = 'the time budget is used up';
                break;
            }
            $tourop = TypeCoerce::toString($hotel['tourop_code'] ?? '');
            $code = TypeCoerce::toString($hotel['product_code'] ?? '');
            $stats['left']--;
            $this->output("  [{$code}] " . EurositeProductFactory::displayName(TypeCoerce::toString($hotel['name'] ?? '')) . " (product {$productId}) ... ", false);

            if (!$this->link($hotel, $productId)) {
                $stats['skipped']++;
                $this->output('skipped: the hotel is linked to product ' . TypeCoerce::toString($hotel['product_id'] ?? ''));
                continue;
            }

            $answered = false;
            try {
                $details = $this->details($tourop, $code, $named);
                $answered = true;
                $result = $this->completer()->complete($details, $productId);
            } catch (\Throwable $e) {
                $stats['failed']++;
                $errors[] = "{$code}: " . $e->getMessage();
                $this->output('ERROR: ' . $e->getMessage());
                // An error Eurosite answered with is this hotel's own; no
                // answer at all is most likely every hotel's.
                $silent = $answered || $e instanceof EurositeApiException ? 0 : $silent + 1;
                if ($silent >= self::SILENT_STOP) {
                    $stopped = 'Eurosite did not answer for ' . self::SILENT_STOP . ' hotels in a row';
                    break;
                }
                continue;
            }
            $silent = 0;
            $stats['synced']++;
            $stats[$result['missing'] === [] ? 'completed' : 'incomplete']++;
            $this->output(($result['filled'] === [] ? 'nothing filled' : 'filled: ' . self::names($result['filled']))
                . ($result['missing'] === [] ? '' : '; still empty: ' . self::names($result['missing'])));
        }

        if ($stopped !== '') {
            $this->output("  Stopped: {$stopped}.");
        }
        $this->output(sprintf(
            '  %d complete, %d still missing something, %d skipped, %d failed. Left for the next run: %d.',
            $stats['completed'],
            $stats['incomplete'],
            $stats['skipped'],
            $stats['failed'],
            $stats['left'],
        ));
        $stats['error'] = implode('; ', array_slice($errors, 0, 5));

        return $stats;
    }

    /**
     * The products to complete or link, and what is said about them first.
     *
     * @param array<string, mixed> $params
     *
     * @return array{
     *     work: list<array{0: array<string, mixed>, 1: int}>,
     *     stats: array{products: int, total: int, synced: int, completed: int, incomplete: int, skipped: int, failed: int, unknown: int, left: int},
     * } work: the hotel's row and its product
     */
    private function backlog(array $params): array
    {
        $city = strtoupper(trim(TypeCoerce::toString($params['city'] ?? '')));
        $named = self::onlyHotel($params) !== '';
        $products = $this->products(self::onlyHotel($params));

        $hotels = [];
        foreach (Container::hotels()->findByCodes(array_values(array_unique(array_column($products, 'code')))) as $hotel) {
            $hotels[EurositeProductFactory::productCode(
                TypeCoerce::toString($hotel['tourop_code'] ?? ''),
                TypeCoerce::toString($hotel['product_code'] ?? ''),
            )] = $hotel;
        }

        $work = [];
        foreach ($products as $productCode => $product) {
            $hotel = $hotels[$productCode] ?? null;
            if ($hotel === null || ($city !== '' && TypeCoerce::toString($hotel['city_code'] ?? '') !== $city)) {
                continue;
            }
            $linked = TypeCoerce::toInt($hotel['product_id'] ?? 0) === $product['product_id'];
            if ($product['incomplete'] || !$linked || $named) {
                $work[] = [$hotel, $product['product_id']];
            }
        }

        $unknown = array_keys(array_diff_key($products, $hotels));
        $this->output(sprintf('  Products with a Eurosite code: %d. To complete or link: %d.', count($products), count($work)));
        if ($unknown !== []) {
            $this->output(sprintf('  %d are not in the synced hotel list (whitelist their destination and run the hotels job, or check the code): ', count($unknown))
                . implode(', ', array_slice($unknown, 0, 30)) . (count($unknown) > 30 ? ', …' : ''));
        }

        return ['work' => $work, 'stats' => [
            'products' => count($products), 'total' => count($work), 'synced' => 0, 'completed' => 0, 'incomplete' => 0,
            'skipped' => 0, 'failed' => 0, 'unknown' => count($unknown), 'left' => count($work),
        ]];
    }

    /**
     * Every product with a Eurosite code, live ones first, by product code.
     * Of two with one code, the first.
     *
     * @return array<string, array{product_id: int, code: string, incomplete: bool}> code: the hotel's
     */
    private function products(string $onlyHotel): array
    {
        $products = [];
        foreach (TypeCoerce::toRowList(db_get_array(
            "SELECT p.product_id, p.product_code, {$this->completer()->incompleteSql()} AS incomplete FROM ?:products p
             WHERE p.product_code LIKE ?l ORDER BY (p.status = 'A') DESC, p.product_id",
            EurositeProductFactory::CODE_PREFIX . ($onlyHotel !== '' ? '%-' . $onlyHotel : '%'),
        )) as $row) {
            $parsed = EurositeProductFactory::parseProductCode(TypeCoerce::toString($row['product_code'] ?? ''));
            if ($parsed !== null && ($onlyHotel === '' || $parsed[1] === $onlyHotel)) {
                $products[EurositeProductFactory::productCode(...$parsed)] ??= [
                    'product_id' => TypeCoerce::toInt($row['product_id'] ?? 0),
                    'code' => $parsed[1],
                    'incomplete' => !empty($row['incomplete']),
                ];
            }
        }

        return $products;
    }

    /**
     * The hotel is this product's; false when it is another existing product's.
     *
     * @param array<string, mixed> $hotel
     */
    private function link(array $hotel, int $productId): bool
    {
        $linked = TypeCoerce::toInt($hotel['product_id'] ?? 0);
        if ($linked === $productId) {
            return true;
        }
        if ($linked > 0 && TypeCoerce::toInt(db_get_field('SELECT product_id FROM ?:products WHERE product_id = ?i', $linked)) > 0) {
            return false;
        }
        Container::hotels()->linkProduct(
            TypeCoerce::toString($hotel['tourop_code'] ?? ''),
            TypeCoerce::toString($hotel['product_code'] ?? ''),
            $productId,
        );

        return true;
    }

    /**
     * The hotel with its details, fetched first when they are missing, old,
     * or without a description or pictures (then after RETRY_DAYS; at once
     * for a hotel asked for by name). Its stars too: they are usually known
     * from its offers, and it may have none.
     *
     * @return array<string, mixed>
     *
     * @throws \RuntimeException when Eurosite gives no details: nothing is filled then, since a
     *                           title written without the stars would keep missing them
     */
    private function details(string $tourop, string $code, bool $named): array
    {
        $hotels = Container::hotels();
        $cache = Container::productInfoCache();

        $hotel = $hotels->findWithDetails($tourop, $code) ?? [];
        $lacking = trim(TypeCoerce::toString($hotel['description'] ?? '')) === '' || EurositeProductFactory::pictures($hotel) === [];
        if (($lacking && $named) || !$cache->isFresh($tourop, $code, $lacking ? self::RETRY_DAYS : self::FRESH_DAYS)) {
            $country = TypeCoerce::toString($hotel['country_code'] ?? '');
            $city = TypeCoerce::toString($hotel['city_code'] ?? '');
            $cache->put($tourop, $code, $country, $city, Container::getApi()->getProductInfo($country, $city, $code, 'hotel', $tourop));
            $hotel = $hotels->findWithDetails($tourop, $code) ?? $hotel;
        }

        $payload = json_decode(TypeCoerce::toString($hotel['payload_json'] ?? ''), true);
        $stars = is_array($payload) ? TypeCoerce::toInt($payload['category'] ?? 0) : 0;
        if ($stars >= 1 && $stars <= 5 && TypeCoerce::toInt($hotel['category'] ?? 0) === 0) {
            $hotels->fillStars($tourop, $code, $stars);
            $hotel['category'] = $stars;
        }

        return $hotel;
    }

    /**
     * &hotel_id=RO0363, or the whole product code.
     *
     * @param array<string, mixed> $params
     */
    private static function onlyHotel(array $params): string
    {
        $asked = strtoupper(trim(TypeCoerce::toString($params['hotel_id'] ?? '')));

        return EurositeProductFactory::parseProductCode($asked)[1] ?? $asked;
    }

    private function completer(): ProductCompleter
    {
        return $this->completer ??= Container::productCompleter();
    }

    /** @param list<string> $fields */
    private static function names(array $fields): string
    {
        return implode(', ', array_map(static fn (string $field): string => self::LABELS[$field] ?? $field, $fields));
    }
}
