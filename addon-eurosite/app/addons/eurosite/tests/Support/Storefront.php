<?php

declare(strict_types=1);

namespace Tygh\Addons\Eurosite\Tests\Support;

use Tygh\Addons\Eurosite\Api\EurositeApiClient;
use Tygh\Addons\Eurosite\EurositeXmlBuilder;
use Tygh\Addons\Eurosite\EurositeXmlParser;
use Tygh\Addons\Eurosite\Services\Container;
use Tygh\Addons\Eurosite\Services\PackageQuote;
use Tygh\Addons\Eurosite\Services\SellingPrice;
use Tygh\Registry;
use Tygh\Tygh;

/**
 * A store that sells three Eurosite hotels, for a test that goes through the
 * booking pages as a guest does: the hotel page's search, the booking form,
 * the cart. The router, the controllers, the services and Travel Core's
 * functions and cart hook are the real ones; the store itself
 * (storefront_stubs.php), its database (DbStub) and Eurosite's answers
 * (ScriptedTransport) are stood in.
 *
 * The stand-ins are global, so a test using this runs in its own process:
 * #[RunTestsInSeparateProcesses] and #[PreserveGlobalState(false)].
 */
final class Storefront
{
    // The hotels by Eurosite's code, and the products they are sold as.
    public const string ADMIRAL = 'BG0063';
    public const string CONDOR = 'RO0099';
    public const string AYDINBEY = 'TR0012';

    /** The products' names, as their pages show them: not the supplier's. */
    public const array PRODUCTS = [345 => 'Admiral Hotel', 346 => 'Hotel Condor', 347 => 'Aydinbey Gold Dreams'];

    /** ?:eurosite_hotels, by the hotel's code. */
    private const array HOTELS = [
        self::ADMIRAL => ['product_id' => '345', 'name' => 'ADMIRAL', 'country_code' => 'BG', 'city_code' => 'BGNSPDAR', 'city_name' => 'Nisipurile de Aur'],
        self::CONDOR => ['product_id' => '346', 'name' => 'CONDOR', 'country_code' => 'RO', 'city_code' => 'ROMM', 'city_name' => 'Mamaia'],
        self::AYDINBEY => ['product_id' => '347', 'name' => 'AYDINBEY GOLD DREAMS', 'country_code' => 'TR', 'city_code' => 'TRALN', 'city_name' => 'Alanya'],
    ];

    /** What one euro is worth in the store's own currency (?:currencies). */
    private const float COEFFICIENT = 4.9767;

    private static ?self $current = null;

    /** @var list<array{string, string}> the last page's notices: type, text */
    public array $notices = [];

    /** @var array<string, mixed> what the last page gave its template */
    public array $page = [];

    /** @var list<array<array-key, mixed>> the cart's lines, each time the last page saved the cart */
    public array $saved = [];

    /** @var array<int, array<string, mixed>> ?:eurosite_bookings, by booking_id */
    public array $bookings = [];

    /** @var list<int> products the store will not keep in a cart (their category, vendor, user group...) */
    public array $unsellable = [];

    /** @var array<int, string> products with another status than A */
    public array $statuses = [];

    /** @var array<string, list<array{rooms: list<string>, meal: string, price: float, rate: string, availability: string}>> what Eurosite offers now, by hotel (offer()) */
    public array $offers = [];

    /** The day the packages' stay ends, as Eurosite offers it: seven nights are asked for from 2027-09-21. */
    public string $packageCheckOut = '2027-09-28';

