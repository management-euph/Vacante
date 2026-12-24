<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Services;

use Tygh\Addons\TravelCore\Contracts\BookingAdminProviderInterface;
use Tygh\Addons\TravelCore\Contracts\CircuitProductProviderInterface;
use Tygh\Addons\TravelCore\Contracts\CronDispatcherInterface;
use Tygh\Addons\TravelCore\Contracts\HotelAvailabilitySourceInterface;
use Tygh\Addons\TravelCore\Contracts\HotelProductProviderInterface;
use Tygh\Addons\TravelCore\Contracts\IndicativePriceSourceInterface;
use Tygh\Addons\TravelCore\Contracts\PackageFeatureSourceInterface;
use Tygh\Addons\TravelCore\Contracts\PackageModesProviderInterface;
use Tygh\Addons\TravelCore\Contracts\PackageRoutesProviderInterface;
use Tygh\Addons\TravelCore\Contracts\PackageSeoSourceInterface;
use Tygh\Addons\TravelCore\Contracts\PlaceRegionSourceInterface;
use Tygh\Addons\TravelCore\Contracts\ProviderNormalizerInterface;
use Tygh\Addons\TravelCore\Dto\Circuit\CircuitDetails;
use Tygh\Addons\TravelCore\Dto\Circuit\CircuitPage;
use Tygh\Addons\TravelCore\Dto\Hotel\HotelSeoData;
use Tygh\Addons\TravelCore\Dto\Package\PackageRouteSet;

/**
 * Registry of active travel providers.
 *
 * Each API addon (novoton_holidays, sphinx_holidays) registers its provider
 * here during init.php. The registry resolves which provider handles a given
 * hotel and provides access to provider normalizers and booking admin providers.
 */
class TravelProviderRegistry
{
    /**
     * Known provider addon names.
     * Used by travel_core to check dependencies at uninstall time.
     */
    public const array KNOWN_PROVIDER_ADDONS = ['novoton_holidays', 'sphinx_holidays', 'eurosite'];

    /** @var array<string, array{name: string, label: string, normalizer: ProviderNormalizerInterface, booking_admin_provider?: BookingAdminProviderInterface, hotel_product_provider?: HotelProductProviderInterface, status_sync_callback?: callable, single_status_callback?: callable, scan_config?: array{table: string, id_col: string, json_col: string}}> */
    private static array $providers = [];

    /** @var array<string, array{name: string, label: string, addon: string, dispatcher: class-string<CronDispatcherInterface>, dashboard: string, anchor: string}> */
    private static array $cron = [];

    /** @var array<string, callable(array<string, mixed>): array<string, mixed>> provider name => cart-line terms resolver */
    private static array $cartTerms = [];

    /** @var array<string, callable(array<string, mixed>): array<string, mixed>> provider name => order-line facts resolver */
    private static array $orderCardFacts = [];

    /** @var array<string, HotelAvailabilitySourceInterface> provider name => availability records source */
    private static array $availability = [];

    /** @var array<string, IndicativePriceSourceInterface> provider name => indicative nightly price source */
    private static array $indicativePrices = [];

    /** @var array<string, PlaceRegionSourceInterface> provider name => which region its cities are in */
    private static array $placeRegions = [];

    /** @var array<string, CircuitProductProviderInterface> provider name => circuit-product resolver */
    private static array $circuits = [];

    /** @var array<string, PackageModesProviderInterface> provider name => a hotel's package modes */
    private static array $packageModes = [];

    /** @var array<string, callable(): array{written: int, notes: list<string>}> provider name => re-applies the circuit feature mapping to its circuit products */
    private static array $circuitFeatureAppliers = [];

    /**
     * Register a travel provider.
     */
    public static function register(string $name, string $label, ProviderNormalizerInterface $normalizer): void
    {
        self::$providers[$name] = [
            'name' => $name,
            'label' => $label,
            'normalizer' => $normalizer,
        ];
    }

    /**
     * Set the booking admin provider for a registered provider.
     */
    public static function setBookingAdminProvider(string $name, BookingAdminProviderInterface $adminProvider): void
    {
        if (isset(self::$providers[$name])) {
            self::$providers[$name]['booking_admin_provider'] = $adminProvider;
        }
    }

