<?php

namespace App\Services\A2ui\Agent\Actions;

use App\Models\Alert;
use App\Models\Dashboard;
use App\Models\DashboardSnapshot;
use App\Models\User;
use App\Services\A2ui\Agent\Action;
use App\Services\A2ui\Data\QueryRegistry;
use App\Services\A2ui\Data\QuerySpec;
use App\Services\AuditService;

/**
 * Acknowledges one alert and returns the data-model patch that reflects it.
 *
 * This is the first action in the product that changes something rather than
 * describing it, so it is the smallest honest end-to-end proof of the channel.
 */
final class AcknowledgeAlert implements Action
{
    public function name(): string
    {
        return 'acknowledge_alert';
    }

    public function handle(array $arguments, User $user): array
    {
        $target = (string) ($arguments['target'] ?? '');

        abort_unless(ctype_digit($target), 422, 'The target alert is invalid.');

        $alert = Alert::withoutGlobalScopes()->find((int) $target);

        abort_if($alert === null, 404);
        abort_unless((int) $alert->organization_id === (int) $user->organization_id, 403);

        $alert->forceFill([
            'status' => 'acknowledged',
            'acknowledged_at' => now(),
        ])->save();

        AuditService::record('updated', $alert, "Acknowledged alert {$alert->title}.");

        return $this->response((int) $user->organization_id, $alert);
    }

    /**
     * Recompute the bound lists and describe the change as JSON Pointer patches
     * rooted at the surface data model.
     *
     * @return array{ok: bool, patch: array<string, string|null>, invalidated_queries: array<int, string>}
     */
    private function response(int $organizationId, Alert $alert): array
    {
        $spec = new QuerySpec('alerts_feed', null, []);
        $result = (new QueryRegistry($organizationId))->run($spec);
        $payload = $result?->payload ?? ['alerts' => []];
        $patch = [];

        $dashboards = Dashboard::withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->get();

        foreach ($dashboards as $dashboard) {
            $layout = is_array($dashboard->layout) ? $dashboard->layout : [];
            $tree = is_array($layout['tree'] ?? null) ? $layout['tree'] : null;

            if ($tree === null) {
                continue;
            }

            DashboardSnapshot::updateOrCreate(
                ['dashboard_id' => $dashboard->id, 'key' => $spec->key()],
                [
                    'organization_id' => $organizationId,
                    'dataset_id' => null,
                    'data' => $payload,
                    'computed_at' => now(),
                ],
            );

            foreach ($this->listsBoundToAlerts($tree) as $nodeId) {
                foreach ($payload['alerts'] ?? [] as $index => $row) {
                    if ((int) ($row['id'] ?? 0) !== (int) $alert->id) {
                        continue;
                    }

                    $patch[sprintf('/%s/alerts/%d/status', $nodeId, $index)] = $alert->status;
                    $patch[sprintf('/%s/alerts/%d/acknowledged_at', $nodeId, $index)] = $alert->acknowledged_at?->toIso8601String();
                }
            }
        }

        return [
            'ok' => true,
            'patch' => $patch,
            'invalidated_queries' => [$spec->key()],
        ];
    }

    /**
     * @param  array<string, mixed>  $tree
     * @return array<int, string>
     */
    private function listsBoundToAlerts(array $tree): array
    {
        $nodeIds = [];
        $binding = is_array($tree['binding'] ?? null) ? $tree['binding'] : [];

        if (($binding['name'] ?? null) === 'alerts_feed') {
            $nodeIds[] = (string) $tree['id'];
        }

        foreach ($tree['children'] ?? [] as $child) {
            if (is_array($child)) {
                $nodeIds = [...$nodeIds, ...$this->listsBoundToAlerts($child)];
            }
        }

        return $nodeIds;
    }
}