    /** The store, open and empty, with a new guest in it. */
    public static function open(): self
    {
        require_once __DIR__ . '/storefront_stubs.php';
        $core = dirname(__DIR__, 6) . '/addon-travel-core/app/addons/travel_core';
        foreach (['functions/booking_change', 'functions/booking_sidebar', 'functions/cart_skip', 'hooks/cart_hooks'] as $file) {
            require_once "{$core}/{$file}.php";
        }
        $labels = [];
        foreach ([dirname(__DIR__, 2), $core] as $addon) {
            $labels += array_map(static fn (array $texts): string => $texts['ro'], require $addon . '/lang_keys.php');
        }
        $GLOBALS['eurosite_labels'] = $labels;

        $store = new self();
        self::$current = $store;
        $_SESSION = [];
        Tygh::$app = ['session' => $store->session(), 'view' => $store->view()];
        Registry::$values = [
            'addons.eurosite' => ['payment_terms_text' => "Avans 30% la rezervare\nRestul cu 30 de zile înainte"],
            'config.crypt_key' => 'the store\'s secret',
        ];
        $store->database();
        Container::reset();
        (new \ReflectionProperty(Container::class, 'api'))->setValue(null, new EurositeApiClient(
            new ScriptedTransport($store->supplier(...)),
            new EurositeXmlBuilder('u', 'p', 'RO'),
            new EurositeXmlParser(),
            'LA',
        ));

        return $store;
    }

    public static function current(): self
    {
        return self::$current ?? throw new \LogicException('No storefront is open.');
    }

    // ── The guest ───────────────────────────────────────────────────────

    /**
     * Opens a page.
     *
     * @param array<string, mixed> $query
     *
     * @return array<int, string>|null what the controller answers: null = the page, else its status and address
     */
    public function get(string $mode, array $query = []): ?array
    {
        return $this->request('GET', $mode, $query);
    }

    /**
     * Sends a form.
     *
     * @param array<string, mixed> $fields
     *
     * @return array<int, string>|null
     */
    public function post(string $mode, array $fields): ?array
    {
        return $this->request('POST', $mode, $fields);
    }

    /**
     * The room cards the hotel's page shows for a stay (its booking engine
     * asks for them); [] when it has none.
     *
     * @param array<string, string> $stay check_in, check_out, adults, children_ages, rooms_data
     *
     * @return array<string, mixed>
     */
    public function results(string $hotel, array $stay): array
    {
        $this->get('search', ['design' => 'a', 'hotel_id' => $hotel, 'product_id' => self::HOTELS[$hotel]['product_id']] + $stay);

        return $this->page['travel_design_a_results'];
    }

    /**
     * "Rezervă" on a card's option, then the booking form sent with these
     * guests: what add_to_cart answers.
     *
     * @param array<string, mixed> $option option()
     * @param array<string, array<string, string>> $guests guests()
     *
     * @return array<int, string>|null
     */
    public function book(array $option, array $guests): ?array
    {
        $offer = self::offerOf($option);
        $this->get('booking_form', $offer);

        return $this->post('add_to_cart', $offer + ['guests' => $guests]);
    }

    /**
     * "Rezervă" on the hotel's first package from a departure city: its
     * booking page. Then $page has the key the form posts.
     *
     * @return array<int, string>|null
     */
    public function packageForm(string $departureCity): ?array
    {
        $hotel = self::HOTELS[self::AYDINBEY];
        $blocks = (new PackageQuote(Container::getApi(), Container::packageOfferTokens(), SellingPrice::forStore()))->blocks(
            ['product_code' => self::AYDINBEY, 'tourop_code' => 'LA', 'country_code' => $hotel['country_code'], 'city_code' => $hotel['city_code']],
            ['code' => $departureCity, 'country_code' => 'RO'],
            'flight',
            '2027-09-21',
            7,
            [['adults' => 2, 'children_ages' => []]],
            'EUR',
            'RO',
        );

        return $this->get('package_booking_form', ['offer_id' => $blocks[0]['offers'][0]['offer_id'], 'adults' => '2']);
    }

    /**
     * That page's form sent with these guests: what package_add_to_cart
     * answers.
     *
     * @param array<string, array<string, string>> $guests
     *
     * @return array<int, string>|null
     */
    public function bookPackage(string $departureCity, array $guests): ?array
    {
        $this->packageForm($departureCity);

        return $this->post('package_add_to_cart', [
            'package_key' => $this->page['eurosite_package_key'],
            'return_product_id' => (string) $this->page['eurosite_return_product_id'],
            'guests' => $guests,
        ]);
    }

