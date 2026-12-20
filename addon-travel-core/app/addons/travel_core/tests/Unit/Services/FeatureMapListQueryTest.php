<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\Tests\Unit\Services;

use PHPUnit\Framework\TestCase;
use Tygh\Addons\TravelCore\Services\FeatureMapListQuery;

/**
 * One feature's list on Feature Mappings: its filters and page from the
 * request, the condition the list and "Select all N values" share, and the
 * address the actions come back to.
 */
final class FeatureMapListQueryTest extends TestCase
{
    public function testTheRequestIsSanitised(): void
    {
        $query = FeatureMapListQuery::fromRequest([
            'feature_type' => 'board;DROP',
            'q' => '  half board ',
            'status' => 'X',
            'mapping_source' => 'auto',
            'provider' => '!Novoton',
            'page' => '0',
            'items_per_page' => '-5',
        ]);

        self::assertSame('board', $query->featureType);
        self::assertSame('half board', $query->q);
        self::assertSame('', $query->status, 'only A or D');
        self::assertSame('auto', $query->mappingSource);
        self::assertSame('!novoton', $query->provider);
        self::assertSame(1, $query->page);
        self::assertSame(0, $query->itemsPerPage);

        self::assertSame('', FeatureMapListQuery::fromRequest(['mapping_source' => 'admin'])->mappingSource);
        self::assertSame('', FeatureMapListQuery::fromRequest(['provider' => '!'])->provider);
    }

    public function testTheConditionIsTheLists(): void
    {
        $condition = (new FeatureMapListQuery('board', '50%', 'A', 'seed', '!novoton'))->condition();

        self::assertStringContainsString("m.feature_type = 'board'", $condition);
        self::assertStringContainsString("m.status = 'A'", $condition);
        self::assertStringContainsString("m.mapping_source = 'seed'", $condition);
        self::assertStringContainsString("m.display_name_en LIKE '%50\\%%'", $condition, 'a % in the search is a %');
        self::assertStringContainsString("sa.api_value LIKE '%50\\%%'", $condition, 'and searches the provider values');
        self::assertStringContainsString("NOT EXISTS (SELECT 1 FROM ?:travel_api_alias pa WHERE pa.map_id = m.map_id AND pa.api_source = 'novoton')", $condition);

        self::assertSame(" AND m.feature_type = 'stars'", (new FeatureMapListQuery('stars'))->condition());
        self::assertStringContainsString(' AND EXISTS (', (new FeatureMapListQuery('stars', provider: 'sphinx'))->condition());
    }

    public function testTheAddressKeepsTheFiltersAndThePage(): void
    {
        $query = new FeatureMapListQuery('room_type', 'twin', 'D', '', 'eurosite', 3, 50);

        self::assertTrue($query->hasFilters());
        self::assertSame(
            ['feature_type' => 'room_type', 'q' => 'twin', 'status' => 'D', 'provider' => 'eurosite', 'page' => 3, 'items_per_page' => 50],
            $query->params(),
        );
        self::assertSame(
            'travel_feature_mappings.manage?feature_type=room_type&q=twin&status=D&provider=eurosite&page=3&items_per_page=50',
            $query->url(),
        );
    }

    public function testTheFirstPageAndNoFiltersLeaveTheirParametersOut(): void
    {
        $query = new FeatureMapListQuery('stars', page: 1);

        self::assertFalse($query->hasFilters());
        self::assertSame(['feature_type' => 'stars'], $query->params());
        self::assertSame('travel_feature_mappings.manage?feature_type=stars', $query->url());
        self::assertSame('travel_feature_mappings.manage', (new FeatureMapListQuery(''))->url(), 'the dashboard');
    }
}
