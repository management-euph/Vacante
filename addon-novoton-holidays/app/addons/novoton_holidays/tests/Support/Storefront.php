<?php

declare(strict_types=1);

namespace Tygh\Addons\NovotonHolidays\Tests\Support;

use Tygh\Addons\NovotonHolidays\Api\ApiClientBase;
use Tygh\Addons\NovotonHolidays\Constants;
use Tygh\Addons\NovotonHolidays\Exceptions\ApiException;
use Tygh\Addons\NovotonHolidays\NovotonHttpClient;
use Tygh\Addons\TravelCore\Support\PoFile;
use Tygh\Registry;
use Tygh\Tygh;

/**
 * A store that sells two Novoton hotels, for a test that goes through the
 * booking pages as a guest does: the hotel page's search, the booking form,
 * the cart, the edit page. The router, the controllers, the services, the API
 * clients and Travel Core's functions and cart hook are the real ones; the
 * store itself (storefront_stubs.php), its database (DbStub) and Novoton's
 * answers (supplier()) are stood in.
 *
 * The stand-ins are global, so a test using this runs in its own process:
 * #[RunTestsInSeparateProcesses] and #[PreserveGlobalState(false)].
 */
final class Storefront
{
    // The hotels by Novoton's id, and the products they are sold as.
    public const string ADMIRAL = '476';
    public const string MELIA = '1032';

    /** The products' names, as their pages show them: not the supplier's. */
    public const array PRODUCTS = [345 => 'Admiral Hotel', 346 => 'Meliá Grand Hermitage'];

    /** ?:novoton_hotels, by the hotel's id. */
    private const array HOTELS = [
        self::ADMIRAL => ['product_id' => 345, 'hotel_name' => 'ADMIRAL', 'city' => 'GOLDEN SANDS'],
        self::MELIA => ['product_id' => 346, 'hotel_name' => 'MELIA GRAND HERMITAGE', 'city' => 'GOLDEN SANDS'],
    ];

    /** What one euro is worth in the store's own currency (?:currencies). */
    private const float COEFFICIENT = 4.9767;

    /** The store's commission on Novoton's prices, in percent. */
    private const float COMMISSION = 10.0;

    private static ?self $current = null;

    /** @var list<array{string, string}> the last page's notices: type, text */
    public array $notices = [];

    /** @var array<string, mixed> what the last page gave its template */
    public array $page = [];

    /** @var list<array<array-key, mixed>> the cart's lines, each time the last page saved the cart */
    public array $saved = [];

    /** @var array<int, array<string, mixed>> ?:novoton_bookings, by booking_id */
    public array $bookings = [];

    /** @var array<int, string> products with another status than A */
    public array $statuses = [];

    /** @var array<string, list<array<string, string|float>>> what Novoton offers now, by hotel (offer()) */
    public array $offers = [];

    /** Novoton does not answer. */
    public bool $down = false;

    private function __construct(public readonly string $language, public readonly string $currency)
    {
    }

