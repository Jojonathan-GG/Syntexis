<?php

namespace App\Services\Directives;

use App\Models\Dataset;
use App\Services\A2ui\Data\QueryRegistry;
use App\Services\A2ui\Data\QuerySpec;
use App\Services\A2ui\Validator;

/**
 * Composes the A2UI fragment that backs one directive, and resolves its data
 * once so page loads never aggregate records themselves.
 *
 * Every node binds an unfiltered query over the same sampled population the
 * analyzer used, so the table row for a segment carries the number the card
 * cites rather than a different window's number.
 */
final class DirectiveSurfaceBuilder
{
    /**
     * @param  array<string, mixed>  $directive
     * @param  array<string, mixed>  $roles
     * @return array{surface: array<string, mixed>, data: array<string, array<string, mixed>|null>}
     */
    public function build(Dataset $dataset, array $directive, array $roles): array
    {
        $key = (string) ($directive['key'] ?? 'directive');
        $hash = substr(sha1($key), 0, 12);
        $segment = is_array($directive['segment'] ?? null) ? $directive['segment'] : null;
        $dimension = is_string($segment['field'] ?? null) ? $segment['field'] : ($roles['dimensions'][0] ?? null);
        $title = is_string($segment['value'] ?? null) ? $segment['value'] : 'Dataset';

        $children = $this->children($roles, $dimension, $hash, (int) $dataset->id);

        $surface = $this->section($hash, $title, $children);

        if ($children === [] || ! (new Validator)->validate($surface)->isValid()) {
            $surface = $this->section($hash, $title, [$this->unavailable($hash.'_u', 'no_measure')]);

            return ['surface' => $surface, 'data' => []];
        }

        return ['surface' => $surface, 'data' => $this->data($dataset, $children)];
    }

    /**
     * @param  array<string, mixed>  $roles
     * @return array<int, array<string, mixed>>
     */
    private function children(array $roles, ?string $dimension, string $hash, int $datasetId): array
    {
        $revenue = $roles['revenue'] ?? null;

        if (! is_string($revenue) || $revenue === '') {
            return [];
        }

        $children = [$this->node($hash.'_m', 'metric', ['label' => 'Revenue total'], [
            'name' => 'stat_aggregate',
            'dataset_id' => $datasetId,
            'params' => ['field' => $revenue, 'agg' => 'sum'],
        ])];

        if (is_string($roles['time'] ?? null)) {
            $children[] = $this->node($hash.'_c', 'chart', ['kind' => 'line', 'title' => 'Revenue over time'], [
                'name' => 'time_series',
                'dataset_id' => $datasetId,
                'params' => ['x' => $roles['time'], 'y' => $revenue, 'agg' => 'sum'],
            ]);
        }

        if (is_string($dimension)) {
            $measure = is_string($roles['profit'] ?? null) ? $roles['profit'] : $revenue;

            $children[] = $this->node($hash.'_t', 'table', ['title' => 'Performance by '.$dimension], [
                'name' => 'breakdown',
                'dataset_id' => $datasetId,
                'params' => ['field' => $dimension, 'value' => $measure, 'agg' => 'sum'],
            ]);
        }

        return $children;
    }

    /**
     * @param  array<int, array<string, mixed>>  $children
     * @return array<string, mixed>
     */
    private function section(string $hash, string $title, array $children): array
    {
        return [
            'id' => 'dir_'.$hash,
            'component' => 'section',
            'props' => ['title' => $title],
            'binding' => null,
            'children' => $children,
            'meta' => ['title' => $title, 'hidden' => false, 'origin' => 'system', 'section' => 'directives'],
        ];
    }

    /**
     * @param  array<string, mixed>  $props
     * @param  array<string, mixed>  $binding
     * @return array<string, mixed>
     */
    private function node(string $id, string $component, array $props, array $binding): array
    {
        return [
            'id' => $id,
            'component' => $component,
            'props' => $props,
            'binding' => $binding,
            'children' => [],
            'meta' => [
                'title' => is_string($props['title'] ?? null) ? $props['title'] : 'Directive',
                'hidden' => false,
                'origin' => 'system',
                'section' => 'directives',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function unavailable(string $id, string $reason): array
    {
        return [
            'id' => $id,
            'component' => 'unavailable',
            'props' => ['reason' => $reason],
            'binding' => null,
            'children' => [],
            'meta' => ['title' => 'Unavailable', 'hidden' => false, 'origin' => 'system', 'section' => 'directives'],
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $children
     * @return array<string, array<string, mixed>|null>
     */
    private function data(Dataset $dataset, array $children): array
    {
        $registry = new QueryRegistry((int) $dataset->organization_id);
        $data = [];

        foreach ($children as $child) {
            $spec = is_array($child['binding'] ?? null) ? QuerySpec::fromArray($child['binding']) : null;

            $data[(string) $child['id']] = $spec === null ? null : $registry->run($spec)?->payload;
        }

        return $data;
    }
}
