<?php

namespace App\Services\A2ui;

use App\Models\Dataset;
use App\Services\Dashboard\PromptBuilder;
use Illuminate\Support\Str;

/**
 * Turns the curator's raw response into node operations.
 *
 * Entries are dropped whole rather than repaired: a proposal either describes
 * a node the catalog can render inside this organization, or it is discarded.
 */
final class ProposalParser
{
    /**
     * @var array<int, string>
     */
    private const OPERATIONS = ['insert', 'remove', 'retitle', 'move'];

    /**
     * @return array<int, array{op: string, node_id: string|null, parent_id: string|null, index: int|null, node: array<string, mixed>|null, title: string|null, rationale: string}>
     */
    public static function parse(string $response, int $organizationId): array
    {
        $decoded = self::decode($response);

        if ($decoded === null || ! is_array($decoded['proposals'] ?? null)) {
            return [];
        }

        $proposals = [];

        foreach ($decoded['proposals'] as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $validated = self::validateEntry($entry, $organizationId);

            if ($validated !== null) {
                $proposals[] = $validated;
            }

            if (count($proposals) >= PromptBuilder::MAX_WIDGETS) {
                break;
            }
        }

        return $proposals;
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function decode(string $response): ?array
    {
        $start = strpos($response, '{');
        $end = strrpos($response, '}');

        if ($start === false || $end === false || $end <= $start) {
            return null;
        }

        $decoded = json_decode(substr($response, $start, $end - $start + 1), true);

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * @param  array<string, mixed>  $entry
     * @return array{op: string, node_id: string|null, parent_id: string|null, index: int|null, node: array<string, mixed>|null, title: string|null, rationale: string}|null
     */
    private static function validateEntry(array $entry, int $organizationId): ?array
    {
        $op = $entry['op'] ?? null;

        if (! is_string($op) || ! in_array($op, self::OPERATIONS, true)) {
            return null;
        }

        $rationale = $entry['rationale'] ?? null;

        if (! is_string($rationale) || trim($rationale) === '') {
            return null;
        }

        return $op === 'insert'
            ? self::validateInsert($entry, $rationale, $organizationId)
            : self::validateNodeOperation($entry, $op, $rationale);
    }

    /**
     * @param  array<string, mixed>  $entry
     * @return array{op: string, node_id: string|null, parent_id: string|null, index: int|null, node: array<string, mixed>|null, title: string|null, rationale: string}|null
     */
    private static function validateInsert(array $entry, string $rationale, int $organizationId): ?array
    {
        $parentId = $entry['parent_id'] ?? null;

        if (! is_string($parentId) || $parentId === '') {
            return null;
        }

        $index = $entry['index'] ?? null;

        if ($index !== null && (! is_int($index) || $index < 0)) {
            return null;
        }

        $node = $entry['node'] ?? null;

        if (! is_array($node)) {
            return null;
        }

        $component = $node['component'] ?? null;

        if (! is_string($component) || ! Catalog::has($component)) {
            return null;
        }

        if (Catalog::components()[$component]->isSystemOnly) {
            return null;
        }

        if (! self::bindingBelongsToOrganization($node, $organizationId)) {
            return null;
        }

        // Give the node a server-chosen id so a model cannot collide with one
        // that already exists on the dashboard.
        $node['id'] = 'n_'.Str::random(13);
        $validated = (new Validator)->validate($node);

        if (! $validated->isValid() || $validated->tree() === null) {
            return null;
        }

        return [
            'op' => 'insert',
            'node_id' => null,
            'parent_id' => $parentId,
            'index' => $index,
            'node' => $validated->tree(),
            'title' => null,
            'rationale' => $rationale,
        ];
    }

    /**
     * @param  array<string, mixed>  $entry
     * @return array{op: string, node_id: string|null, parent_id: string|null, index: int|null, node: array<string, mixed>|null, title: string|null, rationale: string}|null
     */
    private static function validateNodeOperation(array $entry, string $op, string $rationale): ?array
    {
        $nodeId = $entry['node_id'] ?? null;

        if (! is_string($nodeId) || $nodeId === '') {
            return null;
        }

        $title = $entry['title'] ?? null;

        if ($op === 'retitle' && (! is_string($title) || trim($title) === '' || mb_strlen($title) > 120)) {
            return null;
        }

        $index = $entry['index'] ?? null;

        if ($op === 'move' && (! is_int($index) || $index < 0)) {
            return null;
        }

        return [
            'op' => $op,
            'node_id' => $nodeId,
            'parent_id' => null,
            'index' => is_int($index) ? $index : null,
            'node' => null,
            'title' => is_string($title) ? $title : null,
            'rationale' => $rationale,
        ];
    }

    /**
     * @param  array<string, mixed>  $node
     */
    private static function bindingBelongsToOrganization(array $node, int $organizationId): bool
    {
        $binding = $node['binding'] ?? null;

        if ($binding === null) {
            return true;
        }

        $datasetId = is_array($binding) ? ($binding['dataset_id'] ?? null) : null;

        if ($datasetId === null) {
            return true;
        }

        if (! is_int($datasetId)) {
            return false;
        }

        return Dataset::withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->whereKey($datasetId)
            ->exists();
    }
}
