<?php

namespace App\Services\A2ui\Data\Queries;

use App\Models\Alert;
use App\Services\A2ui\Data\Query;

/**
 * The five most recent alerts for the organization.
 */
final class AlertsFeedQuery implements Query
{
    public function name(): string
    {
        return 'alerts_feed';
    }

    public function execute(int $organizationId, ?int $datasetId, array $params): array
    {
        $alerts = Alert::withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->latest()
            ->limit(5)
            ->get(['id', 'title', 'severity', 'source', 'status', 'created_at'])
            ->toArray();

        return ['alerts' => $alerts];
    }
}
