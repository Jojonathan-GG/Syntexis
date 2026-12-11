<?php

namespace App\Services\Ai\Tools;

use App\Models\Organization;
use App\Services\A2ui\Catalog;
use App\Services\A2ui\Surface;
use App\Services\Ai\AiTool;
use App\Services\Ai\AiToolResult;
use App\Services\Directives\DirectiveRepository;

/**
 * Answers "what should we do?" with the workspace's directives, rendered as
 * one surface plus a compact list the model can quote from.
 *
 * The stored fragments already carry resolved data, so their bindings are
 * stripped here: re-binding them would spend the surface's binding budget and
 * re-run queries whose numbers are already in the payload.
 */
class GetDirectivesTool implements AiTool
{
    public function name(): string
    {
        return 'get_directives';
    }

    public function description(): string
    {
        return "List this workspace's current business directives (pricing, discount, inventory, marketing, risk) with their evidence, rendered as a surface. Use when the user asks what to do next or what the data suggests.";
    }

    public function parameters(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'dataset_id' => ['type' => 'integer', 'description' => 'Limit to one dataset.'],
                'limit' => ['type' => 'integer', 'description' => 'How many directives to return (default 3, max 5).'],
            ],
        ];
    }

    public function execute(array $arguments): array
    {
        $organizationId = Organization::currentId();

        if ($organizationId === null) {
            return ['error' => 'There is no workspace in context.'];
        }

        $datasetId = is_int($arguments['dataset_id'] ?? null) ? $arguments['dataset_id'] : null;
        $limit = is_int($arguments['limit'] ?? null) ? max(1, min(5, $arguments['limit'])) : 3;

        $directives = (new DirectiveRepository)->forOrganization($organizationId, $datasetId, $limit);

        $children = [];
        $data = [];
        $compact = [];

        foreach ($directives as $directive) {
            $surface = is_array($directive['surface'] ?? null) ? $directive['surface'] : null;

            if ($surface !== null) {
                $children[] = $this->withoutBindings($surface);
            }

            foreach (is_array($directive['surface_data'] ?? null) ? $directive['surface_data'] : [] as $nodeId => $payload) {
                $data[(string) $nodeId] = $payload;
            }

            $compact[] = [
                'id' => $directive['id'],
                'dataset_id' => $directive['dataset_id'],
                'action' => $directive['action'],
                'priority' => $directive['priority'],
                'segment' => $directive['segment'],
                'title' => $directive['title'],
                'summary' => $directive['summary'],
                'evidence' => $directive['evidence'],
                'sample_size' => $directive['sample_size'],
            ];
        }

        $tree = [
            'id' => 'directives',
            'component' => 'container',
            'props' => [],
            'binding' => null,
            'children' => $children,
            'meta' => ['title' => 'Directives', 'hidden' => false, 'origin' => 'system', 'section' => 'directives'],
        ];

        $surface = new Surface(
            'directives:'.substr(sha1((string) json_encode($tree, JSON_THROW_ON_ERROR)), 0, 13),
            $tree,
            $data,
            [],
            Catalog::VERSION,
        );

        return AiToolResult::withSurface($surface, ['directives' => $compact])->toArray();
    }

    /**
     * @param  array<string, mixed>  $node
     * @return array<string, mixed>
     */
    private function withoutBindings(array $node): array
    {
        $node['binding'] = null;

        if (is_array($node['children'] ?? null)) {
            $node['children'] = array_map(
                fn (array $child): array => $this->withoutBindings($child),
                $node['children'],
            );
        }

        return $node;
    }
}
