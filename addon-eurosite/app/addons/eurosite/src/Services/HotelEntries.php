<?php

declare(strict_types=1);

namespace Tygh\Addons\Eurosite\Services;

use Tygh\Addons\TravelCore\Helpers\TypeCoerce;

/**
 * One product per hotel. Eurosite lists many hotels twice: their own entry
 * ("CONDOR") and the one through the hotel's channel manager ("CONDOR CM"),
 * each with its own offers. The shop sells the hotel from the entry without
 * CM, and from the CM one only when the other is missing or has no Immediate
 * offer.
 *
 * Two entries are one hotel when the tour operator, the destination and the
 * name without CM (HotelName::key()) are the same. Once one of them is a
 * product, made here or imported, the other does not become one, whatever
 * their offers do later: the hotel keeps the page it has. A product deleted
 * by hand no longer counts.
 *
 * Pure: HotelRepository::entriesFor() reads what it decides from.
 */
final class HotelEntries
{
    /** @var array<string, array<string, array{cm: bool, first: bool, product: bool}>> hotel => its entries, by hotel code */
    private readonly array $hotels;

    /**
     * @param list<array{tourop_code: string, product_code: string, city_code: string, name: string, listed: bool, availability: string, has_product: bool}> $entries every entry of the destinations asked about
     */
    public function __construct(array $entries)
    {
        $hotels = [];
        foreach ($entries as $entry) {
            $hotels[self::hotelOf($entry)][$entry['product_code']] = [
                'cm' => HotelName::isChannelManager($entry['name']),
                // Sells at once, or was never checked: then its CM entry
                // waits for the check to say.
                'first' => $entry['listed'] && in_array($entry['availability'], ['IM', ''], true),
                'product' => $entry['has_product'],
            ];
        }
        $this->hotels = $hotels;
    }

    /**
     * Why this entry must not become a product, for its hotel's other entry;
     * '' when nothing speaks against it.
     *
     * @param array<string, mixed> $hotel an eurosite_hotels row
     */
    public function skipReason(array $hotel): string
    {
        $entries = $this->hotels[self::hotelOf($hotel)] ?? [];
        if ($entries[TypeCoerce::toString($hotel['product_code'] ?? '')]['product'] ?? false) {
            return ''; // its own product is there, not linked yet: it only gets the link
        }
        $cm = HotelName::isChannelManager(TypeCoerce::toString($hotel['name'] ?? ''));
        $others = array_filter($entries, static fn (array $entry): bool => $entry['cm'] !== $cm);
        if (in_array(true, array_column($others, 'product'), true)) {
            return 'other_entry_product';
        }

        return $cm && in_array(true, array_column($others, 'first'), true) ? 'other_entry' : '';
    }

    /** @param array<string, mixed> $entry */
    private static function hotelOf(array $entry): string
    {
        return implode('|', [
            strtoupper(TypeCoerce::toString($entry['tourop_code'] ?? '')),
            strtoupper(TypeCoerce::toString($entry['city_code'] ?? '')),
            HotelName::key(TypeCoerce::toString($entry['name'] ?? '')),
        ]);
    }
}
