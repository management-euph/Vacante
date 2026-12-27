<?php

declare(strict_types=1);

namespace Tygh\Addons\Eurosite\Tests\Unit\Packages;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use Tygh\Addons\Eurosite\Services\PackageDepartures;
use Tygh\Addons\Eurosite\Tests\Support\Storefront;

/**
 * "Change your selection" on a package in the cart: the hotel's page opens
 * on the same departure, and the next booking takes the package's place. The
 * page's bar knows a departure city by its number, so the line keeps it.
 */
#[CoversNothing]
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class PackageWayBackTest extends TestCase
{
    private const array STAY = ['check_in' => '2027-07-10', 'check_out' => '2027-07-16', 'adults' => '2', 'children_ages' => ''];

    private Storefront $store;

    #[\Override]
    protected function setUp(): void
    {
        $this->store = Storefront::open();
        $this->store->offers = [Storefront::ADMIRAL => [Storefront::offer('DB Double Room', 'BB', 640.0)]];
    }

    /** @return array<string, array<string, string>> */
    private static function couple(): array
    {
        return Storefront::guests(1, ['mrs', 'Popescu', 'Ana', '14/03/1988'], ['mr', 'Popescu', 'Mihai', '02/11/1985']);
    }

    /** Books the hotel's first package from a city: its cart id. */
    private function bookThePackage(string $city): int
    {
        $answer = $this->store->bookPackage($city, self::couple());
        self::assertSame(['redirect', 'checkout.cart'], $answer);

        return $this->store->newest()[0];
    }

    /** Books the Admiral's double room: its cart id. */
    private function bookTheStay(): int
    {
        $this->store->book(Storefront::option($this->store->results(Storefront::ADMIRAL, self::STAY), 'Cameră dublă', 'Mic dejun (BB)'), self::couple());

        return $this->store->newest()[0];
    }

    /**
     * Cluj, the city the bar does not open on by itself: the address says
     * everything the bar's search asked, and the hotel's own routes know the
     * departure by it.
     */
    public function testThePageOpensOnTheSameDeparture(): void
    {
        $cartId = $this->bookThePackage('ROCLJNPC');

        parse_str(explode('?', $this->store->change($cartId), 2)[1], $address);

        self::assertSame([
            'product_id' => '347',
            'transport' => 'flight',
            'departure_id' => (string) PackageDepartures::departureId('ROCLJNPC'),
            'departure_date' => '2027-09-21',
            'nights' => '7',
            'adults' => '2',
        ], array_diff_key($address, array_flip(['rooms', 'rooms_data'])));
        self::assertSame([['adults' => 2, 'children' => 0, 'childrenAges' => []]], json_decode($address['rooms_data'], true));

        $route = static fn (string $code, string $name): array => ['transport' => 'plane', 'dep_city_code' => $code, 'dep_country_code' => 'RO', 'dep_city_name' => $name, 'dates_json' => '["2027-09-14","2027-09-21"]'];
        $modes = PackageDepartures::group([$route('ROBCH1', 'Bucharest'), $route('ROCLJNPC', 'Cluj Napoca')], '2027-01-01', [7, 10, 14]);
        $departure = PackageDepartures::offered($modes, $address['transport'], (int) $address['departure_id'], $address['departure_date'], (int) $address['nights']);
        self::assertSame('Cluj Napoca', $departure['name'] ?? null);
    }

    /**
     * Eurosite may offer a stay a night shorter than the one asked for (a
     * flight by night): the page opens on the length the guest searched, the
     * only one its bar has, and the cart says the nights they sleep there.
     */
    public function testThePageOpensOnTheLengthThatWasSearched(): void
    {
        $this->store->packageCheckOut = '2027-09-27';
        $cartId = $this->bookThePackage('ROCLJNPC');

        parse_str(explode('?', $this->store->change($cartId), 2)[1], $address);

        self::assertSame('7', $address['nights']);
        self::assertSame(6, $this->store->newest()[1]['extra']['nights']);
    }

    /** The number is the page's own: the supplier's booking row keeps the supplier's code. */
    public function testTheBookingRowKeepsEurositesCode(): void
    {
        $this->bookThePackage('ROCLJNPC');

        $row = $this->store->bookings[array_key_last($this->store->bookings)];
        self::assertSame('ROCLJNPC', $row['dep_city_code']);
        self::assertArrayNotHasKey('departure_id', $row);
        self::assertSame(PackageDepartures::departureId('ROCLJNPC'), $this->store->newest()[1]['extra']['departure_id']);
    }

    public function testAnotherPackageTakesItsPlace(): void
    {
        $old = $this->bookThePackage('ROCLJNPC');
        $this->store->change($old);

        $new = $this->bookThePackage('ROBCH1');

        self::assertSame([['N', __('travel_core.booking_changed')]], $this->store->notices);
        self::assertSame([$new], array_keys(Storefront::cart()));
        self::assertSame([[$old, $new], [$new]], array_map('array_keys', $this->store->saved), 'saved with the new line first, then without the old one');
        self::assertFalse($this->store->isChanging());
    }

    /** From a package to a stay and back: each takes the other's place. */
    public function testAStayTakesAPackagesPlaceAndAPackageAStays(): void
    {
        $this->store->change($this->bookThePackage('ROBCH1'));
        $stay = $this->bookTheStay();
        self::assertSame([['N', __('travel_core.booking_changed')]], $this->store->notices);
        self::assertSame([$stay], array_keys(Storefront::cart()));

        $this->store->change($stay);
        $package = $this->bookThePackage('ROBCH1');
        self::assertSame([['N', __('travel_core.booking_changed')]], $this->store->notices);
        self::assertSame([$package], array_keys(Storefront::cart()));

        $this->bookThePackage('ROBCH1');
        self::assertSame([['N', __('eurosite.added_to_cart')]], $this->store->notices, 'no change open: it joins the cart');
        self::assertCount(2, Storefront::cart());
    }

    /** The store will not sell the package: the guest keeps the stay they had and can still change it. */
    public function testAPackageTheStoreDropsDoesNotTakeTheStaysPlace(): void
    {
        $stay = $this->bookTheStay();
        $this->store->change($stay);
        $this->store->unsellable = [347];

        $answer = $this->store->bookPackage('ROCLJNPC', self::couple());

        self::assertStringStartsWith('products.view?product_id=347&transport=flight&departure_id=' . PackageDepartures::departureId('ROCLJNPC') . '&departure_date=2027-09-21&nights=7', $answer[1] ?? '');
        self::assertSame([['E', __('eurosite.cart_line_dropped')]], $this->store->notices);
        self::assertSame('failed', $this->store->bookings[array_key_last($this->store->bookings)]['status']);
        self::assertSame([$stay], array_keys(Storefront::cart()));
        self::assertTrue($this->store->isChanging());
    }

    /**
     * The ways back with an error, before a line reaches the cart.
     *
     * @return array<string, array{array<string, mixed>, string, string}> what differs in the form sent, its notice, the page it leads to
     */
    public static function refusals(): array
    {
        $guests = self::couple();
        $form = 'eurosite_booking.package_booking_form?package_key=';

        return [
            'the offer expired' => [['package_key' => str_repeat('0', 32)], 'eurosite.offer_expired', 'products.view?product_id=347'],
            'a guest is missing' => [['guests' => array_slice($guests, 0, 1)], 'eurosite.guests_invalid', $form],
            'a date of birth is missing' => [['guests' => ['room1_adult_2' => ['dob' => ''] + $guests['room1_adult_2']] + $guests], 'eurosite.package_dob_required', $form],
            'an adult is too young' => [['guests' => ['room1_adult_2' => ['dob' => '02/11/2012'] + $guests['room1_adult_2']] + $guests], 'travel_core.adult_must_be_18', $form],
        ];
    }

    /** @param array<string, mixed> $sent */
    #[DataProvider('refusals')]
    public function testARefusalLeavesTheBookingAndTheChange(array $sent, string $notice, string $page): void
    {
        $stay = $this->bookTheStay();
        $this->store->change($stay);
        $this->store->packageForm('ROBCH1');

        $answer = $this->store->post('package_add_to_cart', $sent + [
            'package_key' => $this->store->page['eurosite_package_key'],
            'return_product_id' => '347',
            'guests' => self::couple(),
        ]);

        self::assertStringStartsWith($page, $answer[1] ?? '');
        self::assertSame([__($notice)], array_column($this->store->notices, 1));
        self::assertSame([$stay], array_keys(Storefront::cart()));
        self::assertTrue($this->store->isChanging(), 'the next booking still takes its place');
    }
}
