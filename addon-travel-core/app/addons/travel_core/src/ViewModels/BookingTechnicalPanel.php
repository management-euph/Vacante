<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\ViewModels;

use Tygh\Addons\TravelCore\Helpers\TypeCoerce;

/**
 * The technical details of a booking's admin page (travel_bookings.view),
 * for every provider: everything the supplier keeps for the booking, what
 * was sent to it and what it answered, for troubleshooting.
 *
 *  - a summary for the panel's head: whether the booking reached the
 *    supplier (the page's banner) and why not, whether the supplier
 *    answered, how many of its fields are still empty;
 *  - the booking's note (why it was not sent, the API's error) with what it
 *    means, when the provider knows;
 *  - the supplier's fields as tiles, an empty one saying so: the provider's
 *    identifiers when it names them (BookingPageDetailsProviderInterface
 *    ids), then every other plain field it shows for the booking;
 *  - the exchange with the supplier as numbered steps, the booking data, the
 *    request, the answer, each in a code viewer (CodeLines); fields that
 *    hold a list or a record follow as raw data;
 *  - the hotel's rooms as the supplier names them, grouped by type, the
 *    booked ones marked;
 *  - all of it as plain text, to paste to the supplier's support.
 *
 * Provider rows (getPageDetails() technical) carry a kind: note, rooms,
 * data, request or answer; a row without one is a plain field, or raw data
 * when preformatted.
 *
 * Pure: the labels are the template's; only the provider's own (already
 * translated) labels, hints and explanations pass through.
 *
 * @phpstan-type Step array{
 *     id: string,
 *     number: int,
 *     kind: string,
 *     label: string,
 *     name: string,
 *     format: string,
 *     format_label: string,
 *     value: string,
 *     lines: list<list<array{t: string, c: string}>>,
 *     line_count: int,
 *     empty: bool,
 *     masked: bool,
 *     selected: bool,
 *     filename: string,
 * }
 * @phpstan-type Note array{text: string, explain: string, reason: string, tone: string}
 */
final class BookingTechnicalPanel
{
    public const string KIND_NOTE = 'note';
    public const string KIND_ROOMS = 'rooms';
    public const string KIND_DATA = 'data';
    public const string KIND_REQUEST = 'request';
    public const string KIND_ANSWER = 'answer';

    /** The exchange's steps, in the order they happen. */
    private const array STEPS = [self::KIND_DATA, self::KIND_REQUEST, self::KIND_ANSWER];

    /** Display fields the page shows in their own place. */
    private const array SHOWN_ELSEWHERE = ['status_label', 'provider_ref'];

    private const array EXTENSIONS = [CodeLines::JSON => 'json', CodeLines::XML => 'xml', CodeLines::TEXT => 'txt'];

    /**
     * @param array<string, mixed> $display the provider's display fields (getDisplayData)
     * @param array<string, mixed> $details the provider's page details (getPageDetails)
     * @param string $state the page's banner: BookingPageFactory::BANNER_*, '' when nothing needs attention
     * @param list<string> $booked each booked room as the supplier names it
     * @return array<string, mixed> the panel, or an empty array when the provider keeps nothing
     */
    public static function build(int $bookingId, string $providerName, array $display, array $details, string $state, array $booked): array
    {
        $rows = TypeCoerce::toRowList($details['technical'] ?? null);
        $note = self::note($rows, $state);
        [$fields, $fieldsKind] = self::fields($display, $details, $rows);
        $steps = self::steps($bookingId, $display, $rows);
        $rooms = self::rooms($rows, $booked);
        if ($note === [] && $fields === [] && $steps === [] && $rooms === []) {
            return [];
        }
        $answer = array_values(array_filter($steps, static fn (array $step): bool => $step['kind'] === self::KIND_ANSWER));
        $panel = [
            'state' => $state,
            'reason' => $note['reason'] ?? '',
            'answer' => $answer === [] ? '' : ($answer[0]['empty'] ? 'none' : 'received'),
            'note' => $note,
            'fields_kind' => $fieldsKind,
            'fields' => $fields,
            'empty_fields' => count(array_filter($fields, static fn (array $field): bool => $field['value'] === '')),
            'steps_kind' => $steps !== [] && $steps[0]['number'] > 0 ? 'exchange' : 'raw',
            'steps' => $steps,
            'rooms' => $rooms,
        ];

        return $panel + ['copy' => self::copy($bookingId, $providerName, $panel)];
    }

