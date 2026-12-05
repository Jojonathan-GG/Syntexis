<?php

namespace App\Http\Controllers;

use App\Jobs\AiDashboardCurator;
use App\Models\Dashboard;
use App\Models\DashboardProposal;
use App\Models\Dataset;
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
            'layout' => [...$layout, 'widgets' => array_values($widgets)],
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

        $applied = match ($proposal->kind) {
            'widget', 'insight' => $this->appendWidget($dashboard, $proposal->payload),
            'retitle' => $this->retitleWidget($dashboard, $proposal->payload),
            'reorder' => $this->reorderWidget($dashboard, $proposal->payload),
            default => false,
        };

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
