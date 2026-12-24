<?php

declare(strict_types=1);

namespace Tygh\Addons\TravelCore\ViewModels;

use Tygh\Addons\TravelCore\Helpers\TypeCoerce;
use Tygh\Addons\TravelCore\Services\AliasCoverage;
use Tygh\Addons\TravelCore\Services\FeatureMappingChecks;
use Tygh\Addons\TravelCore\Services\FeatureUses;
use Tygh\Addons\TravelCore\Services\FeatureValueWriter;

/**
 * What one Feature Mappings tab shows of its checks (FeatureMappingChecks):
 * each row's feature list with what the features are already used for, the
 * lines of "Needs attention", what "Apply" writes and skips, and the number
 * on each tab.
 *
 * @phpstan-import-type FeatureUse from FeatureUses
 * @phpstan-import-type FeatureProblem from FeatureMappingChecks
 * @phpstan-type UsedOption array{text: string, count: int, blocked: bool}
 * @phpstan-type FeatureChoice array{feature_id: int, name: string, style: string, need: string, styles: string, facility: bool, uses: array<int, UsedOption>, values: string, gone: bool, also: string, misfit: bool, unlinked: string}
 * @phpstan-type ApplyCheck array{count: int, lines: list<string>}
 */
final readonly class FeatureTabView
{
    /** Up to this many details with no feature are named in the Apply check; more are counted. */
    private const int NAMED = 3;

    public function __construct(private FeatureMappingChecks $checks, private string $tab)
    {
    }

    /**
     * The number on each tab: its details with something to look at. A hotel
     * detail counts too when a provider sends no value for it
     * (AliasCoverage), as "Needs attention" lists it.
     *
     * @param array<string, array<string, int>> $aliasCounts FeatureMapRepositoryInterface::getAliasCountsBySource()
     *
     * @return array<string, int> tab => details
     */
    public static function counts(FeatureMappingChecks $checks, array $aliasCounts): array
    {
        $gaps = array_fill_keys(array_column(AliasCoverage::gaps($aliasCounts), 'feature_type'), true);

        return [
            FeatureUses::HOTELS => count($checks->tabProblems(FeatureUses::HOTELS) + $gaps),
            FeatureUses::CIRCUITS => count($checks->tabProblems(FeatureUses::CIRCUITS)),
            FeatureUses::PACKAGES => count($checks->tabProblems(FeatureUses::PACKAGES)),
        ];
    }

    /**
     * One row's list (components/feature_select.tpl): the saved feature with
     * what is wrong with it, the style the detail needs, and what another
     * tab uses each feature for, so it can't be chosen here ('blocked').
     * What this tab uses is left to the page's script, which follows the
     * rows as they change: the feature a row holds, and the ones its values
     * have ('values', hotels only), which stay theirs whatever it holds.
     *
     * @return FeatureChoice
     */
    public function choice(string $field): array
    {
        $uses = [];
        foreach (array_keys($this->checks->uses->all()) as $featureId) {
            $uses[$featureId] = array_values(array_filter(
                $this->checks->uses->clashes($this->tab, $field, $featureId),
                fn (array $use): bool => $use['tab'] !== $this->tab,
            ));
        }
        $values = $this->tab === FeatureUses::HOTELS ? $this->checks->uses->valuesOf($field) : [];

        return $this->list($field, $this->checks->chosen($this->tab)[$field] ?? 0, $this->checks->problems($this->tab, $field), $uses, $values);
    }

    /**
     * The list on a hotel value's Edit page: the value's own feature. The
     * other details' rows are not on that page, so each is named here.
     *
     * @return FeatureChoice
     */
    public static function valueChoice(FeatureMappingChecks $checks, string $type, int $featureId): array
    {
        $uses = [];
        foreach (array_keys($checks->uses->all()) as $usedId) {
            $uses[$usedId] = $checks->uses->clashes(FeatureUses::HOTELS, $type, $usedId);
        }

        return (new self($checks, FeatureUses::HOTELS))->list($type, $featureId, $checks->featureProblems(FeatureUses::HOTELS, $type, $featureId), $uses);
    }

    /**
     * The lines of "Needs attention": the details with no feature first,
     * then each detail whose feature needs a look, with why.
     *
     * @return list<string>
     */
    public function attention(): array
    {
        $unset = [];
        $lines = [];
        foreach ($this->checks->tabProblems($this->tab) as $field => $problems) {
            $name = FeatureMappingText::detail($this->tab, $field);
            if ($problems[0]['kind'] === FeatureMappingChecks::NO_FEATURE) {
                $unset[$field] = $name;
                continue;
            }
            $texts = [];
            foreach ($problems as $problem) {
                $texts[] = FeatureMappingText::problem($problem, $this->tab, $field, $this->checks->chosen($this->tab)[$field] ?? 0);
            }
            $lines[] = $name . ': ' . implode(' ', $texts);
        }

        return [...$this->unsetLines($unset), ...$lines];
    }

    /**
     * What "Apply" writes from the saved mapping, which details it writes
     * to one feature, and what it skips and why (circuits and packages).
     * What a single product has no data for is known only once it runs.
     *
     * @return ApplyCheck
     */
    public function apply(): array
    {
        $chosen = $this->checks->chosen($this->tab);
        $written = [];
        $skipped = [];
        $notes = [];
        foreach ($chosen as $field => $featureId) {
            $reason = $this->checks->skipped($this->tab, $field);
            if ($reason === '') {
                $written[$featureId][] = FeatureMappingText::detail($this->tab, $field);
                $notes[] = $this->partlyLinked($field);
            } else {
                $skipped[$reason][] = FeatureMappingText::detail($this->tab, $field);
            }
        }

        $count = count(array_merge(...array_values($written)));
        $lines = [$written === []
            ? self::text('travel_core.fga_writes_none')
            : self::text('travel_core.fga_writes', [
                '[count]' => $count,
                '[total]' => count($chosen),
                '[features]' => implode(', ', array_map(
                    fn (int $featureId): string => trim(($this->checks->features[$featureId]['name'] ?? '') . ' #' . $featureId),
                    array_keys($written),
                )),
            ])];
        foreach ($written as $featureId => $details) {
            // The one written last replaces the others, or clears the feature.
            if (count($details) > 1) {
                $lines[] = self::text('travel_core.fga_same_feature', ['[details]' => implode(', ', $details), '[id]' => $featureId]);
            }
        }
        $noFeature = $skipped[FeatureMappingChecks::NO_FEATURE] ?? [];
        unset($skipped[FeatureMappingChecks::NO_FEATURE]);
        foreach ($skipped as $reason => $details) {
            $lines[] = self::text('travel_core.fga_skips_' . $reason, ['[details]' => implode(', ', $details)]);
        }
        $unset = count($noFeature);
        if ($unset === count($chosen)) {
            $lines[] = self::text('travel_core.fga_skips_all', ['[count]' => $unset]);
        } elseif ($unset > self::NAMED) {
            $lines[] = self::text('travel_core.fga_skips_rest', ['[count]' => $unset]);
        } elseif ($unset > 0) {
            $lines[] = self::text('travel_core.fga_skips_no_feature', ['[details]' => implode(', ', $noFeature)]);
        }

        return ['count' => $count, 'lines' => [...$lines, ...array_values(array_filter($notes, static fn (string $note): bool => $note !== ''))]];
    }

    /**
     * @param list<FeatureProblem> $problems
     * @param array<int, list<FeatureUse>> $uses feature_id => who else it is used for, as the list shows it
     * @param array<int, FeatureUse> $values feature_id => the detail's own values that have it
     *
     * @return FeatureChoice
     */
    private function list(string $field, int $featureId, array $problems, array $uses, array $values = []): array
    {
        $texts = [];
        foreach ($problems as $problem) {
            $texts[$problem['kind']] = FeatureMappingText::problem($problem, $this->tab, $field, $featureId);
        }
        $options = [];
        foreach ($uses as $usedId => $others) {
            if ($others !== []) {
                $options[$usedId] = [
                    'text' => FeatureMappingText::uses($others, $this->tab),
                    'count' => count($others),
                    'blocked' => array_filter($others, fn (array $use): bool => $use['tab'] !== $this->tab) !== [],
                ];
            }
        }
        $need = FeatureMappingChecks::need($this->tab, $field);

        return [
            'feature_id' => $featureId,
            'name' => FeatureMappingText::detail($this->tab, $field),
            'style' => $this->checks->features[$featureId]['style'] ?? '',
            'need' => $need,
            'styles' => implode(' ', FeatureValueWriter::STYLES[$need]),
            'facility' => FeatureUses::isFacility($this->tab, $field),
            'uses' => $options,
            'values' => $values === [] ? '' : (string) json_encode(
                array_map(fn (array $use): string => FeatureMappingText::uses([$use], $this->tab), $values),
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_FORCE_OBJECT,
            ),
            'gone' => isset($texts[FeatureMappingChecks::GONE]),
            'also' => $texts[FeatureMappingChecks::SHARED] ?? '',
            'misfit' => isset($texts[FeatureMappingChecks::STYLE]),
            'unlinked' => $texts[FeatureMappingChecks::NOT_LINKED] ?? '',
        ];
    }

    /**
     * @param array<string, string> $unset detail => its name
     *
     * @return list<string>
     */
    private function unsetLines(array $unset): array
    {
        if ($unset === []) {
            return [];
        }
        if ($this->tab === FeatureUses::HOTELS) {
            $lines = [];
            foreach ($unset as $field => $name) {
                // Values may keep a feature of their own while their detail has none.
                $own = $this->checks->uses->ownValues($field);
                $lines[] = $own > 0
                    ? self::text('travel_core.fgu_attention_own_values', ['[detail]' => $name, '[count]' => $own])
                    : self::text('travel_core.fmd_attention_no_feature', ['[detail]' => $name]);
            }

            return $lines;
        }
        $total = count($this->checks->chosen($this->tab));

        return [count($unset) === $total
            ? self::text('travel_core.fgu_attention_none_' . $this->tab, ['[count]' => $total])
            : self::text('travel_core.fgu_attention_unset', ['[details]' => implode(', ', $unset)])];
    }

    /** What is left out of a transport or a month row whose values are only partly linked; '' when nothing is. */
    private function partlyLinked(string $field): string
    {
        $links = $this->checks->links($this->tab, $field);
        $all = ($this->tab === FeatureUses::PACKAGES ? $this->checks->packages : $this->checks->circuits)['values'][$field] ?? [];
        if ($links === null || count($links) === count($all)) {
            return '';
        }
        $detail = FeatureMappingText::detail($this->tab, $field);
        if ($field === 'month') {
            return self::text('travel_core.fga_months', ['[detail]' => $detail, '[count]' => count($links)]);
        }

        return self::text('travel_core.fga_partly', [
            '[detail]' => $detail,
            '[linked]' => implode(', ', array_keys($links)),
            '[unlinked]' => implode(', ', array_keys(array_diff_key($all, $links))),
        ]);
    }

    /** @param array<string, int|string> $params */
    private static function text(string $label, array $params = []): string
    {
        return TypeCoerce::toString(__($label, $params));
    }
}