    /**
     * The booking's note, in the tone of the page's banner.
     *
     * @param list<array<string, mixed>> $rows
     * @return Note|array{}
     */
    private static function note(array $rows, string $state): array
    {
        foreach ($rows as $row) {
            $text = trim(TypeCoerce::toString($row['value'] ?? ''));
            if (($row['kind'] ?? '') !== self::KIND_NOTE || $text === '') {
                continue;
            }

            return [
                'text' => $text,
                'explain' => trim(TypeCoerce::toString($row['explain'] ?? '')),
                'reason' => trim(TypeCoerce::toString($row['reason'] ?? '')),
                'tone' => match ($state) {
                    BookingPageFactory::BANNER_FAILED => 'bad',
                    BookingPageFactory::BANNER_NOT_SENT => 'warn',
                    default => 'info',
                },
            ];
        }

        return [];
    }

    /**
     * The provider's identifiers first (it names and explains them), then
     * every other plain display field and plain provider row.
     *
     * @param array<string, mixed> $display
     * @param array<string, mixed> $details
     * @param list<array<string, mixed>> $rows
     * @return array{0: list<array{label: string, name: string, value: string, hint: string}>, 1: string}
     */
    private static function fields(array $display, array $details, array $rows): array
    {
        $fields = [];
        $covered = self::SHOWN_ELSEWHERE;
        foreach (TypeCoerce::toRowList($details['ids'] ?? null) as $id) {
            $covered[] = TypeCoerce::toString($id['field'] ?? '');
            $fields[] = [
                'label' => TypeCoerce::toString($id['label'] ?? ''),
                'name' => TypeCoerce::toString($id['name'] ?? ''),
                'value' => trim(TypeCoerce::toString($id['value'] ?? '')),
                'hint' => TypeCoerce::toString($id['hint'] ?? ''),
            ];
        }
        $kind = $fields !== [] ? 'ids' : 'fields';
        foreach ($display as $field => $value) {
            if (is_array($value) || in_array($field, $covered, true)) {
                continue;
            }
            $fields[] = ['label' => ucfirst(str_replace('_', ' ', $field)), 'name' => $field, 'value' => trim(TypeCoerce::toString($value)), 'hint' => ''];
        }
        foreach ($rows as $row) {
            if (($row['kind'] ?? '') === '' && empty($row['is_pre'])) {
                $fields[] = [
                    'label' => TypeCoerce::toString($row['label'] ?? ''),
                    'name' => TypeCoerce::toString($row['name'] ?? ''),
                    'value' => trim(TypeCoerce::toString($row['value'] ?? '')),
                    'hint' => '',
                ];
            }
        }

        return [$fields, $kind];
    }

    /**
     * The exchange's steps in order, numbered, then the raw data: display
     * fields holding a list or a record, preformatted provider rows of no
     * kind. The first step holding something is open.
     *
     * @param array<string, mixed> $display
     * @param list<array<string, mixed>> $rows
     * @return list<Step>
     */
    private static function steps(int $bookingId, array $display, array $rows): array
    {
        $byKind = [];
        $raw = [];
        foreach ($rows as $row) {
            $kind = TypeCoerce::toString($row['kind'] ?? '');
            if (in_array($kind, self::STEPS, true)) {
                $byKind[$kind] ??= $row;
            } elseif ($kind === '' && !empty($row['is_pre'])) {
                $raw[] = $row + ['format' => CodeLines::TEXT];
            }
        }
        foreach ($display as $field => $value) {
            if (is_array($value)) {
                $raw[] = [
                    'label' => ucfirst(str_replace('_', ' ', $field)),
                    'name' => $field,
                    'value' => (string) json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    'format' => CodeLines::JSON,
                ];
            }
        }

        $steps = [];
        foreach (self::STEPS as $kind) {
            if (isset($byKind[$kind])) {
                $steps[] = self::step($bookingId, $byKind[$kind], $kind, count($steps) + 1);
            }
        }
        foreach ($raw as $row) {
            $steps[] = self::step($bookingId, $row, '', 0);
        }
        $open = 0;
        foreach ($steps as $i => $step) {
            if (!$step['empty']) {
                $open = $i;
                break;
            }
        }
        foreach ($steps as $i => $step) {
            $steps[$i]['id'] = 'travel_bv_step_' . ($i + 1);
            $steps[$i]['selected'] = $i === $open;
        }

        return $steps;
    }

