<?php

declare(strict_types=1);
/**
 * Sphinx Booking Controller — AJAX Offer Terms
 *
 * Loads an offer's payment terms + cancellation fees ON DEMAND for the
 * hotel page's room card (Travel Core · Design A, design=a): its terms
 * link, opened by pdp-design-a.js. The search/results API does not carry
 * terms (must_verify=true); they exist only on the verify response, so this
 * re-verifies the offer and answers {sections: [{title, lines}]}
 * (DesignARates::termsSections): the terms lines, the free-until date, what
 * the search said when verify is down; [] when nothing can be said, so the
 * card says it couldn't load them. Mirrors ajax_recalculate_price.php's
 * verify → unwrap chain.
 *
 * @package SphinxHolidays
 * @since   1.4.0
 */
if (!defined('BOOTSTRAP')) { exit('Access denied'); }

use Tygh\Addons\SphinxHolidays\Helpers\OfferAvailability;
use Tygh\Addons\SphinxHolidays\Services\ConfigProvider;
use Tygh\Addons\SphinxHolidays\Services\Container;
use Tygh\Addons\SphinxHolidays\Services\DesignARates;
use Tygh\Addons\SphinxHolidays\Services\TermsFormatter;
use Tygh\Addons\TravelCore\Helpers\RequestCoerce;
use Tygh\Addons\TravelCore\Helpers\TypeCoerce;
use Tygh\Addons\TravelCore\Results\DesignA;

header('Content-Type: application/json; charset=utf-8');

// The room card's terms only.
if (!DesignA::requested($_REQUEST)) {
    echo json_encode(['sections' => []]);
    exit;
}

// The answer as sections of lines. Some of these texts are seeded by the
// .po files only: CS-Cart returns "_key" for one not seeded, which never
// reaches the guest.
$label = static function (string $key, string $fallback): string {
    $text = TypeCoerce::toString(__($key));

    return ($text === '' || str_starts_with($text, '_')) ? $fallback : $text;
};
$respond = static function (array $answer) use ($label): void {
    echo json_encode(['sections' => DesignARates::termsSections($answer, [
        'payment' => $label('sphinx_holidays.payment_terms', 'Termeni de plată'),
        'cancellation' => $label('sphinx_holidays.cancellation_policy', 'Politica de anulare'),
        'free' => $label('sphinx_holidays.free_cancellation', 'Anulare gratuită'),
        'free_until' => $label('sphinx_holidays.free_cancellation_until', 'Anulare gratuită înainte de'),
        'none' => $label('sphinx_holidays.no_terms_info', 'Nu există condiții specifice pentru această ofertă.'),
        'outage' => $label('sphinx_holidays.terms_outage', 'Condițiile nu pot fi afișate momentan. Vă rugăm încercați din nou în câteva minute.'),
        'unavailable' => $label('sphinx_holidays.terms_unavailable', 'Condițiile nu sunt disponibile. Vă rugăm căutați din nou.'),
    ])]);
};