    /**
     * Set callbacks for status sync operations.
     *
     * @param string $name Provider name
     * @param callable|null $bulkCallback Callback for bulk status sync (no args, returns ['checked'=>int,'changed'=>int])
     * @param callable|null $singleCallback Callback for single booking status check (booking_id arg)
     */
    public static function setStatusCallbacks(string $name, ?callable $bulkCallback, ?callable $singleCallback): void
    {
        if (isset(self::$providers[$name])) {
            if ($bulkCallback !== null) {
                self::$providers[$name]['status_sync_callback'] = $bulkCallback;
            }
            if ($singleCallback !== null) {
                self::$providers[$name]['single_status_callback'] = $singleCallback;
            }
        }
    }

    /**
     * Get the BookingAdminProviderInterface for a provider, if registered.
     */
    public static function getBookingAdminProvider(string $name): ?BookingAdminProviderInterface
    {
        return self::$providers[$name]['booking_admin_provider'] ?? null;
    }

    /**
     * Get a provider entry by name.
     *
     * @return array{name: string, label: string, normalizer: ProviderNormalizerInterface, booking_admin_provider?: BookingAdminProviderInterface, hotel_product_provider?: HotelProductProviderInterface, status_sync_callback?: callable, single_status_callback?: callable, scan_config?: array{table: string, id_col: string, json_col: string}}|null
     */
    public static function get(string $name): ?array
    {
        return self::$providers[$name] ?? null;
    }

    /**
     * Get the normalizer for a provider.
     */
    public static function getNormalizer(string $name): ?ProviderNormalizerInterface
    {
        return isset(self::$providers[$name]) ? self::$providers[$name]['normalizer'] : null;
    }

    /**
     * Get all registered providers.
     *
     * @return array<string, array{name: string, label: string, normalizer: ProviderNormalizerInterface, booking_admin_provider?: BookingAdminProviderInterface, hotel_product_provider?: HotelProductProviderInterface, status_sync_callback?: callable, single_status_callback?: callable, scan_config?: array{table: string, id_col: string, json_col: string}}>
     */
    public static function all(): array
    {
        return self::$providers;
    }

    /**
     * Determine which provider handles a given hotel ID.
     *
     * Hotel IDs are prefixed with the provider name (e.g., "novoton_12345", "sphinx_s1-hotel-99").
     *
     * @return array{name: string, label: string, normalizer: ProviderNormalizerInterface}|null
     */
    public static function getProviderForHotel(string $hotelId): ?array
    {
        foreach (self::$providers as $name => $provider) {
            if (str_starts_with($hotelId, $name . '_')) {
                return $provider;
            }
        }

        return null;
    }

    /**
     * Register the hotel-product resolver for a provider.
     * Called from each provider addon's init.php alongside register().
     */
    public static function setHotelProductProvider(string $name, HotelProductProviderInterface $provider): void
    {
        if (isset(self::$providers[$name])) {
            self::$providers[$name]['hotel_product_provider'] = $provider;
        }
    }

    /**
     * Register the circuit-product resolver for a provider (board 16: a
     * circuit's product page gets the circuit bar). Ignored unless
     * register() ran first.
     */
    public static function setCircuitProductProvider(string $name, CircuitProductProviderInterface $provider): void
    {
        if (isset(self::$providers[$name])) {
            self::$circuits[$name] = $provider;
        }
    }

    /**
     * The circuit a product is, from the first registered provider that
     * claims it; null when none does (not a circuit, or no provider sells
     * circuits). Asked only for a product no provider claims as a hotel.
     *
     * @param int $productId CS-Cart product_id
     * @param string $productCode CS-Cart product_code (may be empty)
     *
     * @return CircuitPage|null the circuit, or null when no provider claims the product
     */
    public static function resolveCircuit(int $productId, string $productCode): ?CircuitPage
    {
        foreach (array_intersect_key(self::$circuits, self::$providers) as $provider) {
            $circuit = $provider->resolveCircuit($productId, $productCode);
            if ($circuit !== null) {
                return $circuit;
            }
        }

        return null;
    }

