<?php

declare(strict_types=1);

namespace Tygh\Addons\SphinxHolidays\Tests\Support;

use Tygh\Addons\SphinxHolidays\Api\SphinxHttpClient;
use Tygh\Addons\SphinxHolidays\Services\ConfigProvider;
use Tygh\Addons\SphinxHolidays\Services\Container;
use Tygh\Addons\SphinxHolidays\SphinxApi;
use Tygh\Registry;
use Tygh\Tygh;

/**
 * A store that sells two Sphinx hotels of one destination and a circuit, for
 * a test that goes through the booking pages as a guest does: the hotel
 * page's search and its polls, the booking form, the cart. The router, the
 * controllers, the services and Travel Core's functions are the real ones,
 * and a form posts the hidden fields of its own template; the store itself
 * (storefront_stubs.php), its database (DbStub) and Sphinx's answers, written
 * as its documentation shows them, are stood in.
 *
 * The stand-ins are global, so a test using this runs in its own process:
 * #[RunTestsInSeparateProcesses] and #[PreserveGlobalState(false)].
 */
final class Storefront
{
    // The hotels and the circuit by Sphinx's numbers; circuits are numbered
    // apart, and this one has a hotel's.
    public const string ADMIRAL = '3612';
    public const string PORTO_BELLO = '3655';
    public const int CIRCUIT = 3655;

    /** The products they are sold as, by the names their pages show: not the supplier's. */
    public const array PRODUCTS = [345 => 'Admiral Hotel', 346 => 'Porto Bello Hotel Resort &amp; Spa', 900 => 'Capadocia și Antalya, 8 zile'];

    /** ?:sphinx_hotels, by hotel_id. */
    private const array HOTELS = [
        self::ADMIRAL => ['product_id' => '345', 'name' => 'ADMIRAL', 'classification' => '4', 'address' => 'Ataturk Blv 12'],
        self::PORTO_BELLO => ['product_id' => '346', 'name' => 'PORTO BELLO HOTEL RESORT&SPA', 'classification' => '5', 'address' => ''],
    ];

    /** What one euro is worth in the store's own currency. */
    private const float COEFFICIENT = 4.9767;

    /** The store's commission, in percent. */
    private const int COMMISSION = 10;

    private const string CONTROLLER = '/controllers/frontend/sphinx_booking';

    private static ?self $current = null;

    /** @var list<array{string, string}> the last page's notices: type, language key */
    public array $notices = [];

    /** @var array<string, mixed> what the last page gave its template */
    public array $page = [];

    /** @var list<array<array-key, mixed>> the cart's lines, each time the last page saved the cart */
    public array $saved = [];

    /** @var list<string> what the last page asked Sphinx for: the paths */
    public array $asked = [];

    /** @var list<string> what the store logged */
    public array $log = [];

    /** @var array<string, array{cache_data: string, expires_at: int}> ?:sphinx_cache, by cache_key */
    public array $cache = [];

    /** @var array<int, array<string, mixed>> ?:sphinx_bookings, by booking_id */
    public array $bookings = [];

    /** @var list<int> products the store will not keep in a cart (their category, vendor, user group...) */
    public array $unsellable = [];

    /** @var array<string, list<array{rooms: list<string>, meal: string, price: float, free: bool}>> what Sphinx offers now, by hotel (offer()) */
    public array $offers = [];

    /** @var array<string, array<string, mixed>> the packages Sphinx sells now, by offer_id (package()) */
    public array $packages = [];

    /** Whether an offer has to be verified before the booking form shows it. */
    public bool $mustVerify = true;

    /** Whether hotels/verify answers in its older shape: the room, the meals and the guests at the top. */
    public bool $flatVerify = false;

    /** Whether Sphinx no longer has the offers it gave. */
    public bool $soldOut = false;

    /** @var array<string, list<array<string, mixed>>> each search's offers, by its cursor */
    private array $searches = [];

