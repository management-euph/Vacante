<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\ViewModels;

/**
 * The hotel's identity on the guest booking forms: name (linked to the
 * product page when known), star rating, sanitized location line and the
 * always-present map link. Built by HotelHeaderFactory and handed to each
 * supplier's sidebar builder, which shows it in the booking sidebar
 * (components/booking_sidebar.tpl), so every supplier derives the same five
 * fields the same way.
 */
final class HotelHeaderViewModel
{
    public readonly string $name;
    public readonly int $stars;
    public readonly string $locationLine;
    public readonly string $mapUrl;
    public readonly int $productId;

    public function __construct(
        string $name,
        int $stars,
        string $locationLine,
        string $mapUrl,
        int $productId,
    ) {
        $this->name = trim($name) !== '' ? $name : 'Hotel';
        $this->stars = min(5, max(0, $stars));
        $this->locationLine = $locationLine;
        $this->mapUrl = $mapUrl;
        $this->productId = max(0, $productId);
    }
}
