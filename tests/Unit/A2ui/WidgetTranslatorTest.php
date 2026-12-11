<?php

namespace Tests\Unit\A2ui;

use App\Services\A2ui\Translation\WidgetTranslator;
use App\Services\A2ui\Validator;
use Tests\TestCase;

class WidgetTranslatorTest extends TestCase
{
    public function test_each_of_the_twelve_templates_translates_or_returns_null(): void
    {
        $translated = 0;

        foreach (['stat_card', 'line_chart', 'bar_chart', 'top_n_table', 'category_breakdown', 'freshness_indicator', 'pipeline_stats', 'run_volume_chart', 'alerts_feed', 'activity_feed', 'top_datasets', 'anomaly_flag'] as $template) {
            $widget = $this->widgetFor($template);
            $node = WidgetTranslator::toNode($widget);

            if ($node !== null) {
                $translated++;
                $this->assertArrayHasKey('id', $node, $template);
                $this->assertArrayHasKey('component', $node, $template);
                $this->assertSame([], (new Validator)->validate($node)->errors(), $template);
            }
        }

        $this->assertSame(12, $translated);
    }

    public function test_to_tree_groups_by_section_and_preserves_order(): void
    {
        $tree = WidgetTranslator::toTree([
            $this->widget('stat_card', 'A', section: 'overview'),
            $this->widget('stat_card', 'B', section: 'dataset:3'),
            $this->widget('stat_card', 'C', section: 'overview'),
        ]);

        $this->assertSame('container', $tree['component']);
        $this->assertCount(2, $tree['children']);
        $this->assertSame(['A', 'C'], $this->titlesUnder($tree, 0));
        $this->assertSame(['B'], $this->titlesUnder($tree, 1));
        $this->assertSame('section', $tree['children'][0]['component']);
    }

    public function test_node_meta_carries_id_hidden_origin_and_section(): void
    {
        $node = WidgetTranslator::toNode($this->widget('stat_card', 'A', hidden: true));

        $this->assertSame('A', $node['meta']['title']);
        $this->assertTrue($node['meta']['hidden']);
        $this->assertSame('generated', $node['meta']['origin']);
        $this->assertSame('overview', $node['meta']['section']);
    }

    public function test_an_unknown_template_returns_null(): void
    {
        $this->assertNull(WidgetTranslator::toNode(['template' => 'retired', 'title' => 'X', 'params' => []]));
    }

    public function test_an_empty_widget_list_produces_an_empty_container(): void
    {
        $tree = WidgetTranslator::toTree([]);

        $this->assertSame('container', $tree['component']);
        $this->assertSame([], $tree['children']);
        $this->assertSame([], (new Validator)->validate($tree)->errors());
    }

    public function test_to_tree_is_stable_for_the_same_input(): void
    {
        $widgets = [
            $this->widget('stat_card', 'A', section: 'overview'),
            $this->widget('line_chart', 'B', section: 'dataset:3'),
        ];

        $this->assertSame(WidgetTranslator::toTree($widgets), WidgetTranslator::toTree($widgets));
    }

    /**
     * @return array<string, mixed>
     */
    private function widgetFor(string $template): array
    {
        $params = match ($template) {
            'stat_card' => ['agg' => 'sum', 'field' => 'total'],
            'line_chart', 'bar_chart' => ['x' => 'date', 'y' => 'total', 'agg' => 'sum'],
            'top_n_table' => ['group_by' => 'sku', 'agg' => 'count', 'n' => 10],
            'category_breakdown' => ['field' => 'status', 'agg' => 'count'],
            'anomaly_flag' => ['metric' => 'total'],
            default => [],
        };

        return $this->widget($template, ucfirst($template), params: $params);
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private function widget(
        string $template,
        string $title,
        string $section = 'overview',
        bool $hidden = false,
        array $params = [],
    ): array {
        return [
            'id' => 'w_'.substr(sha1($template.$title.$section), 0, 13),
            'template' => $template,
            'title' => $title,
            'dataset_id' => $template === 'stat_card' || str_contains($template, 'chart') || $template === 'top_n_table' || $template === 'category_breakdown' || $template === 'freshness_indicator' || $template === 'anomaly_flag' ? 3 : null,
            'params' => $params,
            'origin' => 'generated',
            'hidden' => $hidden,
            'section' => $section,
        ];
    }

    /**
     * @param  array<string, mixed>  $tree
     * @return array<int, string>
     */
    private function titlesUnder(array $tree, int $groupIndex): array
    {
        return array_map(
            fn (array $child): string => $child['meta']['title'],
            $tree['children'][$groupIndex]['children'] ?? [],
        );
    }
}
