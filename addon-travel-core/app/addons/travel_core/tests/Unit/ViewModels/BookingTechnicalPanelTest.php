<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\ViewModels;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Tygh\Addons\TravelCore\ViewModels\BookingPageFactory;
use Tygh\Addons\TravelCore\ViewModels\BookingTechnicalPanel;

/**
 * The technical details of a booking's admin page: a Novoton booking saved
 * while sending was off (booking #1, Antik Apartments) as the example, and
 * a Sphinx booking, whose provider names no exchange.
 */
#[CoversClass(BookingTechnicalPanel::class)]
final class BookingTechnicalPanelTest extends TestCase
{
    /** @return array<string, mixed> Novoton's page details for booking #1 */
    private static function novoton(): array
    {
        return [
            'supplier_rooms' => ['STUDIO 2+1 (STUDIO)'],
            'ids' => [
                ['field' => 'novoton_status', 'name' => 'status', 'label' => 'Status Novoton', 'value' => '', 'hint' => 'Apare după primul răspuns'],
                ['field' => 'novoton_invoice_id', 'name' => 'invoice_id', 'label' => 'ID factură', 'value' => '', 'hint' => 'Apare când Novoton emite factura'],
                ['field' => 'novoton_confirm_id', 'name' => 'confirm_id', 'label' => 'ID confirmare', 'value' => '', 'hint' => 'Apare când Novoton confirmă'],
            ],
            'technical' => [
                [
                    'label' => 'Note', 'value' => 'API submission disabled - booking saved locally only.', 'is_pre' => false, 'kind' => 'note',
                    'explain' => 'Trimiterea prin API este dezactivată.', 'reason' => 'API dezactivat',
                ],
                [
                    'label' => 'Camerele hotelului', 'value' => '', 'is_pre' => false, 'kind' => 'rooms', 'name' => 'hotelinfo',
                    'items' => ['DBL 2+1 (DBL)', 'STUDIO 2+1 (STUDIO)', 'SGL', 'STUDIO 2+2 (STUDIO)', 'DBL 2+1 SEA (DBL)'],
                ],
                ['label' => 'Cererea', 'value' => "<hotel_res_RQ>\n<usr>*****</usr>\n</hotel_res_RQ>", 'is_pre' => true, 'kind' => 'request', 'name' => 'hotel_res_RQ', 'format' => 'xml', 'masked' => true],
                ['label' => 'Răspunsul', 'value' => '', 'is_pre' => false, 'kind' => 'answer', 'name' => 'api_response', 'format' => 'json'],
                ['label' => 'Datele', 'value' => "{\n    \"hotel_id\": \"1992\"\n}", 'is_pre' => true, 'kind' => 'data', 'name' => 'api_request', 'format' => 'json'],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private static function panel(string $state = BookingPageFactory::BANNER_NOT_SENT): array
    {
        $details = self::novoton();
        $display = ['provider_ref' => '', 'novoton_status' => '', 'novoton_invoice_id' => '', 'novoton_confirm_id' => '', 'status_label' => '<span>pending</span>'];

        return BookingTechnicalPanel::build(1, 'Novoton Holidays', $display, $details, $state, ['STUDIO 2+1 (STUDIO)']);
    }

    public function testTheHeadSaysTheBookingWasNotSentWhyAndWhatIsStillEmpty(): void
    {
        $panel = self::panel();

        self::assertSame('not_sent', $panel['state']);
        self::assertSame('API dezactivat', $panel['reason']);
        self::assertSame('none', $panel['answer'], 'Novoton has not answered');
        self::assertSame(3, $panel['empty_fields']);
        self::assertSame('ids', $panel['fields_kind']);
    }

    public function testTheNoteKeepsItsRawTextNextToWhatItMeans(): void
    {
        self::assertSame(
            [
                'text' => 'API submission disabled - booking saved locally only.',
                'explain' => 'Trimiterea prin API este dezactivată.',
                'reason' => 'API dezactivat',
                'tone' => 'warn',
            ],
            self::panel()['note'],
        );
        self::assertSame('bad', self::panel(BookingPageFactory::BANNER_FAILED)['note']['tone']);
        self::assertSame('info', self::panel('')['note']['tone']);
    }

    public function testTheProvidersIdentifiersReplaceTheDisplayFieldsTheyRead(): void
    {
        $fields = self::panel()['fields'];

        self::assertSame(['status', 'invoice_id', 'confirm_id'], array_column($fields, 'name'));
        self::assertSame(['', '', ''], array_column($fields, 'value'));
        self::assertSame('Apare când Novoton confirmă', $fields[2]['hint']);
    }

    public function testTheExchangeReadsInTheOrderItHappensAndOpensOnTheFirstStepHoldingSomething(): void
    {
        $steps = self::panel()['steps'];

        self::assertSame(['data', 'request', 'answer'], array_column($steps, 'kind'));
        self::assertSame([1, 2, 3], array_column($steps, 'number'));
        self::assertSame([true, false, false], array_column($steps, 'selected'));
        self::assertSame([false, false, true], array_column($steps, 'empty'));
        self::assertSame(['travel_bv_step_1', 'travel_bv_step_2', 'travel_bv_step_3'], array_column($steps, 'id'));
        self::assertSame('exchange', self::panel()['steps_kind']);
    }

    public function testEachStepCarriesItsLinesItsTextAndAFileName(): void
    {
        $request = self::panel()['steps'][1];

        self::assertSame('XML', $request['format_label']);
        self::assertSame(3, $request['line_count']);
        self::assertSame("<hotel_res_RQ>\n  <usr>*****</usr>\n</hotel_res_RQ>", $request['value'], 'laid out as the viewer shows it');
        self::assertTrue($request['masked']);
        self::assertSame('booking-1-hotel_res_RQ.xml', $request['filename']);
        self::assertSame('booking-1-api_request.json', self::panel()['steps'][0]['filename']);
    }

    public function testTheHotelsRoomsAreGroupedByTypeTheBookedOneMarkedAndItsGroupFirst(): void
    {
        $rooms = self::panel()['rooms'];

        self::assertSame(5, $rooms['count']);
        self::assertSame('hotelinfo', $rooms['source']);
        self::assertSame('STUDIO 2+1', $rooms['booked']);
        self::assertSame(['STUDIO', 'DBL', 'SGL'], array_column($rooms['groups'], 'code'));
        self::assertSame([2, 2, 1], array_column($rooms['groups'], 'count'));
        self::assertSame(
            [['name' => 'STUDIO 2+1', 'booked' => true], ['name' => 'STUDIO 2+2', 'booked' => false]],
            $rooms['groups'][0]['rooms'],
        );
    }

    public function testEverythingCopiesAsPlainTextForTheSuppliersSupport(): void
    {
        $copy = self::panel()['copy'];

        self::assertStringStartsWith("Booking #1 · Novoton Holidays\nState: not sent (API dezactivat)\nNote: API submission disabled", $copy);
        self::assertStringContainsString("[Fields]\nstatus: (empty)\ninvoice_id: (empty)", $copy);
        self::assertStringContainsString("[api_request]\n{\n    \"hotel_id\": \"1992\"\n}", $copy);
        self::assertStringContainsString("[api_response]\n(empty)", $copy);
        self::assertStringContainsString('STUDIO: STUDIO 2+1 (booked), STUDIO 2+2', $copy);
    }

    public function testAProviderWithoutAnExchangeShowsItsFieldsAndItsListsAsRawData(): void
    {
        $panel = BookingTechnicalPanel::build(
            8,
            'Sphinx',
            [
                'provider_ref' => 'SPX-1',
                'offer_id' => 'OF-77',
                'booking_confirmation' => '',
                'payment_terms' => [['due' => '2026-11-01', 'percent' => 30]],
            ],
            [],
            BookingPageFactory::BANNER_AWAITING,
            [],
        );

        self::assertSame('fields', $panel['fields_kind']);
        self::assertSame(
            [['label' => 'Offer id', 'name' => 'offer_id', 'value' => 'OF-77', 'hint' => ''], ['label' => 'Booking confirmation', 'name' => 'booking_confirmation', 'value' => '', 'hint' => '']],
            $panel['fields'],
        );
        self::assertSame('raw', $panel['steps_kind']);
        self::assertSame(['payment_terms'], array_column($panel['steps'], 'name'));
        self::assertSame([0], array_column($panel['steps'], 'number'));
        self::assertSame('', $panel['answer'], 'no answer the provider keeps');
        self::assertSame([], $panel['note']);
        self::assertSame([], $panel['rooms']);
    }

    public function testAProviderKeepingNothingHasNoPanel(): void
    {
        self::assertSame([], BookingTechnicalPanel::build(3, 'X', ['provider_ref' => 'A', 'status_label' => 'B'], [], '', []));
    }
}
