<?php

declare(strict_types=1);

namespace Tygh\Addons\SphinxHolidays\Tests\Unit\Schema;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\SphinxHolidays\Services\DesignARates;

/**
 * Pins the wiring of the "don't verify what the API says needs no verifying"
 * change, end to end.
 *
 * The decision is worthless unless the snapshot it reads actually gets
 * written, and there are TWO search paths that cache results — the
 * synchronous one in search.php and the polled one in search_poll.php. The
 * polled path is the one most searches take, so a snapshot written only by
 * search.php would leave the booking form falling back to the broken verify
 * for nearly every customer.
 */
final class VerifySkipWiringTest extends TestCase
{
    private static function src(string $rel): string
    {
        return (string) file_get_contents(dirname(__DIR__, 3) . '/' . $rel);
    }

    public function testBothSearchPathsWriteOfferSnapshots(): void
    {
        foreach ([
            'controllers/frontend/sphinx_booking/search.php',
            'controllers/frontend/sphinx_booking/search_poll.php',
        ] as $relative) {
            self::assertStringContainsString(
                'OfferSnapshotStore::remember(',
                self::src($relative),
                $relative . ': must persist per-offer snapshots when it caches results',
            );
        }
    }

    /**
     * The CACHE-HIT path must heal too.
     *
     * A cached result set is served for its whole TTL (900s by default). If it
     * was cached without snapshots — by a deploy predating them, or any path
     * that skips the write — then for that entire window the cards render fine
     * while every Book-now falls back to the verify call this exists to avoid.
     * That is exactly the "it still does not work after deploying" shape.
     */
    public function testTheCacheHitPathHealsMissingSnapshots(): void
    {
        $src = self::src('controllers/frontend/sphinx_booking/search.php');
        self::assertStringContainsString('OfferSnapshotStore::rememberIfMissing($cachedResults, $cacheTtl)', $src);
    }

    /**
     * The price must come from the server's own snapshot. booking_form.php is
     * reached by URL, so a price taken from the request could be edited into
     * an order total.
     */
    public function testBookingFormSkipsVerifyOnlyViaTheServerSideSnapshot(): void
    {
        $src = self::src('controllers/frontend/sphinx_booking/booking_form.php');

        self::assertStringContainsString('OfferSnapshotStore::get($offer_id)', $src);
        self::assertStringContainsString('OfferSnapshotStore::isBookableWithoutVerify($snapshot)', $src);
        // Must go through toVerifyShape, which downgrades the commissioned card
        // price back to base_price — booking_form commissions again at line 140,
        // and handing it the card price would charge commission twice.
        self::assertStringContainsString('OfferSnapshotStore::toVerifyShape(', $src);
        self::assertStringNotContainsString('$verifyResult = $snapshot;', $src);
        // The snapshot decides; the request never does.
        self::assertStringNotContainsString("RequestCoerce::float(\$_REQUEST, 'price'", $src);
        // Verify still runs whenever the skip does not apply.
        self::assertStringContainsString('$verifyResult = $api->verifyHotelOffer($offer_id);', $src);
        // A skip is auditable.
        self::assertStringContainsString('verify SKIPPED', $src);
    }

    /**
     * The outage branch must not fire for a skipped verify — there is no
     * verify response to judge, and running the availability gate over a
     * snapshot would reject every skipped offer.
     */
    public function testTheOutageBranchIsGatedOnActuallyHavingVerified(): void
    {
        $src = self::src('controllers/frontend/sphinx_booking/booking_form.php');
        self::assertStringContainsString('if (!$skipVerify && !\Tygh\Addons\SphinxHolidays\Helpers\OfferAvailability::isVerifiedAvailable(', $src);
    }

    /**
     * The room card's terms cannot invent a payment schedule — it only exists
     * on the verify response — but search DOES carry cancellation_fees.is_free,
     * and during an outage that single fact beats "we can tell you nothing".
     */
    public function testTheCardsTermsFallBackToTheSearchCancellationFact(): void
    {
        $controller = self::src('controllers/frontend/sphinx_booking/offer_terms.php');
        self::assertStringContainsString("'status' => 'partial'", $controller);
        self::assertStringContainsString('OfferSnapshotStore::get($offer_id)', $controller);
        // Only during an OUTAGE. A genuine rejection still says unavailable.
        self::assertStringContainsString('if ($outage && $snapshotFees !== []', $controller);

        $sections = DesignARates::termsSections(
            ['status' => 'partial', 'is_free' => true, 'payment_terms' => [], 'cancellation_fees' => [], 'free_until' => null, 'notice' => 'The schedule cannot be loaded right now.'],
            ['payment' => 'P', 'cancellation' => 'Cancellation', 'free' => 'Free cancellation', 'free_until' => 'FU', 'none' => 'N', 'outage' => 'O', 'unavailable' => 'U'],
        );
        self::assertSame([['title' => 'Cancellation', 'lines' => ['Free cancellation', 'The schedule cannot be loaded right now.']]], $sections);

        $langKeys = require dirname(__DIR__, 3) . '/lang_keys.php';
        self::assertArrayHasKey('sphinx_holidays.terms_partial', $langKeys);
    }

    /**
     * The card's answer carries the terms as lines only: the provider's raw
     * payload goes to the log (raw_response), never to the shopper.
     */
    public function testTheCardsTermsNeverCarryTheProvidersPayload(): void
    {
        $controller = self::src('controllers/frontend/sphinx_booking/offer_terms.php');

        self::assertStringNotContainsString("'debug' =>", $controller);
        self::assertStringNotContainsString('TermsDebug', $controller);
        self::assertStringContainsString("'raw_response' => substr((string) \$http->getLastResponseRaw(), 0, 1000),", $controller);
    }

    /**
     * Snapshots must expire WITH the search results they came from. Outliving
     * them would let a stale price be served after the offers are gone.
     */
    public function testSnapshotsShareTheSearchCacheTtl(): void
    {
        self::assertStringContainsString(
            'OfferSnapshotStore::remember($initialResults, $cacheTtl)',
            self::src('controllers/frontend/sphinx_booking/search.php'),
        );
        self::assertStringContainsString(
            'OfferSnapshotStore::remember($accumulated, $keepFor)',
            self::src('controllers/frontend/sphinx_booking/search_poll.php'),
        );
        self::assertSame(3, substr_count(self::src('controllers/frontend/sphinx_booking/search_poll.php'), '$keepFor'), 'the cached cards and their snapshots, for as long');
    }
}
