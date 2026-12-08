<?php

namespace App\Services\Dashboard;

use App\Jobs\AiDashboardCurator;
use App\Models\Dashboard;
use App\Models\DashboardProposal;
use App\Models\DataRecord;
use App\Models\Dataset;
use App\Models\Pipeline;
use App\Services\A2ui\Catalog;
use App\Services\A2ui\Translation\WidgetTranslator;
use App\Services\Ai\AiService;
use Illuminate\Support\Facades\Log;
use Throwable;

final class DashboardGenerator
{
    public function __construct(private readonly ColumnProfiler $columnProfiler = new ColumnProfiler) {}

    public function generateForOrganization(int $organizationId): void
    {
        $datasets = Dataset::withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->orderBy('id')
            ->get();

        $centralCandidates = [];
        $largestDataset = null;

        foreach ($datasets as $dataset) {
            $profile = $this->columnProfiler->profile($dataset);
            $candidates = $this->candidatesFor($dataset, $profile);
            $datasetDashboard = Dashboard::forDataset($organizationId, $dataset->id);

            if ($datasetDashboard === null) {
                $datasetDashboard = new Dashboard;
                $datasetDashboard->forceFill([
                    'organization_id' => $organizationId,
                    'scope' => 'dataset',
                    'dataset_id' => $dataset->id,
                    'status' => 'draft',
                    'version' => 1,
                ]);
                $this->writeLayout($datasetDashboard, $candidates);
            } elseif ($datasetDashboard->status === 'confirmed') {
                $this->proposeNewWidgets($datasetDashboard, $candidates, $dataset->name);
            } else {
                $this->writeLayout($datasetDashboard, $this->preservingGeneratedIds($datasetDashboard, $candidates));
            }

            foreach ($candidates as $candidate) {
                if ($candidate['template'] === 'freshness_indicator') {
                    continue;
                }

                $candidate['section'] = 'overview';
                $centralCandidates[] = $candidate;
            }

            if ($largestDataset === null || $dataset->record_count > $largestDataset->record_count) {
                $largestDataset = $dataset;
            }
        }

        $centralCandidates = $this->prioritizeCentralCandidates($centralCandidates);

        $centralDashboard = Dashboard::centralFor($organizationId);

        if ($centralDashboard?->status === 'confirmed') {
            $this->proposeNewWidgets($centralDashboard, $centralCandidates, null);

            return;
        }

        $widgets = $centralCandidates;

        if (Pipeline::withoutGlobalScopes()->where('organization_id', $organizationId)->exists()) {
            $widgets = [...$widgets, ...$this->operationalWidgets()];
        }

        if ($largestDataset !== null) {
            $freshness = $this->widget($largestDataset, 'freshness_indicator', 'Data freshness', []);
            $freshness['section'] = 'overview';
            $widgets[] = $freshness;
        }

        if ($centralDashboard === null) {
            $centralDashboard = new Dashboard;
            $centralDashboard->forceFill([
                'organization_id' => $organizationId,
                'scope' => 'central',
                'dataset_id' => null,
                'status' => 'draft',
                'version' => 1,
            ]);
            $this->writeLayout($centralDashboard, $widgets);

            $this->maybeCurate($organizationId);

            return;
        }

        $this->writeLayout($centralDashboard, $this->preservingGeneratedIds($centralDashboard, $widgets));
    }

    /**
     * Write both vocabularies at once, keeping any node a user owns and never
     * touching legacy_widgets (only the backfill migration and the curation
     * controller write those).
     *
     * @param  array<int, array<string, mixed>>  $widgets
     */
    private function writeLayout(Dashboard $dashboard, array $widgets): void
    {
        $existing = is_array($dashboard->layout) ? $dashboard->layout : [];
        $tree = WidgetTranslator::toTree($widgets);

        foreach ($this->preservedNodesBySection($existing['tree'] ?? null) as $section => $nodes) {
            $tree = $this->appendToSection($tree, $section, $nodes);
        }

        $dashboard->forceFill([
            'layout' => [
                ...$existing,
                'widgets' => array_values($widgets),
                'tree' => $tree,
                'catalog_version' => Catalog::VERSION,
            ],
        ])->save();
    }

