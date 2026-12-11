<?php

namespace Tests\Feature\A2ui;

use App\Services\A2ui\Validator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ValidatorTest extends TestCase
{
    use RefreshDatabase;

    public function test_unknown_component_is_dropped_and_siblings_survive(): void
    {
        $tree = $this->container(children: [
            $this->node('a', 'metric', ['label' => 'Total'], ['stat_aggregate', 1, ['agg' => 'sum', 'field' => 'total']]),
            $this->node('b', 'nonsense_component', [], null),
        ]);

        $result = (new Validator)->validate($tree);

        $this->assertTrue($result->isValid());
        $this->assertSame(['a'], $this->childIds($result->tree()));
    }

    public function test_more_than_twelve_distinct_bindings_is_rejected_per_node(): void
    {
        $children = [];

        for ($i = 0; $i < 13; $i++) {
            $children[] = $this->node("n{$i}", 'metric', ['label' => "M{$i}"], ['stat_aggregate', 1, ['agg' => 'sum', 'field' => "f{$i}"]]);
        }

        $result = (new Validator)->validate($this->container(children: $children));

        $this->assertCount(12, $this->childIds($result->tree()));
    }

    public function test_sharing_a_binding_does_not_consume_the_budget(): void
    {
        $children = [];

        for ($i = 0; $i < 13; $i++) {
            $children[] = $this->node("n{$i}", 'metric', ['label' => "M{$i}"], ['stat_aggregate', 1, ['agg' => 'sum', 'field' => 'total']]);
        }

        $result = (new Validator)->validate($this->container(children: $children));

        $this->assertCount(13, $this->childIds($result->tree()));
    }

    public function test_depth_beyond_eight_drops_the_subtree(): void
    {
        $tree = $this->node('root', 'container', [], null);
        $cursor = &$tree;

        for ($i = 1; $i <= 10; $i++) {
            $child = $this->node("d{$i}", 'container', [], null);
            $cursor['children'] = [$child];
            $cursor = &$cursor['children'][0];
        }
        unset($cursor);

        $this->assertLessThanOrEqual(8, $this->depthOf((new Validator)->validate($tree)->tree()));
    }

    public function test_props_over_four_kilobytes_drop_the_node(): void
    {
        $result = (new Validator)->validate($this->container(children: [
            $this->node('big', 'text', ['value' => str_repeat('x', 5000)], null),
            $this->node('ok', 'text', ['value' => 'fine'], null),
        ]));

        $this->assertSame(['ok'], $this->childIds($result->tree()));
    }

    public function test_undeclared_props_are_stripped_not_forwarded(): void
    {
        $result = (new Validator)->validate($this->container(children: [
            $this->node('a', 'metric', ['label' => 'Total', 'onclick' => 'alert(1)'], ['stat_aggregate', 1, ['agg' => 'sum', 'field' => 'total']]),
        ]));

        $this->assertArrayNotHasKey('onclick', $result->tree()['children'][0]['props']);
        $this->assertSame('Total', $result->tree()['children'][0]['props']['label']);
    }

    public function test_more_than_two_hundred_nodes_is_truncated(): void
    {
        $children = [];

        for ($i = 0; $i < 220; $i++) {
            $children[] = $this->node("n{$i}", 'text', ['value' => 'x'], null);
        }

        $this->assertSame(200, $this->countNodes((new Validator)->validate($this->container(children: $children))->tree()));
    }

    public function test_widget_with_untranslatable_params_is_reported_not_thrown(): void
    {
        $result = (new Validator)->validate(['component' => 'chart', 'props' => ['kind' => 'pie']]);

        $this->assertFalse($result->isValid());
        $this->assertNotEmpty($result->errors());
    }

    public function test_a_binding_the_component_does_not_accept_is_rejected(): void
    {
        $result = (new Validator)->validate($this->node('a', 'metric', ['label' => 'Total'], ['time_series', 1, []]));

        $this->assertFalse($result->isValid());
        $this->assertNull($result->tree());
    }

    public function test_meta_is_preserved_and_normalized(): void
    {
        $node = $this->node('a', 'text', ['value' => 'hi'], null);
        $node['meta'] = ['title' => 'Hello', 'hidden' => true, 'origin' => 'user', 'section' => 'dataset:3'];

        $result = (new Validator)->validate($node);

        $this->assertSame('Hello', $result->tree()['meta']['title']);
        $this->assertTrue($result->tree()['meta']['hidden']);
        $this->assertSame('user', $result->tree()['meta']['origin']);
        $this->assertSame('dataset:3', $result->tree()['meta']['section']);
    }

    public function test_invalid_meta_origin_drops_the_node(): void
    {
        $node = $this->node('a', 'text', ['value' => 'hi'], null);
        $node['meta']['origin'] = 'hacked';

        $result = (new Validator)->validate($node);

        $this->assertFalse($result->isValid());
        $this->assertNull($result->tree());
    }

    /**
     * @param  array<int, array<string, mixed>>  $children
     * @return array<string, mixed>
     */
    private function container(array $children = []): array
    {
        return $this->node('root', 'container', [], null, $children);
    }

    /**
     * @param  array<string, mixed>  $props
     * @param  array{0: string, 1: int|null, 2: array<string, mixed>}|null  $binding
     * @param  array<int, array<string, mixed>>  $children
     * @return array<string, mixed>
     */
    private function node(string $id, string $component, array $props, ?array $binding, array $children = []): array
    {
        return [
            'id' => $id,
            'component' => $component,
            'props' => $props,
            'binding' => $binding === null ? null : ['name' => $binding[0], 'dataset_id' => $binding[1], 'params' => $binding[2]],
            'children' => $children,
            'meta' => ['title' => ucfirst($component), 'hidden' => false, 'origin' => 'generated', 'section' => 'overview'],
        ];
    }

    /**
     * @param  array<string, mixed>|null  $tree
     * @return array<int, string>
     */
    private function childIds(?array $tree): array
    {
        return array_map(fn (array $child): string => $child['id'], $tree['children'] ?? []);
    }

    /**
     * @param  array<string, mixed>|null  $tree
     */
    private function countNodes(?array $tree): int
    {
        if ($tree === null) {
            return 0;
        }

        $count = 1;

        foreach ($tree['children'] ?? [] as $child) {
            $count += $this->countNodes($child);
        }

        return $count;
    }

    /**
     * @param  array<string, mixed>|null  $tree
     */
    private function depthOf(?array $tree): int
    {
        if ($tree === null) {
            return 0;
        }

        $deepest = 0;

        foreach ($tree['children'] ?? [] as $child) {
            $deepest = max($deepest, $this->depthOf($child));
        }

        return 1 + $deepest;
    }
}