    /**
     * The store, open and empty, with a new guest in it.
     *
     * @param string $language the guest's: 'ro' or 'en'
     * @param string $currency the store's own: 'RON' or 'EUR', which is Novoton's
     */
    public static function open(string $language = 'ro', string $currency = 'RON'): self
    {
        $store = new self($language, $currency);
        self::$current = $store;
        require_once __DIR__ . '/storefront_stubs.php';
        $own = dirname(__DIR__, 2);
        $core = dirname(__DIR__, 6) . '/addon-travel-core/app/addons/travel_core';
        foreach (['functions/helpers', 'functions/formatting', 'functions/hotels'] as $file) {
            require_once "{$own}/{$file}.php";
        }
        foreach (['functions/booking_change', 'functions/booking_sidebar', 'functions/cart_skip', 'hooks/cart_hooks'] as $file) {
            require_once "{$core}/{$file}.php";
        }
        $GLOBALS['novoton_labels'] = PoFile::languages(dirname($own, 3) . "/var/langs/{$language}/addons/novoton_holidays.po")
            + PoFile::languages(dirname($core, 3) . "/var/langs/{$language}/addons/travel_core.po");

        $_SESSION = [];
        Tygh::$app = ['session' => $store->session(), 'view' => $store->view()];
        Registry::set('config.dir.addons', dirname($own) . '/');
        Registry::set('currencies', [
            'EUR' => ['currency_code' => 'EUR', 'symbol' => '€', 'after' => 'Y', 'decimals' => '2', 'coefficient' => $currency === 'EUR' ? 1.0 : self::COEFFICIENT],
            'RON' => ['currency_code' => 'RON', 'symbol' => 'lei', 'after' => 'Y', 'decimals' => '2', 'coefficient' => $currency === 'EUR' ? round(1 / self::COEFFICIENT, 5) : 1.0],
        ]);
        Registry::set('addons.novoton_holidays', [
            'api_url' => 'http://novoton.invalid', 'enable_api_cache' => 'N', 'api_currency' => 'EUR', 'commission' => (string) self::COMMISSION,
        ]);
        $store->database();
        $store->connect();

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
     * @param array<string, string> $stay check_in, check_out, adults, children, children_ages, rooms_data
     *
     * @return array<string, mixed>
     */
    public function results(string $hotel, array $stay): array
    {
        $this->get('search', ['design' => 'a', 'hotel_id' => $hotel, 'product_id' => (string) self::HOTELS[$hotel]['product_id']] + $stay);

        return $this->page['travel_design_a_results'] ?? [];
    }

    /**
     * "Rezervă" on a card's option, then the booking form it opens sent with
     * these guests: what add_to_cart answers.
     *
     * @param array<string, mixed> $option option()
     * @param array<string, array<string, string>> $guests guests()
     * @param array<string, string> $choices what else the guest chose on the form ('pay_mode' => 'deposit')
     *
     * @return array<int, string>|null
     */
    public function book(array $option, array $guests, array $choices = []): ?array
    {
        $this->get('booking_form', self::offerOf($option));

        return $this->sendForm($guests, $choices);
    }

    /**
     * Several rooms chosen on the page of a search for them (results()): the
     * booking form they open. The page's script sends them there
     * (pdp-design-a-rooms.js): the page's own fields, and each room's option
     * with that room's guests, in room order.
     *
     * @param list<array{string, string}> $rooms each room's option: its code and its meals
     */
    public function openRooms(array $rooms): void
    {
        $booked = [];
        foreach ($this->page['travel_design_a_groups']['groups'] as $group) {
            foreach ($group['rooms'] as $number) {
                $booked[$number] = ['room_num' => $number, 'adults' => $group['adults'], 'children' => $group['children'], 'childrenAges' => $group['ages']]
                    + json_decode(self::option($group['results'], ...$rooms[$number - 1])['room_json'], true);
            }
        }
        ksort($booked);
        $form = $this->page['travel_design_a_book'];
        $this->get('booking_form', $form['fields'] + [
            $form['rooms_field'] => json_encode(array_values($booked)),
            $form['total_field'] => (string) round(array_sum(array_column($booked, 'price')), 2),
        ]);
    }

    /**
     * The booking form that is open, sent: its own fields as its template
     * writes them (views/novoton_booking/booking_form.tpl), and the guests.
     *
     * @param array<string, array<string, string>> $guests
     * @param array<string, string> $choices fields that say something else
     *
     * @return array<int, string>|null
     */
    public function sendForm(array $guests, array $choices = []): ?array
    {
        $booking = $this->page['booking_data'];
        $fields = $choices + ['product_id' => (string) $this->page['product_id'], 'package_name' => $this->page['package_name']];
        foreach (['hotel_id', 'room_id', 'board_id', 'ext_board_id', 'check_in', 'check_out', 'nights', 'adults', 'children', 'children_ages', 'total_price', 'num_rooms'] as $name) {
            $fields += [$name => (string) $booking[$name]];
        }

        return $this->post('add_to_cart', $fields + ['rooms_data' => json_encode($booking['rooms_data']), 'guests' => $guests]);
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
            if (($line['extra']['novoton_booking_id'] ?? 0) === array_key_last($this->bookings)) {
                return [$cartId, $line];
            }
        }

        throw new \LogicException('The newest booking is not in the cart: ' . json_encode($this->notices, JSON_UNESCAPED_UNICODE));
    }

    // ── What it is made of ──────────────────────────────────────────────

