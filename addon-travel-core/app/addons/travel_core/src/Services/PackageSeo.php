<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Services;

use Tygh\Addons\TravelCore\Enums\SeoOverwriteMode;
use Tygh\Addons\TravelCore\Helpers\TypeCoerce;
use Tygh\Addons\TravelCore\Repository\PackageSeoRepository;

/**
 * Writes the Packages templates (SEO Templates › Packages;
 * docs/packages-features-seo-plan.md §4) to each supplier's hotel products:
 * after its package routes sync, for a hotel product just made, and from
 * the tab's "Apply templates now".
 *
 * A hotel product with a departure ahead gets its page title, meta
 * description and keywords from the Packages templates, in every language;
 * a field whose Packages template is off or empty keeps its Hotels text,
 * and its name, address and description are always the Hotels templates'.
 * While it has them, the Hotels templates leave those three fields alone
 * (PackageSeoRepository::holds()). When its departures end, the fields get
 * their Hotels text back: the Hotels templates' render, or what they held
 * before where the Hotels templates would not write it (an admin's own
 * text under "fill only empty fields", a field whose template is off).
 *
 * Only a field whose text changes is written, straight to
 * ?:product_descriptions: a nightly pass over thousands of hotels writes
 * the few whose departures changed.
 */
final class PackageSeo
{
    /** Hotel products between two progress lines. */
    private const int PROGRESS_EVERY = 200;

    /** Hotel products given their Hotels texts back in one go. */
    private const int CHUNK = 200;

    /** @var \Closure(string, array<string, string>, string): string */
    private readonly \Closure $translate;

    /**
     * @param (\Closure(string): void)|null $progress told each supplier's progress (CS-Cart's progress bar on "Apply templates now")
     * @param (\Closure(string, array<string, string>, string): string)|null $translate lang key, its params, language => the text; null: CS-Cart's
     * @param list<string>|null $languages the storefront languages; null: CS-Cart's
     */
    public function __construct(
        private readonly PackageSeoRepository $repository = new PackageSeoRepository(),
        private readonly ?\Closure $progress = null,
        ?\Closure $translate = null,
        private readonly ?array $languages = null,
    ) {
        $this->translate = $translate ?? static fn (string $key, array $params, string $lang): string => TypeCoerce::toString(__($key, $params, $lang));
    }

    /**
     * One supplier's hotel products, after its package routes sync; or only
     * $productIds (a hotel product just made).
     *
     * @param string $provider the supplier (TravelProviderRegistry's provider name)
     * @param string $today Y-m-d: earlier departures are gone
     * @param list<int>|null $productIds null: all its hotel products
     *
     * @return array{held: int, written: int, reverted: int} hotel products with a departure ahead, those of them whose texts changed, hotel products given their Hotels texts back
     */
    public function applyProvider(string $provider, string $today, ?array $productIds = null): array
    {
        $result = ['held' => 0, 'written' => 0, 'reverted' => 0];
        $source = TravelProviderRegistry::packageSeoSource($provider);
        if ($source === null || $productIds === []) {
            return $result;
        }
        $addon = $source->seoAddon();
        $languages = $this->languages ?? self::storeLanguages();
        $templates = self::templates($addon, $languages);
        $fillsOnlyEmpty = fn_travel_core_seo_overwrite_mode($addon) === SeoOverwriteMode::FillIfEmpty;
        $held = $this->repository->held($provider, $productIds);
        /** @var array<int, true> $kept */
        $kept = [];

        if (self::writesAny($templates['package'])) {
            foreach ($source->productRoutes($today, $productIds) as $group) {
                $package = PackageSeoPlaceholders::fromRoutes($group['routes'], $today, $this->translate);
                if ($package === null) {
                    continue;
                }
                $hotels = $source->hotelSeoPlaceholders($group['product_ids']);
                $ids = array_values(array_filter($group['product_ids'], static fn (int $productId): bool => isset($hotels[$productId])));
                $current = $this->repository->current($ids, $languages);
                // Held first, with the fields as they are: a pass cut short
                // never leaves package texts nobody gives back.
                $new = [];
                foreach ($ids as $productId) {
                    if (!isset($held[$productId])) {
                        $new[$productId] = $current[$productId] ?? [];
                    }
                }
                $this->repository->hold($provider, $new, date('Y-m-d H:i:s'));
                foreach ($ids as $productId) {
                    $texts = $this->texts($templates, $languages, $hotels[$productId], $package, $held[$productId] ?? $new[$productId] ?? [], $fillsOnlyEmpty);
                    $result['written'] += $this->write($productId, $texts, $current[$productId] ?? []) ? 1 : 0;
                    $kept[$productId] = true;
                    if (++$result['held'] % self::PROGRESS_EVERY === 0) {
                        $this->tell($provider . ': ' . $result['held'] . ' hotels with packages');
                    }
                }
            }
        }

        foreach (array_chunk(array_keys(array_diff_key($held, $kept)), self::CHUNK) as $gone) {
            $hotels = $source->hotelSeoPlaceholders($gone);
            $current = $this->repository->current($gone, $languages);
            foreach ($gone as $productId) {
                $texts = $this->texts($templates, $languages, $hotels[$productId] ?? null, null, $held[$productId], $fillsOnlyEmpty);
                $this->write($productId, $texts, $current[$productId] ?? []);
            }
            $this->repository->release($gone);
            $result['reverted'] += count($gone);
        }
        $this->tell($provider . ': ' . $result['held'] . ' hotels with packages (' . $result['written'] . ' written), '
            . $result['reverted'] . ' given their Hotels texts back');

        return $result;
    }

