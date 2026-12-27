<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\Schema;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\TravelCore\Tests\Support\TemplateSource;

/**
 * Pins the hotel's name in the booking details an order e-mail prints
 * (design/backend/mail/…/components/order_booking_details.tpl): the caller
 * may hand it the store's own (booking_hotel_name), so the customer reads
 * the name they booked under; without it the partial prints the name on the
 * order, the supplier's, as it always did.
 */
final class OrderBookingDetailsMailTest extends TestCase
{
    private static function partial(): string
    {
        return TemplateSource::code(dirname(__DIR__, 6) . '/design/backend/mail/templates/addons/travel_core/components/order_booking_details.tpl');
    }

    /** @return array<string, string> the partial's blocks for a booking, by condition */
    private static function blocks(): array
    {
        $booking = null;
        foreach (TemplateSource::parts(self::partial()) as $part) {
            if (str_starts_with($part, '{if $_be}')) {
                $booking = TemplateSource::branches($part)['if $_be'];
            }
        }
        self::assertIsString($booking);
        $blocks = [];
        foreach (TemplateSource::parts($booking) as $part) {
            if (str_starts_with($part, '{if ')) {
                $blocks += TemplateSource::branches($part);
            }
        }

        return $blocks;
    }

    public function testTheNameHandedInComesBeforeTheOrdersOwn(): void
    {
        self::assertStringContainsString("{\$_hotel = \$booking_hotel_name|default:\$_be.hotel_name|default:''}", self::partial());
        self::assertSame(1, substr_count(self::partial(), '$_be.hotel_name'), 'the name on the order is only the second choice');

        $line = self::blocks()['if $_hotel'] ?? '';
        self::assertStringStartsWith("<strong>{__(\"`\$_bp`.hotel\")}:</strong> {\$_hotel|escape:'html'}", $line, 'and printed escaped');
        self::assertSame(1, substr_count(self::partial(), '{$_hotel|'), 'once');
    }

    /** The place after the name is the booking's, whichever name stands before it. */
    public function testThePlaceAfterTheNameStays(): void
    {
        $line = self::blocks()['if $_hotel'] ?? '';

        self::assertStringContainsString("{if \$_loc_style === 'paren' && \$_be.hotel_city} ({\$_be.hotel_city|escape:'html'})", $line);
        self::assertStringContainsString("{elseif \$_loc_style === 'inline'}", $line);
        self::assertStringContainsString("{if \$_be.hotel_country}, {\$_be.hotel_country|escape:'html'}{/if}", $line);
        self::assertStringEndsWith('<br>', $line);
    }
}
