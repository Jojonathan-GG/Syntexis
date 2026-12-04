<?php

namespace App\Services\Dashboard;

use App\Models\Dashboard;
use App\Models\DataRecord;
use App\Models\Dataset;

final class DashboardGenerator
{
    public function __construct(private readonly ColumnProfiler $columnProfiler = new ColumnProfiler) {}

    public function generateForOrganization(int $organizationId): void
    {
        Dataset::withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->orderBy('id')
            ->get()
            ->each(function (Dataset $dataset) use ($organizationId): void {
                $profile = $this->columnProfiler->profile($dataset);
                $candidates = $this->candidatesFor($dataset, $profile);

                $dashboard = Dashboard::forDataset($organizationId, $dataset->id);

                if ($dashboard?->status === 'confirmed') {
                    return;
                }

                if ($dashboard === null) {
                    $dashboard = new Dashboard;
                    $dashboard->forceFill([
                        'organization_id' => $organizationId,
                        'scope' => 'dataset',
                        'dataset_id' => $dataset->id,
                        'status' => 'draft',
                        'version' => 1,
                        'layout' => ['widgets' => $candidates],
                    ])->save();

                    return;
                }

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

                $dashboard->forceFill([
                    'layout' => ['widgets' => [...$preservedWidgets, ...$candidates]],
                ])->save();
            });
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
}
