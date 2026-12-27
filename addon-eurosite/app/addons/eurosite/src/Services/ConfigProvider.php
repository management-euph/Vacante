<?php

declare(strict_types=1);

namespace Tygh\Addons\Eurosite\Services;

use Tygh\Addons\TravelCore\Cron\CronKeyService;
use Tygh\Addons\TravelCore\Helpers\TypeCoerce;
use Tygh\Addons\TravelCore\Services\AbstractConfigProvider;
use Tygh\Addons\TravelCore\Services\AvailabilityWindows;

/**
 * Eurosite configuration provider.
 *
 * Type-safe getters over the addon settings with sensible defaults. Registry
 * plumbing (cached settings array, getSetting) comes from the shared
 * travel_core base — this is the designated Registry-reader for the addon
 * (to be allowlisted in phpstan-disallowed-calls.neon when the addon joins
 * the repo's PHPStan paths).
 */
class ConfigProvider extends AbstractConfigProvider
{
    private const string ADDON_ID = 'eurosite';

    #[\Override]
    protected static function addonId(): string
    {
        return self::ADDON_ID;
    }

    public static function getApiUrl(): string
    {
        return rtrim(TypeCoerce::toString(self::getSetting('api_url')), '/');
    }

    public static function getApiUser(): string
    {
        return TypeCoerce::toString(self::getSetting('api_user'));
    }

    public static function getApiPassword(): string
    {
        return TypeCoerce::toString(self::getSetting('api_password'));
    }

    public static function getTourOpCode(): string
    {
        $code = TypeCoerce::toString(self::getSetting('tourop_code'));
        return $code !== '' ? $code : 'EU';
    }

    /**
     * Travel Core owns this one.
     *
     * It authenticates OUR OWN cron endpoint, not us to Eurosite — we issue
     * it, we rotate it, it goes in one crontab — so it is store policy and
     * lives in Core, shared with the other travel add-ons. `api_password`
     * above is the opposite case and stays here.
     *
     * The delegate keeps this method name so eurosite code goes on reading its
     * own ConfigProvider. getFor() falls back to this add-on's legacy
     * `cron_access_key` until the Core key is set; see CronKeyService.
     */
    public static function getCronAccessKey(): string
    {
        return CronKeyService::getFor('eurosite');
    }

    public static function getPaymentTermsText(): string
    {
        return TypeCoerce::toString(self::getSetting('payment_terms_text'));
    }

    public static function getDefaultCurrency(): string
    {
        $cur = TypeCoerce::toString(self::getSetting('default_currency'));
        return $cur !== '' ? $cur : 'EUR';
    }

    public static function getDefaultLanguage(): string
    {
        $lang = TypeCoerce::toString(self::getSetting('default_language'));
        return $lang !== '' ? $lang : 'RO';
    }

    /**
     * "Commission (%)": what the shop adds to Eurosite's net prices
     * (SellingPrice). 0 until it is set; "8,4" and "8.4 %" are 8.4.
     */
    public static function getCommission(): float
    {
        $text = str_replace([',', '%', ' '], ['.', '', ''], TypeCoerce::toString(self::getSetting('commission', 0)));

        return max(0.0, TypeCoerce::toFloat($text));
    }

    /** Root category for hotel products; 0 = not set (no product is created). */
    public static function getHotelsCategoryId(): int
    {
        return max(0, TypeCoerce::toInt(self::getSetting('hotels_category_id', 0)));
    }

    /**
     * "Create products for hotels without images". Off by default: a product
     * page with no picture sells nothing, so those hotels wait until
     * pictures arrive.
     */
    public static function allowProductsWithoutImages(): bool
    {
        return self::getSetting('products_without_images', 'N') === 'Y';
    }

    /** Hide a product when none of the checked dates has an Immediate offer. */
    public static function hideUnavailableProducts(): bool
    {
        return self::getSetting('hide_unavailable_products', 'Y') === 'Y';
    }

    /**
     * The title select that opens each guest row (Mr, Mrs… for an adult, boy
     * or girl for a child), which gives AddBookingRequest its TGender. On
     * unless the admin turned it off: a store the settings heal has not
     * reached yet has no row at all, and the default is on.
     */
    public static function isGuestTitleShown(): bool
    {
        return self::getSetting('guest_title') !== 'N';
    }

    /**
     * A stay's adults' dates of birth, as above. A child's is asked whatever
     * this says, and so is a package's adult's: Eurosite needs them.
     */
    public static function isGuestBirthDateShown(): bool
    {
        return self::getSetting('guest_birth_date') !== 'N';
    }

    /** @return list<int> days ahead to check, e.g. [14, 30, 60] */
    public static function getAvailabilityNearDays(): array
    {
        return AvailabilityWindows::parseDays(TypeCoerce::toString(self::getSetting('availability_near_days', '14, 30, 60')));
    }

