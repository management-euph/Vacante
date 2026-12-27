<?php

declare(strict_types=1);

namespace Tygh\Addons\Eurosite\Tests\Unit\Services;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\Eurosite\Seo\SeoTemplateDefinitions;
use Tygh\Addons\Eurosite\Services\EurositeProductFactory as F;
use Tygh\Addons\Eurosite\Services\HotelEntries;
use Tygh\Addons\Eurosite\Tests\Support\Prices;

/**
 * The product rules that need no database: the product code, which hotels
 * may become products, their pictures and price.
 */
final class EurositeProductFactoryTest extends TestCase
{
    /** @return array<string, mixed> */
    private static function hotel(array $over = []): array
    {
        return $over + [
            'tourop_code' => 'LA', 'product_code' => 'RO0363', 'name' => 'Parc CM',
            'sync_status' => 'active', 'availability' => 'IM', 'product_id' => 0,
            'pictures_json' => '["http://img/1.jpg","http://img/2.jpg"]', 'first_image' => '',
            'info_fetched_at' => '2026-09-23 10:00:00',
        ];
    }

    public function testTheProductCodeCarriesPrefixTourOperatorAndHotelCode(): void
    {
        self::assertSame('EUS-LA-RO0363', F::productCode('la', ' ro0363 '));
        self::assertSame(['LA', 'RO0363'], F::parseProductCode('EUS-LA-RO0363'));
        self::assertSame(['LA', 'RO0363'], F::parseProductCode('eus-la-ro0363'));
    }

    /** Sphinx (HR59843), Novoton (NVT123) and a bare hotel code are not ours. */
    public function testOtherProvidersCodesAreNotEurosites(): void
    {
        foreach (['HR59843', 'RO0363', 'NVT123', 'EUS-LA', 'EUS--RO1', 'XEUS-LA-RO1', ''] as $code) {
            self::assertNull(F::parseProductCode($code), $code);
        }
    }

    public function testNamesSavedHtmlEscapedReadAsTheHotelDoes(): void
    {
        self::assertSame("EAGLE'S NEST", F::displayName('EAGLE&#039;S NEST'));
        self::assertSame('Vila & Spa', F::displayName(' Vila &amp; Spa '));
    }

    public function testPicturesComeFromTheDetailsThenTheCoverImage(): void
    {
        self::assertSame(['http://img/1.jpg', 'http://img/2.jpg'], F::pictures(self::hotel(['first_image' => 'http://img/cover.jpg'])));
        self::assertSame(['http://img/cover.jpg'], F::pictures(self::hotel(['pictures_json' => '[]', 'first_image' => 'http://img/cover.jpg'])));
        self::assertSame([], F::pictures(self::hotel(['pictures_json' => '["javascript:x", ""]'])), 'only http(s) URLs');
        self::assertSame(['http://img/1.jpg'], F::pictures(self::hotel(['pictures_json' => '["http://img/1.jpg","http://img/1.jpg"]'])), 'no repeats');
    }

    public function testTheImageStateSeparatesNoPicturesFromNotFetched(): void
    {
        self::assertSame(['state' => 'pictures', 'count' => 2], F::imageState(self::hotel()));
        self::assertSame(['state' => 'cover', 'count' => 1], F::imageState(self::hotel(['pictures_json' => null, 'first_image' => 'http://c.jpg'])));
        self::assertSame(['state' => 'none', 'count' => 0], F::imageState(self::hotel(['pictures_json' => '[]'])));
        self::assertSame(['state' => 'not_fetched', 'count' => 0], F::imageState(self::hotel(['pictures_json' => null, 'info_fetched_at' => null])));
    }

    /** @param array<string, mixed> $hotel */
    private static function skip(array $hotel, bool $allowWithoutImages, ?HotelEntries $entries = null): string
    {
        return F::skipReason($hotel, $allowWithoutImages, $entries ?? new HotelEntries([]));
    }

    public function testOnlyListedImmediateHotelsWithImagesBecomeProducts(): void
    {
        self::assertSame('', self::skip(self::hotel(), false));
        self::assertSame('already_product', self::skip(self::hotel(['product_id' => 5, 'availability' => 'ST']), false), 'the first reason is the one shown');
        self::assertSame('not_whitelisted', self::skip(self::hotel(['sync_status' => 'inactive']), false));
        self::assertSame('on_request', self::skip(self::hotel(['availability' => 'OR']), false));
        self::assertSame('stop_sale', self::skip(self::hotel(['availability' => 'ST']), false));
        self::assertSame('no_offer', self::skip(self::hotel(['availability' => 'NONE']), false));
        self::assertSame('not_checked', self::skip(self::hotel(['availability' => '']), false));
        self::assertSame('no_images', self::skip(self::hotel(['pictures_json' => '[]']), false));
    }

    public function testTheSettingLetsHotelsWithoutImagesThrough(): void
    {
        self::assertSame('', self::skip(self::hotel(['pictures_json' => '[]']), true));
        self::assertSame('stop_sale', self::skip(self::hotel(['pictures_json' => '[]', 'availability' => 'ST']), true), 'still Immediate only');
    }

