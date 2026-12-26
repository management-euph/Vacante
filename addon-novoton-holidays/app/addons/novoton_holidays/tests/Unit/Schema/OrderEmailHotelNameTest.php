<?php

declare(strict_types=1);

namespace Tygh\Addons\NovotonHolidays\Tests\Unit\Schema;

use PHPUnit\Framework\TestCase;

/**
 * The order e-mail names the hotel as the store and the order do ("Admiral
 * Hotel"): by the order row's product, as plain text. Novoton's own name
 * ("ADMIRAL") only stands in when the row has no product name.
 */
final class OrderEmailHotelNameTest extends TestCase
{
    public function testTheProductsNameComesBeforeTheSuppliers(): void
    {
        $tpl = (string) file_get_contents(
            dirname(__DIR__, 6) . '/design/backend/mail/templates/addons/novoton_holidays/hooks/orders/product_info.post.tpl',
        );

        $product = strpos($tpl, '{$hotel_display = $oi.product|default:""|strip_tags:false|unescape:"htmlall"|trim}');
        $fallback = strpos($tpl, '{if !$hotel_display && $oi.extra.hotel_name}');
        $printed = strpos($tpl, "<strong>{\$hotel_display|escape:'html'}");
        self::assertNotFalse($product);
        self::assertNotFalse($fallback);
        self::assertNotFalse($printed);
        self::assertTrue($product < $fallback && $fallback < $printed);
        self::assertSame(2, substr_count($tpl, 'extra.hotel_name'), 'only as the fallback');
    }
}