    /**
     * What a circuit's page shows under its rooms (board 16.3), from the
     * provider that sells it; null when it knows none of it.
     *
     * @param CircuitPage $circuit the circuit (resolveCircuit())
     */
    public static function circuitDetails(CircuitPage $circuit): ?CircuitDetails
    {
        $provider = isset(self::$providers[$circuit->providerName]) ? (self::$circuits[$circuit->providerName] ?? null) : null;
        $details = $provider?->circuitDetails($circuit->circuitId);

        return $details !== null && !$details->isEmpty() ? $details : null;
    }

    /**
     * Register what re-applies the circuit feature mapping (Feature Mappings
     * › Circuits) to a provider's circuit products: the provider holds the
     * circuits' facts. Ignored unless register() ran first.
     *
     * @param callable(): array{written: int, notes: list<string>} $applier how many products it wrote, and why some features were not written
     */
    public static function setCircuitFeatureApplier(string $name, callable $applier): void
    {
        if (isset(self::$providers[$name])) {
            self::$circuitFeatureAppliers[$name] = $applier;
        }
    }

    /**
     * Re-apply the circuit feature mapping to every provider's circuit
     * products ("Apply to all circuits").
     *
     * @return array{written: int, notes: list<string>} how many products were written, and why some features were not
     */
    public static function applyCircuitFeatures(): array
    {
        $written = 0;
        $notes = [];
        foreach (array_intersect_key(self::$circuitFeatureAppliers, self::$providers) as $applier) {
            $result = $applier();
            $written += $result['written'];
            $notes = array_merge($notes, $result['notes']);
        }

        return ['written' => $written, 'notes' => $notes];
    }

    /**
     * Register the package modes of a provider's hotels (board 16.2: the
     * hotel's page gets "Cu autocarul" / "Cu avionul"). Ignored unless
     * register() ran first.
     */
    public static function setPackageModesProvider(string $name, PackageModesProviderInterface $provider): void
    {
        if (isset(self::$providers[$name])) {
            self::$packageModes[$name] = $provider;
        }
    }

