<?php

namespace App\Services\A2ui;

/**
 * Pure node operations over a component tree.
 *
 * Every method returns a new tree; nothing here mutates its input, so the
 * generator and the controller can both use these safely.
 */
final class NodeOperations
{
    /**
     * @param  array<string, mixed>  $tree
     * @return array<string, mixed>|null
     */
    public static function find(array $tree, string $nodeId): ?array
    {
        if (($tree['id'] ?? null) === $nodeId) {
            return $tree;
        }

        foreach ($tree['children'] ?? [] as $child) {
            if (! is_array($child)) {
                continue;
            }

            $found = self::find($child, $nodeId);

            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $tree
     * @return array<string, mixed>
     */
    public static function remove(array $tree, string $nodeId): array
    {
        $children = [];

        foreach ($tree['children'] ?? [] as $child) {
            if (! is_array($child) || ($child['id'] ?? null) === $nodeId) {
                continue;
            }

            $children[] = self::remove($child, $nodeId);
        }

        $tree['children'] = $children;

        return $tree;
    }

    /**
     * @param  array<string, mixed>  $tree
     * @return array<string, mixed>
     */
    public static function setHidden(array $tree, string $nodeId, bool $hidden): array
    {
        if (($tree['id'] ?? null) === $nodeId) {
            $tree['meta']['hidden'] = $hidden;

            return $tree;
        }

        $children = [];

        foreach ($tree['children'] ?? [] as $child) {
            $children[] = is_array($child) ? self::setHidden($child, $nodeId, $hidden) : $child;
        }

        $tree['children'] = $children;

        return $tree;
    }

    /**
     * @param  array<string, mixed>  $tree
     * @return array<string, mixed>
     */
    public static function retitle(array $tree, string $nodeId, string $title): array
    {
        if (($tree['id'] ?? null) === $nodeId) {
            $tree['meta']['title'] = $title;
            $tree['props']['label'] = $title;

            return $tree;
        }

        $children = [];

        foreach ($tree['children'] ?? [] as $child) {
            $children[] = is_array($child) ? self::retitle($child, $nodeId, $title) : $child;
        }

        $tree['children'] = $children;

        return $tree;
    }

    /**
     * Move a node to an index within its own parent.
     *
     * @param  array<string, mixed>  $tree
     * @return array<string, mixed>
     */
    public static function move(array $tree, string $nodeId, int $index): array
    {
        $children = array_values(is_array($tree['children'] ?? null) ? $tree['children'] : []);
        $position = null;

        foreach ($children as $offset => $child) {
            if (is_array($child) && ($child['id'] ?? null) === $nodeId) {
                $position = $offset;
                break;
            }
        }

        if ($position !== null) {
            [$moved] = array_splice($children, $position, 1);
            array_splice($children, max(0, min($index, count($children))), 0, [$moved]);
            $tree['children'] = $children;

            return $tree;
        }

        foreach ($children as $offset => $child) {
            if (is_array($child)) {
                $children[$offset] = self::move($child, $nodeId, $index);
            }
        }

        $tree['children'] = $children;

        return $tree;
    }
}
