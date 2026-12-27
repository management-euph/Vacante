<?php

declare(strict_types=1);

namespace Tygh\Addons\Eurosite\Tests\Support;

use Tygh\Addons\Eurosite\Services\SellingPrice;
use Tygh\Addons\TravelCore\Services\CommissionCalculator;

/**
 * The shop's prices with a commission named in the test, instead of the
 * add-on's settings (SellingPrice::forStore()). Unrounded unless asked, so
 * an expected price is Eurosite's times the commission.
 */
final class Prices
{
    public static function with(float $commission, bool $wholeUnits = false): SellingPrice
    {
        return new SellingPrice(new CommissionCalculator($commission, $wholeUnits ? 'Y' : 'N'));
    }

    /** Eurosite's own prices. */
    public static function net(): SellingPrice
    {
        return self::with(0.0);
    }
}
