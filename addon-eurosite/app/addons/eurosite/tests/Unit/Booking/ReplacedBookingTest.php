<?php

declare(strict_types=1);

namespace Tygh\Addons\Eurosite\Tests\Unit\Booking;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use Tygh\Addons\Eurosite\Tests\Support\Storefront;

/**
 * "Change your selection" on a Eurosite booking in the cart: the next one
 * takes its place. Every Eurosite booking has a cart line of its own number,
 * so the old line has to leave the cart: the guest would pay for both. Only a
 * booking that reached the cart does that; a refusal leaves the booking the
 * guest has, and the change open. The pages run as the store runs them
 * (Support\Storefront).
 */
#[CoversNothing]
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ReplacedBookingTest extends TestCase
{
    private const array STAY = ['check_in' => '2027-07-10', 'check_out' => '2027-07-16', 'adults' => '2', 'children_ages' => '7'];

    private Storefront $store;

    #[\Override]
    protected function setUp(): void
    {
        $this->store = Storefront::open();
        $this->store->offers = [
            Storefront::ADMIRAL => [
                Storefront::offer('DB Double Room', 'BB', 640.0),
                Storefront::offer('DB Double Room Sea View', 'HB', 790.5),
            ],
            Storefront::CONDOR => [Storefront::offer('DB Double Room', 'Mic dejun', 481.99)],
        ];
    }

    /** @return array<string, array<string, string>> two adults and a child of 7 at check-in */
    private static function family(): array
    {
        return Storefront::guests(
            1,
            ['mrs', 'Popescu', 'Ana', '14/03/1988'],
            ['mr', 'Popescu', 'Mihai', '02/11/1985'],
            ['girl', 'Popescu', 'Ioana', '05/05/2020', 7],
        );
    }

    /** @return array<string, array<string, string>> */
    private static function couple(): array
    {
        return array_slice(self::family(), 0, 2);
    }

    /** Books the Admiral's double room with breakfast: its cart id. */
    private function bookTheAdmiral(): int
    {
        $this->store->book(Storefront::option($this->store->results(Storefront::ADMIRAL, self::STAY), 'Cameră dublă', 'Mic dejun (BB)'), self::family());

        return $this->store->newest()[0];
    }

    public function testWithoutAChangeABookingJoinsTheCartWithItsOwnNotice(): void
    {
        $first = $this->bookTheAdmiral();
        self::assertSame([['N', __('eurosite.added_to_cart')]], $this->store->notices);

        $answer = $this->store->book(
            Storefront::option($this->store->results(Storefront::ADMIRAL, self::STAY), 'Cameră dublă (Double Room Sea View)', 'Demipensiune (HB)'),
            self::family(),
        );

        self::assertSame(['redirect', 'checkout.cart'], $answer);
        self::assertSame([['N', __('eurosite.added_to_cart')]], $this->store->notices);
        self::assertSame([$first, $this->store->newest()[0]], array_keys(Storefront::cart()), 'two bookings, two lines');
    }

    /**
     * The guest changes the room: the old line is gone from the cart in the
     * session and from the cart the store saved last, so no page, and no
     * later save, brings it back.
     */
    public function testTheNewRoomTakesTheOldOnesPlace(): void
    {
        $old = $this->bookTheAdmiral();
        $page = $this->store->change($old);
        self::assertStringStartsWith('products.view?product_id=345&check_in=2027-07-10&check_out=2027-07-16&adults=2&children=1&children_ages=7', $page);

        $answer = $this->store->book(
            Storefront::option($this->store->results(Storefront::ADMIRAL, self::STAY), 'Cameră dublă (Double Room Sea View)', 'Demipensiune (HB)'),
            self::family(),
        );

        [$new, $line] = $this->store->newest();
        self::assertSame(['redirect', 'checkout.cart'], $answer);
        self::assertSame([['N', __('travel_core.booking_changed')]], $this->store->notices, 'one notice, and it says what happened');
        self::assertNotSame($old, $new);
        self::assertSame([$new], array_keys(Storefront::cart()));
        self::assertSame([[$old, $new], [$new]], array_map('array_keys', $this->store->saved), 'saved with the new line first, then without the old one');
        self::assertSame([345, Storefront::price(790.5)], [$line['product_id'], $line['price']]);
        self::assertFalse($this->store->isChanging());

        // The guest goes on shopping: the cart is still the one they changed to.
        $this->store->results(Storefront::ADMIRAL, self::STAY);
        self::assertSame([$new], array_keys(Storefront::cart()));
    }

    /** Another hotel, by the search bar's guests: the change is over once, not for every booking after it. */
    public function testAnotherHotelTakesItsPlaceOnce(): void
    {
        $this->store->change($this->bookTheAdmiral());
        $condor = Storefront::option($this->store->results(Storefront::CONDOR, ['adults' => '2', 'children_ages' => ''] + self::STAY), 'Cameră dublă', 'Mic dejun');

        $this->store->book($condor, self::couple());
        [$new, $line] = $this->store->newest();
        self::assertSame([$new], array_keys(Storefront::cart()));
        self::assertSame(346, $line['product_id']);

        $this->store->book($condor, self::couple());
        self::assertSame([['N', __('eurosite.added_to_cart')]], $this->store->notices);
        self::assertSame([$new, $this->store->newest()[0]], array_keys(Storefront::cart()), 'a second booking joins the first');
    }

    /**
     * Two hotels in the cart, each being changed in a browser tab of its own:
     * the new room at the Admiral takes the Admiral's place, though the
     * Condor's change was opened last. The Condor's booking stays.
     */
    public function testOfTwoOpenChangesTheSameHotelsIsTheOneReplaced(): void
    {
        $admiral = $this->bookTheAdmiral();
        $condorRoom = Storefront::option($this->store->results(Storefront::CONDOR, self::STAY), 'Cameră dublă', 'Mic dejun');
        $this->store->book($condorRoom, self::family());
        $condor = $this->store->newest()[0];
        $this->store->change($admiral);
        $this->store->change($condor);

        $new = $this->bookTheAdmiral();

        self::assertSame([['N', __('travel_core.booking_changed')]], $this->store->notices);
        self::assertSame([$condor, $new], array_keys(Storefront::cart()));
    }

    /** What else is in the cart is not the change's business. */
    public function testTheOtherLinesOfTheCartStay(): void
    {
        $other = $this->bookTheAdmiral();
        $old = $this->bookTheAdmiral();
        $_SESSION['cart']['products'][99] = ['product_id' => 12, 'amount' => 2, 'price' => 35.0, 'extra' => []];
        $this->store->change($old);

        $this->bookTheAdmiral();

        self::assertSame([$other, 99, $this->store->newest()[0]], array_keys(Storefront::cart()));
    }

    /**
     * The store will not sell the new line (the product's category, vendor or
     * user group): the guest is told, keeps the booking they had, and can
     * still change it.
     */
    public function testABookingTheStoreDropsDoesNotTakeTheOldOnesPlace(): void
    {
        $old = $this->bookTheAdmiral();
        $this->store->change($old);
        $this->store->unsellable = [346];

        $answer = $this->store->book(
            Storefront::option($this->store->results(Storefront::CONDOR, self::STAY), 'Cameră dublă', 'Mic dejun'),
            self::family(),
        );

        self::assertSame('redirect', $answer[0] ?? null);
        self::assertStringStartsWith('products.view?product_id=346&check_in=2027-07-10', $answer[1] ?? '');
        self::assertSame([['E', __('eurosite.cart_line_dropped')]], $this->store->notices);
        self::assertSame('failed', $this->store->bookings[array_key_last($this->store->bookings)]['status']);
        self::assertSame([$old], array_keys(Storefront::cart()));
        self::assertTrue($this->store->isChanging());

        $this->store->unsellable = [];
        $new = $this->bookTheAdmiral();
        self::assertSame([['N', __('travel_core.booking_changed')]], $this->store->notices);
        self::assertSame([$new], array_keys(Storefront::cart()));
    }

    /**
     * Every way back with an error, before a line reaches the cart.
     *
     * @return array<string, array{array<string, mixed>, string, string}> what differs in the form sent, its notice, the page it leads to
     */
    public static function refusals(): array
    {
        $guests = self::family();
        $form = 'eurosite_booking.booking_form?offer_key=';

        return [
            'the offer expired' => [['offer_key' => str_repeat('0', 32)], 'eurosite.offer_expired', 'products.view?product_id=346'],
            'a guest is missing' => [['guests' => array_slice($guests, 0, 2)], 'eurosite.guests_invalid', $form],
            'a title is missing' => [['guests' => ['room1_adult_1' => ['title' => ''] + $guests['room1_adult_1']] + $guests], 'travel_core.guest_title_missing', $form],
            'an adult is too young' => [['guests' => ['room1_adult_2' => ['dob' => '02/11/2012'] + $guests['room1_adult_2']] + $guests], 'travel_core.adult_must_be_18', $form],
            'the child is older than searched' => [['guests' => ['room1_child_1' => ['dob' => '05/05/2017'] + $guests['room1_child_1']] + $guests], 'travel_core.child_age_mismatch', 'products.view?product_id=346&check_in=2027-07-10'],
        ];
    }

    /** @param array<string, mixed> $sent */
    #[DataProvider('refusals')]
    public function testARefusalLeavesTheBookingAndTheChange(array $sent, string $notice, string $page): void
    {
        $old = $this->bookTheAdmiral();
        $this->store->change($old);
        $offer = Storefront::offerOf(Storefront::option($this->store->results(Storefront::CONDOR, self::STAY), 'Cameră dublă', 'Mic dejun'));

        $answer = $this->store->post('add_to_cart', $sent + $offer + ['guests' => self::family()]);

        self::assertStringStartsWith($page, $answer[1] ?? '');
        self::assertCount(1, $this->store->notices);
        self::assertStringStartsWith(explode('[', __($notice))[0], $this->store->notices[0][1]);
        self::assertSame([$old], array_keys(Storefront::cart()));
        self::assertTrue($this->store->isChanging(), 'the next booking still takes its place');
    }

    /** A hotel page left open and its product then disabled, or the form's address opened by itself. */
    public function testNeitherDoesAHotelNoLongerSoldNorTheFormsBareAddress(): void
    {
        $old = $this->bookTheAdmiral();
        $this->store->change($old);
        $offer = Storefront::offerOf(Storefront::option($this->store->results(Storefront::CONDOR, self::STAY), 'Cameră dublă', 'Mic dejun'));

        $this->store->statuses = [346 => 'D'];
        self::assertSame(['redirect', 'index.index'], $this->store->post('add_to_cart', $offer + ['guests' => self::family()]));
        self::assertSame([['E', __('eurosite.hotel_not_bookable')]], $this->store->notices);
        self::assertSame(['redirect', 'products.view?product_id=346'], $this->store->get('add_to_cart', $offer));

        self::assertSame([$old], array_keys(Storefront::cart()));
        self::assertTrue($this->store->isChanging());
    }
}