    /**
     * A hotel's package modes, from the provider that sells it; [] when it
     * has none, the provider sells no packages, or asking failed (the page
     * then is accommodation only, as before).
     *
     * @param string $providerName the hotel's provider (HotelSeoData::$providerName)
     * @param string $hotelId the provider's hotel id
     *
     * @return list<array{transport: string, departures: list<array{id: int, name: string}>}>
     */
    public static function packageModes(string $providerName, string $hotelId): array
    {
        $provider = isset(self::$providers[$providerName]) ? (self::$packageModes[$providerName] ?? null) : null;
        if ($provider === null || $hotelId === '') {
            return [];
        }
        try {
            return $provider->packageModes($hotelId);
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * The saved package routes that reach a hotel, for the admin product
     * page's Packages tab (docs/packages-features-seo-plan.md §5); null when
     * its provider sells no packages or does not list its routes (the
     * product then gets no tab). Whatever the provider throws is the
     * caller's to catch.
     *
     * @param string $providerName the hotel's provider (HotelSeoData::$providerName)
     * @param string $hotelId the provider's hotel id
     * @param string $today Y-m-d: earlier departure dates are gone
     */
    public static function packageRoutes(string $providerName, string $hotelId, string $today): ?PackageRouteSet
    {
        $provider = isset(self::$providers[$providerName]) ? (self::$packageModes[$providerName] ?? null) : null;
        if (!$provider instanceof PackageRoutesProviderInterface || $hotelId === '') {
            return null;
        }

        return $provider->packageRoutes($hotelId, $today);
    }

    /**
     * The providers whose hotels get package features (Feature Mappings ›
     * Packages): their package modes provider also lists its hotel products'
     * routes. Each with its label and the facts its routes give.
     *
     * @return array<string, array{label: string, fields: list<string>}> provider name => what it gives
     */
    public static function packageFeatureProviders(): array
    {
        $providers = [];
        foreach (self::$packageModes as $name => $provider) {
            if (isset(self::$providers[$name]) && $provider instanceof PackageFeatureSourceInterface) {
                $providers[$name] = ['label' => self::$providers[$name]['label'], 'fields' => $provider->packageFeatureFields()];
            }
        }

        return $providers;
    }

    /**
     * A provider's hotel products, grouped by the routes that reach them,
     * for their package features; none when it sells no packages or does
     * not list them. Whatever the provider throws is the caller's to catch.
     *
     * @param string $providerName a provider of packageFeatureProviders()
     * @param string $today Y-m-d: earlier departure dates are gone
     * @param list<int>|null $productIds only these products; null: all its hotel products
     *
     * @return iterable<array{product_ids: list<int>, routes: PackageRouteSet}>
     */
    public static function packageProductRoutes(string $providerName, string $today, ?array $productIds = null): iterable
    {
        $provider = isset(self::$providers[$providerName]) ? (self::$packageModes[$providerName] ?? null) : null;

        return $provider instanceof PackageFeatureSourceInterface ? $provider->productRoutes($today, $productIds) : [];
    }

    /**
     * A provider's hotel products for the Packages templates (SEO Templates ›
     * Packages; PackageSeo): its package modes provider, when it also gives
     * its hotels' SEO placeholders; null otherwise.
     *
     * @param string $providerName the supplier (sphinx, eurosite)
     */
    public static function packageSeoSource(string $providerName): ?PackageSeoSourceInterface
    {
        $provider = isset(self::$providers[$providerName]) ? (self::$packageModes[$providerName] ?? null) : null;

        return $provider instanceof PackageSeoSourceInterface ? $provider : null;
    }

    /**
     * Get the hotel-product resolver for a provider, if registered.
     */
    public static function getHotelProductProvider(string $name): ?HotelProductProviderInterface
    {
        return self::$providers[$name]['hotel_product_provider'] ?? null;
    }

    /**
     * Register the provider's availability records source (the hotel
     * availability rules). Ignored unless register() ran first, and unless the
     * source speaks for that same provider: its records are keyed by it.
     */
    public static function setAvailabilitySource(string $name, HotelAvailabilitySourceInterface $source): void
    {
        if (isset(self::$providers[$name]) && $source->provider() === $name) {
            self::$availability[$name] = $source;
        }
    }

    /**
     * Every registered provider's availability source, in registration order.
     *
     * @return array<string, HotelAvailabilitySourceInterface>
     */
    public static function getAvailabilitySources(): array
    {
        $sources = [];
        foreach (array_keys(self::$providers) as $name) {
            if (isset(self::$availability[$name])) {
                $sources[$name] = self::$availability[$name];
            }
        }

        return $sources;
    }

    /**
     * Register what the provider knows about the regions of its cities
     * (PlaceRegions). Ignored unless register() ran first, and unless the
     * source speaks for that same provider.
     */
    public static function setPlaceRegionSource(string $name, PlaceRegionSourceInterface $source): void
    {
        if (isset(self::$providers[$name]) && $source->provider() === $name) {
            self::$placeRegions[$name] = $source;
        }
    }

    /**
     * Every registered provider's, in registration order (the add-ons'
     * priority: Novoton, Sphinx, Eurosite).
     *
     * @return array<string, PlaceRegionSourceInterface>
     */
    public static function placeRegionSources(): array
    {
        $sources = [];
        foreach (array_keys(self::$providers) as $name) {
            if (isset(self::$placeRegions[$name])) {
                $sources[$name] = self::$placeRegions[$name];
            }
        }

        return $sources;
    }

    /**
     * Register the provider's indicative "from" price source (the Design A
     * hotel page title row). Ignored unless register() ran first, and unless
     * the source speaks for that same provider.
     */
    public static function setIndicativePriceSource(string $name, IndicativePriceSourceInterface $source): void
    {
        if (isset(self::$providers[$name]) && $source->provider() === $name) {
            self::$indicativePrices[$name] = $source;
        }
    }

    /**
     * The owning provider's lowest price for one night for two adults (store
     * primary currency, commission included), or null — no source, no figure,
     * or a source that failed: the hotel page renders without it.
     */
    public static function indicativeNightlyPrice(string $name, string $hotelId): ?float
    {
        $source = self::$indicativePrices[$name] ?? null;
        if ($source === null || $hotelId === '' || !isset(self::$providers[$name])) {
            return null;
        }
        try {
            $price = $source->nightlyFromPrice($hotelId);
        } catch (\Throwable) {
            return null;
        }

        return $price !== null && $price > 0 ? $price : null;
    }

    /**
     * The owning provider's per-night prices by check-in date (store primary
     * currency, commission included), for the Design A calendar; [] when it
     * has none or its source failed.
     *
     * @return array<string, float> 'Y-m-d' => price
     */
    public static function indicativeNightlyCalendar(string $name, string $hotelId): array
    {
        $source = self::$indicativePrices[$name] ?? null;
        if ($source === null || $hotelId === '' || !isset(self::$providers[$name])) {
            return [];
        }
        try {
            $calendar = $source->nightlyCalendar($hotelId);
        } catch (\Throwable) {
            return [];
        }

        return array_filter($calendar, static fn (float $price): bool => $price > 0);
    }

    /**
     * Register how a provider reads the cancellation & payment terms of its
     * own cart lines, for the cart / checkout booking card
     * (ViewModels\CartBookingCardFactory). The resolver gets the line's extra
     * and returns [] for lines it does not own, else
     * {cancel_windows, payment_rows, cancel_lines, payment_lines} and,
     * optionally, cancel_meta (TermsTimelineFactory::cancellation()'s $meta:
     * the hour a deadline day ends, the arrival, each night's price).
     *
     * @param callable(array<string, mixed>): array<string, mixed> $resolver
     */
    public static function setCartTermsResolver(string $name, callable $resolver): void
    {
        if (isset(self::$providers[$name])) {
            self::$cartTerms[$name] = $resolver;
        }
    }

    /**
     * The terms of a cart line from the provider that owns it; [] when no
     * registered provider claims it.
     *
     * @param array<string, mixed> $extra
     * @return array<string, mixed>
     */
    public static function cartTerms(array $extra): array
    {
        foreach (self::$cartTerms as $name => $resolver) {
            if (!isset(self::$providers[$name])) {
                continue;
            }
            $terms = $resolver($extra);
            if ($terms !== []) {
                return $terms;
            }
        }

        return [];
    }

    /**
     * Register how a provider describes its own booking on an order line, for
     * the order booking card (ViewModels\OrderBookingCardFactory): what only
     * the provider's booking row knows. The resolver gets the line's extra
     * and returns [] for lines it does not own, else
     * {provider_booking_id, reference, our_reference, error, not_sent, note,
     * kind, transport, meals, departure, services, supplier_rooms,
     * supplier_boards} (every key optional; supplier_rooms: each room as the
     * supplier names it, supplier_boards: each room's board as the supplier
     * sells it, both in room order and shown to the admin only).
     *
     * @param callable(array<string, mixed>): array<string, mixed> $resolver
     */
    public static function setOrderCardResolver(string $name, callable $resolver): void
    {
        if (isset(self::$providers[$name])) {
            self::$orderCardFacts[$name] = $resolver;
        }
    }

    /**
     * The provider facts of an order line, with the owning provider's name
     * under 'provider'; [] when no registered provider claims the line.
     *
     * @param array<string, mixed> $extra
     * @return array<string, mixed>
     */
    public static function orderCardFacts(array $extra): array
    {
        foreach (self::$orderCardFacts as $name => $resolver) {
            if (!isset(self::$providers[$name])) {
                continue;
            }
            $facts = $resolver($extra);
            if ($facts !== []) {
                return ['provider' => $name] + $facts;
            }
        }

        return [];
    }

    /**
     * Iterate all registered providers and return the first HotelSeoData match.
     *
     * Returns null when no active provider claims the product. Because only active
     * addons run init.php, deactivated providers are never registered — their tables
     * are never queried, eliminating "table does not exist" crashes.
     *
     * @param int $productId CS-Cart product_id
     * @param string $productCode CS-Cart product_code (may be empty)
     */
    public static function resolveProductOwner(int $productId, string $productCode): ?HotelSeoData
    {
        foreach (self::$providers as $provider) {
            $impl = $provider['hotel_product_provider'] ?? null;
            if ($impl === null) {
                continue;
            }
            $result = $impl->resolveProduct($productId, $productCode);
            if ($result !== null) {
                return $result;
            }
        }
        return null;
    }

    /**
     * Resolve which registered provider owns a bare (provider-native) hotel id.
     *
     * Returns the provider entry (as get()) or null. Deactivated providers are
     * not registered, so their tables are never queried.
     *
     * @return array{name: string, label: string, normalizer: ProviderNormalizerInterface, booking_admin_provider?: BookingAdminProviderInterface, hotel_product_provider?: HotelProductProviderInterface, status_sync_callback?: callable, single_status_callback?: callable, scan_config?: array{table: string, id_col: string, json_col: string}}|null
     */
    public static function resolveHotelIdOwner(string $hotelId): ?array
    {
        foreach (self::$providers as $provider) {
            $impl = $provider['hotel_product_provider'] ?? null;
            if ($impl === null) {
                continue;
            }
            if ($impl->ownsHotelId($hotelId)) {
                return $provider;
            }
        }
        return null;
    }

    /**
     * Register facility scan configuration for a provider.
     *
     * @param string $name Provider name ('sphinx', 'novoton', etc.)
     * @param string $table Database table containing hotel data
     * @param string $idCol Column name for hotel ID
     * @param string $jsonCol Column name containing facilities JSON array
     */
    public static function setScanConfig(string $name, string $table, string $idCol, string $jsonCol): void
    {
        if (isset(self::$providers[$name])) {
            self::$providers[$name]['scan_config'] = [
                'table' => $table,
                'id_col' => $idCol,
                'json_col' => $jsonCol,
            ];
        }
    }

    /**
     * Get facility scan configuration for a provider.
     *
     * @return array{table: string, id_col: string, json_col: string}|null
     */
    public static function getScanConfig(string $name): ?array
    {
        return self::$providers[$name]['scan_config'] ?? null;
    }

    /**
     * Get all providers that have scan configuration registered.
     *
     * @return array<string, array{table: string, id_col: string, json_col: string}>
     */
    public static function getAllScanConfigs(): array
    {
        $configs = [];
        foreach (self::$providers as $name => $provider) {
            if (!empty($provider['scan_config'])) {
                $configs[$name] = $provider['scan_config'];
            }
        }
        return $configs;
    }

    /**
     * Check if a provider is registered.
     */
    public static function has(string $name): bool
    {
        return isset(self::$providers[$name]);
    }

    /**
     * A provider's cron: the add-on id its runs are logged under, the
     * dispatcher that knows its job types, and the admin page that shows its
     * commands.
     *
     * The PROVIDER supplies this, from its own init.php, so Travel Core's
     * Tools page never hard-codes another add-on's jobs: each provider owns
     * its schedules and options, and a disabled provider never runs init.php,
     * so its row simply disappears. Kept apart from $providers so that array's
     * shape — repeated in four docblocks — stays as it is.
     *
     * Ignored unless register() ran first, like the other set* methods, and
     * unless $dispatcherClass really implements CronDispatcherInterface: the
     * Tools page calls its static getAvailableModes().
     *
     * @param string $addon CS-Cart add-on id ('sphinx_holidays'), which the short
     *                      registry name ('sphinx') does not carry
     * @param string $dispatcherClass class implementing CronDispatcherInterface
     * @param string $dashboard admin dispatch of the page listing its cron commands
     * @param string $anchor element id of the cron section on that page, '' for none
     */
    public static function setCron(string $name, string $addon, string $dispatcherClass, string $dashboard, string $anchor = ''): void
    {
        if (!isset(self::$providers[$name]) || !is_a($dispatcherClass, CronDispatcherInterface::class, true)) {
            return;
        }

        self::$cron[$name] = [
            'name' => $name,
            'label' => self::$providers[$name]['label'],
            'addon' => $addon,
            'dispatcher' => $dispatcherClass,
            'dashboard' => $dashboard,
            'anchor' => $anchor,
        ];
    }

    /**
     * Every registered provider that declared its cron, in registration order.
     *
     * @return array<string, array{name: string, label: string, addon: string, dispatcher: class-string<CronDispatcherInterface>, dashboard: string, anchor: string}>
     */
    public static function getCronProviders(): array
    {
        return array_intersect_key(self::$cron, self::$providers);
    }

    /**
     * Reset registry (for testing).
     */
    public static function reset(): void
    {
        self::$providers = [];
        self::$cron = [];
        self::$cartTerms = [];
        self::$orderCardFacts = [];
        self::$availability = [];
        self::$indicativePrices = [];
        self::$placeRegions = [];
        self::$circuits = [];
        self::$packageModes = [];
        self::$circuitFeatureAppliers = [];
    }
}