    /**
     * @param array<string, mixed> $row
     * @return Step
     */
    private static function step(int $bookingId, array $row, string $kind, int $number): array
    {
        $value = TypeCoerce::toString($row['value'] ?? '');
        $format = TypeCoerce::toString($row['format'] ?? '');
        if (!isset(self::EXTENSIONS[$format])) {
            $format = CodeLines::TEXT;
        }
        $name = TypeCoerce::toString($row['name'] ?? '');
        $label = TypeCoerce::toString($row['label'] ?? '');
        $empty = trim($value) === '';
        $lines = $empty ? [] : CodeLines::of($value, $format);
        $slug = trim((string) preg_replace('/[^A-Za-z0-9_]+/', '-', $name !== '' ? $name : ($label !== '' ? $label : $kind)), '-');

        return [
            'id' => '',
            'number' => $number,
            'kind' => $kind,
            'label' => $label,
            'name' => $name,
            'format' => $format,
            'format_label' => $format === CodeLines::TEXT ? '' : strtoupper($format),
            // The text as the viewer shows it (XML laid out), to copy and download.
            'value' => $empty ? '' : implode("\n", CodeLines::lines($value, $format)),
            'lines' => $lines,
            'line_count' => count($lines),
            'empty' => $empty,
            'masked' => !empty($row['masked']),
            'selected' => false,
            'filename' => 'booking-' . $bookingId . ($slug !== '' ? '-' . $slug : '') . '.' . self::EXTENSIONS[$format],
        ];
    }

    /**
     * The hotel's rooms by type: "STUDIO 2+1 (STUDIO)" is STUDIO 2+1 of
     * type STUDIO; a room with no type is of its code's first word. The
     * booked ones (matched on their code) are marked and their group comes
     * first.
     *
     * @param list<array<string, mixed>> $rows
     * @param list<string> $booked
     * @return array{count: int, source: string, booked: string, groups: list<array{code: string, count: int, rooms: list<array{name: string, booked: bool}>}>}|array{}
     */
    private static function rooms(array $rows, array $booked): array
    {
        $row = [];
        foreach ($rows as $candidate) {
            if (($candidate['kind'] ?? '') === self::KIND_ROOMS) {
                $row = $candidate;
                break;
            }
        }
        $items = TypeCoerce::toStringList($row['items'] ?? null);
        if ($items === [] && $row !== []) {
            $items = explode(' · ', TypeCoerce::toString($row['value'] ?? ''));
        }
        $items = array_values(array_filter(array_map('trim', $items), static fn (string $item): bool => $item !== ''));
        if ($items === []) {
            return [];
        }

        $bookedCodes = array_map(static fn (string $label): string => strtoupper(self::roomParts($label)[0]), $booked);
        $groups = [];
        $bookedNames = [];
        foreach ($items as $item) {
            [$name, $type] = self::roomParts($item);
            $isBooked = in_array(strtoupper($name), $bookedCodes, true);
            if ($isBooked) {
                $bookedNames[$name] = $name;
            }
            $groups[$type] ??= ['code' => $type, 'count' => 0, 'rooms' => [], 'booked' => false];
            $groups[$type]['count']++;
            $groups[$type]['rooms'][] = ['name' => $name, 'booked' => $isBooked];
            $groups[$type]['booked'] = $groups[$type]['booked'] || $isBooked;
        }
        $groups = array_values($groups);
        usort($groups, static fn (array $a, array $b): int => (int) $b['booked'] <=> (int) $a['booked']);

        return [
            'count' => count($items),
            'source' => TypeCoerce::toString($row['name'] ?? ''),
            'booked' => implode(', ', $bookedNames),
            'groups' => array_map(
                static fn (array $group): array => ['code' => $group['code'], 'count' => $group['count'], 'rooms' => $group['rooms']],
                $groups,
            ),
        ];
    }