    /** "Change your selection" on a line of the cart: the page it opens. */
    public function change(int $cartId): string
    {
        return fn_travel_core_booking_change_start((string) $cartId);
    }

    /** Whether the store still knows a booking is being changed. */
    public function isChanging(): bool
    {
        return fn_travel_core_booking_change_line() !== [];
    }

    /** @return array<array-key, mixed> the lines in the guest's cart, by cart id */
    public static function cart(): array
    {
        return $_SESSION['cart']['products'] ?? [];
    }

    /**
     * The cart line of the newest booking.
     *
     * @return array{int, array<string, mixed>} its cart id and the line
     */
    public function newest(): array
    {
        foreach (self::cart() as $cartId => $line) {
            if (($line['extra']['eurosite_booking_id'] ?? 0) === array_key_last($this->bookings)) {
                return [$cartId, $line];
            }
        }

        throw new \LogicException('The newest booking is not in the cart: ' . json_encode($this->notices, JSON_UNESCAPED_UNICODE));
    }

    // ── What it is made of ──────────────────────────────────────────────

    /**
     * An offer of Eurosite's.
     *
     * @param string|list<string> $rooms its room(s), each "GCode the hotel's own name" ("DB Double Room Sea View")
     * @param string $meal the hotel's own word for the meals ("BB"); '' for none
     *
     * @return array{rooms: list<string>, meal: string, price: float, rate: string, availability: string}
     */
    public static function offer(string|array $rooms, string $meal, float $price, string $rate = 'Standard', string $availability = 'IM'): array
    {
        return ['rooms' => (array) $rooms, 'meal' => $meal, 'price' => $price, 'rate' => $rate, 'availability' => $availability];
    }

    /**
     * One room's guests as the booking form posts them
     * (booking_guest_room_body.tpl), each [title, last name, first name, date
     * of birth], a child with its age after them.
     *
     * @param array{0: string, 1: string, 2: string, 3: string, 4?: int} ...$people
     *
     * @return array<string, array<string, string>>
     */
    public static function guests(int $room, array ...$people): array
    {
        $posted = [];
        $count = ['adult' => 0, 'child' => 0];
        foreach ($people as [0 => $title, 1 => $last, 2 => $first, 3 => $dob]) {
            $age = $people[array_sum($count)][4] ?? null;
            $type = $age === null ? 'adult' : 'child';
            $number = ++$count[$type];
            $posted["room{$room}_{$type}_{$number}"] = [
                'title' => $title, 'last_name' => $last, 'first_name' => $first, 'dob' => $dob, 'type' => $type, 'room' => (string) $room,
            ] + ($age === null ? [] : ['age' => (string) $age]) + ($room === 1 && $type === 'adult' && $number === 1 ? ['is_holder' => '1'] : []);
        }

        return $posted;
    }

    /**
     * The option of the results that shows this room with these meals.
     *
     * @param array<string, mixed> $results results()
     *
     * @return array<string, mixed>
     */
    public static function option(array $results, string $room, string $meal): array
    {
        foreach ($results['rooms'] ?? [] as $card) {
            foreach ($card['options'] as $option) {
                if ($card['name'] === $room && $option['meal'] === $meal) {
                    return $option;
                }
            }
        }

        throw new \LogicException("The page has no \"{$room}\" with \"{$meal}\": " . json_encode($results, JSON_UNESCAPED_UNICODE));
    }

    /**
     * What an option's "Rezervă" carries: offer_key and return_product_id.
     *
     * @param array<string, mixed> $option
     *
     * @return array<string, string>
     */
    public static function offerOf(array $option): array
    {
        parse_str((string) parse_url($option['book_url'], PHP_URL_QUERY), $query);
        unset($query['dispatch']);

        return $query;
    }

