<?php

declare(strict_types=1);

namespace Tygh\Addons\Eurosite\Services;

use Tygh\Addons\TravelCore\Helpers\TypeCoerce;
use Tygh\Addons\TravelCore\Services\ProductGaps;

/**
 * Fills what a Eurosite hotel's product is missing: page title, meta fields,
 * description and name in every store language, category, pictures and
 * quantity, then its price and features. For products that exist before the
 * add-on fills them, such as a CSV import that brought only the product code
 * and the SEO name from an old store; EurositeProductFactory::create() fills
 * the ones the add-on makes itself.
 *
 * What is empty, and that nothing else is touched (the SEO name least of
 * all), is Travel Core's ProductGaps, shared with Novoton's job.
 *
 * {{name}} in the templates is the name the product already has: Eurosite
 * writes most in capitals, some with "CM" (its channel manager) behind them
 * ("BULEVARD CM"), and the page title must read as the product does.
 */
class ProductCompleter
{
    public const string CATEGORY = 'category';

    public const string IMAGES = 'images';

    public const string QUANTITY = 'quantity';

    private readonly ProductGaps $gaps;

    public function __construct(private readonly EurositeProductFactory $factory)
    {
        $this->gaps = new ProductGaps('eurosite');
    }

    /**
     * SQL: product p has something this class fills; the category counts
     * while there is a root category to put it under.
     */
    public function incompleteSql(): string
    {
        return $this->gaps->incompleteSql(ConfigProvider::getHotelsCategoryId() > 0);
    }

    /**
     * @param array<string, mixed> $hotel a HotelRepository details row
     *
     * @return array{filled: list<string>, missing: list<string>} what was filled, and what is still empty
     */
    public function complete(array $hotel, int $productId): array
    {
        ['filled' => $filled, 'missing' => $missing] = $this->completeTexts($hotel, $productId);

        if (ConfigProvider::getHotelsCategoryId() > 0 && !$this->gaps->hasCategory($productId)) {
            $categoryId = $this->factory->categoryFor($hotel);
            if ($categoryId > 0) {
                $this->gaps->putInCategory($productId, $categoryId);
                $filled[] = self::CATEGORY;
            } else {
                $missing[] = self::CATEGORY;
            }
        }

        $stocked = TypeCoerce::toInt(db_query(
            'UPDATE ?:products SET amount = ?i WHERE product_id = ?i AND amount = 0',
            EurositeProductFactory::QUANTITY,
            $productId,
        ));
        if ($stocked > 0) {
            $filled[] = self::QUANTITY;
        }

        // The price, the pictures (only while it has none) and the features,
        // as the nightly update does them.
        $refreshed = $this->factory->refresh(['product_id' => $productId] + $hotel);
        array_push($filled, ...array_values(array_intersect($refreshed, ['price', self::IMAGES])));
        if (!$this->gaps->hasPhotos($productId)) {
            $missing[] = self::IMAGES;
        }

        return ['filled' => $filled, 'missing' => $missing];
    }

    /**
     * @param array<string, mixed> $hotel
     *
     * @return array{filled: list<string>, missing: list<string>}
     */
    private function completeTexts(array $hotel, int $productId): array
    {
        $code = EurositeProductFactory::productCode(
            TypeCoerce::toString($hotel['tourop_code'] ?? ''),
            TypeCoerce::toString($hotel['product_code'] ?? ''),
        );
        $languages = EurositeProductFactory::languages();
        $rows = $this->gaps->texts($productId, $code, $languages);

        $placeholders = EurositeProductFactory::placeholders($hotel, SellingPrice::forStore());
        $names = array_filter(array_column($rows, 'product'), static fn (string $name): bool => $name !== '');
        // A language without a name takes the one the product has in another,
        // the store's own language first.
        $name = ($rows[$languages[0]]['product'] ?? '') ?: (reset($names) ?: TypeCoerce::toString($placeholders['name']));

        return $this->gaps->fillTexts(
            $productId,
            $code,
            $code,
            $rows,
            static fn (string $langCode): array => ['name' => ($rows[$langCode]['product'] ?? '') ?: $name] + $placeholders,
            ['product' => $name, 'full_description' => TypeCoerce::toString($placeholders['description'])],
        );
    }
}
