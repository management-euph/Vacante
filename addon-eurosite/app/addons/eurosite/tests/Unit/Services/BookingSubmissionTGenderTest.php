<?php

declare(strict_types=1);

namespace Tygh\Addons\Eurosite\Tests\Unit\Services;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\Eurosite\Api\EurositeApiClient;
use Tygh\Addons\Eurosite\EurositeTransportInterface;
use Tygh\Addons\Eurosite\EurositeXmlBuilder;
use Tygh\Addons\Eurosite\EurositeXmlParser;
use Tygh\Addons\Eurosite\Services\BookingSubmissionService;
use Tygh\Addons\Eurosite\Services\Container;
use Tygh\Addons\Eurosite\Tests\Support\DbStub;

/**
 * What AddBookingRequest says of each traveller's sex: the stored TGender
 * (from the title, or a child's C), and for an adult stored without one (the
 * form asked no title) Eurosite's default, B — which the booking row itself
 * no longer keeps, so the admin does not read it back as the guest's "Mr".
 */
final class BookingSubmissionTGenderTest extends TestCase
{
    /** The spec's AddBookingResponse example: references, no ItemStatus. */
    private const string TAKEN = '<?xml version="1.0" encoding="utf-8"?><Response ResponseType="AddBookingResponse"><ResponseDetails><AddBookingResponse>'
        . '<BookingReferences><BookingReference Source="api">EU_XML_12898</BookingReference><BookingReference Source="client">int1234</BookingReference></BookingReferences>'
        . '<BookingItems><BookingItem><ItemClientId>1</ItemClientId><ItemPrice CurrencyCode="EUR">212.4</ItemPrice></BookingItem></BookingItems>'
        . '</AddBookingResponse></ResponseDetails></Response>';

    /** @var list<string> the request bodies posted to Eurosite */
    public static array $posted = [];

    protected function setUp(): void
    {
        DbStub::reset();
        self::$posted = [];
        $guests = json_encode([
            ['type' => 'adult', 'name' => 'Pop / Ana', 'gender' => 'F', 'dob' => '1988-03-14', 'room' => 1, 'title' => 'mrs'],
            ['type' => 'adult', 'name' => 'Pop / Ion', 'gender' => '', 'dob' => '1985-11-02', 'room' => 1],
            ['type' => 'child', 'name' => 'Pop / Ioana', 'gender' => 'C', 'dob' => '2020-05-05', 'room' => 1, 'age' => 7],
        ]);
        DbStub::$getRow = static fn (string $query): array => str_contains($query, 'eurosite_bookings')
            ? ['booking_id' => 7, 'order_id' => 501, 'client_ref' => 'int1234', 'api_ref' => null, 'product_code' => 'H1', 'currency' => 'EUR',
                'check_in' => '2027-07-10', 'check_out' => '2027-07-17', 'num_rooms' => 1, 'adults' => 2, 'guests_json' => $guests, 'guest_email' => 'a@b.c', 'guest_phone' => '1', 'guest_name' => 'Pop / Ana']
            : [];
        DbStub::$query = static fn (string $query, mixed ...$params): int => 1;
        $transport = new class (self::TAKEN) implements EurositeTransportInterface {
            public function __construct(private readonly string $answer)
            {
            }

            #[\Override]
            public function post(string $xml): string
            {
                BookingSubmissionTGenderTest::$posted[] = $xml;

                return $this->answer;
            }
        };
        (new \ReflectionProperty(Container::class, 'api'))->setValue(null, new EurositeApiClient($transport, new EurositeXmlBuilder('u', 'p', 'RO'), new EurositeXmlParser(), 'EU'));
    }

    protected function tearDown(): void
    {
        Container::reset();
        DbStub::reset();
        self::$posted = [];
    }

    public function testEachTravellerGoesWithItsOwnTGenderElseEurositesDefault(): void
    {
        (new BookingSubmissionService())->submitOrder(501, ['user_id' => 0, 'products' => [['extra' => ['eurosite_booking_id' => 7]]]]);

        $request = implode("\n", array_filter(self::$posted, static fn (string $xml): bool => str_contains($xml, 'AddBookingRequest')));
        self::assertStringContainsString('TGender="F" DOB="1988-03-14">Pop / Ana</PaxName>', $request);
        self::assertStringContainsString('TGender="B" DOB="1985-11-02">Pop / Ion</PaxName>', $request, 'no title asked: Eurosite\'s default');
        self::assertMatchesRegularExpression('/TGender="C"[^>]*>Pop \/ Ioana<\/PaxName>/', $request);
    }
}
