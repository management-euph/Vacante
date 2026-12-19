<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Services;

use Tygh\Addons\TravelCore\Helpers\RequestCoerce;
use Tygh\Addons\TravelCore\ViewModels\FeatureMappingsView;

/**
 * Feature Mappings › one feature's list: what it shows (the feature, its
 * filters, the page) as the request gives it, the SQL condition the list and
 * its bulk actions share, and the list's address to come back to.
 *
 * "Select all N values" acts on every value the filters match, on every
 * page: the bulk action rebuilds this same condition from the same
 * parameters, which the list's form posts back.
 */
final readonly class FeatureMapListQuery
{
    /** @var list<string> */
    public const array STATUSES = ['A', 'D'];

    /** @var list<string> who created a value (travel_feature_map.mapping_source) */
    public const array SOURCES = ['seed', 'auto', 'manual'];

    public function __construct(
        public string $featureType,
        public string $q = '',
        public string $status = '',
        public string $mappingSource = '',
        public string $provider = '',
        public int $page = 1,
        public int $itemsPerPage = 0,
    ) {
    }

    /**
     * @param array<mixed, mixed> $request
     */
    public static function fromRequest(array $request): self
    {
        $status = RequestCoerce::string($request, 'status');
        $source = RequestCoerce::string($request, 'mapping_source');
        $provider = FeatureMappingsView::parseProviderFilter(RequestCoerce::string($request, 'provider'));

        return new self(
            (string) preg_replace('/[^a-z_]/', '', RequestCoerce::string($request, 'feature_type')),
            trim(RequestCoerce::string($request, 'q')),
            in_array($status, self::STATUSES, true) ? $status : '',
            in_array($source, self::SOURCES, true) ? $source : '',
            $provider === null ? '' : ($provider['negate'] ? '!' : '') . $provider['provider'],
            max(1, RequestCoerce::int($request, 'page', 1)),
            max(0, RequestCoerce::int($request, 'items_per_page')),
        );
    }

    /** The WHERE fragment (after "WHERE 1") over travel_feature_map m. */
    public function condition(): string
    {
        $condition = db_quote(' AND m.feature_type = ?s', $this->featureType);

        if ($this->status !== '') {
            $condition .= db_quote(' AND m.status = ?s', $this->status);
        }

        if ($this->mappingSource !== '') {
            $condition .= db_quote(' AND m.mapping_source = ?s', $this->mappingSource);
        }

        if ($this->q !== '') {
            $like = '%' . addcslashes($this->q, '%_\\') . '%';
            $condition .= db_quote(
                ' AND (m.canonical_code LIKE ?l OR m.display_name_en LIKE ?l OR m.display_name_ro LIKE ?l'
                . ' OR EXISTS (SELECT 1 FROM ?:travel_api_alias sa WHERE sa.map_id = m.map_id AND sa.api_value LIKE ?l))',
                $like,
                $like,
                $like,
                $like,
            );
        }

        // "novoton" = has a Novoton alias, "!novoton" = has none
        $provider = FeatureMappingsView::parseProviderFilter($this->provider);
        if ($provider !== null) {
            $condition .= db_quote(
                ' AND ' . ($provider['negate'] ? 'NOT ' : '') . 'EXISTS (SELECT 1 FROM ?:travel_api_alias pa WHERE pa.map_id = m.map_id AND pa.api_source = ?s)',
                $provider['provider'],
            );
        }

        return $condition;
    }

    public function hasFilters(): bool
    {
        return $this->q !== '' || $this->status !== '' || $this->mappingSource !== '' || $this->provider !== '';
    }

    /**
     * The list's parameters, the empty ones left out: the bulk form posts
     * them back, and the redirects come back to the same list.
     *
     * @return array<string, string|int>
     */
    public function params(): array
    {
        return array_filter(
            [
                'feature_type' => $this->featureType,
                'q' => $this->q,
                'status' => $this->status,
                'mapping_source' => $this->mappingSource,
                'provider' => $this->provider,
                'page' => $this->page > 1 ? $this->page : 0,
                'items_per_page' => $this->itemsPerPage,
            ],
            static fn (string|int $value): bool => $value !== '' && $value !== 0,
        );
    }

    /** The list's address, for a redirect (CONTROLLER_STATUS_REDIRECT); the dashboard with no feature. */
    public function url(): string
    {
        $params = $this->params();

        return 'travel_feature_mappings.manage' . ($params === [] ? '' : '?' . http_build_query($params));
    }
}
