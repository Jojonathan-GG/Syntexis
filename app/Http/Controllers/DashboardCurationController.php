<?php

namespace App\Http\Controllers;

use App\Jobs\AiDashboardCurator;
use App\Models\Dashboard;
use App\Models\DashboardProposal;
use App\Models\Dataset;
use App\Services\A2ui\Catalog;
use App\Services\A2ui\NodeOperations;
use App\Services\A2ui\Translation\WidgetTranslator;
use App\Services\AuditService;
use App\Services\Dashboard\AiDashboardCuratorAiResolver;
use App\Services\Dashboard\PromptBuilder;
use App\Services\Dashboard\SnapshotBuilder;
use App\Services\Dashboard\WidgetTemplates;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class DashboardCurationController extends Controller
{
    public function confirm(): RedirectResponse
    {
        $dashboard = $this->centralDashboard();
        $dashboard->forceFill([
            'status' => 'confirmed',
            'version' => $dashboard->version + 1,
        ])->save();

        return back()->with('success', 'Dashboard confirmed.');
    }

    public function updateLayout(Request $request): RedirectResponse
    {
        $dashboard = $this->centralDashboard();
        $validated = $request->validate([
            'widgets' => ['required', 'array'],
        ]);
        $widgets = $validated['widgets'];
        $errors = [];

        foreach ($widgets as $index => $widget) {
            if (! is_array($widget)) {
                $errors["widgets.{$index}"] = 'Each widget must be an object.';

                continue;
            }

            foreach (WidgetTemplates::validateInstance($widget) as $message) {
                $errors["widgets.{$index}"] = $message;
            }

            if (($widget['dataset_id'] ?? null) !== null && ! Dataset::whereKey($widget['dataset_id'])->exists()) {
                $errors["widgets.{$index}.dataset_id"] = 'The selected dataset is invalid.';
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        foreach ($widgets as &$widget) {
            if (($widget['origin'] ?? null) === 'generated') {
                $widget['origin'] = 'user';
            }
        }
        unset($widget);

        $layout = is_array($dashboard->layout) ? $dashboard->layout : [];
        $dashboard->forceFill([
            'layout' => [
                ...$layout,
                'widgets' => array_values($widgets),
                'tree' => WidgetTranslator::toTreePreserving($layout['tree'] ?? null, array_values($widgets)),
                'catalog_version' => Catalog::VERSION,
            ],
            'version' => $dashboard->version + 1,
        ])->save();

        return back()->with('success', 'Dashboard updated.');
    }

    public function storeWidget(Request $request, SnapshotBuilder $snapshotBuilder): RedirectResponse
    {
        $dashboard = $this->centralDashboard();
        $validated = $request->validate([
            'template' => ['required', 'string'],
            'title' => ['required', 'string', 'min:1', 'max:120'],
            'dataset_id' => ['nullable', 'integer'],
            'params' => ['nullable', 'array'],
        ]);

        $widget = [
            'id' => 'w_'.Str::random(13),
            'template' => $validated['template'],
            'title' => $validated['title'],
            'dataset_id' => $validated['dataset_id'] ?? null,
            'params' => $validated['params'] ?? [],
            'origin' => 'user',
            'hidden' => false,
            'section' => 'overview',
        ];
        $errors = WidgetTemplates::validateInstance($widget);

        if ($errors !== []) {
            throw ValidationException::withMessages(['widget' => $errors]);
        }

        if ($widget['dataset_id'] !== null && ! Dataset::whereKey($widget['dataset_id'])->exists()) {
            throw ValidationException::withMessages(['dataset_id' => 'The selected dataset is invalid.']);
        }

        $layout = is_array($dashboard->layout) ? $dashboard->layout : [];
        $layout['widgets'] = [...($layout['widgets'] ?? []), $widget];
        $dashboard->forceFill([
            'layout' => $layout,
            'version' => $dashboard->version + 1,
        ])->save();
        $snapshotBuilder->buildWidget($dashboard, $widget);

        return back()->with('success', 'Widget added.');
    }

    /**
     * Apply one node operation to the dashboard tree, mirroring it into the
     * legacy widget list while that list still renders.
     */
    public function updateNode(Request $request): RedirectResponse
    {
        $dashboard = $this->centralDashboard();
        $validated = $request->validate([
            'op' => ['required', 'string', 'in:remove,hidden,move'],
            'node_id' => ['required', 'string'],
            'value' => ['nullable', 'boolean'],
            'index' => ['nullable', 'integer', 'min:0'],
        ]);

        $layout = is_array($dashboard->layout) ? $dashboard->layout : [];
        $tree = is_array($layout['tree'] ?? null) ? $layout['tree'] : null;

        abort_if($tree === null, 404);
        abort_if(NodeOperations::find($tree, $validated['node_id']) === null, 404);

        $tree = match ($validated['op']) {
            'remove' => NodeOperations::remove($tree, $validated['node_id']),
            'hidden' => NodeOperations::setHidden($tree, $validated['node_id'], (bool) ($validated['value'] ?? true)),
            'move' => NodeOperations::move($tree, $validated['node_id'], (int) ($validated['index'] ?? 0)),
        };

        $dashboard->forceFill([
            'layout' => [
                ...$layout,
                'tree' => $tree,
                'widgets' => $this->mirrorWidgets($layout['widgets'] ?? [], $validated),
            ],
            'version' => $dashboard->version + 1,
        ])->save();

        AuditService::record('updated', $dashboard, 'Edited the dashboard layout.');

        return back()->with('success', 'Dashboard updated.');
    }

    /**
     * Keep the legacy widget list in step while it is still the render path.
     *
     * @param  array<string, mixed>  $operation
     * @return array<int, array<string, mixed>>
     */
    private function mirrorWidgets(mixed $widgets, array $operation): array
    {
        $widgets = is_array($widgets) ? array_values($widgets) : [];
        $nodeId = $operation['node_id'];

        if ($operation['op'] === 'remove') {
            return array_values(array_filter($widgets, fn (array $widget): bool => ($widget['id'] ?? null) !== $nodeId));
        }

        foreach ($widgets as $index => $widget) {
            if (($widget['id'] ?? null) !== $nodeId) {
                continue;
            }

            if ($operation['op'] === 'hidden') {
                $widgets[$index]['hidden'] = (bool) ($operation['value'] ?? true);
            }

            if ($operation['op'] === 'move') {
                [$moved] = array_splice($widgets, $index, 1);
                array_splice($widgets, max(0, min((int) ($operation['index'] ?? 0), count($widgets))), 0, [$moved]);
            }

            break;
        }

        return $widgets;
    }

    public function destroyWidget(string $widgetId): RedirectResponse
    {
        $dashboard = $this->centralDashboard();
        $layout = is_array($dashboard->layout) ? $dashboard->layout : [];
        $widgets = $layout['widgets'] ?? [];
        $remainingWidgets = array_values(array_filter(
            $widgets,
            fn (array $widget): bool => ($widget['id'] ?? null) !== $widgetId,
        ));

        if (count($remainingWidgets) === count($widgets)) {
            abort(404);
        }

        $dashboard->forceFill([
            'layout' => [...$layout, 'widgets' => $remainingWidgets],
            'version' => $dashboard->version + 1,
        ])->save();

        return back()->with('success', 'Widget removed.');
    }

    public function acceptProposal(DashboardProposal $proposal, SnapshotBuilder $snapshotBuilder): RedirectResponse
    {
        $dashboard = $this->centralDashboard();

        abort_unless($proposal->dashboard_id === $dashboard->id, 404);
        abort_unless($proposal->status === 'pending', 404);

        $applied = $this->applyProposal($dashboard, $proposal);

        if (! $applied) {
            // The dashboard changed under the proposal (no matching widget);
            // dismiss it instead of failing.
            $proposal->forceFill(['status' => 'dismissed'])->save();

            return back()->with('success', 'Suggestion no longer applies and was dismissed.');
        }

        $proposal->forceFill(['status' => 'accepted'])->save();

        return back()->with('success', 'Suggested widget added to your dashboard.');
    }

    /**
     * Apply a proposal, preferring the node-operation shape and falling back to
     * the widget shape used before the A2UI catalog existed.
     */
    private function applyProposal(Dashboard $dashboard, DashboardProposal $proposal): bool
    {
        $payload = is_array($proposal->payload) ? $proposal->payload : [];

        if (isset($payload['op']) && is_string($payload['op'])) {
            return $this->applyNodeOperation($dashboard, $payload);
        }

        return match ($proposal->kind) {
            'widget', 'insight' => $this->appendWidget($dashboard, $payload),
            'retitle' => $this->retitleWidget($dashboard, $payload),
            'reorder' => $this->reorderWidget($dashboard, $payload),
            default => false,
        };
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function applyNodeOperation(Dashboard $dashboard, array $payload): bool
    {
        $layout = is_array($dashboard->layout) ? $dashboard->layout : [];
        $widgets = is_array($layout['widgets'] ?? null) ? array_values($layout['widgets']) : [];
        $tree = is_array($layout['tree'] ?? null)
            ? $layout['tree']
            : WidgetTranslator::toTree($widgets);

        $op = (string) $payload['op'];
        $nodeId = is_string($payload['node_id'] ?? null) ? $payload['node_id'] : null;

        if ($op === 'insert') {
            $node = $payload['node'] ?? null;
            $parentId = is_string($payload['parent_id'] ?? null) ? $payload['parent_id'] : 'root';

            if (! is_array($node)) {
                return false;
            }

            $node['meta']['origin'] = 'ai_accepted';
            $tree = $this->insertNode(
                $tree,
                $parentId,
                $node,
                is_int($payload['index'] ?? null) ? $payload['index'] : null,
            );
        } elseif ($nodeId === null || NodeOperations::find($tree, $nodeId) === null) {
            return false;
        } else {
            $tree = match ($op) {
                'remove' => NodeOperations::remove($tree, $nodeId),
                'move' => NodeOperations::move($tree, $nodeId, (int) ($payload['index'] ?? 0)),
                'retitle' => NodeOperations::retitle($tree, $nodeId, (string) ($payload['title'] ?? '')),
                default => null,
            };

            if ($tree === null) {
                return false;
            }
        }

        $dashboard->forceFill([
            'layout' => [
                ...$layout,
                'tree' => $tree,
                'catalog_version' => Catalog::VERSION,
            ],
            'version' => $dashboard->version + 1,
        ])->save();

        return true;
    }

    /**
     * @param  array<string, mixed>  $tree
     * @param  array<string, mixed>  $node
     * @return array<string, mixed>
     */
    private function insertNode(array $tree, string $parentId, array $node, ?int $index): array
    {
        if (($tree['id'] ?? null) === $parentId) {
            $children = array_values(is_array($tree['children'] ?? null) ? $tree['children'] : []);
            array_splice($children, $index === null ? count($children) : max(0, min($index, count($children))), 0, [$node]);
            $tree['children'] = $children;

            return $tree;
        }

        foreach ($tree['children'] ?? [] as $offset => $child) {
            if (is_array($child)) {
                $tree['children'][$offset] = $this->insertNode($child, $parentId, $node, $index);
            }
        }

        return $tree;
    }

    /**
     * @param  array<string, mixed>  $widget
     */
    private function appendWidget(Dashboard $dashboard, array $widget): bool
    {
        $widget['origin'] = 'ai_accepted';
        $layout = is_array($dashboard->layout) ? $dashboard->layout : [];
        $layout['widgets'] = [...($layout['widgets'] ?? []), $widget];
        $dashboard->forceFill([
            'layout' => $layout,
            'version' => $dashboard->version + 1,
        ])->save();
        app(SnapshotBuilder::class)->buildWidget($dashboard, $widget);

        return true;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function retitleWidget(Dashboard $dashboard, array $payload): bool
    {
        $layout = is_array($dashboard->layout) ? $dashboard->layout : [];
        $widgets = $layout['widgets'] ?? [];

        foreach ($widgets as $index => $widget) {
            if (($widget['title'] ?? null) === ($payload['target_title'] ?? null)) {
                $widgets[$index]['title'] = (string) ($payload['title'] ?? $widget['title']);
                $dashboard->forceFill([
                    'layout' => [...$layout, 'widgets' => $widgets],
                    'version' => $dashboard->version + 1,
                ])->save();

                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function reorderWidget(Dashboard $dashboard, array $payload): bool
    {
        $layout = is_array($dashboard->layout) ? $dashboard->layout : [];
        $widgets = array_values($layout['widgets'] ?? []);

        foreach ($widgets as $index => $widget) {
            if (($widget['title'] ?? null) === ($payload['target_title'] ?? null)) {
                $targetIndex = min((int) ($payload['position'] ?? 0), count($widgets) - 1);
                [$moved] = array_splice($widgets, $index, 1);
                array_splice($widgets, $targetIndex, 0, [$moved]);
                $dashboard->forceFill([
                    'layout' => [...$layout, 'widgets' => $widgets],
                    'version' => $dashboard->version + 1,
                ])->save();

                return true;
            }
        }

        return false;
    }

    public function dismissProposal(DashboardProposal $proposal): RedirectResponse
    {
        $dashboard = $this->centralDashboard();

        abort_unless($proposal->dashboard_id === $dashboard->id, 404);
        abort_unless($proposal->status === 'pending', 404);

        $proposal->forceFill(['status' => 'dismissed'])->save();

        return back()->with('success', 'Suggestion dismissed.');
    }

    public function curate(AiDashboardCuratorAiResolver $resolver, PromptBuilder $promptBuilder): RedirectResponse
    {
        $dashboard = $this->centralDashboard();

        $ai = $resolver->resolve((int) auth()->user()->organization_id);

        if ($ai === null) {
            return back()->with('error', 'AI is not configured yet. Add a provider and API key in Settings → Admin.');
        }

        $before = DashboardProposal::withoutGlobalScopes()
            ->where('dashboard_id', $dashboard->id)
            ->where('origin', 'ai')
            ->count();

        try {
            (new AiDashboardCurator((int) auth()->user()->organization_id))->handle($resolver, $promptBuilder);
        } catch (Throwable $exception) {
            report($exception);

            return back()->with('error', 'The AI curator could not be reached. Try again in a moment.');
        }

        $after = DashboardProposal::withoutGlobalScopes()
            ->where('dashboard_id', $dashboard->id)
            ->where('origin', 'ai')
            ->count();

        if ($after === $before) {
            return back()->with('success', 'No suggestions right now — your dashboard looks good.');
        }

        return back()->with('success', 'New suggestions are ready below.');
    }

    private function centralDashboard(): Dashboard
    {
        $organizationId = auth()->user()->organization_id;
        $dashboard = Dashboard::centralFor($organizationId);

        abort_if($dashboard === null, 404);

        return $dashboard;
    }
}
