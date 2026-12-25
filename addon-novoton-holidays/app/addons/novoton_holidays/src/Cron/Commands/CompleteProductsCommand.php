<?php

declare(strict_types=1);

namespace Tygh\Addons\NovotonHolidays\Cron\Commands;

use Tygh\Addons\NovotonHolidays\Constants;
use Tygh\Addons\NovotonHolidays\Services\Categories\HotelCategoryResolver;
use Tygh\Addons\NovotonHolidays\Services\Container;
use Tygh\Addons\NovotonHolidays\Services\ProductCompleter;
use Tygh\Addons\TravelCore\Helpers\TypeCoerce;
use Tygh\Addons\TravelCore\Services\FeatureMapper as CoreFeatureMapper;

/**
 * mode `complete_products`: products that already exist under a Novoton code
 * (NVT476), with or without prices, get what they are missing.
 *
 * add_hotels_as_products fills a product when it makes it, and only links
 * one that is already there, and only once it has prices. So a product
 * imported from an old store with its code and SEO name alone stayed
 * without a name, text or photos. This job links it to its hotel, fills the
 * empty fields (ProductCompleter: nothing written is changed, the SEO name
 * never), and sets the hotel's facilities and features.
 *
 * A hotel Novoton has no text or photos for is asked again after
 * RETRY_DAYS, not every night. SILENT_STOP hotels in a row without an
 * answer end the run; no hotel is started after MAX_MINUTES.
 *
 * &limit=N products this run · &hotel_id=X one hotel · &max_time=MINUTES ·
 * &status=1 the backlog only
 */
class CompleteProductsCommand extends ReassignFeaturesCommand
{
    /** What the product code starts with, before the hotel's id. */
    private const string CODE_PREFIX = 'NVT';

    public const int MAX_MINUTES = 30;

    public const int RETRY_DAYS = 7;

    public const int SILENT_STOP = 3;

    /** storage_data: hotel id => the day Novoton last had nothing more for it. */
    private const string TRIED_KEY = 'novoton_holidays_complete_products_tried';

    private const array LABELS = [
        'product' => 'name', 'page_title' => 'page title', 'meta_description' => 'meta description',
        'meta_keywords' => 'meta keywords', 'full_description' => 'description',
    ];

    private ?ProductCompleter $completer = null;

    /** @var (\Closure(): float)|null */
    private ?\Closure $clock = null;

    /**
     * @return list<string>
     */
    #[\Override]
    public static function getModes(): array
    {
        return ['complete_products'];
    }

