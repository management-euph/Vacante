<?php

declare(strict_types=1);

namespace Tygh\Addons\NovotonHolidays\Services;

use Tygh\Addons\NovotonHolidays\Repository\BookingRepository;
use Tygh\Addons\TravelCore\Helpers\TypeCoerce;
use Tygh\Addons\TravelCore\TravelConstants;

/**
 * What only the novoton booking row knows about an order line, for travel
 * core's order booking card (TravelProviderRegistry::setOrderCardResolver):
 *
 *  - the supplier reference: the confirmation, else the invoice (IdNum), else
 *    the resinfo ResNum — "NT …", as the bookings grid shows it;
 *  - why a booking failed: the submission writes the API error to `notes`;
 *  - the offer's own remarks ("remark", "important") the line carries;
 *  - the package the hotel was sold in ("ADMIRAL ***** +BEACH");
 *  - each room as Novoton names it, IdRoom and Type
 *    ("QUAT 2+2 FRENCH BALCONY (QUATRIPLE)"), for the admin card;
 *  - each room's board as Novoton sells it, for the admin card: the code of
 *    the meal served ("BO", "BB" for "BO + BB"), or the package when the
 *    plan comes spelled out with no code ("Accommodation only" on the
 *    "Q-B2B Rate"), so the admin reads "Doar cazare (Q-B2B Rate)".
 */
final class OrderCardFacts
{
    /** Markup that separates text (a space is left where it was). */
    private const string BLOCK_TAGS = 'p|br|div|li|ul|ol|h[1-6]|tr|td|th|table|tbody|thead';
    /** Markup inside a sentence. */
    private const string INLINE_TAGS = 'b|i|u|em|strong|span|a|font|small|sup|sub';

    public function __construct(
        private readonly ?BookingRepository $repo = null,
        private readonly ?SupplierRoomLabels $rooms = null,
    ) {
    }

    /**
     * @param array<string, mixed> $extra an order line's extra
     * @return array<string, mixed> empty when the line is not novoton's
     */
    public function facts(array $extra): array
    {
        if (empty($extra['novoton_booking'])) {
            return [];
        }
        $id = TypeCoerce::toInt($extra['novoton_booking_id'] ?? 0);
        $row = $id > 0 ? ($this->repo ?? new BookingRepository())->findById($id) : null;
        $facts = self::fromRow($extra, $id, $row);

        $rooms = ($this->rooms ?? new SupplierRoomLabels())->labels(
            TypeCoerce::toString($extra['hotel_id'] ?? ''),
            SupplierRoomLabels::roomIds($extra['rooms_data'] ?? null, TypeCoerce::toString($extra['room_id'] ?? '')),
        );
        if ($rooms !== []) {
            $facts['supplier_rooms'] = $rooms;
        }
        $boards = self::supplierBoards($extra);
        if (array_filter($boards, static fn (string $b): bool => $b !== '') !== []) {
            $facts['supplier_boards'] = $boards;
        }

        return $facts;
    }

    /**
     * Each room's board as Novoton sells it, in room order: the code of the
     * meal served (the supplement's when there is one: "BO" + "BB" is "BB"),
     * else — a plan spelled out with no code, "Accommodation only" — the
     * room's package ("Q-B2B Rate"); '' when neither is known.
     *
     * @param array<string, mixed> $extra an order line's extra
     * @return list<string>
     */
    public static function supplierBoards(array $extra): array
    {
        $roomsData = $extra['rooms_data'] ?? null;
        if (is_string($roomsData)) {
            $roomsData = json_decode($roomsData, true);
        }
        $rooms = TypeCoerce::toRowList($roomsData);
        if ($rooms === []) {
            $rooms = [[]];
        }

        return array_map(static function (array $room) use ($extra): string {
            $ext = trim(TypeCoerce::toString($room['ext_board_id'] ?? ($room === [] ? $extra['ext_board_id'] ?? '' : '')));
            $code = $ext !== '' ? $ext : trim(TypeCoerce::toString($room['board_id'] ?? $extra['board_id'] ?? ''));
            if ($code === '' || preg_match('/\p{Ll}/u', $code) !== 1) {
                return $code;
            }
            $package = trim(TypeCoerce::toString($room['package_name'] ?? ''));

            return $package !== '' ? $package : trim(TypeCoerce::toString($extra['package_name'] ?? ''));
        }, $rooms);
    }

