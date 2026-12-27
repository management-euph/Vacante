<?php

declare(strict_types=1);

namespace Tygh\Addons\NovotonHolidays\Tests\Unit\Booking;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use Tygh\Addons\NovotonHolidays\Services\ConfigProvider;
use Tygh\Addons\NovotonHolidays\Tests\Support\Storefront;
use Tygh\Registry;

/**
 * The booking form and the edit page as the guest opens them: the hotel
 * under the name its page has, the way back to its offers, and, while a
 * booking is being changed, its guests in the new booking's fields.
 */
#[CoversNothing]
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class BookingFormPrefillTest extends TestCase
{
    private const string ROOM = 'DBL 2+1 DELUXE';
    private const string MEAL = 'Ultra All Inclusive';

    /** @var array<string, string> 7–13 June, two adults and a child of 7 */
    private array $stay;

    private Storefront $store;

    #[\Override]
    protected function setUp(): void
    {
        $this->store = Storefront::open();
        $this->store->offers = [Storefront::ADMIRAL => [
            Storefront::offer(self::ROOM, 'BB', 640.0),
            Storefront::offer(self::ROOM, 'ULTRA ALL INCL', 1020.91),
        ]];
        $this->stay = ['check_in' => Storefront::june(7), 'check_out' => Storefront::june(13), 'adults' => '2', 'children' => '1', 'children_ages' => '7'];
    }

    /** @return array<string, array<string, string>> the child turns 8 on 10 June, while they are there */
    private static function family(): array
    {
        return Storefront::guests(
            1,
            ['mr', 'Popescu', 'Ion', '02/11/1985'],
            ['mrs', 'Popescu', 'Ana', '14/03/1988'],
            ['girl', 'Popescu', 'Mia', self::bornInJune(), 7],
        );
    }

    private static function bornInJune(): string
    {
        return '10/06/' . (Storefront::year() - 8);
    }

    /** @return array<string, array<string, string>> the family's fields as the shared guest rows read them (gb_prefill) */
    private static function prefill(): array
    {
        return [
            'room1_adult_1' => ['last_name' => 'Popescu', 'first_name' => 'Ion', 'dob' => '02/11/1985', 'title' => 'mr'],
            'room1_adult_2' => ['last_name' => 'Popescu', 'first_name' => 'Ana', 'dob' => '14/03/1988', 'title' => 'mrs'],
            'room1_child_1' => ['last_name' => 'Popescu', 'first_name' => 'Mia', 'dob' => self::bornInJune(), 'title' => 'girl'],
        ];
    }

    /** @param array<string, string> $other */
    private function openTheForm(string $meal = self::MEAL, array $other = []): void
    {
        $results = $this->store->results(Storefront::ADMIRAL, $other + $this->stay);
        self::assertNull($this->store->get('booking_form', Storefront::offerOf(Storefront::option($results, self::ROOM, $meal))));
    }

    /** Books the ultra all inclusive room and asks to change it. */
    private function bookAndChange(): void
    {
        $this->openTheForm();
        $this->store->sendForm(self::family());
        $this->store->change($this->store->newest()[0]);
    }

    /** @return array<string, array<string, string>> the open form's prefilled fields, sent as they are */
    private function asFilledIn(string $searchedAge = '7'): array
    {
        $sent = [];
        foreach ($this->store->page['guest_prefill'] as $field => $guest) {
            $sent[$field] = $guest + ['room' => $field[4]] + (str_contains($field, 'child') ? ['type' => 'child', 'age' => $searchedAge] : ['type' => 'adult', 'age' => '30']);
        }

        return $sent;
    }

    public function testANewBookingsFormHasTheProductsNameAndEmptyFields(): void
    {
        $this->openTheForm();

        $sidebar = $this->store->page['travel_booking_sidebar'];
        self::assertSame('Admiral Hotel', $sidebar['name']);
        self::assertSame('Admiral Hotel, Golden Sands, Varna, Bulgaria', $sidebar['copy_text'], 'what a click on the address copies');
        self::assertStringStartsWith('products.view?product_id=345&check_in=' . Storefront::june(7), $sidebar['change_url'], 'nothing in the cart to change: the search it came from');
        self::assertSame([], $this->store->page['guest_prefill']);
    }

    /** What Novoton is sent and what the store records keep Novoton's name. */
    public function testTheBookingItselfKeepsTheSuppliersName(): void
    {
        $this->openTheForm();
        $this->store->sendForm(self::family());

        self::assertSame('ADMIRAL', $this->store->bookings[701]['hotel_name']);
        self::assertSame('ADMIRAL', $this->store->newest()[1]['extra']['hotel_name']);
    }

    /** The guest who changes the meals types nobody again: sent as it opened, the form is accepted. */
    public function testWhileABookingIsChangedItsGuestsAreInTheFields(): void
    {
        $this->bookAndChange();

        $this->openTheForm('Mic Dejun Inclus');

        self::assertSame(self::prefill(), $this->store->page['guest_prefill']);
        self::assertArrayNotHasKey('is_edit_mode', $this->store->page, 'a new booking, sent to add_to_cart');

        self::assertSame(['redirect', 'checkout.cart'], $this->store->sendForm($this->asFilledIn()));
        self::assertSame([['N', __('travel_core.booking_changed')]], $this->store->notices);

        // The change is over: the next booking starts with empty fields.
        $this->openTheForm();
        self::assertSame([], $this->store->page['guest_prefill']);
    }

    /**
     * A week later the child is 8, though the search still says 7: the date
     * of birth decides, for the price and for the booking, as when it is
     * typed (booking-form.js tells the guest as soon as the form opens).
     */
    public function testAChildWhoTurnedEightByTheNewDatesIsBookedAsEight(): void
    {
        $this->bookAndChange();
        self::assertSame('7', $this->store->newest()[1]['extra']['children_ages']);

        $this->openTheForm(self::MEAL, ['check_in' => Storefront::june(14), 'check_out' => Storefront::june(20)]);
        self::assertSame(self::bornInJune(), $this->store->page['guest_prefill']['room1_child_1']['dob']);
        $this->store->sendForm($this->asFilledIn('7'));

        self::assertSame([['N', __('travel_core.booking_changed')]], $this->store->notices);
        $extra = $this->store->newest()[1]['extra'];
        self::assertSame([Storefront::june(14), '8', [8]], [$extra['check_in'], $extra['children_ages'], $extra['rooms_data'][0]['childrenAges']]);
    }

    /**
     * Two rooms: the summary counts who stays in both and names both meals,
     * its way back searches the same rooms, and each room's guests come back
     * in that room's fields.
     */
    public function testTwoRoomsKeepTheirOwnGuests(): void
    {
        $two = [['adults' => 2, 'children' => 1, 'childrenAges' => [7]], ['adults' => 1, 'children' => 0, 'childrenAges' => []]];
        $search = ['rooms_data' => (string) json_encode($two), 'adults' => '3'] + $this->stay;
        $rooms = [[self::ROOM, self::MEAL], [self::ROOM, 'Mic Dejun Inclus']];
        $this->store->results(Storefront::ADMIRAL, $search);

        $this->store->openRooms($rooms);
        $sidebar = $this->store->page['travel_booking_sidebar'];
        self::assertSame([2, 3, 1, 'Ultra All Inclusive, Mic Dejun Inclus'], [$sidebar['rooms'], $sidebar['adults'], $sidebar['children'], $sidebar['board_name']]);
        self::assertSame($two, json_decode(Storefront::query($sidebar['change_url'])['rooms_data'], true));

        $single = Storefront::guests(2, ['ms', 'Ionescu', 'Maria', '30/01/1960']);
        $this->store->sendForm(self::family() + $single);
        $this->store->change($this->store->newest()[0]);
        $this->store->results(Storefront::ADMIRAL, $search);
        $this->store->openRooms($rooms);
        self::assertEquals(
            self::prefill() + ['room2_adult_1' => ['last_name' => 'Ionescu', 'first_name' => 'Maria', 'dob' => '30/01/1960', 'title' => 'ms']],
            $this->store->page['guest_prefill'],
        );
    }

    /** "Birth date" switched off: the names and titles come back, the child's by the age booked. */
    public function testWithoutDatesOfBirthTheChildIsFilledInByAge(): void
    {
        Registry::set('addons.novoton_holidays', ['guest_birth_date' => 'N'] + (array) Registry::get('addons.novoton_holidays'));
        ConfigProvider::resetSettingsCache();
        $noDates = static fn (array $guests): array => array_map(static fn (array $guest): array => ['dob' => ''] + $guest, $guests);
        $this->openTheForm();
        self::assertFalse($this->store->page['novoton_show_guest_dob']);
        $this->store->sendForm($noDates(self::family()));
        $this->store->change($this->store->newest()[0]);

        $this->openTheForm();

        self::assertEquals($noDates(self::prefill()), $this->store->page['guest_prefill']);
    }

    /** "Edit" on the checkout: the booking's own page, whose "Change your selection" opens the change. */
    public function testTheEditPageHasTheSameNameAndOpensTheChange(): void
    {
        $this->openTheForm();
        $this->store->sendForm(self::family());
        [$cartId, $line] = $this->store->newest();

        self::assertNull($this->store->get('edit_booking', ['booking_id' => (string) $line['extra']['novoton_booking_id'], 'cart_id' => (string) $cartId]));

        self::assertTrue($this->store->page['is_edit_mode']);
        self::assertSame(self::prefill(), $this->store->page['guest_prefill']);
        $sidebar = $this->store->page['travel_booking_sidebar'];
        self::assertSame(
            ['Admiral Hotel', 'Admiral Hotel, Golden Sands, Varna, Bulgaria', 'travel_change.start?cart_id=' . $cartId],
            [$sidebar['name'], $sidebar['copy_text'], $sidebar['change_url']],
        );
        self::assertFalse($this->store->isChanging(), 'only the link opens it');
    }
}
