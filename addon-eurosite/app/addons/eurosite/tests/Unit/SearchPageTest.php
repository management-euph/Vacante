<?php

declare(strict_types=1);

namespace Tygh\Addons\Eurosite\Tests\Unit;

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use Tygh\Addons\Eurosite\Api\EurositeApiClient;
use Tygh\Addons\Eurosite\EurositeXmlBuilder;
use Tygh\Addons\Eurosite\EurositeXmlParser;
use Tygh\Addons\Eurosite\Services\ConfigProvider;
use Tygh\Addons\Eurosite\Services\Container;
use Tygh\Addons\Eurosite\Services\OfferContextStore;
use Tygh\Addons\Eurosite\Tests\Support\DbStub;
use Tygh\Addons\Eurosite\Tests\Support\ScriptedTransport;

/**
 * A hotel page's search, run as the store runs it (controllers/frontend/
 * eurosite_booking/search.php). Eurosite answers with the whole destination's
 * offers, and the page kept the first 200 of them: on 1-8 August 2027, 20 of
 * Mamaia's 36 hotels came after those and said "no offers". Now a hotel shows
 * its offers wherever they come, and each one shown can be booked.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class SearchPageTest extends TestCase
{
    /** hotel code => the product page it is searched from */
    private const array PRODUCTS = ['RO0001' => 101, 'RO0002' => 102];

    private string $answer = '';

    /** @var list<string> the hotels whose availability was recorded */
    private array $recorded = [];

    #[\Override]
    protected function setUp(): void
    {
        eval('namespace Tygh; class Registry { public static function get($k) { return $k === "addons.eurosite" ? ["commission" => "10", "tourop_code" => "LA"] : null; } }');
        eval('namespace Tygh; final class Tygh { public static array $app = []; }');
        eval('function fn_url($url) { return "https://shop.example/index.php?dispatch=" . str_replace("?", "&", $url); }');
        foreach (['BOOTSTRAP', 'CONTROLLER_STATUS_NO_PAGE'] as $constant) {
            defined($constant) || define($constant, $constant);
        }
        // The page marks the room a guest is changing: fn_travel_core_mark_current_choice().
        require_once dirname(__DIR__, 6) . '/addon-travel-core/app/addons/travel_core/functions/booking_change.php';
        \Tygh\Tygh::$app['session'] = new \ArrayObject();
        ConfigProvider::resetSettingsCache();

        DbStub::reset();
        DbStub::$getRow = static function (string $query, mixed $value = null): array {
            $code = str_contains($query, 'product_code = ?s') ? $value : array_search($value, self::PRODUCTS, true);

            return ['product_code' => $code, 'product_id' => self::PRODUCTS[$code], 'country_code' => 'RO', 'city_code' => 'ROMM', 'tourop_code' => 'LA'];
        };
        DbStub::$getField = static fn (string $query): mixed => match (true) {
            str_contains($query, 'selection_type') => 'all',
            str_contains($query, '?:products') => 'A',
            str_contains($query, 'coefficient') => 1.0,
            default => null,
        };
        DbStub::$getFields = static fn (string $query): array => str_contains($query, 'eurosite_cities') ? ['ROMM'] : ['LA'];
        DbStub::$getArray = function (string $query, mixed ...$params): array {
            if (str_contains($query, 'eurosite_hotels WHERE product_code IN')) {
                $this->recorded = $params[0];
            }

            return [];
        };

        $transport = new ScriptedTransport(fn (string $xml): string => $this->answer);
        (new \ReflectionProperty(Container::class, 'api'))->setValue(
            null,
            new EurositeApiClient($transport, new EurositeXmlBuilder('u', 'p', 'RO'), new EurositeXmlParser(), 'LA'),
        );
    }

    #[\Override]
    protected function tearDown(): void
    {
        DbStub::reset();
    }

    /**
     * One hotel of Eurosite's answer.
     *
     * @param list<array{0: string, 1: float}> $offers each its room and its price
     */
    private static function hotel(string $code, array $offers, string $availability = 'IM'): string
    {
        $xml = '';
        foreach ($offers as $i => [$room, $price]) {
            $xml .= '<Offer CurrencyCode="EUR"><OfferType>Normal</OfferType><Availability Code="' . $availability . '">x</Availability>'
                . '<PeriodOfStay><CheckIn>2027-08-01</CheckIn><CheckOut>2027-08-08</CheckOut></PeriodOfStay>'
                . '<ProductPrice>' . $price . '</ProductPrice><Gross>' . $price . '</Gross><GrilaName>Standard</GrilaName>'
                . '<PackageVariantId>0|' . $code . '_' . $i . '</PackageVariantId>'
                . '<BookingRoomTypes><Room Code="' . $i . '" GCode="DB" Quantity="1">' . $room . '</Room></BookingRoomTypes>'
                . '<Meals><Meal Type="2" Code="11">Mic dejun</Meal></Meals></Offer>';
        }

        return '<Hotel><Product><TourOpCode>LA</TourOpCode><CountryCode>RO</CountryCode><CityCode>ROMM</CityCode><CityName>Mamaia</CityName>'
            . '<ProductCode>' . $code . '</ProductCode><ProductName>Hotel ' . $code . '</ProductName></Product><Offers>' . $xml . '</Offers></Hotel>';
    }

    private function eurositeAnswers(string ...$hotels): void
    {
        $this->answer = '<?xml version="1.0" encoding="utf-8"?><Response ResponseType="getHotelPriceResponse"><AuditInfo><ResponseId>1</ResponseId>'
            . '<RequestId>1</RequestId><ResponseTime>t</ResponseTime></AuditInfo><ResponseDetails><getHotelPriceResponse>'
            . implode('', $hotels) . '</getHotelPriceResponse></ResponseDetails></Response>';
    }

    /**
     * Searches one hotel's page.
     *
     * @return array<string, string> what its cards sell: room => the snapshot key its "Rezervă" carries
     */
    private function search(string $code): array
    {
        $view = new class () {
            /** @var array<string, mixed> */
            public array $assigned = [];

            public function assign(string $name, mixed $value): void
            {
                $this->assigned[$name] = $value;
            }
        };
        \Tygh\Tygh::$app['view'] = $view;
        $_REQUEST = ['design' => 'a', 'hotel_id' => $code, 'product_id' => (string) self::PRODUCTS[$code], 'check_in' => '2027-08-01', 'check_out' => '2027-08-08', 'adults' => '2'];
        $path = dirname(__DIR__, 2) . '/controllers/frontend/eurosite_booking/search.php';
        (static fn () => include $path)();
        self::assertSame('', $view->assigned['eurosite_search_error']);

        $sold = [];
        foreach ($view->assigned['travel_design_a_results']['rooms'] ?? [] as $room) {
            foreach ($room['options'] as $option) {
                parse_str((string) parse_url($option['book_url'], PHP_URL_QUERY), $query);
                $sold[$room['name']] = $query['offer_key'];
            }
        }

        return $sold;
    }

    /** @return list<array{0: string, 1: float}> $count offers of different rooms */
    private static function rooms(int $count): array
    {
        return array_map(static fn (int $i): array => ['Room ' . $i, 500.0 + $i], range(1, $count));
    }

    public function testAHotelAfterTwoHundredOffersOfItsDestinationShowsItsOwn(): void
    {
        $this->eurositeAnswers(self::hotel('RO0001', self::rooms(210)), self::hotel('RO0002', [['Double', 400.0], ['Suite', 700.0]]));

        $sold = $this->search('RO0002');

        self::assertSame(['Double', 'Suite'], array_keys($sold));
        $snapshot = OfferContextStore::get($sold['Suite']) ?? [];
        self::assertSame(['RO0002', 102], [$snapshot['product_code'], $snapshot['cart_product_id']]);
        self::assertSame([770.0, 700.0], [$snapshot['price'], $snapshot['supplier_price']], 'with the commission, and what Eurosite charges');
        self::assertSame(['RO0001', 'RO0002'], $this->recorded, 'the availability records still get the whole destination');
    }

    /** Two rooms searched can make hundreds of combinations at one hotel: 324 at Phoenicia Blue View. */
    public function testEveryOfferAHotelShowsCanBeBooked(): void
    {
        $this->eurositeAnswers(self::hotel('RO0001', self::rooms(324)));

        $sold = $this->search('RO0001');

        self::assertCount(324, $sold);
        foreach ($sold as $room => $key) {
            self::assertNotNull(OfferContextStore::get($key), $room);
        }
    }

    public function testASecondHotelsTabDoesNotTakeAwayTheFirstOnesOffers(): void
    {
        $this->eurositeAnswers(self::hotel('RO0001', self::rooms(3)), self::hotel('RO0002', self::rooms(2)));

        $first = $this->search('RO0001');
        $second = $this->search('RO0002');

        foreach ([...array_values($first), ...array_values($second)] as $key) {
            self::assertNotNull(OfferContextStore::get($key));
        }
    }

    public function testAHotelOnStopSaleShowsNoOffers(): void
    {
        $this->eurositeAnswers(self::hotel('RO0001', self::rooms(3)), self::hotel('RO0002', self::rooms(2), 'ST'));

        self::assertSame([], $this->search('RO0002'));
    }
}
