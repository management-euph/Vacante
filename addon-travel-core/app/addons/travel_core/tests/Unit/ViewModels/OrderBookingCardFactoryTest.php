<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\ViewModels;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Tygh\Addons\TravelCore\Services\MoneyFormatter;
use Tygh\Addons\TravelCore\ViewModels\OrderBookingCardFactory;

/**
 * The booking card under a travel line of an order: the admin's version
 * (status, supplier reference, supplier price, failure alert) and the
 * customer's, which must never carry anything about the provider.
 */
#[CoversClass(OrderBookingCardFactory::class)]
final class OrderBookingCardFactoryTest extends TestCase
{
    private const string TODAY = '2026-10-08';

    private static function factory(): OrderBookingCardFactory
    {
        $ron = new MoneyFormatter(['symbol' => 'RON', 'after' => 'Y', 'decimals' => 2, 'decimals_separator' => ',', 'thousands_separator' => '.']);

        return new OrderBookingCardFactory($ron, self::TODAY, '%d.%m.%Y');
    }

    /**
     * A eurosite order line as fn_get_order_info hands it over: two rooms,
     * guests formatted by travel_core, the board added by eurosite.
     *
     * @param array<string, mixed> $extra
     * @return array<string, mixed>
     */
    private static function item(array $extra = [], float $price = 7940.0): array
    {
        return [
            'item_id' => '3001',
            'product_id' => 9,
            'product' => 'Hotel Laguna Beach',
            'price' => $price,
            'amount' => 1,
            'extra' => $extra + [
                'travel_booking' => true,
                'eurosite_booking_id' => 41,
                'hotel_name' => 'Hotel Laguna Beach',
                'check_in' => '2026-11-16',
                'check_out' => '2026-11-22',
                'nights' => 6,
                'num_rooms' => 2,
                'rooms_data' => '[{"room_name":"Double Room","adults":2,"children":0,"price":640},{"room_name":"Double Room","adults":1,"children":1,"childrenAges":[7]}]',
                'room_name' => 'Double Room',
                'board_name' => 'Half Board',
                'adults' => 3,
                'children_ages' => '7',
                'holder_name' => 'Popescu / Ion',
                'guests_data' => [
                    ['display_name' => 'Popescu, Ion', 'name' => 'Popescu / Ion', 'type' => 'adult', 'is_holder' => true, 'room' => 1],
                    ['display_name' => 'Popescu, Eva', 'name' => 'Popescu / Eva', 'type' => 'adult', 'is_holder' => false, 'room' => 1],
                    ['display_name' => 'Popescu, Ana', 'name' => 'Popescu / Ana', 'type' => 'adult', 'is_holder' => true, 'room' => 2],
                    ['display_name' => 'Popescu, Mia', 'name' => 'Popescu / Mia', 'type' => 'child', 'age' => 7, 'is_holder' => false, 'room' => 2],
                ],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private static function booking(array $overrides = []): array
    {
        return $overrides + [
            'booking_id' => 27,
            'provider' => 'eurosite',
            'provider_booking_id' => '41',
            'status' => 'confirmed',
            'total_price' => '1396.50',
            'currency' => 'EUR',
            'created_at' => '2026-10-06 14:33:00',
            'updated_at' => '2026-10-08 06:00:00',
            'linked_at' => '2026-10-06 14:41:00',
        ];
    }

    /** @return array<string, mixed> */
    private static function facts(array $overrides = []): array
    {
        return $overrides + [
            'provider' => 'eurosite',
            'provider_booking_id' => '41',
            'reference' => '778899',
            'our_reference' => 'ES1A2B3C4D5E',
            'note' => 'Late check-in on request',
        ];
    }

    /** @return array<string, mixed> */
    private static function meta(array $overrides = []): array
    {
        return $overrides + ['provider_name' => 'Eurosite', 'supplier_price' => '1.396,50 €', 'actions' => []];
    }

    public function testTheAdminCardNamesTheBookingAtItsSupplier(): void
    {
        $card = self::factory()->build(self::item(), 'admin', self::booking(), self::facts(), self::meta());

        self::assertSame('admin', $card['audience']);
        self::assertSame(['code' => 'eurosite', 'name' => 'Eurosite'], $card['provider']);
        self::assertSame(['code' => 'confirmed', 'tone' => 'ok'], $card['status']);
        self::assertSame('778899', $card['reference']);
        self::assertSame('ES1A2B3C4D5E', $card['our_reference']);
        self::assertSame(27, $card['booking_id']);
        self::assertSame('Late check-in on request', $card['note']);
        self::assertSame('1.396,50 €', $card['supplier_price']);
        self::assertSame('06.10.2026 14:33', $card['booked_at']);
        self::assertSame('06.10.2026 14:41', $card['linked_at']);
        self::assertSame('08.10.2026 06:00', $card['updated_at']);
        self::assertSame([], $card['alert']);
    }

    public function testTheAdminSeesEachRoomAsTheSupplierNamesIt(): void
    {
        $facts = self::facts(['supplier_rooms' => ['QUAT 2+2 FRENCH BALCONY (QUATRIPLE)', 'TRP 2+1 (TRP)']]);
        $admin = self::factory()->build(self::item(), 'admin', self::booking(), $facts, self::meta());
        $customer = self::factory()->build(self::item(), 'customer', self::booking(), $facts, self::meta());

        self::assertSame(
            ['QUAT 2+2 FRENCH BALCONY (QUATRIPLE)', 'TRP 2+1 (TRP)'],
            array_column($admin['room_cards'], 'supplier_room'),
        );
        self::assertSame(['', ''], array_column($customer['room_cards'], 'supplier_room'), 'never on the customer\'s card');
    }

    public function testTheAdminSeesEachRoomsBoardAsTheSupplierSellsIt(): void
    {
        $facts = self::facts(['supplier_boards' => ['BB', 'Q-B2B Rate']]);
        $admin = self::factory()->build(self::item(), 'admin', self::booking(), $facts, self::meta());
        $customer = self::factory()->build(self::item(), 'customer', self::booking(), $facts, self::meta());

        self::assertSame(['BB', 'Q-B2B Rate'], array_column($admin['room_cards'], 'supplier_board'));
        self::assertSame(['', ''], array_column($customer['room_cards'], 'supplier_board'), 'never on the customer\'s card');

        $tpl = (string) file_get_contents(dirname(__DIR__, 6) . '/design/backend/templates/addons/travel_core/components/order_booking_card.tpl');
        self::assertStringContainsString('{$tobc_room.board|escape:html}{if $tobc_room.supplier_board} ({$tobc_room.supplier_board|escape:html}){/if}', $tpl);
    }

    public function testABookingLinkedBeforeTheLinkTimeWasRecordedShowsNone(): void
    {
        // Stores that predate travel_bookings.linked_at keep NULL for the
        // bookings already linked: no "Linked to order" rather than a guess.
        foreach ([['linked_at' => null], ['linked_at' => ''], []] as $linked) {
            $booking = self::booking();
            unset($booking['linked_at']);
            $card = self::factory()->build(self::item(), 'admin', $linked + $booking, self::facts(), self::meta());

            self::assertSame('', $card['linked_at']);
            self::assertSame('06.10.2026 14:33', $card['booked_at']);
        }
    }

    public function testTheCustomerCardCarriesNothingAboutTheProvider(): void
    {
        $card = self::factory()->build(
            self::item(),
            'customer',
            self::booking(),
            self::facts(['error' => 'Room no longer available']),
            self::meta(['actions' => [['label' => 'Retry', 'href' => 'x', 'post' => true, 'confirm' => true]]]),
        );

        self::assertSame('customer', $card['audience']);
        self::assertSame(['code' => '', 'name' => ''], $card['provider']);
        self::assertSame('', $card['reference']);
        self::assertSame('', $card['our_reference']);
        self::assertSame(0, $card['booking_id']);
        self::assertSame('', $card['note']);
        self::assertSame('', $card['supplier_price']);
        self::assertSame('', $card['booked_at']);
        self::assertSame('', $card['linked_at']);
        self::assertSame([], $card['alert']);
        // Supplier per-room prices (rooms_data) never show either.
        foreach ($card['room_list'] as $room) {
            self::assertSame('', $room['price']);
        }
        $json = (string) json_encode($card);
        foreach (['Eurosite', 'eurosite', '778899', 'ES1A2B3C4D5E', '1.396,50', 'Room no longer available', 'Late check-in'] as $secret) {
            self::assertStringNotContainsString($secret, $json, $secret);
        }
    }

    public function testTheCustomerSeesAwaitingConfirmationWhateverWentWrong(): void
    {
        $factory = self::factory();
        foreach (['failed', 'pending', 'ask', 'waiting'] as $status) {
            self::assertSame(['code' => 'pending', 'tone' => 'warn'], $factory->status(['status' => $status], [], false), $status);
        }
        self::assertSame(['code' => 'pending', 'tone' => 'warn'], $factory->status(['status' => 'pending'], ['not_sent' => true], false));
        self::assertSame(['code' => 'confirmed', 'tone' => 'ok'], $factory->status(['status' => 'confirmed'], [], false));
        self::assertSame(['code' => 'cancelled', 'tone' => 'muted'], $factory->status(['status' => 'cancelled'], [], false));
        self::assertSame(['code' => '', 'tone' => ''], $factory->status([], [], false));
    }

    public function testTheAdminSeesWhatHappened(): void
    {
        $factory = self::factory();

        self::assertSame(['code' => 'failed', 'tone' => 'bad'], $factory->status(['status' => 'failed'], [], true));
        self::assertSame(['code' => 'ask', 'tone' => 'warn'], $factory->status(['status' => 'ask'], [], true));
        self::assertSame(['code' => 'not_sent', 'tone' => 'bad'], $factory->status(['status' => 'pending'], ['not_sent' => true], true));
        // A row the supplier already answered is never "not sent".
        self::assertSame(['code' => 'confirmed', 'tone' => 'ok'], $factory->status(['status' => 'confirmed'], ['not_sent' => true], true));
        // No mirror row: the provider's own status.
        self::assertSame(['code' => 'pending', 'tone' => 'warn'], $factory->status([], ['status' => 'pending'], true));
    }

    public function testAFailedBookingRaisesTheAlertWithTheSuppliersAnswer(): void
    {
        $actions = [['label' => 'Retry Booking', 'href' => 'travel_bookings.provider_action?provider=sphinx', 'post' => true, 'confirm' => true]];
        $card = self::factory()->build(
            self::item(),
            'admin',
            self::booking(['status' => 'failed']),
            self::facts(['error' => 'Room no longer available']),
            self::meta(['actions' => $actions]),
        );
        $notSent = self::factory()->build(self::item(), 'admin', self::booking(['status' => 'pending']), self::facts(['not_sent' => true]), self::meta());

        self::assertSame(['kind' => 'failed', 'error' => 'Room no longer available', 'actions' => $actions], $card['alert']);
        self::assertSame('not_sent', $notSent['alert']['kind']);
    }

    public function testEveryRoomIsABlockWithItsBoardAndGuests(): void
    {
        $card = self::factory()->build(self::item(), 'admin', self::booking(), self::facts(), self::meta());

        self::assertCount(2, $card['room_cards']);
        [$first, $second] = $card['room_cards'];
        self::assertSame('Double Room', $first['name']);
        // eurosite stores the board for the stay only.
        self::assertSame('Half Board', $first['board']);
        self::assertSame('Half Board', $second['board']);
        self::assertSame(1, $second['children']);
        self::assertSame('7', $second['children_ages']);
        self::assertSame(['Popescu, Ion', 'Popescu, Eva'], array_column($first['guests'], 'name'));
        self::assertSame(['Popescu, Ana', 'Popescu, Mia'], array_column($second['guests'], 'name'));
    }

    public function testASingleRoomIsABlockToo(): void
    {
        $item = self::item(['num_rooms' => 1, 'rooms_data' => '', 'adults' => 2, 'children_ages' => '', 'guests_data' => [
            ['display_name' => 'Ionescu, Maria', 'type' => 'adult', 'is_holder' => true, 'room' => 1],
        ]]);

        $card = self::factory()->build($item, 'customer', self::booking());

        self::assertCount(1, $card['room_cards']);
        self::assertSame(['Double Room', 'Half Board', 2], [$card['room_cards'][0]['name'], $card['room_cards'][0]['board'], $card['room_cards'][0]['adults']]);
        self::assertSame(['Ionescu, Maria'], array_column($card['room_cards'][0]['guests'], 'name'));
    }

    public function testExactlyOneLeadGuest(): void
    {
        // The order's guest list marks the first adult AND any name holding
        // the holder's: two "lead" guests here. The holder's own name wins.
        $card = self::factory()->build(self::item(), 'admin', self::booking(), self::facts(), self::meta());
        $leads = array_values(array_filter(
            array_merge(...array_map(static fn (array $r): array => $r['guests'], $card['room_cards'])),
            static fn (array $g): bool => $g['is_holder'] === true,
        ));

        self::assertSame(['Popescu, Ion'], array_column($leads, 'name'));
        self::assertSame('Popescu, Ion', $card['lead_guest']);

        $byFlag = OrderBookingCardFactory::oneLead([
            ['name' => 'A, B', 'is_holder' => false],
            ['name' => 'C, D', 'is_holder' => true],
            ['name' => 'E, F', 'is_holder' => true],
        ], 'Somebody Else');
        self::assertSame([false, true, false], array_column($byFlag, 'is_holder'));
    }

    public function testACircuitReadsAsDepartureAndReturnWithItsMealPlan(): void
    {
        $item = self::item([
            'eurosite_booking_id' => 0,
            'booking_type' => 'circuit',
            'check_in' => '2026-11-08',
            // stored as departure + days: a day late
            'check_out' => '2026-11-16',
            'nights' => 7,
            'num_rooms' => 1,
            'rooms_data' => [],
            'board_name' => 'Bus',
            'board_id' => 'bus',
        ]);
        $facts = ['provider' => 'sphinx', 'kind' => 'circuit', 'transport' => 'bus', 'departure' => 'Bucharest'];

        $old = self::factory()->build($item, 'customer', [], $facts);
        $new = self::factory()->build($item, 'customer', [], $facts + ['meals' => 'Half Board']);

        self::assertSame('circuit', $old['kind']);
        self::assertSame('15.11.2026', $old['check_out']['date']);
        self::assertSame(8, $old['days']);
        self::assertSame('bus', $old['transport']);
        self::assertSame('Bucharest', $old['departure']);
        self::assertSame('', $old['board'], 'the transport is not a meal plan');
        self::assertSame('Half Board', $new['board']);
    }

    public function testACircuitLastsTheSuppliersDays(): void
    {
        // REGRESSION: days were nights + 1 and the return departure + nights,
        // so a 9 days / 6 nights circuit read "7 days" and came back two
        // days early. The line keeps the supplier's days now.
        $line = static fn (array $extra): array => self::item($extra + [
            'eurosite_booking_id' => 0,
            'booking_type' => 'circuit',
            'check_in' => '2026-11-08',
            'nights' => 6,
            'num_rooms' => 1,
            'rooms_data' => [],
        ]);
        $facts = ['provider' => 'sphinx', 'kind' => 'circuit'];
        $span = static function (array $extra) use ($line, $facts): array {
            $card = self::factory()->build($line($extra), 'customer', [], $facts);

            return [$card['days'], $card['nights'], $card['check_out']['date']];
        };

        self::assertSame([9, 6, '16.11.2026'], $span(['duration_days' => 9, 'check_out' => '2026-11-16']));
        // A line from before: its check-out was departure + days.
        self::assertSame([9, 6, '16.11.2026'], $span(['check_out' => '2026-11-17']));
        // Briefly departure + nights: at least nights + 1.
        self::assertSame([7, 6, '14.11.2026'], $span(['check_out' => '2026-11-14']));
        // A same-day trip returns on its departure date.
        self::assertSame([1, 0, '08.11.2026'], $span(['duration_days' => 1, 'nights' => 0, 'check_out' => '2026-11-08']));
    }

    public function testAPackageKeepsItsTransportAndAHotelHasNone(): void
    {
        $package = self::factory()->build(self::item(['booking_type' => 'package', 'transport_type' => 'flight']), 'customer', [], ['kind' => 'package', 'transport' => 'flight']);
        $hotel = self::factory()->build(self::item(), 'customer');
        $forged = self::factory()->build(self::item(), 'customer', [], ['kind' => '<script>', 'transport' => '"><img>']);

        self::assertSame(['package', 'flight'], [$package['kind'], $package['transport']]);
        self::assertSame(['hotel', '', 0], [$hotel['kind'], $hotel['transport'], $hotel['days']]);
        self::assertSame(['hotel', ''], [$forged['kind'], $forged['transport']]);
    }

    public function testThePlacedOrderIsNotEditedOrRepriced(): void
    {
        $card = self::factory()->build(self::item(['novoton_booking_id' => 5, 'price_before_correction' => 900, 'total_price' => 950]), 'customer');

        self::assertSame('', $card['edit_url']);
        self::assertSame([], $card['price_change']);
    }

    public function testADepositOrderShowsItsBalanceForThisLine(): void
    {
        $deposit = ['travel_deposit' => ['ratio' => 0.3, 'balance_due' => '2026-10-26', 'full' => 6380.0, 'deposit' => 1914.0, 'balance' => 4466.0]];
        $balances = [
            ['balance_id' => 1, 'item_id' => '9999', 'due_date' => '2026-10-26', 'status' => 'paid', 'balance_order_id' => 55],
            ['balance_id' => 2, 'item_id' => '3001', 'due_date' => '2026-10-26', 'status' => 'open', 'pay_query' => 'travel_balance.pay?balance_id=2&key=k', 'reminders_sent' => '7'],
        ];

        $card = self::factory()->build(self::item($deposit, 1914.0), 'customer', [], [], [], [], $balances);

        self::assertSame([
            'state' => 'open',
            'amount' => '4.466,00 RON',
            'due' => '26.10.2026',
            'pay_query' => 'travel_balance.pay?balance_id=2&key=k',
            'reminders' => 1,
            'balance_order_id' => 0,
        ], $card['balance']);
    }

    public function testABalanceRowFromBeforeItemIdsMatchesByDueDate(): void
    {
        $deposit = ['travel_deposit' => ['ratio' => 0.3, 'balance_due' => '2026-10-26', 'full' => 6380.0, 'deposit' => 1914.0, 'balance' => 4466.0]];
        $paid = [['balance_id' => 1, 'item_id' => '', 'due_date' => '2026-10-26', 'status' => 'paid', 'balance_order_id' => 55]];
        $late = [['balance_id' => 1, 'item_id' => '3001', 'due_date' => '2026-10-26', 'status' => 'open', 'pay_query' => 'q']];

        $paidCard = self::factory()->build(self::item($deposit, 1914.0), 'customer', [], [], [], [], $paid);
        $lateCard = (new OrderBookingCardFactory(new MoneyFormatter(['symbol' => 'RON', 'after' => 'Y']), '2026-10-27', '%d.%m.%Y'))
            ->build(self::item($deposit, 1914.0), 'customer', [], [], [], [], $late);

        self::assertSame(['paid', '', 55], [$paidCard['balance']['state'], $paidCard['balance']['pay_query'], $paidCard['balance']['balance_order_id']]);
        self::assertSame(['overdue', 'q'], [$lateCard['balance']['state'], $lateCard['balance']['pay_query']]);
        self::assertSame([], self::factory()->build(self::item(), 'customer')['balance'], 'paid in full');
    }

    public function testTheRemindersAreCountedFromTheirDayMarks(): void
    {
        // REGRESSION: reminders_sent holds the day marks ("7", "7,2"); read
        // as a number, one reminder said "7 sent" and two said none.
        $deposit = ['travel_deposit' => ['ratio' => 0.3, 'balance_due' => '2026-10-26', 'full' => 6380.0, 'deposit' => 1914.0, 'balance' => 4466.0]];
        $count = static function (string $marks) use ($deposit): mixed {
            $balances = [['balance_id' => 2, 'item_id' => '3001', 'due_date' => '2026-10-26', 'status' => 'open', 'pay_query' => 'q', 'reminders_sent' => $marks]];

            return self::factory()->build(self::item($deposit, 1914.0), 'admin', [], [], [], [], $balances)['balance']['reminders'];
        };

        self::assertSame([0, 1, 1, 2, 2], [$count(''), $count('7'), $count('2'), $count('7,2'), $count(' 7, 2 ,')]);
    }

    public function testAnOrdersInstalmentsAreDueOnBookingOrByTheirDateNeverNow(): void
    {
        // REGRESSION: the checkout's "due now" read on a placed order as if
        // the instalments already paid were owed again ("100% · … now").
        $terms = ['payment_rows' => [
            ['due' => '2026-10-26', 'percent' => 50],
            ['due' => null, 'percent' => 30],
            ['due' => '2026-10-01', 'percent' => 20],
        ]];

        foreach (['customer', 'admin'] as $audience) {
            $steps = self::factory()->build(self::item(), $audience, self::booking(), [], [], $terms)['terms']['payment_steps'];

            self::assertSame(
                [['30%', true, ''], ['20%', false, '01.10.2026'], ['50%', false, '26.10.2026']],
                array_map(static fn (array $s): array => [$s['percent_label'], $s['at_booking'], $s['due_label']], $steps),
                $audience,
            );
            self::assertSame([false, false, false], array_column($steps, 'is_now'), $audience);
        }
    }

    public function testACancelledBookingHasNoBalanceToPayAndNoCancellationAhead(): void
    {
        // REGRESSION: a booking the supplier (or the admin) cancelled kept
        // its open balance's "Pay balance" button and "Free cancellation
        // until …" — only cancelling the order closes the balance row.
        $deposit = ['travel_deposit' => ['ratio' => 0.3, 'balance_due' => '2026-10-26', 'full' => 6380.0, 'deposit' => 1914.0, 'balance' => 4466.0]];
        $balances = [['balance_id' => 2, 'item_id' => '3001', 'due_date' => '2026-10-26', 'status' => 'open', 'pay_query' => 'q', 'reminders_sent' => '7']];
        $terms = [
            'cancel_windows' => [['to' => '2026-10-31', 'percent' => 0], ['from' => '2026-11-01', 'percent' => 50]],
            'payment_rows' => [['due' => null, 'percent' => 30], ['due' => '2026-10-26', 'percent' => 70]],
        ];
        $build = static fn (string $audience, string $status): array => self::factory()->build(
            self::item($deposit, 1914.0), $audience, self::booking(['status' => $status]), [], [], $terms, $balances,
        );

        $live = $build('customer', 'confirmed');
        self::assertSame(['free', 'open', 'q', true], [$live['cancel']['state'], $live['balance']['state'], $live['balance']['pay_query'], $live['has_terms']]);

        $customer = $build('customer', 'cancelled');
        self::assertSame(['', 'cancelled', '', false], [$customer['cancel']['state'], $customer['balance']['state'], $customer['balance']['pay_query'], $customer['has_terms']]);

        // The admin sees the row as it stands (still open: cancel the order
        // to close it), with no link to pay it; the terms stay for reference.
        $admin = $build('admin', 'cancelled');
        self::assertSame(['', 'open', '', true], [$admin['cancel']['state'], $admin['balance']['state'], $admin['balance']['pay_query'], $admin['has_terms']]);
    }

    public function testACompletedOrStartedTripHasNoCancellationHeadline(): void
    {
        $terms = ['cancel_windows' => [['to' => '2026-10-31', 'percent' => 0], ['from' => '2026-11-01', 'percent' => 50]]];
        $headline = static fn (array $extra, string $status): string => self::factory()
            ->build(self::item($extra), 'customer', self::booking(['status' => $status]), [], [], $terms)['cancel']['state'];

        self::assertSame('free', $headline([], 'confirmed'));
        self::assertSame('', $headline([], 'completed'));
        self::assertSame('', $headline(['check_in' => self::TODAY, 'check_out' => '2026-10-14'], 'confirmed'));
        self::assertSame('', $headline(['check_in' => '2026-10-01', 'check_out' => '2026-10-07'], 'confirmed'));
    }

    public function testAFinishedTripsScheduleMarksNoStepAsToday(): void
    {
        // REGRESSION (second review): the headline went, but the schedule
        // still tagged a step "today" ("Until check-in · Today 100%", or
        // "Free cancellation · Today" on a cancelled booking).
        $terms = [
            'cancel_windows' => [['from' => '2026-08-01', 'percent' => 50], ['from' => '2026-09-01', 'percent' => 100]],
            'payment_rows' => [['due' => null, 'percent' => 100]],
        ];
        $cases = [
            'completed' => [['check_in' => '2026-09-20', 'check_out' => '2026-09-27'], 'completed'],
            'started' => [['check_in' => '2026-10-07', 'check_out' => '2026-10-14'], 'confirmed'],
            'cancelled' => [[], 'cancelled'],
        ];

        foreach ($cases as $name => [$extra, $status]) {
            $admin = self::factory()->build(self::item($extra), 'admin', self::booking(['status' => $status]), [], [], $terms);
            $customer = self::factory()->build(self::item($extra), 'customer', self::booking(['status' => $status]), [], [], $terms);

            self::assertNotSame([], $admin['terms']['cancel_steps'], $name . ': the admin keeps the schedule');
            self::assertNotContains(true, array_column($admin['terms']['cancel_steps'], 'is_current'), $name);
            self::assertSame([], $customer['terms']['cancel_steps'], $name);
            self::assertSame($status !== 'cancelled', $customer['has_terms'], $name . ': payment terms only');
        }

        $ahead = self::factory()->build(self::item(), 'customer', self::booking(), [], [], $terms);
        self::assertContains(true, array_column($ahead['terms']['cancel_steps'], 'is_current'), 'a trip ahead keeps "today"');
    }

    public function testAFinishedTripsLastPeriodDoesNotStartToday(): void
    {
        // The provider's deadline hour and arrival (Novoton) make the last
        // period "from today and on no-show" while the trip is ahead; once
        // it began, the admin's schedule names no today and no tomorrow.
        $terms = [
            'cancel_windows' => [['to' => '2026-10-03', 'percent' => 0], ['to' => self::TODAY, 'percent' => 100]],
            'cancel_meta' => ['cutoff' => '23:59', 'check_in' => self::TODAY],
        ];
        $extra = ['check_in' => self::TODAY, 'check_out' => '2026-10-15'];
        $ahead = self::factory()->build(self::item(['check_in' => '2026-10-09', 'check_out' => '2026-10-16']), 'admin', self::booking(), [], [], [
            'cancel_windows' => [['to' => '2026-10-03', 'percent' => 0], ['to' => '2026-10-09', 'percent' => 100]],
            'cancel_meta' => ['cutoff' => '23:59', 'check_in' => '2026-10-09'],
        ]);
        self::assertSame([true], array_column($ahead['terms']['cancel_steps'], 'is_last'), 'a trip ahead: the last period runs from today');

        $admin = self::factory()->build(self::item($extra), 'admin', self::booking(), [], [], $terms);

        self::assertNotSame([], $admin['terms']['cancel_steps']);
        self::assertNotContains(true, array_column($admin['terms']['cancel_steps'], 'is_last'));
        self::assertSame([''], array_values(array_unique(array_column($admin['terms']['cancel_steps'], 'to_rel'))));
        self::assertSame('23:59', $admin['terms']['cancel_cutoff']);
    }

    public function testAPackagesRawApiRoomsKeepTheirNames(): void
    {
        // sphinx packages store the API's own rows: {code, name, adults, children_ages}.
        $item = self::item([
            'eurosite_booking_id' => 0,
            'booking_type' => 'package',
            'rooms_data' => [
                ['code' => 'FAM', 'name' => 'Family Room', 'adults' => 2, 'children_ages' => [5]],
                ['code' => 'DBL', 'name' => 'Double Room', 'adults' => 2, 'children_ages' => []],
            ],
        ]);

        $card = self::factory()->build($item, 'customer');

        self::assertSame(['Family Room', 'Double Room'], array_column($card['room_cards'], 'name'));
        self::assertSame(['5', ''], array_column($card['room_cards'], 'children_ages'));
    }

    public function testANonTravelLineHasNoCard(): void
    {
        self::assertSame([], self::factory()->build(['product_id' => 1, 'price' => 10, 'extra' => []], 'admin'));
    }
}