    /**
     * @param array<string, mixed> $extra
     * @param array<string, mixed>|null $row ?:novoton_bookings row
     * @return array<string, mixed>
     */
    public static function fromRow(array $extra, int $bookingId, ?array $row): array
    {
        $notes = array_values(array_filter(array_map(
            self::plainText(...),
            [$extra['important'] ?? '', $extra['remark'] ?? ''],
        ), static fn (string $v): bool => $v !== ''));
        $facts = [
            'provider_booking_id' => $bookingId > 0 ? (string) $bookingId : '',
            'note' => implode(' · ', array_unique($notes)),
            'package' => trim(TypeCoerce::toString($extra['package_name'] ?? '')),
        ];
        if ($row === null) {
            return $facts;
        }
        $reference = '';
        foreach (['novoton_confirm_id', 'novoton_invoice_id', 'novoton_res_num'] as $column) {
            $candidate = trim(TypeCoerce::toString($row[$column] ?? ''));
            if ($candidate !== '') {
                $reference = $candidate;
                break;
            }
        }
        $status = strtolower(TypeCoerce::toString($row['status'] ?? ''));
        $facts['reference'] = $reference !== '' ? 'NT ' . $reference : '';
        $facts['status'] = $status;
        // What Novoton charges: its answer's price, else the offer's price
        // before our commission.
        $supplier = TypeCoerce::toFloat($row['api_price'] ?? 0);
        if ($supplier <= 0) {
            $supplier = TypeCoerce::toFloat($row['base_price'] ?? 0);
        }
        if ($supplier > 0) {
            $facts['supplier_price'] = ['amount' => $supplier, 'currency' => strtoupper(TypeCoerce::toString($row['currency'] ?? 'EUR'))];
        }
        if ($status === TravelConstants::STATUS_FAILED) {
            $error = trim((string) preg_replace('/\s+/u', ' ', strip_tags(TypeCoerce::toString($row['notes'] ?? ''))));
            $facts['error'] = mb_strlen($error, 'UTF-8') > 300 ? mb_substr($error, 0, 299, 'UTF-8') . '…' : $error;
        }

        return $facts;
    }

    /**
     * The offer's remark as plain text. Novoton sends it with its markup
     * escaped and the ampersands lost ("lt;pgt;Late check-inlt;/pgt;",
     * "Bamp;B", "Copii gt; 12 ani"), sometimes properly escaped ("B&amp;B",
     * "&lt;br /&gt;"): drop the tags in either form — a paragraph or line
     * break leaves a space — and decode the rest. Only a known tag name
     * closed by "gt;" is markup; "amp;" is an ampersand on its own or
     * between two words' letters, and "lt;"/"gt;" on their own between
     * spaces, so "1 adult; children free" and "beach camp; quiet" stay as
     * written.
     */
    public static function plainText(mixed $value): string
    {
        $tag = self::tagGap(...);
        $text = (string) preg_replace_callback(
            '/(?<!&)lt;\/?(' . implode('|', [self::BLOCK_TAGS, self::INLINE_TAGS]) . ')(?=[\s\/]|gt;)[^<>]{0,200}?gt;/i',
            $tag,
            TypeCoerce::toString($value),
        );
        $text = (string) preg_replace(
            ['/(?<![\p{L}\p{N}&])amp;|(?<=[\p{L}\p{N}])amp;(?=[\p{L}\p{N}])/u', '/(?<=\s)gt;(?=\s)/u', '/(?<=\s)lt;(?=\s)/u'],
            ['&', '>', '<'],
            $text,
        );
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = (string) preg_replace_callback('/<\/?([a-z][a-z0-9]*)\b[^<>]*>/i', $tag, $text);

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    /**
     * What a dropped tag leaves: a space where it separated text.
     *
     * @param array<array-key, string> $m preg match, [1] = the tag name
     */
    private static function tagGap(array $m): string
    {
        return preg_match('/^(' . self::BLOCK_TAGS . ')$/i', $m[1] ?? '') === 1 ? ' ' : '';
    }
}
