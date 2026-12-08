<?php

namespace App\Services\A2ui\Data\Queries;

use App\Models\PipelineRun;
use App\Services\A2ui\Data\Query;
use Carbon\Carbon;

/**
 * Pipeline runs per day over the last fourteen days, including empty days.
 */
final class RunVolumeQuery implements Query
{
    public function name(): string
    {
        return 'run_volume';
    }

    public function execute(int $organizationId, ?int $datasetId, array $params): array
    {
        $runs = PipelineRun::withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->whereNotNull('started_at')
            ->where('started_at', '>=', now()->subDays(13))
            ->get(['started_at']);

        $points = collect(range(0, 13))
            ->map(fn (int $offset): Carbon => now()->subDays(13 - $offset)->startOfDay())
            ->map(fn (Carbon $day): array => [
                'label' => $day->format('M d'),
                'value' => $runs->filter(fn (PipelineRun $run): bool => $run->started_at?->toDateString() === $day->toDateString())->count(),
            ])->all();

        return ['points' => $points];
    }
}