    #[\Override]
    public static function getDescription(): string
    {
        return 'Fill what existing NVT products are missing (name, texts, category, photos, features), with or without prices; nothing written is changed';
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

    /**
     * @return array<string, mixed>
     */
    #[\Override]
    public function execute(): array
    {
        $categories = HotelCategoryResolver::fromSettings();
        $completer = $this->completer ?? new ProductCompleter($this->api->hotels(), $categories);
        $clock = $this->clock ?? static fn (): float => microtime(true);
        $started = $clock();

        $onlyHotel = TypeCoerce::toString($this->getParam('hotel_id', ''));
        $products = $this->products($completer, $onlyHotel);
        $hotels = $this->hotels(array_map(strval(...), array_keys($products)));
        $unknown = array_values(array_diff(array_map(strval(...), array_keys($products)), array_map(strval(...), array_keys($hotels))));

        $today = date('Y-m-d');
        $tried = array_filter($this->loadTried(), static fn (string $day): bool => $day > date('Y-m-d', time() - self::RETRY_DAYS * 86400));
        $work = [];
        $waiting = 0;
        foreach ($hotels as $id => $hotel) {
            $product = $products[$id];
            if (!$product['incomplete'] && TypeCoerce::toInt($hotel['product_id'] ?? 0) > 0 && $onlyHotel === '') {
                continue;
            }
            if (isset($tried[$id]) && $onlyHotel === '') {
                $waiting++;
                continue;
            }
            $work[] = [$hotel, $product['product_id']];
        }

        $this->output(sprintf('Products with a Novoton code: %d. To complete or link: %d.', count($products), count($work)));
        if ($waiting > 0) {
            $this->output(sprintf('%d more are missing something Novoton did not have; asked again after %d days.', $waiting, self::RETRY_DAYS));
        }
        if ($unknown !== []) {
            $this->output(sprintf('%d are not in the synced hotel list (run mode=hotel_list, or check the code): ', count($unknown))
                . implode(', ', array_map(static fn (string $id): string => self::CODE_PREFIX . $id, array_slice($unknown, 0, 30)))
                . (count($unknown) > 30 ? ', …' : ''));
        }
        $stats = ['products' => count($products), 'processed' => 0, 'completed' => 0, 'incomplete' => 0, 'skipped' => 0, 'failed' => 0, 'unknown' => count($unknown), 'left' => count($work)];
        if (!empty($this->getParam('status'))) {
            return ['success' => true, 'stats' => $stats];
        }
        $this->output($categories->summaryLine());
        $this->output('');

        $limit = TypeCoerce::toInt($this->getParam('limit', 0));
        if ($limit > 0) {
            $work = array_slice($work, 0, $limit);
        }
        $minutes = TypeCoerce::toInt($this->getParam('max_time', self::MAX_MINUTES));
        $maxSeconds = 60 * max(1, min(240, $minutes > 0 ? $minutes : self::MAX_MINUTES));
        $silent = 0;
        $stopped = '';
        foreach ($work as $index => [$hotel, $productId]) {
            if ($clock() - $started >= $maxSeconds) {
                $stopped = 'the time budget is used up';
                break;
            }
            if ($index > 0) {
                $this->pause();
            }
            $hotelId = TypeCoerce::toString($hotel['hotel_id'] ?? '');
            $stats['processed']++;
            $stats['left']--;
            $this->output("[{$hotelId}] " . TypeCoerce::toString($hotel['hotel_name'] ?? '') . " (product {$productId}) ... ", false);

            if (!$this->link($hotel, $productId)) {
                $stats['skipped']++;
                $this->output('skipped: the hotel is linked to product ' . TypeCoerce::toString($hotel['product_id'] ?? ''));
                continue;
            }

            try {
                // Facilities first: the meta description names some.
                $this->syncFacilities($hotelId);
                $result = $completer->complete($hotel, $productId);
                $this->applyFeatures($productId, $hotelId, $hotel);
            } catch (\Exception $e) {
                $stats['failed']++;
                $this->output('ERROR: ' . $e->getMessage());
                fn_log_event('general', 'runtime', ['message' => "Novoton complete_products: hotel {$hotelId}", 'error' => $e->getMessage()]);
                continue;
            }

            $this->output(($result['filled'] === [] ? 'nothing filled' : 'filled: ' . self::names($result['filled']))
                . ($result['missing'] === [] ? '' : '; still empty: ' . self::names($result['missing'])));
            $stats[$result['missing'] === [] ? 'completed' : 'incomplete']++;

            if (!$result['answered']) {
                $stats['failed']++;
                if (++$silent >= self::SILENT_STOP) {
                    $stopped = 'Novoton did not answer for ' . self::SILENT_STOP . ' hotels in a row';
                    break;
                }
                continue;
            }
            $silent = 0;
            // A category that could not be made is not Novoton's to answer.
            if (array_diff($result['missing'], [ProductCompleter::CATEGORY]) !== []) {
                $tried[$hotelId] = $today;
            } else {
                unset($tried[$hotelId]);
            }
        }
        $this->saveTried($tried);
        CoreFeatureMapper::clearCache();

        $this->output('');
        if ($stopped !== '') {
            $this->output("Stopped: {$stopped}.");
        }
        $this->output("Done: {$stats['processed']} products, {$stats['completed']} complete, {$stats['incomplete']} still missing something, {$stats['skipped']} skipped, {$stats['failed']} without a full answer. Left for the next run: {$stats['left']}.");
        $this->logComplete('complete_products', $stats);
        $this->logToSyncTable('complete_products', $stats['completed'], $stats['failed']);
        if ($silent >= self::SILENT_STOP) {
            return ['success' => false, 'error' => "Stopped: {$stopped}", 'stats' => $stats];
        }

        return ['success' => true, 'stats' => $stats];
    }

    /**
     * Every product with a Novoton code, live ones first, by hotel id. Of
     * two with one code, the first.
     *
     * @return array<array-key, array{product_id: int, incomplete: bool}>
     */
    private function products(ProductCompleter $completer, string $hotelId): array
    {
        $products = [];
        foreach (TypeCoerce::toRowList(db_get_array(
            "SELECT p.product_id, p.product_code, {$completer->incompleteSql()} AS incomplete FROM ?:products p
             WHERE p.product_code LIKE ?l ORDER BY (p.status = 'A') DESC, p.product_id",
            self::CODE_PREFIX . ($hotelId !== '' ? $hotelId : '%'),
        )) as $row) {
            $id = substr(TypeCoerce::toString($row['product_code'] ?? ''), strlen(self::CODE_PREFIX));
            if ($id !== '') {
                $products[$id] ??= ['product_id' => TypeCoerce::toInt($row['product_id'] ?? 0), 'incomplete' => !empty($row['incomplete'])];
            }
        }

        return $products;
    }

    /**
     * The hotels' rows, in the order asked.
     *
     * @param list<string> $hotelIds
     *
     * @return array<array-key, array<string, mixed>> hotel id => row
     */
    private function hotels(array $hotelIds): array
    {
        $rows = [];
        foreach (array_chunk($hotelIds, 500) as $chunk) {
            foreach (TypeCoerce::toRowList(db_get_array(
                'SELECT hotel_id, product_id, hotel_name, city, region, country, hotel_type, star_rating,
                        property_type, is_adults_only, latitude, longitude
                 FROM ?:novoton_hotels WHERE hotel_id IN (?a)',
                $chunk,
            )) as $row) {
                $rows[TypeCoerce::toString($row['hotel_id'] ?? '')] = $row;
            }
        }

        $ordered = [];
        foreach ($hotelIds as $id) {
            if (isset($rows[$id])) {
                $ordered[$id] = $rows[$id];
            }
        }

        return $ordered;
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
        Container::getInstance()->hotelRepository()->linkToProduct(TypeCoerce::toString($hotel['hotel_id'] ?? ''), $productId);

        return true;
    }

    protected function syncFacilities(string $hotelId): void
    {
        fn_novoton_holidays_sync_hotel_facilities($hotelId);
    }

    /** @param array<string, mixed> $hotel */
    protected function applyFeatures(int $productId, string $hotelId, array $hotel): void
    {
        $container = Container::getInstance();
        $this->assignFeatures($productId, $hotelId, $hotel, $container->featureMapper(), $container->novotonNormalizer(), $container->facilityRepository());
    }

    protected function pause(): void
    {
        usleep(Constants::API_DELAY_NORMAL);
    }

    /** @return array<array-key, string> hotel id => Y-m-d */
    protected function loadTried(): array
    {
        $stored = function_exists('fn_get_storage_data') ? json_decode(TypeCoerce::toString(fn_get_storage_data(self::TRIED_KEY)), true) : null;

        return is_array($stored) ? array_map(TypeCoerce::toString(...), $stored) : [];
    }

    /** @param array<array-key, string> $tried */
    protected function saveTried(array $tried): void
    {
        if (function_exists('fn_set_storage_data')) {
            fn_set_storage_data(self::TRIED_KEY, (string) json_encode($tried, JSON_FORCE_OBJECT));
        }
    }

    /** @param list<string> $fields */
    private static function names(array $fields): string
    {
        return implode(', ', array_map(static fn (string $field): string => self::LABELS[$field] ?? $field, $fields));
    }
}
