<?php

namespace App\Services\Directives;

use App\Models\Dataset;
use App\Services\A2ui\Data\Numbers;
use App\Services\A2ui\Data\RecordAggregator;
use Illuminate\Support\Collection;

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
    public function analyze(Dataset $dataset, ?array $roles = null): array
    {
        $roles ??= (new ColumnRoles)->detect($dataset);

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
                ...$this->slowMovingStock($dataset, $roles, $stats, $dimension),
            ];
        }

        $directives = [
            ...$directives,
            ...$this->trendDrop($dataset, $roles, $stats),
            ...$this->statusMix($dataset, $roles, $stats),
        ];

        return $this->cap($directives);
    }

    /**
     * The newest window of dated rows, split into a previous and a recent half.
     *
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return array{0: array<int, array<string, mixed>>, 1: array<int, array<string, mixed>>}
     */
    private function windowSplit(Collection $rows, string $time, int $window): array
    {
        $dated = [];

        foreach ($rows as $row) {
            $timestamp = is_string($row[$time] ?? null) ? strtotime((string) $row[$time]) : false;

            if ($timestamp !== false) {
                $dated[] = ['timestamp' => $timestamp, 'row' => $row];
            }
        }

        usort($dated, fn (array $first, array $second): int => $first['timestamp'] <=> $second['timestamp']);
        $dated = array_slice($dated, -max(2, $window));
        $half = intdiv(count($dated), 2);

        return [
            array_column(array_slice($dated, 0, $half), 'row'),
            array_column(array_slice($dated, $half), 'row'),
        ];
    }

    /**
     * @param  array<string, mixed>  $roles
     * @return array<int, array<string, mixed>>
     */
    private function trendDrop(Dataset $dataset, array $roles, SegmentStats $stats): array
    {
        $time = $roles['time'];
        $measure = $roles['quantity'] ?? $roles['revenue'];

        if (! is_string($time) || ! is_string($measure)) {
            return [];
        }

        $threshold = (float) config('directives.trend_drop_ratio', 0.20);
        [$previous, $recent] = $this->windowSplit($stats->rows(), $time, (int) config('directives.trend_min_rows', 20) * 2);

        if ($previous === [] || $recent === []) {
            return [];
        }

        $previousTotal = $this->sumMeasure($previous, $measure);
        $recentTotal = $this->sumMeasure($recent, $measure);

        if ($previousTotal <= 0.0) {
            return [];
        }

        $drop = ($previousTotal - $recentTotal) / $previousTotal;

        if ($drop < $threshold) {
            return [];
        }

        $isUnits = $measure === $roles['quantity'];

        return [$this->candidate($dataset, [
            'check' => 'trend_drop',
            'action' => $isUnits ? 'inventory' : 'marketing',
            'priority' => $this->priority($drop, $threshold),
            'segment' => null,
            'title' => $isUnits ? 'Recent volume is falling' : 'Recent revenue is falling',
            'summary' => sprintf(
                'The newest records move %s %s against %s in the window before, a %s drop.',
                DirectiveNumber::count((int) round($recentTotal)),
                $isUnits ? 'units' : 'in revenue',
                DirectiveNumber::count((int) round($previousTotal)),
                DirectiveNumber::percent($drop),
            ),
            'evidence' => [
                'measure' => $measure,
                'recent_total' => $recentTotal,
                'previous_total' => $previousTotal,
                'drop_ratio' => $drop,
                'recent_rows' => count($recent),
                'previous_rows' => count($previous),
                'window_days' => (int) config('directives.window_days', 14),
            ],
            'sample_size' => count($recent) + count($previous),
        ])];
    }

    /**
     * @param  array<string, mixed>  $roles
     * @return array<int, array<string, mixed>>
     */
    private function slowMovingStock(Dataset $dataset, array $roles, SegmentStats $stats, string $dimension): array
    {
        $time = $roles['time'];
        $quantity = $roles['quantity'];
        $total = $stats->total();

        if (! is_string($time) || ! is_string($quantity) || $total['margin'] === null) {
            return [];
        }

        $threshold = (float) config('directives.trend_drop_ratio', 0.20);
        $minRows = max(1, intdiv((int) config('directives.min_sample', 30), 2));
        $directives = [];

        foreach ($stats->segments($dimension) as $value => $segment) {
            if ($segment['margin'] === null || $segment['margin'] >= $total['margin']) {
                continue;
            }

            $segmentRows = $stats->rows()->filter(
                fn (array $row): bool => trim((string) ($row[$dimension] ?? '')) === (string) $value,
            );

            [$previous, $recent] = $this->windowSplit($segmentRows, $time, PHP_INT_MAX);

            if (count($previous) < $minRows || count($recent) < $minRows) {
                continue;
            }

            $previousUnits = $this->sumMeasure($previous, $quantity);
            $recentUnits = $this->sumMeasure($recent, $quantity);

            if ($previousUnits <= 0.0) {
                continue;
            }

            $drop = ($previousUnits - $recentUnits) / $previousUnits;

            if ($drop < $threshold) {
                continue;
            }

            $directives[] = $this->candidate($dataset, [
                'check' => 'slow_moving_stock',
                'action' => 'inventory',
                'priority' => $this->priority($drop, $threshold),
                'segment' => ['field' => $dimension, 'value' => (string) $value],
                'title' => 'Reduce stock for '.$value,
                'summary' => sprintf(
                    '%s moved %s units recently against %s before, on a %s margin, so trim the next order.',
                    $value,
                    DirectiveNumber::count((int) round($recentUnits)),
                    DirectiveNumber::count((int) round($previousUnits)),
                    DirectiveNumber::percent($segment['margin']),
                ),
                'evidence' => [
                    'dimension' => $dimension,
                    'segment' => (string) $value,
                    'units_recent' => $recentUnits,
                    'units_previous' => $previousUnits,
                    'units_drop_ratio' => $drop,
                    'margin' => $segment['margin'],
                    'rows' => $segment['rows'],
                ],
                'sample_size' => count($recent) + count($previous),
            ]);
        }

        return $directives;
    }

    /**
     * @param  array<string, mixed>  $roles
     * @return array<int, array<string, mixed>>
     */
    private function statusMix(Dataset $dataset, array $roles, SegmentStats $stats): array
    {
        $status = $roles['status'];

        if (! is_string($status)) {
            return [];
        }

        $rows = $stats->rows();

        if ($rows->count() < (int) config('directives.min_sample', 30)) {
            return [];
        }

        $negative = array_map('strtolower', (array) config('directives.negative_statuses', []));
        $negativeRows = $rows->filter(
            fn (array $row): bool => in_array(strtolower(trim((string) ($row[$status] ?? ''))), $negative, true),
        )->count();
        $threshold = (float) config('directives.status_share', 0.15);
        $share = $negativeRows / max(1, $rows->count());

        if ($share < $threshold) {
            return [];
        }

        return [$this->candidate($dataset, [
            'check' => 'status_mix',
            'action' => 'risk',
            'priority' => $this->priority($share, $threshold),
            'segment' => null,
            'title' => 'Too many records end badly',
            'summary' => sprintf(
                '%s of %s records are %s, so check where those orders break down.',
                DirectiveNumber::percent($share),
                DirectiveNumber::count($rows->count()),
                implode('/', $negative),
            ),
            'evidence' => [
                'field' => $status,
                'negative_statuses' => $negative,
                'negative_share' => $share,
                'rows' => $rows->count(),
                'negative_rows' => $negativeRows,
            ],
            'sample_size' => $rows->count(),
        ])];
    }

    /**
     * Keep the strongest few, at most `max_per_check` from any one check.
     *
     * @param  array<int, array<string, mixed>>  $directives
     * @return array<int, array<string, mixed>>
     */
    private function cap(array $directives): array
    {
        $rank = ['high' => 3, 'medium' => 2, 'low' => 1];

        usort($directives, fn (array $first, array $second): int => [$rank[$second['priority']] ?? 0, $second['sample_size'], $first['check']]
            <=> [$rank[$first['priority']] ?? 0, $first['sample_size'], $second['check']]);

        $max = (int) config('directives.max_directives', 5);
        $perCheck = max(1, (int) config('directives.max_per_check', 2));
        $counts = [];
        $capped = [];

        foreach ($directives as $directive) {
            $used = $counts[$directive['check']] ?? 0;

            if ($used >= $perCheck) {
                continue;
            }

            $counts[$directive['check']] = $used + 1;
            $capped[] = $directive;

            if (count($capped) >= $max) {
                break;
            }
        }

        return $capped;
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function sumMeasure(array $rows, string $measure): float
    {
        $total = 0.0;

        foreach ($rows as $row) {
            $total += (float) ($this->number($row[$measure] ?? null) ?? 0.0);
        }

        return $total;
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

        if ($roles['profit'] === null || $roles['quantity'] === null || $total['margin'] === null || $total['units'] <= 0.0) {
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
