<?php

declare(strict_types=1);

namespace Tygh\Addons\NovotonHolidays\Services;

use Tygh\Addons\TravelCore\Helpers\TypeCoerce;

/**
 * A booking's exchange with Novoton, as its admin page shows it under the
 * technical details (BookingPageDetailsProviderInterface): the booking's
 * notes (why it was not sent, the API's error) and what they mean, the
 * rooms of its hotel, the booking data, the reservation request built from
 * it and Novoton's answer; and Novoton's identifiers for the booking.
 *
 * The request itself is not stored: ?:novoton_bookings.api_request holds
 * the data createReservation() is given, so the request is built again
 * from it as it is sent (ReservationApiClient::generateReservationXml),
 * its login masked. The answer is the summary submitAndRecordBooking()
 * keeps: IdNum, Price, Currency, Quota, Status.
 */
final class ReservationExchange
{
    /**
     * How the notes of a booking start when it was saved without being sent
     * (BookingSubmissionService, BookingRecordBuilder: the API switched off
     * in the settings, disable_api_submission).
     */
    private const string API_OFF = 'API submission disabled';

    /** @var \Closure(array<string, mixed>): string booking data => hotel_res_RQ, login masked */
    private readonly \Closure $request;

    private readonly SupplierRoomLabels $rooms;

    /**
     * @param (\Closure(array<string, mixed>): string)|null $request default: the API's reservations client
     */
    public function __construct(?\Closure $request = null, ?SupplierRoomLabels $rooms = null)
    {
        $this->request = $request ?? self::built(...);
        $this->rooms = $rooms ?? new SupplierRoomLabels();
    }

    /**
     * The notes, the hotel's rooms, then the exchange in the order it
     * happens: the data, the request, the answer. A row without a value
     * shows as empty.
     *
     * @param array<string, mixed> $booking ?:novoton_bookings row
     * @return list<array{label: string, value: string, is_pre: bool, kind: string, name?: string, format?: string, masked?: bool, items?: list<string>, explain?: string, reason?: string}>
     */
    public function rows(array $booking): array
    {
        $data = self::decoded($booking['api_request'] ?? null);
        $notes = trim(TypeCoerce::toString($booking['notes'] ?? ''));
        $apiOff = str_starts_with($notes, self::API_OFF);
        $rooms = $this->rooms->hotelRooms(TypeCoerce::toString($booking['hotel_id'] ?? ''));
        [$request, $built] = $data !== [] ? $this->request($data) : ['', false];
        $answer = self::pretty($booking['api_response'] ?? null);

        return [
            self::row('novoton_holidays.bv_notes', $notes, 'note') + [
                'explain' => $apiOff ? TypeCoerce::toString(__('novoton_holidays.bv_note_api_off')) : '',
                'reason' => $apiOff ? TypeCoerce::toString(__('novoton_holidays.bv_reason_api_off')) : '',
            ],
            self::row('novoton_holidays.bv_hotel_rooms', implode(' · ', $rooms), 'rooms') + ['name' => 'hotelinfo', 'items' => $rooms],
            self::row('novoton_holidays.bv_request_data', $data !== [] ? self::json($data) : '', 'data', true) + ['name' => 'api_request', 'format' => 'json'],
            self::row('novoton_holidays.bv_request', $request, 'request', true) + ['name' => 'hotel_res_RQ', 'format' => $built ? 'xml' : 'text', 'masked' => $built],
            self::row('novoton_holidays.bv_answer', $answer, 'answer', true) + [
                'name' => 'api_response',
                'format' => self::decoded($booking['api_response'] ?? null) !== [] ? 'json' : 'text',
            ],
        ];
    }

    /**
     * Novoton's identifiers for the booking, empty until Novoton answers:
     * its status, the invoice and the confirmation.
     *
     * @param array<string, mixed> $booking ?:novoton_bookings row
     * @return list<array{field: string, name: string, label: string, value: string, hint: string}>
     */
    public function ids(array $booking): array
    {
        $ids = [];
        foreach (['novoton_status' => 'status', 'novoton_invoice_id' => 'invoice_id', 'novoton_confirm_id' => 'confirm_id'] as $field => $name) {
            $ids[] = [
                'field' => $field,
                'name' => $name,
                'label' => TypeCoerce::toString(__('novoton_holidays.bv_id_' . $name)),
                'value' => trim(TypeCoerce::toString($booking[$field] ?? '')),
                'hint' => TypeCoerce::toString(__('novoton_holidays.bv_id_' . $name . '_hint')),
            ];
        }

        return $ids;
    }

    /**
     * The request, or why it could not be built (the API not set up): the
     * page shows it either way.
     *
     * @param array<string, mixed> $data
     * @return array{0: string, 1: bool} the text, and whether it is the request
     */
    private function request(array $data): array
    {
        try {
            return [($this->request)($data), true];
        } catch (\Throwable $e) {
            return [TypeCoerce::toString(__('novoton_holidays.bv_request_unavailable', ['[error]' => $e->getMessage()])), false];
        }
    }

    /**
     * The request as the store's own Novoton API client builds it.
     *
     * @param array<string, mixed> $data
     */
    private static function built(array $data): string
    {
        return Container::getInstance()->novotonApi()->reservations()->generateReservationXml($data);
    }

    /**
     * A JSON column's value as an array; [] when empty or not JSON.
     *
     * @return array<string, mixed>
     */
    private static function decoded(mixed $value): array
    {
        if (is_string($value)) {
            $value = json_decode($value, true);
        }

        return TypeCoerce::toStringMap($value);
    }

    /** A JSON column, pretty; a value that is not JSON as it is. */
    private static function pretty(mixed $value): string
    {
        $decoded = self::decoded($value);
        if ($decoded !== []) {
            return self::json($decoded);
        }
        $text = is_string($value) ? trim($value) : '';

        return in_array($text, ['null', '[]', '{}'], true) ? '' : $text;
    }

    /** @param array<string, mixed> $value */
    private static function json(array $value): string
    {
        return (string) json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** @return array{label: string, value: string, is_pre: bool, kind: string} */
    private static function row(string $key, string $value, string $kind, bool $isPre = false): array
    {
        return ['label' => TypeCoerce::toString(__($key)), 'value' => $value, 'is_pre' => $isPre && $value !== '', 'kind' => $kind];
    }
}