try {
    $offer_id = RequestCoerce::string($_REQUEST, 'offer_id');
    if ($offer_id === '') {
        $respond(['status' => 'error', 'message' => 'Missing offer_id']);
        exit;
    }

    $api = Container::getApi();
    $verifyResult = $api->verifyHotelOffer($offer_id);

    // Offer expired / no longer verifiable → tell the card to show a
    // re-search message rather than an empty terms panel. A 5xx / transport
    // failure is the verify SERVICE being down, not the offer being gone —
    // report it as an outage so the card doesn't send the guest on a
    // pointless re-search.
    if (!OfferAvailability::isVerifiedAvailable(
        $verifyResult,
        ConfigProvider::shouldRequireImmediateAvailability(),
    )) {
        $http = $api->getHttpClient();
        $verifyHttpCode = $http->getLastHttpCode();
        $outage = $verifyHttpCode === 0 || $verifyHttpCode >= 500;

        // This branch used to be SILENT. The booking button's identical
        // rejection logged the HTTP code, but the terms logged nothing —
        // so a guest reporting "conditions can't be shown" left no trace at
        // all, and the two symptoms of one outage looked unrelated. Both now
        // carry the RAW upstream body: a 5xx decodes to null, so logging the
        // decoded result alone recorded the word "null" and threw away the
        // provider's actual error — the one thing worth forwarding to them.
        fn_log_event('general', 'runtime', [
            'message' => $outage
                ? 'Sphinx offer_terms: verify OUTAGE (HTTP ' . $verifyHttpCode . ') — terms unavailable, offer not rejected on merit'
                : 'Sphinx offer_terms: offer rejected by verify (HTTP ' . $verifyHttpCode . ')',
            'offer_id' => $offer_id,
            'transport_error' => $http->getLastError(),
            'raw_response' => substr((string) $http->getLastResponseRaw(), 0, 1000),
        ]);

        // The detailed schedule genuinely only exists on the verify response
        // (search sends payment_terms.is_loaded=false on every offer — 0 of
        // 17,336 measured). But search DOES carry cancellation_fees.is_free,
        // and during a verify outage that one fact is the difference between
        // "we can tell you nothing" and "your cancellation is free". Serve it
        // from the server-side snapshot rather than showing a bare error.
        $snapshot = \Tygh\Addons\SphinxHolidays\Services\OfferSnapshotStore::get($offer_id);
        $snapshotFees = TypeCoerce::toStringMap(($snapshot ?? [])['cancellation_fees'] ?? []);

        if ($outage && $snapshotFees !== [] && array_key_exists('is_free', $snapshotFees)) {
            $respond([
                'status' => 'partial',
                'is_free' => TypeCoerce::toBool($snapshotFees['is_free']),
                'payment_terms' => [],
                'cancellation_fees' => [],
                'free_until' => null,
                'notice' => TypeCoerce::toString(__('sphinx_holidays.terms_partial', [
                    '[default]' => 'The detailed payment and cancellation schedule cannot be loaded right now. The cancellation status below comes from the search result and is accurate.',
                ])),
            ]);
            exit;
        }

        $respond(['status' => $outage ? 'outage' : 'unavailable']);
        exit;
    }

    $offer = TypeCoerce::toStringMap(OfferAvailability::unwrapOffer($verifyResult));

    // Value currency: the offer's own pricing currency, else the store default.
    $pricing = TypeCoerce::toStringMap($offer['pricing'] ?? []);
    $currency = TypeCoerce::toString($pricing['currency'] ?? $offer['currency'] ?? '');
    if ($currency === '') {
        $currency = ConfigProvider::getDefaultCurrency();
    }

    // Localized connective words for the rule dates (RO storefront).
    $untilLabel = TypeCoerce::toString(__('sphinx_holidays.terms_until', ['[default]' => 'până la']));
    $sinceLabel = TypeCoerce::toString(__('sphinx_holidays.terms_from', ['[default]' => 'de la']));

    $paymentTerms = TermsFormatter::lines($offer['payment_terms'] ?? null, $currency, $untilLabel, $sinceLabel);
    $cancellationFees = TermsFormatter::lines($offer['cancellation_fees'] ?? null, $currency, $untilLabel, $sinceLabel);
    $freeUntil = TermsFormatter::freeCancellationUntil($offer['cancellation_fees'] ?? null);

    $cancellation = TypeCoerce::toStringMap($offer['cancellation_fees'] ?? []);
    $isFree = TypeCoerce::toBool($cancellation['is_free'] ?? false);

    $respond([
        'status' => 'ok',
        'payment_terms' => $paymentTerms,
        'cancellation_fees' => $cancellationFees,
        'free_until' => $freeUntil,
        'is_free' => $isFree,
    ]);

} catch (\Throwable $e) {
    fn_log_event('general', 'runtime', ['message' => 'Sphinx offer_terms error: ' . $e->getMessage()]);
    $respond(['status' => 'error', 'message' => 'Terms temporarily unavailable.']);
}

exit;
