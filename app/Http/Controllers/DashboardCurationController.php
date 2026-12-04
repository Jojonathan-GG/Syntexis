<?php

namespace App\Http\Controllers;

use App\Models\Dashboard;
use App\Models\DashboardProposal;
use App\Models\Dataset;
use App\Services\Dashboard\SnapshotBuilder;
use App\Services\Dashboard\WidgetTemplates;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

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

        $widget = $proposal->payload;
        $widget['origin'] = 'ai_accepted';
        $layout = is_array($dashboard->layout) ? $dashboard->layout : [];
        $layout['widgets'] = [...($layout['widgets'] ?? []), $widget];
        $dashboard->forceFill([
            'layout' => $layout,
            'version' => $dashboard->version + 1,
        ])->save();
        $proposal->forceFill(['status' => 'accepted'])->save();
        $snapshotBuilder->buildWidget($dashboard, $widget);

        return back()->with('success', 'Suggested widget added to your dashboard.');
    }

    public function dismissProposal(DashboardProposal $proposal): RedirectResponse
    {
        $dashboard = $this->centralDashboard();

        abort_unless($proposal->dashboard_id === $dashboard->id, 404);
        abort_unless($proposal->status === 'pending', 404);

        $proposal->forceFill(['status' => 'dismissed'])->save();

        return back()->with('success', 'Suggestion dismissed.');
    }

    private function centralDashboard(): Dashboard
    {
        $organizationId = auth()->user()->organization_id;
        $dashboard = Dashboard::centralFor($organizationId);

        abort_if($dashboard === null, 404);

        return $dashboard;
    }
}
