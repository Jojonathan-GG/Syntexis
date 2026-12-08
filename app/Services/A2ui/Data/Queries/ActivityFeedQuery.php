<?php

namespace App\Services\A2ui\Data\Queries;

use App\Models\AuditLog;
use App\Services\A2ui\Data\Query;

/**
 * The five most recent audit entries, with the acting user's name.
 */
final class ActivityFeedQuery implements Query
{
    public function name(): string
    {
        return 'activity_feed';
    }

    public function execute(int $organizationId, ?int $datasetId, array $params): array
    {
        $logs = AuditLog::withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->with('user:id,name')
            ->latest('created_at')
            ->limit(5)
            ->get();

        return ['activity' => $logs->map(fn (AuditLog $log): array => [
            'id' => $log->id,
            'description' => $log->description,
            'user' => $log->user?->name,
            'created_at' => $log->created_at?->toIso8601String(),
        ])->all()];
    }
}
