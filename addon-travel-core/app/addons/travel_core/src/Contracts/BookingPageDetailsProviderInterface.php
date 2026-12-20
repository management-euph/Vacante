<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Contracts;

/**
 * What a provider adds to a booking's own page (travel_bookings.view) and
 * never to the bookings list, which asks getDisplayData() of
 * BookingAdminProviderInterface for every row: whatever costs a lookup per
 * booking or is too big for a list row.
 *
 * Optional: an admin provider implements it next to
 * BookingAdminProviderInterface; the page asks only the ones that do.
 */
interface BookingPageDetailsProviderInterface
{
    /**
     * - supplier_rooms: each room as the supplier names it, in room order,
     *   for a booking no order holds yet (an order's booking card carries
     *   its own); the page also marks them among the hotel's rooms;
     * - ids: the supplier's identifiers for the booking, named and explained
     *   (hint: when an empty one fills in), each replacing the display field
     *   it reads (field);
     * - technical: the booking's exchange with the supplier, rows of the
     *   page's technical details (ViewModels\BookingTechnicalPanel). A row's
     *   kind says what it is:
     *   - note: the booking's note (why it was not sent, the API's error),
     *     with what it means (explain) and, when the booking was not sent,
     *     why in a few words (reason);
     *   - rooms: the hotel's rooms as the supplier names them (items), from
     *     its name (the source, e.g. hotelinfo);
     *   - data, request, answer: the booking data the request is built from,
     *     the request (masked: its login hidden) and the supplier's answer,
     *     each in its format (json, xml, text) under its technical name;
     *   - none: a plain field, or raw data when preformatted (is_pre).
     *   Labels, hints, explanations and reasons arrive translated.
     *
     * @param string $providerBookingId The provider_booking_id from travel_bookings
     * @return array{
     *     supplier_rooms?: list<string>,
     *     ids?: list<array{field: string, name: string, label: string, value: string, hint: string}>,
     *     technical?: list<array{
     *         label: string,
     *         value: string,
     *         is_pre: bool,
     *         kind?: string,
     *         name?: string,
     *         format?: string,
     *         masked?: bool,
     *         items?: list<string>,
     *         explain?: string,
     *         reason?: string,
     *     }>,
     * }
     */
    public function getPageDetails(string $providerBookingId): array;
}