    /**
     * The hotel's own reasons first; then its other entry; its pictures last,
     * so none are fetched for an entry that is not going to be sold.
     */
    public function testTheHotelsOtherEntryIsAskedBeforeItsPictures(): void
    {
        $parc = ['tourop_code' => 'LA', 'product_code' => 'RO0398', 'city_code' => 'ROMM', 'name' => 'PARC', 'listed' => true, 'availability' => 'IM', 'has_product' => false];
        $cm = self::hotel(['city_code' => 'ROMM']);
        $sold = new HotelEntries([$parc]);
        $made = new HotelEntries([['has_product' => true] + $parc]);

        self::assertSame('other_entry', self::skip($cm, false, $sold));
        self::assertSame('other_entry', self::skip(['pictures_json' => '[]'] + $cm, false, $sold), 'before "no images"');
        self::assertSame('other_entry_product', self::skip($cm, true, $made));
        self::assertSame('stop_sale', self::skip(['availability' => 'ST'] + $cm, false, $made), 'its own reason first');
        self::assertSame('already_product', self::skip(['product_id' => 5] + $cm, false, $made));
        self::assertSame('', self::skip(['name' => 'PARC'] + $cm, false, $sold), 'the entry without CM is the one sold');
    }

    public function testEveryReasonItCanGiveIsAKnownOne(): void
    {
        foreach (['already_product', 'not_whitelisted', 'on_request', 'stop_sale', 'no_offer', 'not_checked', 'other_entry_product', 'other_entry', 'no_images'] as $reason) {
            self::assertContains($reason, F::SKIP_REASONS);
        }
    }

    public function testThePriceIsConvertedToTheStoreCurrency(): void
    {
        self::assertSame(2295.78, F::toStorePrice(461.0, 4.98), 'EUR offer on a RON store');
        self::assertSame(461.0, F::toStorePrice(461.0, 1.0));
        self::assertSame(461.13, F::toStorePrice(461.129, 0.0), 'unknown currency: as is');
    }

    public function testSeoPlaceholdersNameTheHotelAndItsPlace(): void
    {
        $p = F::placeholders(self::hotel(['category' => 4, 'city_name' => 'Mamaia', 'country_name' => 'Romania', 'city_code' => 'RO0101']), Prices::net());

        self::assertSame('Parc', $p['name'], 'guests never see Eurosite\'s "CM"');
        self::assertSame('4', $p['classification']);
        self::assertSame('★★★★', $p['stars_emoji']);
        self::assertSame('Mamaia', $p['city']);
        self::assertSame('Romania', $p['country']);
        self::assertSame('http://img/1.jpg', $p['image_url']);
        $translated = $p['country_translated'];
        self::assertInstanceOf(\Closure::class, $translated);
        self::assertSame('Romania', $translated('ro'), 'outside CS-Cart, no country list: Eurosite\'s name');

        $bare = F::placeholders(self::hotel(['city_code' => 'RO0101', 'country_code' => 'RO']), Prices::net());
        self::assertSame('RO0101', $bare['city'], 'no synced name: the code');
        self::assertSame('', $bare['classification']);
    }

    /** A page title's price is the one the shop sells at, never Eurosite's own. */
    public function testTheSeoPriceHasTheCommission(): void
    {
        $hotel = self::hotel(['min_price' => '461.40', 'price_currency' => 'EUR']);

        self::assertSame('508', F::placeholders($hotel, Prices::with(10.0))['min_price'], '507.54');
        self::assertSame('EUR', F::placeholders($hotel, Prices::with(10.0))['currency']);
    }

    public function testSeoPlaceholdersCoverEveryKeyTheSeoPageLists(): void
    {
        $p = F::placeholders(self::hotel([
            'category' => 3, 'city_name' => 'Mamaia', 'country_name' => 'Romania',
            'city_code' => 'ROMM', 'country_code' => 'RO',
            'rooms_json' => '{"DB":"Double room","TW":"Twin room","AP":"Apartment","SG":"Single room"}',
            'payload_json' => '{"latitude":"44.2560","longitude":"28.6240"}',
            'min_price' => '461.40', 'price_currency' => 'EUR',
        ]), Prices::net());

        self::assertSame(['Double room', 'Twin room', 'Apartment', 'Single room'], $p['rooms']);
        self::assertSame('RO0363', $p['code']);
        self::assertSame('ROMM', $p['city_code']);
        self::assertSame('RO', $p['country_code']);
        self::assertSame('44.2560', $p['latitude']);
        self::assertSame('28.6240', $p['longitude']);
        self::assertSame('461', $p['min_price']);
        self::assertSame('EUR', $p['currency']);

        // No price yet: neither the price nor a lone currency.
        $none = F::placeholders(self::hotel(), Prices::net());
        self::assertSame('', $none['min_price']);
        self::assertSame('', $none['currency']);
        self::assertSame('', $none['latitude']);

        // Every placeholder the SEO Templates page offers for the hotels is
        // one this fills (the Packages tab's own: Travel Core's
        // PackageSeoPlaceholders).
        $keys = array_merge(...array_values(SeoTemplateDefinitions::HOTEL_PLACEHOLDERS));
        self::assertNotEmpty($keys);
        foreach ($keys as $key) {
            self::assertArrayHasKey($key, $p, $key);
        }
    }
}
