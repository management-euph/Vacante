<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\Repository;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\TravelCore\Repository\FeatureMapRepository;
use Tygh\Addons\TravelCore\Tests\Support\DbStub;

/**
 * The features the hotel values are written to themselves: one row per
 * detail and feature, a single value by its name.
 */
final class FeatureMapValueFeaturesTest extends TestCase
{
    protected function tearDown(): void
    {
        DbStub::reset();
    }

    public function testOneRowPerDetailAndFeature(): void
    {
        $asked = '';
        DbStub::$getArray = static function (string $q) use (&$asked): array {
            $asked = $q;

            return [
                ['feature_type' => 'hotel_facility', 'cscart_feature_id' => '6', 'value_count' => '86', 'canonical_code' => 'aircon', 'display_name_en' => 'Air conditioning', 'display_name_ro' => 'Aer condiționat'],
                ['feature_type' => 'hotel_facility', 'cscart_feature_id' => '50', 'value_count' => '1', 'canonical_code' => 'spa', 'display_name_en' => 'Spa', 'display_name_ro' => 'Centru SPA'],
                ['feature_type' => 'resort', 'cscart_feature_id' => '31', 'value_count' => '1', 'canonical_code' => 'side', 'display_name_en' => 'Side', 'display_name_ro' => ' '],
                ['feature_type' => 'resort', 'cscart_feature_id' => '32', 'value_count' => '1', 'canonical_code' => 'code-only', 'display_name_en' => null, 'display_name_ro' => null],
            ];
        };

        self::assertSame(
            [
                ['feature_type' => 'hotel_facility', 'feature_id' => 6, 'values' => 86, 'name' => ''],
                ['feature_type' => 'hotel_facility', 'feature_id' => 50, 'values' => 1, 'name' => 'Centru SPA'],
                ['feature_type' => 'resort', 'feature_id' => 31, 'values' => 1, 'name' => 'Side'],
                ['feature_type' => 'resort', 'feature_id' => 32, 'values' => 1, 'name' => 'code-only'],
            ],
            (new FeatureMapRepository())->getValueFeatures('ro'),
            'the name in the admin\'s language, else in English, else the code',
        );
        self::assertStringContainsString("WHERE status = 'A' AND cscart_feature_id > 0", $asked, 'a disabled value is given to no hotel');
        self::assertSame('Spa', (new FeatureMapRepository())->getValueFeatures('en')[1]['name']);
    }
}
