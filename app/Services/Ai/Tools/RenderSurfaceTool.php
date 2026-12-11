<?php

namespace App\Services\Ai\Tools;

use App\Models\Organization;
use App\Services\A2ui\Catalog;
use App\Services\A2ui\Data\QueryRegistry;
use App\Services\A2ui\Data\QuerySpec;
use App\Services\A2ui\Surface;
use App\Services\A2ui\Translation\WidgetTranslator;
use App\Services\A2ui\Validator;
use App\Services\Ai\AiTool;
use App\Services\Ai\AiToolResult;

/**
 * Lets the copilot answer with a rendered component instead of only prose.
 *
 * The fragment is validated before it ever leaves the server, so untrusted
 * prose never becomes rendered UI.
 */
class RenderSurfaceTool implements AiTool
{
    private const COMPONENT_SCHEMA = ['type' => 'object'];

    public function name(): string
    {
        return 'render_surface';
    }

    public function description(): string
    {
        return 'Render one component from the workspace catalog. Use a component name from the catalog, its props, and a binding naming a query plus a dataset id when the component needs data.';
    }

    public function parameters(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'component' => ['type' => 'string', 'description' => 'A component name from the catalog.'],
                'props' => self::COMPONENT_SCHEMA,
                'binding' => [
                    'type' => 'object',
                    'description' => 'Optional {name, dataset_id, params} naming a query.',
                ],
            ],
            'required' => ['component'],
        ];
    }

    public function execute(array $arguments): array
    {
        $organizationId = Organization::currentId();

        if ($organizationId === null) {
            return ['error' => 'There is no workspace in context.'];
        }

        $component = $arguments['component'] ?? null;

        if (! is_string($component) || ! Catalog::has($component)) {
            return ['error' => 'That component is not in the catalog.'];
        }

        if (Catalog::components()[$component]->isSystemOnly) {
            return ['error' => 'That component is not available for rendering.'];
        }

        $binding = is_array($arguments['binding'] ?? null) ? $arguments['binding'] : null;
        $spec = $binding === null ? null : QuerySpec::fromArray($binding);

        $node = [
            'id' => 'chat_'.substr(sha1($component.json_encode($arguments['props'] ?? [])), 0, 13),
            'component' => $component,
            'props' => is_array($arguments['props'] ?? null) ? $arguments['props'] : [],
            'binding' => $spec?->toArray(),
            'children' => [],
            'meta' => [
                'title' => $component,
                'hidden' => false,
                'origin' => 'ai_accepted',
                'section' => 'overview',
            ],
        ];

        $validated = (new Validator)->validate($node);

        if (! $validated->isValid() || $validated->tree() === null) {
            return ['error' => 'That surface could not be rendered.', 'details' => $validated->errors()];
        }

        $tree = WidgetTranslator::toTree([]);
        $tree['children'] = [$validated->tree()];

        return AiToolResult::withSurface(new Surface(
            'chat:'.substr(sha1((string) json_encode($validated->tree(), JSON_THROW_ON_ERROR)), 0, 13),
            $tree,
            $this->dataFor($organizationId, $validated->tree()),
            $spec === null ? [] : [$validated->tree()['id'] => $spec->key()],
            Catalog::VERSION,
        ))->toArray();
    }

    /**
     * Resolve the node's data so the surface is renderable immediately.
     *
     * @param  array<string, mixed>  $node
     * @return array<string, array<string, mixed>|null>
     */
    private function dataFor(int $organizationId, array $node): array
    {
        $spec = is_array($node['binding'] ?? null) ? QuerySpec::fromArray($node['binding']) : null;

        if ($spec === null) {
            return [];
        }

        $result = (new QueryRegistry($organizationId))->run($spec);

        return [$node['id'] => $result?->payload];
    }
}
