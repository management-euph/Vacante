<?php

declare(strict_types=1);

namespace Tygh\Addons\NovotonHolidays\Services;

use Tygh\Addons\NovotonHolidays\Api\Contracts\HotelApiClientInterface;
use Tygh\Addons\NovotonHolidays\Api\Refusal;
use Tygh\Addons\NovotonHolidays\Helpers\HotelDescription;
use Tygh\Addons\NovotonHolidays\Helpers\ProductFactory;
use Tygh\Addons\NovotonHolidays\Services\Categories\HotelCategoryResolver;
use Tygh\Addons\TravelCore\Helpers\TypeCoerce;
use Tygh\Addons\TravelCore\Services\ProductGaps;

/**
 * Fills what a hotel's product is missing: name, page title, meta fields and
 * description in every store language, category and photos. For products that
 * exist before the add-on fills them, such as a CSV import that brought only
 * the product code and the SEO name from an old store.
 *
 * What is empty, and that nothing else is touched (the SEO name least of
 * all), is Travel Core's ProductGaps; the texts, category and photos are
 * Novoton's. The status, price and quantity are left alone too.
 */
class ProductCompleter
{
    /** ?:product_descriptions columns filled, in the order they are reported. */
    public const array TEXT_FIELDS = ProductGaps::TEXT_FIELDS;

    public const string CATEGORY = 'category';

    public const string PHOTOS = 'photos';

    private readonly ProductGaps $gaps;

    public function __construct(
        private readonly HotelApiClientInterface $api,
        private readonly HotelCategoryResolver $categories,
        private readonly ?HotelImageSync $photos = null,
    ) {
        $this->gaps = new ProductGaps('novoton_holidays');
    }

    /**
     * SQL: product p has something this class fills; the category counts
     * while there is a root category to put it under.
     */
    public function incompleteSql(): string
    {
        return $this->gaps->incompleteSql($this->hasRoot());
    }

    /**
     * @param array<string, mixed> $hotel its ?:novoton_hotels row
     *
     * @return array{filled: list<string>, missing: list<string>, answered: bool}
     *                                                                            what was filled, what is still empty, and whether Novoton
     *                                                                            answered everything it was asked
     */
    public function complete(array $hotel, int $productId): array
    {
        $texts = $this->completeTexts($hotel, $productId);
        $category = $this->completeCategory($hotel, $productId);
        $photos = $this->completePhotos(TypeCoerce::toString($hotel['hotel_id'] ?? ''), $productId);

        return [
            'filled' => [...$texts['filled'], ...$category['filled'], ...$photos['filled']],
            'missing' => [...$texts['missing'], ...$category['missing'], ...$photos['missing']],
            'answered' => $texts['answered'] && $photos['answered'],
        ];
    }

    /**
     * @param array<string, mixed> $hotel
     *
     * @return array{filled: list<string>, missing: list<string>, answered: bool}
     */
    private function completeTexts(array $hotel, int $productId): array
    {
        $hotelId = TypeCoerce::toString($hotel['hotel_id'] ?? '');
        $code = 'NVT' . $hotelId;
        $rows = $this->gaps->texts($productId, $code, ProductFactory::otherStorefrontLanguages(''));

        $answered = true;
        $description = '';
        if (array_filter($rows, static fn (array $row): bool => $row['full_description'] === '') !== []) {
            try {
                $reply = $this->api->getHotelDescription($hotelId, 'UK');
                $answered = Refusal::reason($reply) === null;
                $description = $answered ? HotelDescription::fromResponse($reply) : '';
            } catch (\Exception $e) {
                $answered = false;
                self::log("description of hotel {$hotelId}", $e);
            }
        }

        $name = TypeCoerce::toString($hotel['hotel_name'] ?? '');
        $displayName = function_exists('fn_novoton_holidays_format_hotel_display_name')
            ? TypeCoerce::toString(fn_novoton_holidays_format_hotel_display_name($name, TypeCoerce::toString($hotel['property_type'] ?? '')))
            : $name;
        $placeholders = ProductFactory::buildNovotonPlaceholders($hotel, $displayName, $description);

        $texts = $this->gaps->fillTexts($productId, $code, $hotelId, $rows, static fn (): array => $placeholders, [
            'product' => $displayName,
            'full_description' => $description,
        ]);

        return [...$texts, 'answered' => $answered];
    }

    /**
     * {root} › {country} › {resort}, for a product in no category.
     *
     * @param array<string, mixed> $hotel
     *
     * @return array{filled: list<string>, missing: list<string>}
     */
    private function completeCategory(array $hotel, int $productId): array
    {
        if (!$this->hasRoot() || $this->gaps->hasCategory($productId)) {
            return ['filled' => [], 'missing' => []];
        }
        $categoryId = $this->categories->categoryFor(TypeCoerce::toString($hotel['country'] ?? ''), TypeCoerce::toString($hotel['city'] ?? ''));
        if ($categoryId <= 0) {
            return ['filled' => [], 'missing' => [self::CATEGORY]];
        }
        $this->gaps->putInCategory($productId, $categoryId);

        return ['filled' => [self::CATEGORY], 'missing' => []];
    }

    /**
     * Novoton's photos, for a product with no image at all.
     *
     * @return array{filled: list<string>, missing: list<string>, answered: bool}
     */
    private function completePhotos(string $hotelId, int $productId): array
    {
        if ($this->gaps->hasPhotos($productId)) {
            return ['filled' => [], 'missing' => [], 'answered' => true];
        }

        try {
            $paths = HotelImageSync::paths($this->api->getHotelImages($hotelId));
            $added = ($this->photos ?? new HotelImageSync())->sync($hotelId, $productId, $paths, date('Y-m-d H:i:s'))['added'];
        } catch (\Exception $e) {
            self::log("photos of hotel {$hotelId}", $e);

            return ['filled' => [], 'missing' => [self::PHOTOS], 'answered' => false];
        }

        return $added > 0
            ? ['filled' => [self::PHOTOS], 'missing' => [], 'answered' => true]
            : ['filled' => [], 'missing' => [self::PHOTOS], 'answered' => $paths !== null];
    }

    private function hasRoot(): bool
    {
        return $this->categories->rootProblem() === HotelCategoryResolver::ROOT_OK;
    }

    private static function log(string $what, \Exception $e): void
    {
        fn_log_event('general', 'runtime', ['message' => "Novoton: no answer for the {$what}", 'error' => $e->getMessage()]);
    }
}
