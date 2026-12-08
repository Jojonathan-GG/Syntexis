<?php

namespace App\Services\A2ui\Translation;

use App\Services\A2ui\Data\QuerySpec;
use App\Services\A2ui\Validator;

/**
 * Frozen translation from the twelve legacy dashboard templates to catalog
 * nodes, plus the layout-level grouping the legacy grid used.
 *
 * Kept deliberately static: it describes a vocabulary that no longer grows,
 * and every existing dashboard has to keep rendering through it.
 */
final class WidgetTranslator
{
    /**
     * @var array<int, string>
     */
    private const ORIGINS = ['generated', 'user', 'ai_accepted', 'system'];

    /**
     * @param  array<string, mixed>  $widget
     * @return array<string, mixed>|null
     */
    public static function toNode(array $widget): ?array
    {
        $template = $widget['template'] ?? null;

        if (! is_string($template)) {
            return null;
        }

        $title = is_string($widget['title'] ?? null) && $widget['title'] !== ''
            ? $widget['title']
            : ucfirst(str_replace('_', ' ', $template));
        $params = is_array($widget['params'] ?? null) ? $widget['params'] : [];
        $datasetId = is_int($widget['dataset_id'] ?? null) ? $widget['dataset_id'] : null;

        $mapped = self::map($template, $title, $params, $datasetId);

        if ($mapped === null) {
            return null;
        }

        $node = [
            'id' => is_string($widget['id'] ?? null) && $widget['id'] !== ''
                ? $widget['id']
                : 'w_'.substr(sha1($template.(string) json_encode($params)), 0, 13),
            'component' => $mapped['component'],
            'props' => array_filter($mapped['props'], fn (mixed $value): bool => $value !== null),
            'binding' => $mapped['binding'],
            'children' => [],
            'meta' => [
                'title' => $title,
                'hidden' => (bool) ($widget['hidden'] ?? false),
                'origin' => in_array($widget['origin'] ?? 'generated', self::ORIGINS, true) ? (string) $widget['origin'] : 'generated',
                'section' => is_string($widget['section'] ?? null) && $widget['section'] !== '' ? $widget['section'] : 'overview',
            ],
        ];

        return (new Validator)->validate($node)->isValid() ? $node : null;
    }

    /**
     * Group widgets into section nodes, in first-appearance order, preserving
     * the order of the widgets within each section.
     *
     * @param  array<int, array<string, mixed>>  $widgets
     * @return array<string, mixed>
     */
    public static function toTree(array $widgets): array
    {
        $groups = [];

        foreach ($widgets as $widget) {
            if (! is_array($widget)) {
                continue;
            }

            $node = self::toNode($widget);

            if ($node === null) {
                continue;
            }

            $groups[$node['meta']['section']][] = $node;
        }

        $children = [];

        foreach ($groups as $section => $nodes) {
            $children[] = self::sectionNode((string) $section, $nodes);
        }

        return [
            'id' => 'root',
            'component' => 'container',
            'props' => [],
            'binding' => null,
            'children' => $children,
            'meta' => [
                'title' => 'Dashboard',
                'hidden' => false,
                'origin' => 'system',
                'section' => 'overview',
            ],
        ];
    }

    /**
     * Rebuild the tree from a widget list while keeping nodes a user owns.
     *
     * A preserved node replaces a generated node with the same id, so an edit
     * the user made is not reverted by the next rebuild.
     *
     * @param  array<string, mixed>|null  $existingTree
     * @param  array<int, array<string, mixed>>  $widgets
     * @return array<string, mixed>
     */
    public static function toTreePreserving(?array $existingTree, array $widgets): array
    {
        $tree = self::toTree($widgets);

        foreach (self::preservedNodesBySection($existingTree) as $section => $nodes) {
            $preservedIds = array_map(fn (array $node): string => (string) ($node['id'] ?? ''), $nodes);

            foreach ($tree['children'] as $index => $existing) {
                $tree['children'][$index]['children'] = array_values(array_filter(
                    $existing['children'],
                    fn (array $child): bool => ! in_array((string) ($child['id'] ?? ''), $preservedIds, true),
                ));
            }

            $appended = false;

            foreach ($tree['children'] as $index => $existing) {
                if (($existing['meta']['section'] ?? null) === $section) {
                    $tree['children'][$index]['children'] = [...$existing['children'], ...$nodes];
                    $appended = true;

                    break;
                }
            }

            if (! $appended) {
                $tree['children'][] = self::sectionNode((string) $section, $nodes);
            }
        }

        return $tree;
    }

    /**
     * @param  array<string, mixed>|null  $tree
     * @return array<string, array<int, array<string, mixed>>>
     */
    public static function preservedNodesBySection(?array $tree): array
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

    public static function sectionId(string $section): string
    {
        return 'section_'.substr(sha1($section), 0, 13);
    }

    /**
     * Build one section node around already-validated children.
     *
     * @param  array<int, array<string, mixed>>  $children
     * @return array<string, mixed>
     */
    public static function sectionNode(string $section, array $children): array
    {
        return [
            'id' => self::sectionId($section),
            'component' => 'section',
            'props' => ['title' => self::sectionTitle($section)],
            'binding' => null,
            'children' => $children,
            'meta' => [
                'title' => self::sectionTitle($section),
                'hidden' => false,
                'origin' => 'system',
                'section' => $section,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array{component: string, props: array<string, mixed>, binding: array<string, mixed>}|null
     */
    private static function map(string $template, string $title, array $params, ?int $datasetId): ?array
    {
        $component = match ($template) {
            'stat_card' => 'metric',
            'line_chart', 'bar_chart' => 'chart',
            'top_n_table', 'category_breakdown' => 'table',
            'freshness_indicator' => 'freshness',
            'pipeline_stats' => 'stats',
            'run_volume_chart' => 'run_volume',
            'alerts_feed', 'activity_feed', 'top_datasets' => 'list',
            'anomaly_flag' => 'anomaly',
            default => null,
        };

        if ($component === null) {
            return null;
        }

        $queryName = match ($template) {
            'stat_card' => 'stat_aggregate',
            'line_chart', 'bar_chart' => 'time_series',
            'top_n_table' => 'top_n',
            'category_breakdown' => 'breakdown',
            'freshness_indicator' => 'freshness',
            'pipeline_stats' => 'pipeline_stats',
            'run_volume_chart' => 'run_volume',
            'alerts_feed', 'activity_feed', 'top_datasets' => $template,
            'anomaly_flag' => 'anomaly_flag',
            default => null,
        };

        if ($queryName === null) {
            return null;
        }

        $props = match ($template) {
            'stat_card' => ['label' => $title, 'unit' => $params['unit'] ?? null],
            'line_chart' => ['kind' => 'line', 'title' => $title],
            'bar_chart' => ['kind' => 'bar', 'title' => $title],
            'top_n_table', 'category_breakdown', 'run_volume_chart' => ['title' => $title],
            'freshness_indicator' => ['label' => $title],
            'alerts_feed', 'activity_feed', 'top_datasets' => ['title' => $title, 'source' => $template],
            'anomaly_flag' => ['metric' => is_string($params['metric'] ?? null) ? $params['metric'] : null],
            default => [],
        };

        return [
            'component' => $component,
            'props' => $props,
            'binding' => (new QuerySpec($queryName, $datasetId, $params))->toArray(),
        ];
    }

    public static function sectionTitle(string $section): string
    {
        if (str_starts_with($section, 'dataset:')) {
            return 'Dataset '.substr($section, strlen('dataset:'));
        }

        return ucfirst(str_replace('_', ' ', $section));
    }
}