    /** Raw peak-season dates ("07-15, 08-15"); AvailabilityWindows resolves them. */
    public static function getAvailabilitySeasonDates(): string
    {
        return TypeCoerce::toString(self::getSetting('availability_season_dates', '07-15, 08-15'));
    }

    public static function getAvailabilityNights(): int
    {
        $n = TypeCoerce::toInt(self::getSetting('availability_nights', 7));

        return $n >= 1 && $n <= 21 ? $n : 7;
    }

    /**
     * The stays a hotel's package search offers ("Packages: nights offered").
     *
     * @return list<int>
     */
    public static function getPackageNights(): array
    {
        return self::parseNights(TypeCoerce::toString(self::getSetting('package_nights', '7, 10, 14')));
    }

    /**
     * Nights from the setting's text: whole numbers from 1 to 30, in order,
     * once each. Nothing usable gives 7, 10 and 14.
     *
     * @return list<int>
     */
    public static function parseNights(string $text): array
    {
        $nights = [];
        foreach (preg_split('/[\s,;]+/', $text) ?: [] as $part) {
            if (ctype_digit($part) && (int) $part >= 1 && (int) $part <= 30) {
                $nights[(int) $part] = (int) $part;
            }
        }
        ksort($nights);

        return $nights === [] ? [7, 10, 14] : array_values($nights);
    }

    /** The store's own secret (config.crypt_key), for what Eurosite's pages sign (PackageOfferToken). */
    public static function getSigningKey(): string
    {
        $key = TypeCoerce::toString(\Tygh\Registry::get('config.crypt_key'));

        return $key !== '' ? $key : 'eurosite';
    }

    /** CS-Cart runtime company context — 1 in single-store mode. */
    public static function getCompanyId(): int
    {
        $value = \Tygh\Registry::get('runtime.company_id');

        return is_numeric($value) && (int) $value > 0 ? (int) $value : 1;
    }

    /**
     * Whether a plain http:// api_url is accepted. Off unless set: https://
     * is always certificate-verified, this only unlocks unencrypted HTTP.
     */
    public static function allowInsecureApi(): bool
    {
        return self::getBool('allow_insecure_api', false);
    }

    public static function getMaxRetries(): int
    {
        return max(1, TypeCoerce::toInt(self::getSetting('api_max_retries', 3)));
    }

    public static function getTimeout(): int
    {
        return max(5, TypeCoerce::toInt(self::getSetting('api_timeout', 60)));
    }

    public static function getCircuitBreakerThreshold(): int
    {
        return max(1, TypeCoerce::toInt(self::getSetting('circuit_breaker_threshold', 5)));
    }

    public static function getCircuitBreakerTimeout(): int
    {
        return max(1, TypeCoerce::toInt(self::getSetting('circuit_breaker_timeout', 60)));
    }

    /**
     * Price searches a minute in a scheduled run (Api\RequestPacer): Eurosite
     * set no limits (28 Oct 2026), so Sphinx's 10 a minute is the default.
     */
    public static function getScheduledSearchesPerMinute(): int
    {
        return self::positiveInt('scheduled_searches_per_minute', 10, 600);
    }

    /** Any other request a minute in a scheduled run (Api\RequestPacer); default one a second. */
    public static function getScheduledRequestsPerMinute(): int
    {
        return self::positiveInt('scheduled_requests_per_minute', 60, 600);
    }

    /** getProductInfoRequest calls one product_info run makes at most (&limit=N overrides it). */
    public static function getProductInfoPerRun(): int
    {
        return self::positiveInt('product_info_per_run', 100, 5000);
    }

    /** Products one update_products run refreshes at most (&limit=N overrides it). */
    public static function getUpdateProductsPerRun(): int
    {
        return self::positiveInt('update_products_per_run', 200, 5000);
    }

    /** A setting from 1 to $max; empty or zero keeps the default. */
    private static function positiveInt(string $key, int $default, int $max): int
    {
        $value = TypeCoerce::toInt(self::getSetting($key, $default));

        return $value > 0 ? min($max, $value) : $default;
    }

    /**
     * All settings as a plain map, ready to hand to EurositeHttpClient.
     *
     * @return array<string, mixed>
     */
    public static function toClientSettings(): array
    {
        return [
            'api_url' => self::getApiUrl(),
            'api_user' => self::getApiUser(),
            'api_password' => self::getApiPassword(),
            'tourop_code' => self::getTourOpCode(),
            'default_currency' => self::getDefaultCurrency(),
            'default_language' => self::getDefaultLanguage(),
            'allow_insecure_api' => self::allowInsecureApi(),
            'api_max_retries' => self::getMaxRetries(),
            'api_timeout' => self::getTimeout(),
            'circuit_breaker_threshold' => self::getCircuitBreakerThreshold(),
            'circuit_breaker_timeout' => self::getCircuitBreakerTimeout(),
        ];
    }
}