    /** An amount in euros on the store's own scale, as the cart has it. */
    public static function price(float $euros): float
    {
        return round($euros * self::COEFFICIENT, 2);
    }

    // ── The store ───────────────────────────────────────────────────────

    /**
     * fn_calculate_cart_content(): the store drops what it will not sell, and
     * Travel Core's hook reads the lines' rooms.
     *
     * @param array<array-key, mixed> $cart
     * @param array<array-key, mixed> $auth
     */
    public function calculate(array &$cart, array $auth): void
    {
        $cart['products'] = array_filter(
            $cart['products'],
            fn (array $line): bool => !in_array($line['product_id'], $this->unsellable, true),
        );
        $products = $cart['products'];
        fn_travel_core_calculate_cart_items_post($cart, $products, $auth);
    }

    /**
     * @param array<string, mixed> $request
     *
     * @return array<int, string>|null
     */
    private function request(string $method, string $mode, array $request): ?array
    {
        // A page of its own: the session comes back as it was stored.
        $_SESSION = unserialize(serialize($_SESSION));
        $_SERVER['REQUEST_METHOD'] = $method;
        $_REQUEST = $request;
        $_POST = $method === 'POST' ? $request : [];
        $this->notices = $this->page = $this->saved = [];

        // The router reads $mode, as in the store.
        return require dirname(__DIR__, 2) . '/controllers/frontend/eurosite_booking.php';
    }

    /** Tygh::$app['session']: $_SESSION behind an ArrayAccess. */
    private function session(): \ArrayAccess
    {
        return new class implements \ArrayAccess {
            #[\Override]
            public function offsetExists(mixed $offset): bool
            {
                return isset($_SESSION[$offset]);
            }

            #[\Override]
            public function &offsetGet(mixed $offset): mixed
            {
                return $_SESSION[$offset];
            }

            #[\Override]
            public function offsetSet(mixed $offset, mixed $value): void
            {
                $_SESSION[$offset] = $value;
            }

            #[\Override]
            public function offsetUnset(mixed $offset): void
            {
                unset($_SESSION[$offset]);
            }
        };
    }

    /** Tygh::$app['view']: what a page gives its template. */
    private function view(): object
    {
        return new class {
            public function assign(string $name, mixed $value): void
            {
                Storefront::current()->page[$name] = $value;
            }
        };
    }

    private function database(): void
    {
        DbStub::reset();
        DbStub::$getRow = static function (string $query, mixed ...$params): array {
            foreach (str_contains($query, '?:eurosite_hotels') ? self::HOTELS : [] as $code => $hotel) {
                if (in_array((string) $params[0], [$code, $hotel['product_id']], true)) {
                    return $hotel + ['product_code' => $code, 'tourop_code' => 'LA', 'category' => '5', 'gate_hidden' => 'N'];
                }
            }

            return [];
        };
        DbStub::$getField = fn (string $query, mixed ...$params): mixed => match (true) {
            str_contains($query, 'FROM ?:products') => $this->statuses[(int) $params[0]] ?? 'A',
            str_contains($query, 'FROM ?:currencies') => $params[0] === 'EUR' ? (string) self::COEFFICIENT : null,
            str_contains($query, 'LAST_INSERT_ID()') => (string) array_key_last($this->bookings),
            str_contains($query, 'selection_type') => 'all',
            default => null,
        };
        DbStub::$getFields = static fn (string $query): array => match (true) {
            str_contains($query, '?:eurosite_cities') => array_column(self::HOTELS, 'city_code'),
            str_contains($query, 'DISTINCT tourop_code') => ['LA'],
            default => [],
        };
        DbStub::$query = function (string $query, mixed ...$params): int {
            if (str_starts_with($query, 'INSERT INTO ?:eurosite_bookings')) {
                $this->bookings[(array_key_last($this->bookings) ?? 700) + 1] = $params[0];
            } elseif (str_starts_with($query, 'UPDATE ?:eurosite_bookings')) {
                $this->bookings[$params[1]] = $params[0] + $this->bookings[$params[1]];
            }

            return 1;
        };
    }