    /** @var array<string, array<string, mixed>> every offer given, by offer_id */
    private array $given = [];

    /** @var array{search_id: string, cursor: string} the search the page polls */
    private array $live = ['search_id' => '', 'cursor' => ''];

    /** The store, open and empty, with a new guest in it. */
    public static function open(): self
    {
        require_once __DIR__ . '/storefront_stubs.php';
        require_once dirname(__DIR__, 2) . '/func.php';

        $store = new self();
        self::$current = $store;
        Tygh::$app = ['session' => $store->session(), 'view' => $store->view()];
        Registry::set('addons.sphinx_holidays', [
            'enable_api_cache' => 'Y',
            'cache_ttl_search' => '900',
            'default_currency' => 'EUR',
            'commission' => (string) self::COMMISSION,
            'guest_title' => 'Y',
            'guest_birth_date' => 'Y',
        ]);
        Registry::set('currencies', [
            'RON' => ['currency_code' => 'RON', 'coefficient' => '1.00000', 'symbol' => 'lei', 'after' => 'Y', 'is_primary' => 'Y'],
            'EUR' => ['currency_code' => 'EUR', 'coefficient' => (string) self::COEFFICIENT, 'symbol' => '€', 'after' => 'Y', 'is_primary' => 'N'],
        ]);
        ConfigProvider::resetSettingsCache();
        ProductFnStub::reset();
        ProductFnStub::$getName = static fn (int $productId): string|false => self::PRODUCTS[$productId] ?? false;
        $store->database();
        Container::reset();
        Container::override('api', static fn (): SphinxApi => new SphinxApi(
            new SphinxHttpClient('https://sphinx.test', '1|key', 0, exec: $store->supplier(...)),
        ));
        $store->visitor('first');

        return $store;
    }

    public static function current(): self
    {
        return self::$current ?? throw new \LogicException('No storefront is open.');
    }