    /**
     * "STUDIO 2+1 (STUDIO)" → [STUDIO 2+1, STUDIO]; "DBL 2+1 SEA" → [DBL 2+1 SEA, DBL].
     *
     * @return array{0: string, 1: string}
     */
    private static function roomParts(string $label): array
    {
        $label = trim($label);
        if (preg_match('/^(.+?)\s*\(([^()]+)\)$/', $label, $m) === 1) {
            return [trim($m[1]), trim($m[2])];
        }

        return [$label, explode(' ', $label)[0]];
    }

    /**
     * The panel as plain text for the supplier's support, its technical
     * names in English.
     *
     * @param array<string, mixed> $panel
     */
    private static function copy(int $bookingId, string $providerName, array $panel): string
    {
        $state = match ($panel['state']) {
            BookingPageFactory::BANNER_NOT_SENT => 'not sent',
            BookingPageFactory::BANNER_FAILED => 'failed',
            BookingPageFactory::BANNER_AWAITING => 'sent, not confirmed yet',
            default => '',
        };
        $out = ['Booking #' . $bookingId . ($providerName !== '' ? ' · ' . $providerName : '')];
        if ($state !== '') {
            $reason = TypeCoerce::toString($panel['reason'] ?? '');
            $out[] = 'State: ' . $state . ($reason !== '' ? ' (' . $reason . ')' : '');
        }
        $note = TypeCoerce::toStringMap($panel['note']);
        if ($note !== []) {
            $out[] = 'Note: ' . TypeCoerce::toString($note['text'] ?? '');
        }
        $fields = TypeCoerce::toRowList($panel['fields']);
        if ($fields !== []) {
            $out[] = '';
            $out[] = '[Fields]';
            foreach ($fields as $field) {
                $name = TypeCoerce::toString($field['name'] ?? '');
                $label = $name !== '' ? $name : TypeCoerce::toString($field['label'] ?? '');
                $value = TypeCoerce::toString($field['value'] ?? '');
                $out[] = $label . ': ' . ($value !== '' ? $value : '(empty)');
            }
        }
        foreach (TypeCoerce::toRowList($panel['steps']) as $step) {
            $name = TypeCoerce::toString($step['name'] ?? '');
            $out[] = '';
            $out[] = '[' . ($name !== '' ? $name : TypeCoerce::toString($step['label'] ?? '')) . ']';
            $out[] = !empty($step['empty']) ? '(empty)' : TypeCoerce::toString($step['value'] ?? '');
        }
        $rooms = TypeCoerce::toStringMap($panel['rooms']);
        if ($rooms !== []) {
            $out[] = '';
            $out[] = '[Hotel rooms' . (($rooms['source'] ?? '') !== '' ? ' · ' . TypeCoerce::toString($rooms['source']) : '') . ']';
            foreach (TypeCoerce::toRowList($rooms['groups'] ?? null) as $group) {
                $names = array_map(
                    static fn (array $room): string => TypeCoerce::toString($room['name'] ?? '') . (!empty($room['booked']) ? ' (booked)' : ''),
                    TypeCoerce::toRowList($group['rooms'] ?? null),
                );
                $out[] = TypeCoerce::toString($group['code'] ?? '') . ': ' . implode(', ', $names);
            }
        }

        return implode("\n", $out);
    }
}