    /**
     * @param  array<string, mixed>|null  $tree
     * @return array<string, array<int, array<string, mixed>>>
     */
    private function preservedNodesBySection(?array $tree): array
    {
        $preserved = [];

        foreach ($tree['children'] ?? [] as $section) {
            if (! is_array($section)) {
                continue;
            }

            $sectionKey = is_string($section['meta']['section'] ?? null) ? $section['meta']['section'] : 'overview';

            foreach ($section['children'] ?? [] as $node) {
                if (is_array($node) && ($node['meta']['origin'] ?? 'generated') !== 'generated') {
                    $preserved[$sectionKey][] = $node;
                }
            }
        }

        return $preserved;
    }

    /**
     * @param  array<string, mixed>  $tree
     * @param  array<int, array<string, mixed>>  $nodes
     * @return array<string, mixed>
     */
    private function appendToSection(array $tree, string $section, array $nodes): array
    {
        $preservedIds = array_map(fn (array $node): string => (string) ($node['id'] ?? ''), $nodes);

        foreach ($tree['children'] as $index => $existing) {
            $tree['children'][$index]['children'] = array_values(array_filter(
                $existing['children'],
                fn (array $child): bool => ! in_array((string) ($child['id'] ?? ''), $preservedIds, true),
            ));
        }

        foreach ($tree['children'] as $index => $existing) {
            if (($existing['meta']['section'] ?? null) === $section) {
                $tree['children'][$index]['children'] = [...$existing['children'], ...$nodes];

                return $tree;
            }
        }

        $tree['children'][] = WidgetTranslator::sectionNode($section, $nodes);

        return $tree;
    }