    // ── Eurosite ────────────────────────────────────────────────────────

    /** Eurosite's answer to a request: its hotels' prices, or the packages of the specification's sample. */
    private function supplier(string $request): string
    {
        $field = static fn (string $name): string => preg_match("~<{$name}>([^<]*)</{$name}>~", $request, $m) === 1 ? $m[1] : '';
        $type = preg_match('/RequestType="(\w+)Request"/', $request, $m) === 1 ? $m[1] : '';
        if ($type === 'getPackageNVPrice') {
            return str_replace(
                ['<CheckOut>2012-09-28</CheckOut>', '2012-09-'],
                ["<CheckOut>{$this->packageCheckOut}</CheckOut>", '2027-09-'],
                (string) file_get_contents(dirname(__DIR__) . '/Fixtures/package_price_response.xml'),
            );
        }
        $answer = '';
        foreach ($type === 'getHotelPrice' ? $this->offers : [] as $code => $offers) {
            $hotel = self::HOTELS[$code];
            if ($hotel['city_code'] === $field('CityCode')) {
                $answer .= '<Hotel><Product><TourOpCode>LA</TourOpCode><CountryCode>' . $hotel['country_code'] . '</CountryCode>'
                    . '<CityCode>' . $hotel['city_code'] . '</CityCode><CityName>' . $hotel['city_name'] . '</CityName>'
                    . '<ProductCode>' . $code . '</ProductCode><ProductName>' . $hotel['name'] . '</ProductName>'
                    . '<ProductCategory>5</ProductCategory><Class>Hotel</Class></Product><Offers>'
                    . implode('', array_map(
                        static fn (array $offer, int $n): string => self::offerXml($offer, $n, $field('CheckIn'), $field('CheckOut')),
                        $offers,
                        array_keys($offers),
                    ))
                    . '</Offers></Hotel>';
            }
        }

        return '<?xml version="1.0" encoding="utf-8"?><Response ResponseType="' . $type . 'Response">'
            . '<AuditInfo><ResponseId>1</ResponseId><RequestId>1</RequestId><ResponseTime>t</ResponseTime></AuditInfo>'
            . "<ResponseDetails><{$type}Response>{$answer}</{$type}Response></ResponseDetails></Response>";
    }

    /**
     * An offer as getHotelPriceResponse writes it.
     *
     * @param array{rooms: list<string>, meal: string, price: float, rate: string, availability: string} $offer
     */
    private static function offerXml(array $offer, int $n, string $checkIn, string $checkOut): string
    {
        $rooms = '';
        foreach ($offer['rooms'] as $room) {
            [$gcode, $name] = explode(' ', $room, 2);
            $rooms .= '<Room Code="' . crc32($name) % 1000 . '" GCode="' . $gcode . '" Quantity="1" ServicePrice="0">' . $name . '</Room>';
        }

        return '<Offer CurrencyCode="EUR"><OfferType>Normal</OfferType><Availability Code="' . $offer['availability'] . '">x</Availability>'
            . "<PeriodOfStay><CheckIn>{$checkIn}</CheckIn><CheckOut>{$checkOut}</CheckOut></PeriodOfStay>"
            . "<ProductPrice>{$offer['price']}</ProductPrice><Gross>{$offer['price']}</Gross><NET>{$offer['price']}</NET><Commission>0</Commission>"
            . "<GrilaName>{$offer['rate']}</GrilaName><PackageVariantId>0|{$n}</PackageVariantId>"
            . "<BookingRoomTypes>{$rooms}</BookingRoomTypes>"
            . ($offer['meal'] !== '' ? '<Meals><Meal Type="2" Code="11" ServicePrice="0">' . $offer['meal'] . '</Meal></Meals>' : '')
            . '</Offer>';
    }
}