    /** Another guest comes in: a session of their own, the same store. */
    public function visitor(string $sessionId): void
    {
        session_id($sessionId);
        $_SESSION = ['auth' => ['user_id' => 0]];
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
     * The room cards the hotel's page shows for a stay, once its search has
     * ended; [] when it has none.
     *
     * @param array<string, string> $stay stay(), or what the page's address says
     *
     * @return array<string, mixed>
     */
    public function results(string $hotel, array $stay): array
    {
        if ($this->search($hotel, $stay)) {
            return $this->page['travel_design_a_results'];
        }
        do {
            $answer = $this->poll();
        } while (!$answer['done']);

        return $this->page['results'] ?? [];
    }

    /**
     * The hotel's page asks for a stay: whether its room cards are there at
     * once (from the cache); else the page has to poll().
     *
     * @param array<string, string> $stay
     */
    public function search(string $hotel, array $stay): bool
    {
        $this->get('search', ['design' => 'a', 'hotel_id' => $hotel, 'product_id' => self::HOTELS[$hotel]['product_id']] + $stay);
        if ($this->page['sphinx_search_status'] === 'completed') {
            return true;
        }
        if ($this->page['sphinx_search_status'] !== 'pending') {
            throw new \LogicException('The search failed: ' . json_encode([$this->notices, $this->log]));
        }
        $this->live = ['search_id' => self::query($this->page['sphinx_design_a_live']['url'])['search_id'], 'cursor' => ''];

        return false;
    }

    /**
     * The page asks for the next part of its search; the cards so far are in
     * $page['results']. The mode ends the request itself (exit), which would
     * end the test here: its code runs with a return in that place.
     *
     * @return array<string, mixed> the answer
     */
    public function poll(): array
    {
        $this->begin('GET', $this->live + ['design' => 'a']);
        $code = (string) file_get_contents(dirname(__DIR__, 2) . self::CONTROLLER . '/search_poll.php');
        ob_start();
        try {
            eval(str_replace('exit;', 'return;', substr($code, strlen('<?php'))));
        } finally {
            $json = (string) ob_get_clean();
        }
        $answer = (array) json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        $this->live['cursor'] = (string) ($answer['cursor'] ?? '');

        return $answer;
    }

    /**
     * "Rezervă" on a card's option, then the booking form sent with these
     * guests: what add_to_cart answers.
     *
     * @param array<string, mixed> $option option()
     * @param array<string, array<string, string>> $guests guests()
     * @param array<string, string> $more the form's other choices
     *
     * @return array<int, string>|null
     */
    public function book(array $option, array $guests, array $more = []): ?array
    {
        $this->get('booking_form', self::query($option['book_url']));

        return $this->post('add_to_cart', $more + ['guests' => $guests] + $this->hiddenFields('booking_form'));
    }

    /**
     * "Rezervă" on a package, then its form sent with these guests.
     *
     * @param array<string, string> $link what the button's address says
     * @param array<string, array<string, string>> $guests
     *
     * @return array<int, string>|null
     */
    public function bookPackage(array $link, array $guests): ?array
    {
        $this->get('package_booking_form', $link);

        return $this->post('package_add_to_cart', ['guests' => $guests] + $this->hiddenFields('package_booking_form'));
    }

    /**
     * "Rezervă" on the circuit, then its form sent with these guests.
     *
     * @param array<string, string> $link
     * @param array<string, array<string, string>> $guests
     *
     * @return array<int, string>|null
     */
    public function bookCircuit(array $link, array $guests): ?array
    {
        $this->get('circuit_booking_form', ['circuit_id' => (string) self::CIRCUIT] + $link);

        return $this->post('circuit_add_to_cart', ['guests' => $guests] + $this->hiddenFields('circuit_booking_form'));
    }

    /**
     * What the form of the last page posts by itself: its template's hidden
     * inputs, with the values the page gave them.
     *
     * @return array<string, string>
     */
    public function hiddenFields(string $template): array
    {
        $source = (string) file_get_contents(dirname(__DIR__, 5) . "/design/themes/responsive/templates/addons/sphinx_holidays/views/sphinx_booking/{$template}.tpl");
        preg_match_all('/<input type="hidden" name="(\w+)" value="\{\$([\w.]+)([^}]*)\}"/', $source, $inputs, PREG_SET_ORDER);
        $fields = [];
        foreach ($inputs as [, $name, $path, $modifiers]) {
            $value = $this->page;
            foreach (explode('.', $path) as $key) {
                $value = $value[$key] ?? null;
            }
            if ($value !== null) {
                $fields[$name] = str_contains($modifiers, 'json_encode') ? (string) json_encode($value) : (string) $value;
            }
        }
        if (!isset($fields['offer_id'])) {
            throw new \LogicException('There is no booking form: ' . json_encode([$this->notices, $this->log]));
        }

        return $fields;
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
     * The cart line of a product.
     *
     * @return array{int, array<string, mixed>} its cart id and the line
     */
    public function line(int $productId): array
    {
        foreach (self::cart() as $cartId => $line) {
            if ($line['product_id'] === $productId) {
                return [$cartId, $line];
            }
        }

        throw new \LogicException("Product {$productId} is not in the cart: " . json_encode([$this->notices, $this->log]));
    }

    // ── What it is made of ──────────────────────────────────────────────

    /**
     * An offer of Sphinx's.
     *
     * @param string|list<string> $rooms its room(s), by the hotel's own name
     * @param string $meal the hotel's own words for the meals; '' for none
     * @param bool $free whether it can be cancelled for nothing
     *
     * @return array{rooms: list<string>, meal: string, price: float, free: bool}
     */
    public static function offer(string|array $rooms, string $meal, float $price, bool $free = false): array
    {
        return ['rooms' => (array) $rooms, 'meal' => $meal, 'price' => $price, 'free' => $free];
    }

    /**
     * A stay as the hotel page's bar asks for it: the guests room by room,
     * and their totals.
     *
     * @param list<int> ...$rooms each room's adults, then its children's ages
     *
     * @return array<string, string>
     */
    public static function stay(string $checkIn, string $checkOut, array ...$rooms): array
    {
        $ages = array_merge(...array_map(static fn (array $room): array => array_slice($room, 1), $rooms));

        return [
            'check_in' => $checkIn,
            'check_out' => $checkOut,
            'adults' => (string) array_sum(array_column($rooms, 0)),
            'children' => (string) count($ages),
            'children_ages' => implode(',', $ages),
            'rooms' => (string) count($rooms),
            'rooms_data' => (string) json_encode(array_map(
                static fn (array $room): array => ['adults' => $room[0], 'children' => count($room) - 1, 'childrenAges' => array_slice($room, 1)],
                $rooms,
            )),
        ];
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
        foreach ($people as $person) {
            [$title, $last, $first, $dob] = $person;
            $type = isset($person[4]) ? 'child' : 'adult';
            $number = ++$count[$type];
            $posted["room{$room}_{$type}_{$number}"] = [
                'title' => $title, 'last_name' => $last, 'first_name' => $first, 'dob' => $dob, 'type' => $type, 'room' => (string) $room,
            ] + ($type === 'child' ? ['age' => (string) $person[4]] : []) + ($room === 1 && $type === 'adult' && $number === 1 ? ['is_holder' => '1'] : []);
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
     * What an address says after its "?".
     *
     * @return array<string, string>
     */
    public static function query(string $address): array
    {
        parse_str((string) parse_url($address, PHP_URL_QUERY), $query);
        unset($query['dispatch']);

        return $query;
    }

    /** Sphinx's price as the cart has it: with the commission, in the store's own currency. */
    public static function price(float $euros): float
    {
        return round($euros * (1 + self::COMMISSION / 100) * self::COEFFICIENT, 2);
    }

    /**
     * A package of Sphinx's, as packages/verify answers it (its
     * documentation's sample): by plane, by coach, or the stay alone.
     *
     * @param array{string, string} $stay check-in and check-out
     * @param list<array{name: string, adults: int, children_ages: list<int>}> $rooms
     *
     * @return array<string, mixed>
     */
    public static function package(string $hotel, string $transport, array $stay, array $rooms, float $price): array
    {
        $leg = static fn (string $from, string $to, string $day, string $number): array => [[
            'departure' => ['code' => $from, 'name' => $from . ' Airport', 'datetime' => $day . 'T10:40:00+03:00'],
            'arrival' => ['code' => $to, 'name' => $to . ' Airport', 'datetime' => $day . 'T12:25:00+03:00'],
            'airline' => ['code' => 'RO', 'name' => 'Tarom'],
            'flight_number' => $number,
            'flight_duration_minutes' => 105,
        ]];
        $ride = static fn (string $from, string $to, string $day): array => [
            'departure' => ['name' => $from, 'datetime' => $day . 'T00:00:00+00:00'],
            'arrival' => ['name' => $to, 'datetime' => $day . 'T00:00:00+00:00'],
            'label' => "{$from} - {$to}",
            'bus_type' => 'Setra 52',
        ];

        return [
            'destination_name' => 'Antalya',
            'hotel' => [
                'id' => (int) $hotel,
                'name' => self::HOTELS[$hotel]['name'],
                'check_in' => $stay[0],
                'check_out' => $stay[1],
                'rooms' => array_map(static fn (array $room): array => ['code' => strtolower(str_replace(' ', '-', $room['name']))] + $room, $rooms),
                'meal_type_category_id' => null,
                'meal_type_name' => 'ALL INCLUSIVE PLUS',
            ],
            'flight' => $transport === 'flight' ? ['outbound' => $leg('OTP', 'AYT', $stay[0], '5131'), 'inbound' => $leg('AYT', 'OTP', $stay[1], '5132')] : null,
            'bus' => $transport === 'bus' ? ['outbound' => $ride('Cluj-Napoca', 'Antalya', $stay[0]), 'inbound' => $ride('Antalya', 'Cluj-Napoca', $stay[1])] : null,
            'transfers' => [],
            'additional_services' => [],
            'confirmation' => 'immediate',
            'pricing' => self::pricing($price),
            'labels' => [],
            'included_services' => ['Included service 1'],
            'not_included_services' => ['Not included service 1'],
            ...self::terms($price),
            'must_verify' => false,
        ];
    }

    // ── The store ───────────────────────────────────────────────────────

    /**
     * fn_calculate_cart_content(): the store drops what it will not sell, and
     * the add-on's hook keeps the bookings' own prices.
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
        fn_sphinx_holidays_calculate_cart_items($cart, $products, $auth);
    }

    /**
     * @param array<string, mixed> $request
     *
     * @return array<int, string>|null
     */
    private function request(string $method, string $mode, array $request): ?array
    {
        $this->begin($method, $request);
        // The router reads $mode, as in the store; 1 = it has nothing to say.
        $answer = require dirname(__DIR__, 2) . self::CONTROLLER . '.php';

        return $answer === 1 ? null : $answer;
    }

    /**
     * A page of its own: the session comes back as it was stored.
     *
     * @param array<string, mixed> $request
     */
    private function begin(string $method, array $request): void
    {
        $_SESSION = unserialize(serialize($_SESSION));
        $_SERVER['REQUEST_METHOD'] = $method;
        $_REQUEST = $request;
        $_POST = $method === 'POST' ? $request : [];
        $this->notices = $this->page = $this->saved = $this->asked = [];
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

            public function fetch(string $template): string
            {
                return "<!-- {$template} -->";
            }
        };
    }

    private function database(): void
    {
        DbStub::reset();
        // A page answers its own errors with a notice and a line in the log:
        // here they fail the test instead.
        DbStub::$logEvent = function (string $type, string $action, array $data): void {
            $this->log[] = $data['message'];
            if (isset($data['file']) || preg_match('/^(\[SphinxAvailability\]|Sphinx live prices)/', $data['message']) === 1) {
                throw new \LogicException(implode(' ', array_filter([$data['message'], $data['file'] ?? ''])));
            }
        };
        DbStub::$getRow = fn (string $query, mixed ...$params): array => match (true) {
            str_contains($query, '?:sphinx_cache') => $this->cache[$params[0]] ?? [],
            str_contains($query, '?:sphinx_bookings') => $this->bookings[$params[0]] ?? [],
            str_contains($query, '?:sphinx_hotels') => isset(self::HOTELS[$params[0]])
                ? self::HOTELS[$params[0]] + ['hotel_id' => (string) $params[0], 'destination_id' => '101', 'destination_name' => 'Antalya', 'country_name' => 'Turcia', 'gate_hidden' => '0']
                : [],
            default => [],
        };
        DbStub::$getField = fn (string $query, mixed ...$params): mixed => match (true) {
            str_contains($query, 'FROM ?:products') => 'A',
            str_contains($query, 'FROM ?:sphinx_circuits') => $params[0] === self::CIRCUIT ? '900' : null,
            str_contains($query, 'order_id = 0 AND hotel_id') => $this->openBooking($params),
            default => null,
        };
        DbStub::$query = function (string $query, mixed ...$params): int {
            if (str_starts_with($query, 'INSERT INTO ?:sphinx_cache')) {
                foreach (array_chunk($params, 3) as [$key, $data, $expires]) {
                    $this->cache[$key] = ['cache_data' => $data, 'expires_at' => $expires];
                }
            } elseif (str_starts_with($query, 'DELETE FROM ?:sphinx_cache WHERE cache_key')) {
                unset($this->cache[$params[0]]);
            } elseif (str_starts_with($query, 'INSERT INTO ?:sphinx_bookings')) {
                $id = (array_key_last($this->bookings) ?? 700) + 1;
                $this->bookings[$id] = $params[0] + ['booking_id' => $id, 'order_id' => 0];

                return $id;
            } elseif (str_starts_with($query, 'UPDATE ?:sphinx_bookings SET ?u')) {
                $this->bookings[$params[1]] = $params[0] + $this->bookings[$params[1]];
            }

            return 1;
        };
    }

    /**
     * The booking_id of a stay not ordered yet, as findRecentUnassigned()
     * asks for it.
     *
     * @param list<mixed> $stay hotel_id, check_in, check_out, holder_name
     */
    private function openBooking(array $stay): ?int
    {
        foreach ($this->bookings as $id => $row) {
            if ([$row['hotel_id'], $row['check_in'], $row['check_out'], $row['holder_name']] === $stay) {
                return $id;
            }
        }

        return null;
    }

    // ── Sphinx ──────────────────────────────────────────────────────────

    /**
     * Sphinx's answer to a request.
     *
     * @param list<string> $headers
     *
     * @return array{body: string, code: int}
     */
    private function supplier(string $method, string $url, array $headers, ?string $body): array
    {
        $asked = $body === null ? self::query($url) : (array) json_decode($body, true);
        $path = (string) parse_url($url, PHP_URL_PATH);
        $this->asked[] = $path;
        $answer = match ($path) {
            '/api/v1/hotels/search' => $this->started($asked),
            '/api/v1/hotels/results' => $this->nextOffers($asked['cursor']),
            '/api/v1/hotels/verify' => $this->verified($this->given[$asked['offer_id']] ?? null),
            '/api/v1/packages/verify' => isset($this->packages[$asked['offer_id']]) ? ['data' => ['offer_id' => $asked['offer_id']] + $this->packages[$asked['offer_id']]] : null,
            '/api/v1/circuits/quote' => ['data' => [$this->quoted($asked)]],
            // Its saved offers: none kept.
            '/api/v1/cache/hotels' => ['data' => []],
            default => throw new \LogicException("Sphinx was asked for {$method} {$path}."),
        };

        return $answer === null || $this->soldOut
            ? ['body' => '{"message": "Offer not found"}', 'code' => 404]
            : ['body' => (string) json_encode($answer), 'code' => 200];
    }

    /**
     * hotels/search: a search of the whole destination starts. Every search
     * gives its offers new numbers.
     *
     * @param array<string, mixed> $asked
     *
     * @return array{cursor: string}
     */
    private function started(array $asked): array
    {
        $token = 'search' . (count($this->searches) + 1);
        $this->searches[$token] = [];
        foreach ($this->offers as $hotel => $offers) {
            foreach ($offers as $offer) {
                if (count($offer['rooms']) !== count($asked['occupancy'])) {
                    continue;
                }
                $id = $token . '-offer' . (count($this->searches[$token]) + 1);
                $this->given[$id] = [
                    'offer_id' => $id,
                    'hotel_id' => (int) $hotel,
                    'hotel_name' => self::HOTELS[$hotel]['name'],
                    'destination_name' => 'Antalya',
                    'confirmation' => 'immediate',
                    'check_in' => $asked['check_in'],
                    'check_out' => $asked['check_out'],
                    'pricing' => self::pricing($offer['price']),
                    'rooms' => array_map(
                        static fn (string $name, array $guests): array => ['code' => (string) (crc32($name) % 1000), 'name' => $name] + $guests,
                        $offer['rooms'],
                        $asked['occupancy'],
                    ),
                    'meal_type_name' => $offer['meal'],
                    'meal_type_category_id' => null,
                    'description' => null,
                    'labels' => [],
                    'payment_terms' => ['is_loaded' => false, 'text' => null, 'rules' => []],
                    'cancellation_fees' => ['is_loaded' => false, 'is_free' => $offer['free'], 'text' => null, 'rules' => []],
                    'must_verify' => $this->mustVerify,
                ];
                $this->searches[$token][] = $this->given[$id];
            }
        }

        return ['cursor' => $token];
    }

    /**
     * hotels/results: a search's offers, in two parts.
     *
     * @return array{data: list<array<string, mixed>>, cursor: string|null}
     */
    private function nextOffers(string $cursor): array
    {
        [$token, $part] = explode('/', $cursor . '/1');
        $offers = $this->searches[$token];
        $half = intdiv(count($offers), 2);

        return $part === '1'
            ? ['data' => array_slice($offers, 0, $half), 'cursor' => $token . '/2']
            : ['data' => array_slice($offers, $half), 'cursor' => null];
    }

    /**
     * hotels/verify: the offer again, with its terms.
     *
     * @param array<string, mixed>|null $offer
     *
     * @return array<string, mixed>|null
     */
    private function verified(?array $offer): ?array
    {
        if ($offer === null) {
            return null;
        }
        $offer = ['must_verify' => false] + self::terms($offer['pricing']['selling_price']) + $offer;
        if ($this->flatVerify) {
            $offer = [
                'room_name' => $offer['rooms'][0]['name'],
                'board_name' => $offer['meal_type_name'],
                'selling_price' => $offer['pricing']['selling_price'],
                'currency' => $offer['pricing']['currency'],
                'adults' => array_sum(array_column($offer['rooms'], 'adults')),
                'children' => count(array_merge(...array_column($offer['rooms'], 'children_ages'))),
            ] + array_diff_key($offer, ['pricing' => 0, 'rooms' => 0, 'meal_type_name' => 0]);
        }

        return ['data' => $offer];
    }

    /**
     * circuits/quote: the circuit's one offer for a departure.
     *
     * @param array<string, mixed> $asked
     *
     * @return array<string, mixed>
     */
    private function quoted(array $asked): array
    {
        return [
            'offer_id' => 'quote-' . md5((string) json_encode($asked)),
            'circuit_id' => $asked['circuit_id'],
            'title' => 'CAPPADOCIA & ANTALYA 8 DAYS',
            'departure_date' => $asked['departure_date'],
            'transport_type' => 'flight',
            'flight' => null,
            'duration' => ['days' => 8, 'nights' => 7],
            'summary' => '',
            'departure' => ['id' => $asked['departure_id'] ?? 111, 'name' => 'Cluj-Napoca'],
            'image' => '',
            'rooms' => array_map(
                static fn (array $guests): array => ['code' => 'standard-double', 'name' => 'Standard  - Double'] + $guests,
                $asked['occupancy'],
            ),
            'meal_type_name' => 'Half Board',
            'additional_services' => [],
            'pricing' => self::pricing(927.0),
            ...self::terms(927.0),
            'tags' => [],
        ];
    }

    /** @return array<string, mixed> */
    private static function pricing(float $price): array
    {
        return ['marketing_price' => $price, 'discount' => 0, 'selling_price' => $price, 'commission' => 0, 'supplier_price' => $price, 'currency' => 'EUR', 'taxes' => [], 'additional_fees' => []];
    }

    /**
     * An offer's loaded terms: a fifth to pay now, the rest in two months.
     *
     * @return array<string, mixed>
     */
    private static function terms(float $price): array
    {
        $rules = static fn (string $on, string $first, string $last): array => ['is_loaded' => true, 'text' => null, 'rules' => [
            [$on => date('Y-m-d', (int) strtotime($first)), 'value' => $price / 5],
            [$on => date('Y-m-d', (int) strtotime($last)), 'value' => $price],
        ]];

        return ['payment_terms' => $rules('until', 'yesterday', '+60 days'), 'cancellation_fees' => ['is_free' => false] + $rules('since', '+60 days', '+90 days')];
    }
}