    /**
     * One hotel product with a departure ahead, its Hotels and package
     * placeholders together: the Packages tab's preview. A product the
     * Packages templates already write is looked at first; null when no
     * hotel has a departure ahead.
     *
     * @param string $today Y-m-d
     *
     * @return array<string, mixed>|null
     */
    public function sample(string $provider, string $today): ?array
    {
        $source = TravelProviderRegistry::packageSeoSource($provider);
        if ($source === null) {
            return null;
        }
        $recent = $this->repository->recent($provider, 5);
        foreach ($recent !== [] ? [$recent, null] : [null] as $productIds) {
            foreach ($source->productRoutes($today, $productIds) as $group) {
                $package = PackageSeoPlaceholders::fromRoutes($group['routes'], $today, $this->translate);
                if ($package === null) {
                    continue;
                }
                $hotels = $source->hotelSeoPlaceholders(array_slice($group['product_ids'], 0, 5));
                $first = array_key_first($hotels);
                if ($first !== null) {
                    return array_merge($hotels[$first], $package);
                }
            }
        }

        return null;
    }

    /**
     * What each of a product's three fields should hold, per language; a
     * field left out stays as it is.
     *
     * @param array{package: array<string, array<string, string>>, hotel: array<string, array<string, string>>} $templates language => field => template
     * @param list<string> $languages
     * @param array<string, mixed>|null $hotel its Hotels placeholders; null when its hotel is no longer stored
     * @param array<string, mixed>|null $package its package placeholders; null without a departure ahead
     * @param array<string, array<string, string>> $before its fields before the Packages templates wrote them
     *
     * @return array<string, array<string, string>> language => field => text
     */
    private function texts(array $templates, array $languages, ?array $hotel, ?array $package, array $before, bool $fillsOnlyEmpty): array
    {
        $texts = [];
        foreach ($languages as $lang) {
            $hotelValues = $hotel === null ? null : fn_travel_core_seo_placeholders_in($hotel, $lang);
            $packageValues = $hotel === null || $package === null ? null : fn_travel_core_seo_placeholders_in(array_merge($hotel, $package), $lang);
            foreach (PackageSeoRepository::FIELDS as $field) {
                $text = $packageValues === null ? '' : self::render($templates['package'][$lang][$field] ?? '', $packageValues);
                if ($text === '') {
                    $text = self::hotelText($templates['hotel'][$lang][$field] ?? '', $hotelValues, $before[$lang][$field] ?? null, $fillsOnlyEmpty);
                }
                if ($text !== null) {
                    $texts[$lang][$field] = $text;
                }
            }
        }

        return $texts;
    }

    /**
     * What a field holds without the Packages templates: the Hotels
     * template's render; what it held before where the Hotels templates
     * would not write it (they fill only empty fields, and it was not; their
     * template for it is off or empty); null when nothing is known (it is
     * left as it is).
     *
     * @param array<string, mixed>|null $values the Hotels placeholders, in the field's language
     */
    private static function hotelText(string $template, ?array $values, ?string $before, bool $fillsOnlyEmpty): ?string
    {
        if ($fillsOnlyEmpty && $before !== null && trim($before) !== '') {
            return $before;
        }
        $text = $values === null ? '' : self::render($template, $values);

        return $text !== '' ? $text : $before;
    }

    /**
     * @param array<string, mixed> $values
     */
    private static function render(string $template, array $values): string
    {
        return $template === '' ? '' : trim(fn_travel_core_render_seo_template($template, $values));
    }

    /**
     * Writes the texts that differ from the product's; whether one did. A
     * language the product has no description in is left out.
     *
     * @param array<string, array<string, string>> $texts language => field => text
     * @param array<string, array<string, string>> $current language => field => text, as the store has them
     */
    private function write(int $productId, array $texts, array $current): bool
    {
        $wrote = false;
        foreach ($texts as $lang => $fields) {
            if (!isset($current[$lang])) {
                continue;
            }
            $changed = array_filter(
                $fields,
                static fn (string $text, string $field): bool => $text !== ($current[$lang][$field] ?? ''),
                ARRAY_FILTER_USE_BOTH,
            );
            if ($changed !== []) {
                $this->repository->write($productId, $lang, $changed);
                $wrote = true;
            }
        }

        return $wrote;
    }

    /**
     * Each language's template for each of the three fields, in the
     * supplier's Packages set and in its Hotels set ('' where the tick is off
     * or the template empty).
     *
     * @param list<string> $languages
     *
     * @return array{package: array<string, array<string, string>>, hotel: array<string, array<string, string>>}
     */
    private static function templates(string $addon, array $languages): array
    {
        $templates = ['package' => [], 'hotel' => []];
        foreach (['package' => 'packages', 'hotel' => 'hotels'] as $kind => $type) {
            $set = fn_travel_core_seo_set($addon, $type);
            foreach ($languages as $lang) {
                foreach (PackageSeoRepository::FIELDS as $field) {
                    $templates[$kind][$lang][$field] = fn_travel_core_seo_field_template($set, $field, $lang);
                }
            }
        }

        return $templates;
    }

    /**
     * Whether the Packages templates write any field in any language.
     *
     * @param array<string, array<string, string>> $templates language => field => template
     */
    private static function writesAny(array $templates): bool
    {
        foreach ($templates as $fields) {
            foreach ($fields as $template) {
                if ($template !== '') {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Every storefront language, as "Apply templates now" writes them.
     *
     * @return list<string>
     */
    private static function storeLanguages(): array
    {
        $languages = function_exists('fn_get_translation_languages')
            ? array_map('strval', array_keys((array) fn_get_translation_languages()))
            : [];

        return $languages !== [] ? $languages : [defined('CART_LANGUAGE') ? TypeCoerce::toString(CART_LANGUAGE) : 'en'];
    }

    private function tell(string $line): void
    {
        if ($this->progress !== null) {
            ($this->progress)($line);
        }
    }
}
