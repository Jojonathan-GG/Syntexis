<?php

namespace Tests\Unit;

use App\Services\Dashboard\WidgetTemplates;
use PHPUnit\Framework\TestCase;

class WidgetTemplatesTest extends TestCase
{
    public function test_catalog_contains_all_templates(): void
    {
        $expected = [
            'stat_card',
            'line_chart',
            'bar_chart',
            'top_n_table',
            'category_breakdown',
            'freshness_indicator',
            'pipeline_stats',
            'run_volume_chart',
            'alerts_feed',
            'activity_feed',
            'top_datasets',
            'anomaly_flag',
        ];

        $this->assertSame($expected, WidgetTemplates::catalog());
    }

    public function test_anomaly_flag_rejects_unknown_template_params(): void
    {
        $errors = WidgetTemplates::validateInstance([
            'id' => 'w_anomaly',
            'template' => 'anomaly_flag',
            'title' => 'Anomaly',
            'dataset_id' => 1,
            'params' => ['metric' => 123],
            'origin' => 'ai_accepted',
            'hidden' => false,
            'section' => 'overview',
        ]);

        $this->assertNotEmpty(array_filter($errors, fn (string $error): bool => str_contains($error, 'metric')));

        $errors = WidgetTemplates::validateInstance([
            'id' => 'w_anomaly',
            'template' => 'anomaly_flag',
            'title' => 'Anomaly',
            'dataset_id' => null,
            'params' => ['metric' => 'amount'],
            'origin' => 'ai_accepted',
            'hidden' => false,
            'section' => 'overview',
        ]);

        $this->assertNotEmpty(array_filter($errors, fn (string $error): bool => str_contains($error, 'dataset_id')));
    }

    public function test_validate_instance_rejects_unknown_template(): void
    {
        $errors = WidgetTemplates::validateInstance($this->validInstance(['template' => 'nonsense']));

        $this->assertCount(1, $errors);
        $this->assertStringContainsString('nonsense', $errors[0]);
    }

    public function test_validate_instance_rejects_missing_required_param(): void
    {
        $widget = $this->validInstance();
        unset($widget['params']['x']);

        $errors = WidgetTemplates::validateInstance($widget);

        $this->assertCount(1, $errors);
        $this->assertStringContainsString('x', $errors[0]);
    }

    public function test_validate_instance_rejects_invalid_enum_param(): void
    {
        $widget = $this->validInstance([
            'template' => 'stat_card',
            'dataset_id' => 1,
            'params' => ['agg' => 'median', 'field' => 'amount'],
        ]);

        $errors = WidgetTemplates::validateInstance($widget);

        $this->assertCount(1, $errors);
        $this->assertStringContainsString('agg', $errors[0]);
    }

    public function test_validate_instance_requires_dataset_binding(): void
    {
        $widget = $this->validInstance();
        $widget['dataset_id'] = null;

        $errors = WidgetTemplates::validateInstance($widget);

        $this->assertCount(1, $errors);
        $this->assertStringContainsString('dataset_id', $errors[0]);
    }

    public function test_validate_instance_accepts_valid_generated_widget(): void
    {
        $this->assertSame([], WidgetTemplates::validateInstance($this->validInstance()));
    }

    public function test_operational_templates_bind_no_dataset(): void
    {
        $widget = $this->validInstance(['template' => 'pipeline_stats', 'params' => []]);
        $widget['dataset_id'] = null;

        $this->assertSame([], WidgetTemplates::validateInstance($widget));
    }

    private function validInstance(array $overrides = []): array
    {
        return array_merge([
            'id' => 'w_abc123def4567',
            'template' => 'line_chart',
            'title' => 'Amount over time',
            'dataset_id' => 3,
            'params' => ['x' => 'created_at', 'y' => 'amount', 'agg' => 'sum'],
            'origin' => 'generated',
            'hidden' => false,
            'section' => 'overview',
        ], $overrides);
    }
}
