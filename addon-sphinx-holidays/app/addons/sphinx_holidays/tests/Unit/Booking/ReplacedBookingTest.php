<?php

declare(strict_types=1);

namespace Tygh\Addons\SphinxHolidays\Tests\Unit\Booking;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use Tygh\Addons\SphinxHolidays\Tests\Support\Storefront;

/**
 * "Change your selection" on a Sphinx booking in the cart: the next one takes
 * its place, on the same line at the same hotel, else on a line of its own
 * and the old one leaves the cart. Only a booking that reached the cart does
 * that; a refusal leaves the booking the guest has, and the change open.
 */
#[CoversNothing]
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ReplacedBookingTest extends TestCase
{
    private const array PARTY = ['adults' => '2', 'children' => '1', 'children_ages' => '7', 'rooms' => '1', 'departure_id' => '111'];

    private Storefront $store;

    #[\Override]
    protected function setUp(): void
    {
        $this->store = Storefront::open();
        $this->store->offers = [
            Storefront::ADMIRAL => [
                Storefront::offer('Double Room', 'ALL INCLUSIVE', 543.0),
                Storefront::offer('Family Room', 'ALL INCLUSIVE', 790.5),
            ],
            Storefront::PORTO_BELLO => [Storefront::offer('Double Room', 'ALL INCLUSIVE', 1400.0)],
        ];
        $this->store->packages['pkg'] = Storefront::package(Storefront::PORTO_BELLO, 'flight', ['2027-07-10', '2027-07-17'], [['name' => 'Double Room', 'adults' => 2, 'children_ages' => [7]]], 1200.0);
    }

    /** @return array<string, array<string, string>> two adults and a child of 7 at check-in */
    private static function family(): array
    {
        return Storefront::guests(1, ['mrs', 'Popescu', 'Ana', '14/03/1988'], ['mr', 'Popescu', 'Mihai', '02/11/1985'], ['girl', 'Popescu', 'Ioana', '05/05/2020', 7]);
    }

    /** @return array<string, mixed> */
    private function option(string $hotel, string $room = 'Double Room'): array
    {
        return Storefront::option($this->store->results($hotel, Storefront::stay('2027-07-10', '2027-07-17', [2, 7])), $room, 'All Inclusive');
    }

    /** Books one of the kinds: its product. */
    private function bookA(string $kind): int
    {
        $answer = match ($kind) {
            'hotel' => $this->store->book($this->option(Storefront::PORTO_BELLO), self::family()),
            'package' => $this->store->bookPackage(['offer_id' => 'pkg', 'departure_date' => '2027-07-10'] + self::PARTY, self::family()),
            default => $this->store->bookCircuit(['departure_date' => '2027-06-20'] + self::PARTY, self::family()),
        };
        self::assertSame(['redirect', 'checkout.cart'], $answer);

        return $kind === 'circuit' ? 900 : 346;
    }

    /** Books the Admiral's double room and asks to change it: its cart id. */
    private function changeTheAdmiral(): int
    {
        $this->store->book($this->option(Storefront::ADMIRAL), self::family());
        $cartId = $this->store->line(345)[0];
        $this->store->change($cartId);
        self::assertTrue($this->store->isChanging());

        return $cartId;
    }

    /** @return array<string, array{string, string}> the kind, its own notice */
    public static function kinds(): array
    {
        return [
            'a hotel' => ['hotel', 'sphinx_holidays.added_to_cart'],
            'a package' => ['package', 'sphinx_holidays.package_added_to_cart'],
            'a circuit' => ['circuit', 'sphinx_holidays.circuit_added_to_cart'],
        ];
    }

    #[DataProvider('kinds')]
    public function testWithoutAChangeABookingJoinsTheCartWithItsOwnNotice(string $kind, string $notice): void
    {
        $this->store->book($this->option(Storefront::ADMIRAL), self::family());

        $product = $this->bookA($kind);

        self::assertSame([['N', $notice]], $this->store->notices);
        self::assertSame([345, $product], array_column(Storefront::cart(), 'product_id'));
    }

    /** From the cart the session holds and from the one saved last, so nothing brings the old line back. */
    #[DataProvider('kinds')]
    public function testAnotherProductsBookingTakesTheOldOnesPlaceOnce(string $kind, string $notice): void
    {
        $old = $this->changeTheAdmiral();

        $product = $this->bookA($kind);

        $new = $this->store->line($product)[0];
        self::assertSame([['N', 'travel_core.booking_changed']], $this->store->notices, 'one notice, and it says what happened');
        self::assertSame([$new], array_keys(Storefront::cart()));
        self::assertSame([[$old, $new], [$new]], array_map('array_keys', $this->store->saved), 'saved with the new line first, then without the old one');
        self::assertFalse($this->store->isChanging());

        $this->store->book($this->option(Storefront::ADMIRAL), self::family());
        self::assertSame([['N', 'sphinx_holidays.added_to_cart']], $this->store->notices, 'the next one joins the cart');
        self::assertCount(2, Storefront::cart());
    }

    /** Two hotels in the cart, both being changed (two tabs): a new choice at the one is the one's. */
    public function testOfTwoChangesTheOneAtTheSameHotelEnds(): void
    {
        $this->store->book($this->option(Storefront::ADMIRAL), self::family());
        $this->bookA('hotel');
        [$admiral, $porto] = [$this->store->line(345)[0], $this->store->line(346)[0]];
        $kept = Storefront::cart()[$porto];
        $this->store->change($admiral);
        $this->store->change($porto);

        $this->store->book($this->option(Storefront::ADMIRAL, 'Family Room'), self::family());

        self::assertSame([['N', 'travel_core.booking_changed']], $this->store->notices);
        self::assertSame([$admiral, $porto], array_keys(Storefront::cart()));
        self::assertSame('Family Room', Storefront::cart()[$admiral]['extra']['room_name']);
        self::assertSame($kept, Storefront::cart()[$porto]);
    }

    /** A new choice at a hotel already in the cart gives that booking up: the one being changed must not go too. */
    public function testAChoiceAtAnotherHotelOfTheCartReplacesOnlyThatOne(): void
    {
        $this->store->book($this->option(Storefront::ADMIRAL), self::family());
        $this->bookA('hotel');
        [$admiral, $porto] = [$this->store->line(345)[0], $this->store->line(346)[0]];
        $kept = Storefront::cart()[$admiral];
        $this->store->change($admiral);

        $this->bookA('package');

        self::assertSame([['N', 'sphinx_holidays.package_added_to_cart']], $this->store->notices);
        self::assertSame([$admiral, $porto], array_keys(Storefront::cart()));
        self::assertSame($kept, Storefront::cart()[$admiral]);
        self::assertSame('package', Storefront::cart()[$porto]['extra']['booking_type'] ?? '');
        self::assertCount(1, $this->store->saved, 'saved once: nothing left the cart');
    }

    public function testAnotherRoomOfTheSameHotelTakesTheSameLine(): void
    {
        $old = $this->changeTheAdmiral();

        $this->store->book($this->option(Storefront::ADMIRAL, 'Family Room'), self::family());

        self::assertSame([['N', 'travel_core.booking_changed']], $this->store->notices);
        self::assertSame([$old], array_keys(Storefront::cart()));
        self::assertSame(['Family Room', Storefront::price(790.5)], [Storefront::cart()[$old]['extra']['room_name'], Storefront::cart()[$old]['price']]);
        self::assertFalse($this->store->isChanging());
    }

    /** @return array<string, array{string, array<string, mixed>, bool}> the kind, what differs in the form sent, whether Sphinx still has the offer */
    public static function refusals(): array
    {
        $guests = self::family();
        $tooOld = ['guests' => ['room1_child_1' => ['dob' => '05/05/2017'] + $guests['room1_child_1']] + $guests];
        $untitled = ['guests' => ['room1_adult_1' => ['title' => ''] + $guests['room1_adult_1']] + $guests];
        $all = [];
        foreach (['hotel', 'package', 'circuit'] as $kind) {
            $all += [
                "{$kind}: a title is missing" => [$kind, $untitled, true],
                "{$kind}: the child is older than searched" => [$kind, $tooOld, true],
                "{$kind}: no offer" => [$kind, ['offer_id' => ''], true],
            ];
        }

        return $all + [
            'hotel: sold out' => ['hotel', [], false],
            'package: sold out' => ['package', [], false],
            'package: paired with another hotel' => ['package', ['hotel_id' => Storefront::ADMIRAL], true],
        ];
    }

    /** @param array<string, mixed> $sent */
    #[DataProvider('refusals')]
    public function testARefusalLeavesTheBookingAndTheChange(string $kind, array $sent, bool $available): void
    {
        $old = $this->changeTheAdmiral();
        [$form, $mode, $query] = match ($kind) {
            'hotel' => ['booking_form', 'add_to_cart', Storefront::query($this->option(Storefront::PORTO_BELLO)['book_url'])],
            'package' => ['package_booking_form', 'package_add_to_cart', ['offer_id' => 'pkg', 'departure_date' => '2027-07-10'] + self::PARTY],
            default => ['circuit_booking_form', 'circuit_add_to_cart', ['circuit_id' => (string) Storefront::CIRCUIT, 'departure_date' => '2027-06-20'] + self::PARTY],
        };
        $this->store->get($form, $query);
        $fields = $this->store->hiddenFields($form);
        $this->store->soldOut = !$available;

        $answer = $this->store->post($mode, $sent + $fields + ['guests' => self::family()]);

        self::assertSame('redirect', $answer[0] ?? null);
        self::assertNotSame('checkout.cart', $answer[1] ?? null);
        self::assertNotContains('N', array_column($this->store->notices, 0), 'no word of success');
        self::assertSame([$old], array_keys(Storefront::cart()));
        self::assertTrue($this->store->isChanging());

        // The next try, a good one, still takes its place.
        $this->store->soldOut = false;
        $product = $this->bookA($kind);
        self::assertSame([$product], array_column(Storefront::cart(), 'product_id'));
        self::assertSame([['N', 'travel_core.booking_changed']], $this->store->notices);
    }

    /** The store will not keep the new line (its category, vendor or user group): the guest still has a booking. */
    public function testALineTheStoreDropsDoesNotTakeTheOldOnesPlace(): void
    {
        $old = $this->changeTheAdmiral();
        $this->store->unsellable = [346];

        $this->store->book($this->option(Storefront::PORTO_BELLO), self::family());

        self::assertSame([$old], array_keys(Storefront::cart()));
        self::assertTrue($this->store->isChanging());
        self::assertNotContains(['N', 'travel_core.booking_changed'], $this->store->notices);
    }
}
