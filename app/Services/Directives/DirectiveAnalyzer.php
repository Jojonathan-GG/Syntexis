<?php

namespace App\Services\Directives;

use App\Models\Dataset;
use App\Services\A2ui\Data\Numbers;
use App\Services\A2ui\Data\RecordAggregator;

/**
 * Turns one dataset's sampled rows into evidence-backed directives.
 *
 * Every check reads the same shared sample, so the numbers a user sees on a
 * directive are the numbers the segment statistics produced. Nothing here
 * guesses: a check that cannot compute its measure stays silent.
 */
final class DirectiveAnalyzer
{
    use RecordAggregator;

    /**
     * @return array<int, array<string, mixed>>
     */
    public function analyze(Dataset $dataset): array
    {
        $roles = (new ColumnRoles)->detect($dataset);

        if ($roles['revenue'] === null || $roles['dimensions'] === []) {
            return [];
        }

        $rows = $this->recordsFor((int) $dataset->id);

        if ($rows->count() < (int) config('directives.min_dataset_rows', 50)) {
            return [];
        }

        $stats = SegmentStats::for($roles, $rows);
        $directives = [];

        foreach ($roles['dimensions'] as $dimension) {
            $directives = [
                ...$directives,
                ...$this->marginGap($dataset, $stats, $dimension),
                ...$this->discountGap($dataset, $roles, $stats, $dimension),
                ...$this->highMarginLowVolume($dataset, $roles, $stats, $dimension),
                ...$this->revenueConcentration($dataset, $stats, $dimension),
            ];
        }

        return $directives;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function marginGap(Dataset $dataset, SegmentStats $stats, string $dimension): array
    {
        $total = $stats->total();
        $minSample = (int) config('directives.min_sample', 30);
        $threshold = (float) config('directives.margin_gap_points', 4.0);

        if ($total['margin'] === null) {
            return [];
        }

        $directives = [];

        foreach ($stats->segments($dimension) as $value => $segment) {
            if ($segment['rows'] < $minSample || $segment['margin'] === null) {
                continue;
            }

            $points = ($total['margin'] - $segment['margin']) * 100;

            if ($points < $threshold) {
                continue;
            }

            $directives[] = $this->candidate($dataset, [
                'check' => 'margin_gap',
                'action' => 'pricing',
                'priority' => $this->priority($points, $threshold),
                'segment' => ['field' => $dimension, 'value' => (string) $value],
                'title' => 'Review pricing in '.$value,
                'summary' => sprintf(
                    '%s nets %s against %s across the dataset, on %s records.',
                    $value,
                    DirectiveNumber::percent($segment['margin']),
                    DirectiveNumber::percent($total['margin']),
                    DirectiveNumber::count($segment['rows']),
                ),
                'evidence' => [
                    'dimension' => $dimension,
                    'segment' => (string) $value,
                    'margin' => $segment['margin'],
                    'dataset_margin' => $total['margin'],
                    'margin_gap_points' => round($points, 2),
                    'rows' => $segment['rows'],
                    'revenue' => $segment['revenue'],
                ],
                'sample_size' => $segment['rows'],
            ]);
        }

        return $directives;
    }

    /**
     * @param  array<string, mixed>  $roles
     * @return array<int, array<string, mixed>>
     */
    private function discountGap(Dataset $dataset, array $roles, SegmentStats $stats, string $dimension): array
    {
        $discount = $roles['discount'];

        if (! is_string($discount) || $roles['profit'] === null || $stats->total()['margin'] === null) {
            return [];
        }

        $threshold = (float) config('directives.discount_high_threshold', 0.15);
        $gapThreshold = (float) config('directives.discount_margin_gap_points', 3.0);
        $minSample = (int) config('directives.min_sample', 30);

        $isHigh = fn (array $row): bool => ($this->number($row[$discount] ?? null) ?? 0.0) >= $threshold;
        $high = $stats->rows()->filter($isHigh);
        $low = $stats->rows()->reject($isHigh);

        if ($high->count() < $minSample || $low->isEmpty()) {
            return [];
        }

        $highStats = SegmentStats::for($roles, $high);
        $lowSegments = SegmentStats::for($roles, $low)->segments($dimension);
        $directives = [];

        foreach ($highStats->segments($dimension) as $value => $segment) {
            $lowSegment = $lowSegments[(string) $value] ?? null;

            if ($lowSegment === null || $segment['margin'] === null || $lowSegment['margin'] === null) {
                continue;
            }

            $points = ($lowSegment['margin'] - $segment['margin']) * 100;

            if ($points < $gapThreshold) {
                continue;
            }

            $directives[] = $this->candidate($dataset, [
                'check' => 'discount_not_paying',
                'action' => 'discount',
                'priority' => $this->priority($points, $gapThreshold),
                'segment' => ['field' => $dimension, 'value' => (string) $value],
                'title' => 'Discounts in '.$value.' are not paying for themselves',
                'summary' => sprintf(
                    'Discounted %s records in %s keep %s margin against %s undiscounted, a %s gap.',
                    DirectiveNumber::count($segment['rows']),
                    $value,
                    DirectiveNumber::percent($segment['margin']),
                    DirectiveNumber::percent($lowSegment['margin']),
                    DirectiveNumber::points($points / 100),
                ),
                'evidence' => [
                    'dimension' => $dimension,
                    'segment' => (string) $value,
                    'high_discount_margin' => $segment['margin'],
                    'low_discount_margin' => $lowSegment['margin'],
                    'margin_gap_points' => round($points, 2),
                    'high_discount_rows' => $segment['rows'],
                    'low_discount_rows' => $lowSegment['rows'],
                    'discount_threshold' => $threshold,
                ],
                'sample_size' => $segment['rows'],
            ]);
        }

        return $directives;
    }

    /**
     * @param  array<string, mixed>  $roles
     * @return array<int, array<string, mixed>>
     */
    private function highMarginLowVolume(Dataset $dataset, array $roles, SegmentStats $stats, string $dimension): array
    {
        $total = $stats->total();

        if ($roles['profit'] === null || $roles['quantity'] === null || $total['margin'] === null) {
            return [];
        }

        $premiumThreshold = (float) config('directives.margin_premium_points', 3.0);
        $lowShare = (float) config('directives.low_volume_share', 0.10);
        $minSample = (int) config('directives.min_sample', 30);
        $directives = [];

        foreach ($stats->segments($dimension) as $value => $segment) {
            if ($segment['rows'] < $minSample || $segment['margin'] === null) {
                continue;
            }

            $premium = ($segment['margin'] - $total['margin']) * 100;

            if ($premium < $premiumThreshold || $segment['unit_share'] > $lowShare) {
                continue;
            }

            $directives[] = $this->candidate($dataset, [
                'check' => 'high_margin_low_volume',
                'action' => 'marketing',
                'priority' => $this->priority($premium, $premiumThreshold),
                'segment' => ['field' => $dimension, 'value' => (string) $value],
                'title' => 'Push '.$value.' harder',
                'summary' => sprintf(
                    '%s earns %s margin against %s across the dataset but carries only %s of units.',
                    $value,
                    DirectiveNumber::percent($segment['margin']),
                    DirectiveNumber::percent($total['margin']),
                    DirectiveNumber::percent($segment['unit_share']),
                ),
                'evidence' => [
                    'dimension' => $dimension,
                    'segment' => (string) $value,
                    'margin' => $segment['margin'],
                    'dataset_margin' => $total['margin'],
                    'margin_premium_points' => round($premium, 2),
                    'volume_share' => $segment['unit_share'],
                    'units' => $segment['units'],
                    'rows' => $segment['rows'],
                ],
                'sample_size' => $segment['rows'],
            ]);
        }

        return $directives;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function revenueConcentration(Dataset $dataset, SegmentStats $stats, string $dimension): array
    {
        $segments = $stats->segments($dimension);

        if (count($segments) < 2) {
            return [];
        }

        $threshold = (float) config('directives.concentration_share', 0.55);
        $directives = [];

        foreach ($segments as $value => $segment) {
            if ($segment['revenue_share'] < $threshold) {
                continue;
            }

            $directives[] = $this->candidate($dataset, [
                'check' => 'revenue_concentration',
                'action' => 'risk',
                'priority' => $segment['revenue_share'] >= $threshold * 1.25 ? 'high' : 'medium',
                'segment' => ['field' => $dimension, 'value' => (string) $value],
                'title' => 'Revenue leans on '.$value,
                'summary' => sprintf(
                    '%s carries %s of dataset revenue (%s), so a dip there is a revenue dip everywhere.',
                    $value,
                    DirectiveNumber::percent($segment['revenue_share']),
                    DirectiveNumber::count($segment['rows']).' records',
                ),
                'evidence' => [
                    'dimension' => $dimension,
                    'segment' => (string) $value,
                    'revenue_share' => $segment['revenue_share'],
                    'revenue' => $segment['revenue'],
                    'dataset_revenue' => $stats->total()['revenue'],
                    'rows' => $segment['rows'],
                ],
                'sample_size' => $segment['rows'],
            ]);
        }

        return $directives;
    }

    /**
     * @param  array<string, mixed>  $candidate
     * @return array<string, mixed>
     */
    private function candidate(Dataset $dataset, array $candidate): array
    {
        $segment = $candidate['segment'] ?? null;

        return [
            'key' => sha1(implode('|', [
                (int) $dataset->id,
                $candidate['check'],
                is_array($segment) ? $segment['field'] : '',
                is_array($segment) ? $segment['value'] : '',
            ])),
            ...$candidate,
        ];
    }

    private function priority(float $effect, float $threshold): string
    {
        return $effect >= $threshold * 2 ? 'high' : 'medium';
    }

    private function number(mixed $value): int|float|null
    {
        return Numbers::toFloatOrNull($value);
    }
}