    /**
     * An offer of Novoton's.
     *
     * @param string $room the hotel's code for the room, IdRoom ("DBL 2+1 DELUXE")
     * @param string $board the meals ("BB"), or the meals and their supplement ("BB+HB" is half board)
     * @param float $price Novoton's, before the commission
     * @param array<string, string> $more package, type (the room's, as hotelinfo writes it), quota ("RQ" = on request),
     *                                    extras (a promotion, "6 = 5"), payment (TermsOfPayment's content)
     *
     * @return array<string, string|float>
     */
    public static function offer(string $room, string $board, float $price, array $more = []): array
    {
        [$board, $supplement] = explode('+', $board, 2) + [1 => ''];

        return $more + [
            'room' => $room,
            'board' => $board,
            'supplement' => $supplement,
            'price' => $price,
            'package' => 'ADMIRAL ***** +BEACH',
            'type' => explode(' ', $room)[0],
            'quota' => '5',
            'extras' => '',
            'payment' => '<Percent>100</Percent>',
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
        foreach ($people as [0 => $title, 1 => $last, 2 => $first, 3 => $dob]) {
            $age = $people[array_sum($count)][4] ?? null;
            $type = $age === null ? 'adult' : 'child';
            $number = ++$count[$type];
            $posted["room{$room}_{$type}_{$number}"] = [
                'title' => $title, 'last_name' => $last, 'first_name' => $first, 'dob' => $dob, 'type' => $type, 'age' => (string) ($age ?? 30), 'room' => (string) $room,
            ] + ($room === 1 && $type === 'adult' && $number === 1 ? ['is_holder' => '1'] : []);
        }

        return $posted;
    }

    /** A day of June next year: a stay is never in the past, whenever the test runs. */
    public static function june(int $day): string
    {
        return self::year() . sprintf('-06-%02d', $day);
    }

    /** The year of the stays. */
    public static function year(): int
    {
        return (int) date('Y') + 1;
    }

    /**
     * The option of the results that shows this room (its code) with these
     * meals; the first of them, or the one of this package.
     *
     * @param array<string, mixed> $results results()
     *
     * @return array<string, mixed>
     */
    public static function option(array $results, string $room, string $meal, string $package = ''): array
    {
        foreach ($results['rooms'] ?? [] as $card) {
            foreach ($card['options'] as $option) {
                if ($card['code'] === $room && $option['meal'] === $meal && ($package === '' || self::offerOf($option)['package_name'] === $package)) {
                    return $option;
                }
            }
        }

        throw new \LogicException("The page has no \"{$room}\" with \"{$meal}\": " . json_encode($results, JSON_UNESCAPED_UNICODE));
    }

    /**
     * What an option's "Rezervă" carries to the booking form.
     *
     * @param array<string, mixed> $option
     *
     * @return array<string, string>
     */
    public static function offerOf(array $option): array
    {
        return self::query($option['book_url']);
    }

    /**
     * An address's fields, its page (dispatch) left out.
     *
     * @return array<string, string>
     */
    public static function query(string $url): array
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        unset($query['dispatch']);

        return $query;
    }

    /** A price of Novoton's as the store sells it, on the scale the cart has: with the commission, in its own currency. */
    public function price(float $euros): float
    {
        return round($euros * (1 + self::COMMISSION / 100) * ($this->currency === 'EUR' ? 1.0 : self::COEFFICIENT), 2);
    }

    // ── The store ───────────────────────────────────────────────────────

    /**
     * fn_calculate_cart_content(): Travel Core's hook reads the lines' rooms.
     *
     * @param array<array-key, mixed> $cart
     * @param array<array-key, mixed> $auth
     */
    public function calculate(array &$cart, array $auth): void
    {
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
        $_GET = $method === 'GET' ? $request : [];
        $_POST = $method === 'POST' ? $request : [];
        $this->notices = $this->page = $this->saved = [];

        // The router reads $mode, as in the store.
        $answer = require dirname(__DIR__, 2) . '/controllers/frontend/novoton_booking.php';

        return is_array($answer) ? $answer : null;
    }