    /**
     * @param  array<string, array{type: string, cardinality: int, null_rate: float, min: mixed, max: mixed, timestamp_like: bool, distinct: array<int, string>}>  $profile
     * @return array<int, array<string, mixed>>
     */
    private function candidatesFor(Dataset $dataset, array $profile): array
    {
        $hasRecords = DataRecord::withoutGlobalScopes()
            ->where('dataset_id', $dataset->id)
            ->exists();

        $candidates = [];
        $numericColumns = [];
        $timestampColumns = [];

        foreach ($profile as $name => $column) {
            if ($column['type'] === 'number' && $column['cardinality'] > 0) {
                $numericColumns[] = (string) $name;
            }

            if ($column['type'] === 'string' && $column['timestamp_like']) {
                $timestampColumns[] = (string) $name;
            }
        }

        if ($hasRecords) {
            foreach (array_slice($numericColumns, 0, 3) as $field) {
                $candidates[] = $this->widget($dataset, 'stat_card', $field.' total', [
                    'agg' => 'sum',
                    'field' => $field,
                ]);
            }

            if ($timestampColumns !== [] && $numericColumns !== []) {
                $field = $numericColumns[0];
                $candidates[] = $this->widget($dataset, 'line_chart', ucfirst($field).' over time', [
                    'x' => $timestampColumns[0],
                    'y' => $field,
                    'agg' => 'sum',
                ]);
            }

            $categoryCount = 0;
            $topTableCount = 0;

            foreach ($profile as $name => $column) {
                if ($column['type'] !== 'string' || $column['timestamp_like']) {
                    continue;
                }

                if ($column['cardinality'] >= 2 && $column['cardinality'] <= 20 && $categoryCount < 2) {
                    $candidates[] = $this->widget($dataset, 'category_breakdown', 'Records by '.ucfirst((string) $name), [
                        'field' => (string) $name,
                        'agg' => 'count',
                    ]);
                    $categoryCount++;
                } elseif ($column['cardinality'] > 20 && $topTableCount < 1) {
                    $candidates[] = $this->widget($dataset, 'top_n_table', 'Top '.ucfirst((string) $name), [
                        'group_by' => (string) $name,
                        'agg' => 'count',
                        'n' => 10,
                    ]);
                    $topTableCount++;
                }
            }
        }

        $candidates[] = $this->widget($dataset, 'freshness_indicator', 'Data freshness', []);

        return $candidates;
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private function widget(Dataset $dataset, string $template, string $title, array $params): array
    {
        $widget = [
            'id' => 'w_'.uniqid(),
            'template' => $template,
            'title' => $title,
            'dataset_id' => $dataset->id,
            'params' => $params,
            'origin' => 'generated',
            'hidden' => false,
            'section' => 'dataset:'.$dataset->id,
        ];

        $errors = WidgetTemplates::validateInstance($widget);

        if ($errors !== []) {
            throw new \LogicException(implode(' ', $errors));
        }

        return $widget;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function operationalWidgets(): array
    {
        $titles = [
            'pipeline_stats' => 'Pipeline health',
            'run_volume_chart' => 'Run volume',
            'alerts_feed' => 'Alerts',
            'activity_feed' => 'Recent activity',
            'top_datasets' => 'Top datasets',
        ];
        $widgets = [];

        foreach (WidgetTemplates::operational() as $template) {
            $widget = [
                'id' => 'w_'.uniqid(),
                'template' => $template,
                'title' => $titles[$template],
                'dataset_id' => null,
                'params' => [],
                'origin' => 'generated',
                'hidden' => false,
                'section' => 'overview',
            ];

            $errors = WidgetTemplates::validateInstance($widget);

            if ($errors !== []) {
                throw new \LogicException(implode(' ', $errors));
            }

            $widgets[] = $widget;
        }

        return $widgets;
    }

    /**
     * @param  array<int, array<string, mixed>>  $candidates
     * @return array<int, array<string, mixed>>
     */
    private function prioritizeCentralCandidates(array $candidates): array
    {
        $priority = [
            'line_chart' => 0,
            'stat_card' => 1,
            'category_breakdown' => 2,
            'top_n_table' => 2,
            'freshness_indicator' => 3,
        ];
        $byDataset = [];

        foreach ($candidates as $candidate) {
            $byDataset[$candidate['dataset_id']][] = $candidate;
        }

        $selected = [];

        foreach ($byDataset as $datasetCandidates) {
            usort($datasetCandidates, fn (array $first, array $second): int => ($priority[$first['template']] ?? 9) <=> ($priority[$second['template']] ?? 9));
            array_push($selected, ...array_slice($datasetCandidates, 0, 6));
        }

        return $selected;
    }

    /**
     * @param  array<int, array<string, mixed>>  $candidates
     * @return array<int, array<string, mixed>>
     */
    private function preservingGeneratedIds(Dashboard $dashboard, array $candidates): array
    {
        $existingWidgets = $dashboard->widgets();
        $preservedWidgets = array_values(array_filter(
            $existingWidgets,
            fn (array $widget): bool => ($widget['origin'] ?? null) !== 'generated'
        ));
        $existingGeneratedWidgets = array_values(array_filter(
            $existingWidgets,
            fn (array $widget): bool => ($widget['origin'] ?? null) === 'generated'
        ));

        foreach ($candidates as &$candidate) {
            $matchingWidgetKey = $this->candidateKey($candidate);

            foreach ($existingGeneratedWidgets as $existingWidget) {
                if ($this->candidateKey($existingWidget) === $matchingWidgetKey) {
                    $candidate['id'] = $existingWidget['id'];
                    break;
                }
            }
        }
        unset($candidate);

        return [...$preservedWidgets, ...$candidates];
    }

    /**
     * @param  array<int, array<string, mixed>>  $candidates
     */
    private function proposeNewWidgets(Dashboard $dashboard, array $candidates, ?string $datasetName): void
    {
        $existingKeys = [];

        foreach ($dashboard->widgets() as $widget) {
            $existingKeys[$this->candidateKey($widget)] = true;
        }

        $pendingProposals = $dashboard->proposals()->where('status', 'pending')->get();

        foreach ($pendingProposals as $proposal) {
            $existingKeys[$this->candidateKey($proposal->payload)] = true;
        }

        foreach ($candidates as $candidate) {
            $key = $this->candidateKey($candidate);

            if (isset($existingKeys[$key])) {
                continue;
            }

            DashboardProposal::create([
                'organization_id' => $dashboard->organization_id,
                'dashboard_id' => $dashboard->id,
                'kind' => 'widget',
                'origin' => 'engine',
                'payload' => $candidate,
                'rationale' => $datasetName === null
                    ? sprintf('Generated from your %s data.', Dataset::withoutGlobalScopes()->find($candidate['dataset_id'])?->name ?? 'dataset')
                    : sprintf('Generated from your %s data.', $datasetName),
                'status' => 'pending',
            ]);

            $existingKeys[$key] = true;
        }
    }

    /**
     * @param  array<string, mixed>  $widget
     */
    private function candidateKey(array $widget): string
    {
        return implode(':', [
            $widget['template'] ?? '',
            $widget['dataset_id'] ?? '',
            sha1(json_encode($widget['params'] ?? [], JSON_THROW_ON_ERROR)),
        ]);
    }

    private function maybeCurate(int $organizationId): void
    {
        if (! AiService::forOrganization($organizationId)->isConfigured()) {
            return;
        }

        try {
            dispatch_sync(new AiDashboardCurator($organizationId));
        } catch (Throwable $exception) {
            Log::warning('AI dashboard curation failed for organization '.$organizationId.': '.$exception->getMessage());
        }
    }
}
