<?php

declare(strict_types=1);

namespace Tygh\Addons\Eurosite\Tests\Unit\Booking;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use Tygh\Addons\Eurosite\Tests\Support\Storefront;

/**
 * The booking forms of a stay and of a package, as the guest opens them: the
 * hotel under the name its page has, and, while a booking is being changed,
 * its guests in the fields.
 */
#[CoversNothing]
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class BookingFormPrefillTest extends TestCase
{
    private const array STAY = ['check_in' => '2027-07-10', 'check_out' => '2027-07-16', 'adults' => '2', 'children_ages' => '7'];

    /** The family's fields as the shared guest rows read them (gb_prefill). */
    private const array FAMILY = [
        'room1_adult_1' => ['last_name' => 'Popescu', 'first_name' => 'Ana', 'dob' => '14/03/1988', 'title' => 'mrs'],
        'room1_adult_2' => ['last_name' => 'Popescu', 'first_name' => 'Mihai', 'dob' => '02/11/1985', 'title' => 'mr'],
        'room1_child_1' => ['last_name' => 'Popescu', 'first_name' => 'Ioana', 'dob' => '05/05/2020', 'title' => 'girl'],
    ];

    private Storefront $store;

    #[\Override]
    protected function setUp(): void
    {
        $this->store = Storefront::open();
        $this->store->offers = [Storefront::ADMIRAL => [
            Storefront::offer('DB Double Room', 'BB', 640.0),
            Storefront::offer('DB Double Room Sea View', 'BB', 702.1),
        ]];
    }

    /** @return array<string, array<string, string>> */
    private static function family(): array
    {
        return Storefront::guests(
            1,
            ['mrs', 'Popescu', 'Ana', '14/03/1988'],
            ['mr', 'Popescu', 'Mihai', '02/11/1985'],
            ['girl', 'Popescu', 'Ioana', '05/05/2020', 7],
        );
    }

    /** @return array<string, string> the plain double's or the sea view's "Rezervă" */
    private function offerFor(string $room): array
    {
        return Storefront::offerOf(Storefront::option($this->store->results(Storefront::ADMIRAL, self::STAY), $room, 'Mic dejun (BB)'));
    }

    /** Books the plain double and asks to change it. */
    private function bookAndChange(): void
    {
        $this->store->post('add_to_cart', $this->offerFor('Cameră dublă') + ['guests' => self::family()]);
        $this->store->change($this->store->newest()[0]);
    }

    public function testAStaysFormHasTheProductsNameAndEmptyFields(): void
    {
        self::assertNull($this->store->get('booking_form', $this->offerFor('Cameră dublă')));

        $sidebar = $this->store->page['travel_booking_sidebar'];
        self::assertSame('Admiral Hotel', $sidebar['name']);
        self::assertSame('Admiral Hotel, Nisipurile de Aur, BG', $sidebar['copy_text'], 'what a click on the address copies');
        self::assertStringStartsWith('products.view?product_id=345&check_in=2027-07-10', $sidebar['change_url'], 'nothing in the cart to change: the link is the search it came from');
        self::assertSame([], $this->store->page['eurosite_guest_prefill']);
    }

    /** What the supplier is sent and what the store records keep the supplier's name. */
    public function testTheBookingItselfKeepsTheSuppliersName(): void
    {
        $this->store->post('add_to_cart', $this->offerFor('Cameră dublă') + ['guests' => self::family()]);

        self::assertSame('ADMIRAL', $this->store->bookings[array_key_last($this->store->bookings)]['hotel_name']);
        self::assertSame('ADMIRAL', $this->store->newest()[1]['extra']['hotel_name']);
    }

    /** The guest who changes the room types nobody again: sent as it opened, the form is accepted. */
    public function testWhileABookingIsChangedItsGuestsAreInTheFields(): void
    {
        $this->bookAndChange();
        $offer = $this->offerFor('Cameră dublă (Double Room Sea View)');

        $this->store->get('booking_form', $offer);

        self::assertSame(self::FAMILY, $this->store->page['eurosite_guest_prefill']);

        $sent = [];
        foreach ($this->store->page['eurosite_guest_prefill'] as $field => $guest) {
            $sent[$field] = $guest + ['room' => '1'] + (str_contains($field, 'child') ? ['type' => 'child', 'age' => '7'] : ['type' => 'adult']);
        }
        self::assertSame(['redirect', 'checkout.cart'], $this->store->post('add_to_cart', $offer + ['guests' => $sent]));
        self::assertSame([['N', __('travel_core.booking_changed')]], $this->store->notices);

        // The change is over: the next booking starts with empty fields.
        $this->store->get('booking_form', $this->offerFor('Cameră dublă'));
        self::assertSame([], $this->store->page['eurosite_guest_prefill']);
    }

    /** Each room's guests in that room's fields. */
    public function testTheGuestsOfTwoRoomsComeBackEachInTheirRoom(): void
    {
        $this->store->offers[Storefront::ADMIRAL] = [Storefront::offer(['DB Double Room', 'SB Single Room'], 'BB', 1100.0)];
        $two = ['rooms_data' => '[{"adults":2,"children":1,"childrenAges":[7]},{"adults":1,"children":0,"childrenAges":[]}]', 'adults' => '3'] + self::STAY;
        $option = $this->store->results(Storefront::ADMIRAL, $two)['rooms'][0]['options'][0];
        $this->store->book($option, self::family() + Storefront::guests(2, ['ms', 'Ionescu', 'Maria', '30/01/1960']));
        $this->store->change($this->store->newest()[0]);

        $this->store->get('booking_form', Storefront::offerOf($this->store->results(Storefront::ADMIRAL, $two)['rooms'][0]['options'][0]));

        self::assertEquals(
            self::FAMILY + ['room2_adult_1' => ['last_name' => 'Ionescu', 'first_name' => 'Maria', 'dob' => '30/01/1960', 'title' => 'ms']],
            $this->store->page['eurosite_guest_prefill'],
        );
    }

    /** Another search, for one child of 12: nobody's date of birth in that child's field. */
    public function testAChildOfAnotherAgeIsTypedAnew(): void
    {
        $this->bookAndChange();
        $older = Storefront::option($this->store->results(Storefront::ADMIRAL, ['children_ages' => '12'] + self::STAY), 'Cameră dublă', 'Mic dejun (BB)');

        $this->store->get('booking_form', Storefront::offerOf($older));

        self::assertSame(array_slice(self::FAMILY, 0, 2), $this->store->page['eurosite_guest_prefill']);
    }

    /**
     * From a stay to a package at another hotel: the same two things on the
     * package's form. It is for two adults, so the child has no field there.
     */
    public function testAPackagesFormHasThemToo(): void
    {
        self::assertNull($this->store->packageForm('ROBCH1'));
        self::assertSame('Aydinbey Gold Dreams', $this->store->page['travel_booking_sidebar']['name']);
        self::assertStringStartsWith('Aydinbey Gold Dreams, ', $this->store->page['travel_booking_sidebar']['copy_text']);
        self::assertSame([], $this->store->page['eurosite_guest_prefill']);

        $this->bookAndChange();
        $this->store->packageForm('ROBCH1');

        self::assertSame(array_slice(self::FAMILY, 0, 2), $this->store->page['eurosite_guest_prefill']);
    }

    /** Both templates hand them to the shared guest rows, once per room. */
    public function testBothTemplatesFillTheSharedGuestRows(): void
    {
        $views = dirname(__DIR__, 6) . '/design/themes/responsive/templates/addons/eurosite/views/eurosite_booking/';
        foreach (['booking_form.tpl', 'package_booking_form.tpl'] as $template) {
            self::assertSame(1, preg_match(
                '~\{foreach from=\$eurosite_rooms item=es_room\}.*?\{include file="addons/travel_core/components/booking_guest_room_body\.tpl"([^}]*)\}~s',
                (string) file_get_contents($views . $template),
                $include,
            ), $template);
            self::assertStringContainsString('gb_prefill=$eurosite_guest_prefill|default:[]', $include[1], $template);
        }
    }
}