    /** Tygh::$app['session']: $_SESSION behind an ArrayAccess, with the session's id. */
    private function session(): \ArrayAccess
    {
        return new class implements \ArrayAccess {
            public function getID(): string
            {
                return 'the-guest';
            }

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
        DbStub::$getRow = fn (string $query, mixed ...$params): array => match (true) {
            str_contains($query, '?:novoton_hotels') && isset(self::HOTELS[$params[0]]) => self::HOTELS[$params[0]] + [
                'hotel_id' => (string) $params[0], 'region' => 'Varna', 'country' => 'BULGARIA', 'star_rating' => '5',
            ],
            str_contains($query, '?:novoton_bookings WHERE booking_id = ?i') => $this->bookings[$params[0]] ?? [],
            default => [],
        };
        DbStub::$getField = fn (string $query, mixed ...$params): mixed => match (true) {
            str_contains($query, 'SELECT product_id FROM ?:novoton_hotels') => self::HOTELS[$params[0]]['product_id'] ?? null,
            str_contains($query, 'SELECT product_id FROM ?:products') => self::HOTELS[substr($params[0], strlen('NVT'))]['product_id'] ?? null,
            str_contains($query, 'SELECT status FROM ?:products') => $this->statuses[$params[0]] ?? 'A',
            default => null,
        };
        DbStub::$query = function (string $query, mixed ...$params): int {
            if (str_starts_with($query, 'INSERT INTO ?:novoton_bookings')) {
                $id = (array_key_last($this->bookings) ?? 700) + 1;
                $this->bookings[$id] = $params[0] + ['booking_id' => (string) $id];

                return $id;
            }

            return 1;
        };
    }

    // ── Novoton ─────────────────────────────────────────────────────────

    /** The store's own API object, answered by supplier(): nothing leaves for Novoton. */
    private function connect(): void
    {
        $line = new class ($this->supplier(...)) extends NovotonHttpClient {
            public function __construct(private readonly \Closure $answer)
            {
            }

            #[\Override]
            public function getApiUser(): string
            {
                return 'user';
            }

            #[\Override]
            public function getApiPassword(): string
            {
                return 'password';
            }

            #[\Override]
            public function sendRequest(string $function, string $xml = '', string $lang = 'UK'): string
            {
                return ($this->answer)($function, $xml);
            }

            #[\Override]
            public function sendBatchRequests(array $requests, int $concurrency = 5): array
            {
                return array_map(fn (array $request): string => ($this->answer)($request['function'], $request['xml']), $requests);
            }

            #[\Override]
            public function getCircuitStatus(): array
            {
                return [];
            }
        };
        $api = fn_novoton_holidays_get_api() ?? throw new \LogicException('The store has no Novoton connection.');
        foreach ([$api->hotels(), $api->pricing(), $api->availability()] as $client) {
            (new \ReflectionProperty(ApiClientBase::class, 'httpClient'))->setValue($client, $line);
        }
    }

    /** Novoton's answer to a request: the hotel's rooms, its offers for a room and meals (or for all), the rooms left. */
    private function supplier(string $function, string $request): string
    {
        if ($this->down) {
            throw ApiException::requestFailed($function, 'no answer', 0, 1);
        }
        $asked = static fn (string $name): string => preg_match("~<{$name}>([^<]+)</{$name}>~", $request, $m) === 1 ? html_entity_decode($m[1]) : '';
        $offers = array_filter(
            $this->offers[$asked('IdHotel')] ?? [],
            static fn (array $offer): bool => in_array($asked('IdRoom'), ['', $offer['room']], true) && in_array($asked('IdBoard'), ['', $offer['board']], true),
        );
        $answer = match ($function) {
            Constants::API_FUNCTION_HOTEL_INFO => static fn (array $offer): string => "<rooms><IdRoom>{$offer['room']}</IdRoom><Type>{$offer['type']}</Type></rooms>",
            Constants::API_FUNCTION_HOTEL_QUOTA => static fn (array $offer): string => "<Package><IdRoom>{$offer['room']}</IdRoom><Quota>{$offer['quota']}</Quota></Package>",
            Constants::API_FUNCTION_ROOM_PRICE => static fn (array $offer): string => self::offerXml($offer, $asked('IdHotel'), $asked('CheckIn')),
            default => throw new \LogicException("The test's Novoton has no answer to {$function}."),
        };

        return "<?xml version=\"1.0\" encoding=\"UTF-8\"?><{$function}>" . implode('', array_map($answer, $offers)) . "</{$function}>";
    }

    /**
     * An offer as room_price writes it: its fields one after the other, no
     * element of its own around them (tests/Fixtures/room_price_476.xml).
     *
     * @param array<string, string|float> $offer
     */
    private static function offerXml(array $offer, string $hotel, string $checkIn): string
    {
        $before = static fn (int $days): string => date('Y-m-d', (int) strtotime("{$checkIn} -{$days} days"));

        return "<agent>TESTAGENT</agent><IdHotel>{$hotel}</IdHotel><idcont>1280335</idcont><PackageName>{$offer['package']}</PackageName>"
            . "<Price>{$offer['price']}</Price><IdRoom>{$offer['room']}</IdRoom><IdStar>5*</IdStar><RoomPrice>No</RoomPrice>"
            . "<Board>{$offer['board']}</Board><ExtBoard>{$offer['supplement']}</ExtBoard><early_booking/><EBToDate/><extras>{$offer['extras']}</extras>"
            . "<TermsOfPayment>{$offer['payment']}</TermsOfPayment><TermsOfCancellation>"
            . "<Penalty tillDate=\"{$before(14)}\" Type=\"Over Nights\">0</Penalty><Penalty tillDate=\"{$before(0)}\" Type=\"Percent\">100</Penalty>"
            . '</TermsOfCancellation><remark/><MoreInfo>Beach included</MoreInfo><Important/>';
    }
}
