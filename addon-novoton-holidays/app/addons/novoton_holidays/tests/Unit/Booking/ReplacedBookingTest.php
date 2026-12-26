<?php

declare(strict_types=1);

namespace Tygh\Addons\NovotonHolidays\Tests\Unit\Booking;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use Tygh\Addons\NovotonHolidays\Tests\Support\Storefront;

/**
 * "Change your selection" on a Novoton booking in the cart: the next one
 * takes its place. A hotel has one cart line, whatever the room, so a new
 * choice at the same hotel lands on it; at another hotel the old line has to
 * leave the cart, or the guest pays for both. Only a booking that reached
 * the cart does that: a refusal leaves the booking the guest has, and the
 * change open. The pages run as the store runs them (Support\Storefront).
 */
#[CoversNothing]
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ReplacedBookingTest extends TestCase
{
    /** @var array<string, string> 7–13 June, two adults and a child of 7 */
    private array $stay;

    private Storefront $store;

    #[\Override]
    protected function setUp(): void
    {
        $this->store = Storefront::open();
        $this->store->offers = [
            Storefront::ADMIRAL => [
                Storefront::offer('DBL 2+1 DELUXE', 'BB', 640.0),
                Storefront::offer('DBL 2+1 DELUXE', 'ULTRA ALL INCL', 1020.91),
            ],
            Storefront::MELIA => [
                Storefront::offer('DBL 2+1', 'AI', 880.0, ['package' => 'MELIA *****']),
                Storefront::offer('FAM 2+2', 'AI', 1240.0, ['package' => 'MELIA *****', 'quota' => 'RQ']),
            ],
        ];
        $this->stay = ['check_in' => Storefront::june(7), 'check_out' => Storefront::june(13), 'adults' => '2', 'children' => '1', 'children_ages' => '7'];
    }

    /** @return array<string, array<string, string>> */
    private static function family(int $room = 1): array
    {
        return Storefront::guests(
            $room,
            ['mr', 'Popescu', 'Ion', '02/11/1985'],
            ['mrs', 'Popescu', 'Ana', '14/03/1988'],
            ['girl', 'Popescu', 'Mia', '05/02/' . (Storefront::year() - 7), 7],
        );
    }

    /** @return array<string, mixed> an option of the hotel's page, searched for the family's stay */
    private function option(string $hotel, string $room, string $meal): array
    {
        return Storefront::option($this->store->results($hotel, $this->stay), $room, $meal);
    }

    /** Books the Admiral's double room, ultra all inclusive: its cart id. */
    private function bookTheAdmiral(): int
    {
        $this->store->book($this->option(Storefront::ADMIRAL, 'DBL 2+1 DELUXE', 'Ultra All Inclusive'), self::family());

        return $this->store->newest()[0];
    }

    private function bookTheMelia(): int
    {
        $this->store->book($this->option(Storefront::MELIA, 'DBL 2+1', 'All Inclusive'), self::family());

        return $this->store->newest()[0];
    }

    public function testWithoutAChangeABookingJoinsTheCartWithItsOwnNotice(): void
    {
        $first = $this->bookTheAdmiral();
        self::assertSame([['N', 'Rezervarea a fost adăugată în coș cu succes!']], $this->store->notices);

        $answer = $this->store->book($this->option(Storefront::MELIA, 'DBL 2+1', 'All Inclusive'), self::family());

        self::assertSame(['redirect', 'checkout.cart'], $answer);
        self::assertSame([['N', __('novoton_holidays.added_to_cart')]], $this->store->notices);
        self::assertSame([$first, $this->store->newest()[0]], array_keys(Storefront::cart()), 'two hotels, two lines');
    }

    /**
     * The guest changes the hotel: the old line is gone from the cart in the
     * session and from the cart the store saved last, so no page, and no
     * later save, brings it back. And the change is over, once.
     */
    public function testAnotherHotelTakesTheOldOnesPlaceOnce(): void
    {
        $old = $this->bookTheAdmiral();
        $this->store->change($old);

        $answer = $this->store->book($this->option(Storefront::MELIA, 'DBL 2+1', 'All Inclusive'), self::family());

        [$new, $line] = $this->store->newest();
        self::assertSame(['redirect', 'checkout.cart'], $answer);
        self::assertSame([['N', 'Rezervarea a fost schimbată.']], $this->store->notices, 'one notice, and it says what happened');
        self::assertSame([$new], array_keys(Storefront::cart()));
        self::assertSame([[$old, $new], [$new]], array_map('array_keys', $this->store->saved), 'saved with the new line first, then without the old one');
        self::assertSame([346, $this->store->price(880.0)], [$line['product_id'], $line['price']]);
        self::assertFalse($this->store->isChanging());

        $this->bookTheAdmiral();
        self::assertSame([['N', __('novoton_holidays.added_to_cart')]], $this->store->notices);
        self::assertSame([$new, $old], array_keys(Storefront::cart()), 'the next booking joins it');
    }

    /** Other meals in the room they have: one line, one booking, and the notice still says it was changed. */
    public function testAnotherChoiceAtTheSameHotelIsTheSameLine(): void
    {
        $old = $this->bookTheAdmiral();
        self::assertStringStartsWith('products.view?product_id=345&check_in=' . Storefront::june(7), $this->store->change($old));

        $this->store->book($this->option(Storefront::ADMIRAL, 'DBL 2+1 DELUXE', 'Mic Dejun Inclus'), self::family());

        [$new, $line] = $this->store->newest();
        self::assertSame($old, $new);
        self::assertCount(1, Storefront::cart());
        self::assertSame(['Mic Dejun Inclus (BB)', $this->store->price(640.0)], [$line['extra']['board_name'], $line['price']]);
        self::assertSame([['N', __('travel_core.booking_changed')]], $this->store->notices);
        self::assertCount(1, $this->store->saved, 'nothing to take out of the cart');
        self::assertFalse($this->store->isChanging());
    }

    /** A room by request, and several rooms, reach the cart by the same way out. */
    public function testARoomByRequestAndSeveralRoomsTakeItsPlaceToo(): void
    {
        $this->store->change($this->bookTheAdmiral());
        $this->store->book($this->option(Storefront::MELIA, 'FAM 2+2', 'All Inclusive'), self::family());
        self::assertSame([['N', __('travel_core.booking_changed')]], $this->store->notices);
        self::assertSame([$this->store->newest()[0]], array_keys(Storefront::cart()));

        $this->store->change($this->store->newest()[0]);
        $room = ['adults' => 2, 'children' => 1, 'childrenAges' => [7]];
        $this->store->results(Storefront::ADMIRAL, ['rooms_data' => json_encode([$room, $room])] + $this->stay);
        $this->store->openRooms([['DBL 2+1 DELUXE', 'Mic Dejun Inclus'], ['DBL 2+1 DELUXE', 'Ultra All Inclusive']]);
        $this->store->sendForm(self::family() + self::family(2));
        [$cartId, $line] = $this->store->newest();
        self::assertSame([['N', __('travel_core.booking_changed')]], $this->store->notices);
        self::assertSame([$cartId], array_keys(Storefront::cart()));
        self::assertSame(2, $line['extra']['num_rooms']);
    }

    /** Two hotels, each being changed in a browser tab of its own: the Admiral's new choice is the Admiral's. */
    public function testOfTwoOpenChangesOnlyTheHotelChosenChanges(): void
    {
        $admiral = $this->bookTheAdmiral();
        $melia = $this->bookTheMelia();
        $this->store->change($admiral);
        $this->store->change($melia);

        $this->store->book($this->option(Storefront::ADMIRAL, 'DBL 2+1 DELUXE', 'Mic Dejun Inclus'), self::family());

        self::assertSame([['N', __('travel_core.booking_changed')]], $this->store->notices);
        self::assertSame([$admiral, $melia], array_keys(Storefront::cart()));
        self::assertSame('Mic Dejun Inclus (BB)', Storefront::cart()[$admiral]['extra']['board_name']);
    }

    /**
     * From the Admiral to a hotel that already has a booking in the cart: its
     * line is written over, so the Admiral's stays. One choice gives up one
     * booking.
     */
    public function testAHotelAlreadyInTheCartDoesNotCostASecondBooking(): void
    {
        $admiral = $this->bookTheAdmiral();
        $melia = $this->bookTheMelia();
        $this->store->change($admiral);

        self::assertSame($melia, $this->bookTheMelia());

        self::assertSame([['N', __('novoton_holidays.added_to_cart')]], $this->store->notices);
        self::assertSame([$admiral, $melia], array_keys(Storefront::cart()));
    }

    /** What else is in the cart is not the change's business. */
    public function testTheOtherLinesOfTheCartStay(): void
    {
        $old = $this->bookTheAdmiral();
        $_SESSION['cart']['products'][99] = ['product_id' => 12, 'amount' => 2, 'price' => 35.0, 'extra' => []];
        $this->store->change($old);

        $this->store->book($this->option(Storefront::MELIA, 'DBL 2+1', 'All Inclusive'), self::family());

        self::assertSame([99, $this->store->newest()[0]], array_keys(Storefront::cart()));
    }

    /**
     * Every way back with an error, before a line reaches the cart.
     *
     * @return array<string, array{array<string, mixed>, array<string, mixed>, string, string}> what differs in
     *     the form sent, what changed at the store or at Novoton since it opened, the notice, the page it leads to
     */
    public static function refusals(): array
    {
        $guests = self::family();
        $form = 'novoton_booking.booking_form?hotel_id=1032&product_id=346&room_id=DBL';
        $guest = static fn (string $key, array $other): array => ['guests' => [$key => $other + $guests[$key]] + $guests];

        return [
            'the stay is in the past' => [['check_in' => '2020-06-07', 'check_out' => '2020-06-13'], [], 'novoton_holidays.invalid_booking_data', 'index.index'],
            'no room is named' => [['room_id' => ''], [], 'novoton_holidays.invalid_booking_data', 'index.index'],
            'the hotel is no longer sold' => [[], ['statuses' => [346 => 'D']], 'novoton_holidays.product_not_found', 'index.index'],
            'a title is missing' => [$guest('room1_adult_1', ['title' => '']), [], 'travel_core.guest_title_missing', $form],
            'a date of birth is missing' => [$guest('room1_adult_2', ['dob' => '']), [], 'travel_core.guest_birth_date_missing', $form],
            'an adult is too young' => [$guest('room1_adult_2', ['dob' => '14/03/' . (Storefront::year() - 16)]), [], 'travel_core.adult_must_be_18', $form],
            'the child is 18 by then' => [$guest('room1_child_1', ['dob' => '05/02/' . (Storefront::year() - 18)]), [], 'novoton_holidays.child_must_be_under_18', $form],
            'a guest is in no room' => [['guests' => $guests + Storefront::guests(2, ['mr', 'Ionescu', 'Dan', '30/01/1960'])], [], 'novoton_holidays.price_verification_failed', $form],
            'Novoton no longer has the room' => [[], ['offers' => []], 'novoton_holidays.price_verification_failed', $form],
            'Novoton does not answer' => [[], ['down' => true], 'novoton_holidays.price_check_unavailable', $form],
        ];
    }

    /**
     * @param array<string, mixed> $sent
     * @param array<string, mixed> $since
     */
    #[DataProvider('refusals')]
    public function testARefusalLeavesTheBookingAndTheChange(array $sent, array $since, string $notice, string $page): void
    {
        $old = $this->bookTheAdmiral();
        $line = Storefront::cart()[$old];
        $this->store->change($old);
        $this->store->get('booking_form', Storefront::offerOf($this->option(Storefront::MELIA, 'DBL 2+1', 'All Inclusive')));
        foreach ($since as $name => $value) {
            $this->store->{$name} = $value;
        }

        $answer = $this->store->sendForm($sent['guests'] ?? self::family(), array_diff_key($sent, ['guests' => true]));

        self::assertSame('redirect', $answer[0] ?? '');
        self::assertStringStartsWith($page, $answer[1]);
        self::assertSame([['E', __($notice)]], $this->store->notices);
        self::assertSame([$old => $line], Storefront::cart());
        self::assertSame([], $this->store->saved);
        self::assertTrue($this->store->isChanging(), 'the next booking still takes its place');
    }
}
