<?php

namespace App\Services\A2ui;

use App\Services\A2ui\Catalog\ComponentSpec;
use App\Services\A2ui\Data\QuerySpec;

/**
 * The only gate on anything a model or a client sends that will be rendered.
 *
 * Rejection is per node: an invalid node takes its subtree with it and its
 * siblings survive, so a surface degrades instead of disappearing. Unknown
 * components are dropped silently (that is what a newer client may send);
 * everything else that is wrong is recorded as an error.
 *
 * Node shape:
 *   id: string, component: string, props: array<string,mixed>,
 *   binding: ?array{name: string, dataset_id: int|null, params: array},
 *   children: array<int, array>, meta: array{title, hidden, origin, section}
 */
final class Validator
{
    public const MAX_NODES = 200;

    public const MAX_DEPTH = 8;

    public const MAX_BINDINGS = 12;

    public const MAX_PROPS_BYTES = 4096;

    /**
     * @var array<int, string>
     */
    private const ORIGINS = ['generated', 'user', 'ai_accepted', 'system'];

    /**
     * @param  array<string, mixed>  $tree
     */
    public function validate(array $tree): ValidationResult
    {
        $errors = [];
        $bindings = [];
        $nodeCount = 0;

        $validated = $this->visit($tree, 'root', 1, $nodeCount, $bindings, $errors);

        return new ValidationResult($validated, $errors);
    }

    /**
     * @param  array<string, mixed>  $node
     * @param  array<string, true>  $bindings
     * @param  array<int, array{path: string, reason: string}>  $errors
     * @return array<string, mixed>|null
     */
    private function visit(array $node, string $path, int $depth, int &$nodeCount, array &$bindings, array &$errors): ?array
    {
        if ($depth > self::MAX_DEPTH) {
            $this->fail($errors, $path, 'depth_budget_exceeded');

            return null;
        }

        $nodeCount++;

        if ($nodeCount > self::MAX_NODES) {
            $this->fail($errors, $path, 'node_budget_exceeded');

            return null;
        }

        $id = $node['id'] ?? null;

        if (! is_string($id) || $id === '') {
            $this->fail($errors, $path, 'id_missing');

            return null;
        }

        $component = $node['component'] ?? null;

        if (! is_string($component) || $component === '') {
            $this->fail($errors, $id, 'component_missing');

            return null;
        }

        if (! Catalog::has($component)) {
            return null;
        }

        $spec = Catalog::components()[$component];

        $props = $this->validateProps($spec, $node['props'] ?? [], $id, $errors);

        if ($props === null) {
            return null;
        }

        if (strlen((string) json_encode($props, JSON_THROW_ON_ERROR)) > self::MAX_PROPS_BYTES) {
            $this->fail($errors, $id, 'props_too_large');

            return null;
        }

        $binding = $this->validateBinding($spec, $node['binding'] ?? null, $id, $bindings, $errors);

        if ($binding === false) {
            return null;
        }

        $meta = $this->validateMeta($node['meta'] ?? [], $id, $errors);

        if ($meta === null) {
            return null;
        }

        $children = [];

        if ($spec->isContainer) {
            foreach (array_values(is_array($node['children'] ?? null) ? $node['children'] : []) as $index => $child) {
                if (! is_array($child)) {
                    $this->fail($errors, $id.'.'.$index, 'child_not_an_object');

                    continue;
                }

                $validatedChild = $this->visit($child, $id.'.'.$index, $depth + 1, $nodeCount, $bindings, $errors);

                if ($validatedChild !== null) {
                    $children[] = $validatedChild;
                }
            }
        }

        return [
            'id' => $id,
            'component' => $component,
            'props' => $props,
            'binding' => $binding,
            'children' => $children,
            'meta' => $meta,
        ];
    }

    /**
     * @param  array<int, array{path: string, reason: string}>  $errors
     * @return array<string, mixed>|null null when the node must be dropped
     */
    private function validateProps(ComponentSpec $spec, mixed $rawProps, string $path, array &$errors): ?array
    {
        if (! is_array($rawProps)) {
            $this->fail($errors, $path, 'props_not_an_object');

            return null;
        }

        $props = [];

        foreach ($spec->props as $name => $definition) {
            $required = (bool) ($definition['required'] ?? false);

            if (! array_key_exists($name, $rawProps)) {
                if ($required) {
                    $this->fail($errors, $path, 'prop_missing:'.$name);

                    return null;
                }

                continue;
            }

            $value = $rawProps[$name];

            if (! $this->propValueIsValid($definition, $value)) {
                $this->fail($errors, $path, 'prop_invalid:'.$name);

                return null;
            }

            $props[$name] = $value;
        }

        return $props;
    }

    /**
     * @param  array{type: string, values?: array<int, string>, required?: bool}  $definition
     */
    private function propValueIsValid(array $definition, mixed $value): bool
    {
        if (! is_scalar($value)) {
            return false;
        }

        if (($definition['type'] ?? 'string') === 'string' && ! is_string($value)) {
            return false;
        }

        if (isset($definition['values'])) {
            return is_string($value) && in_array($value, $definition['values'], true);
        }

        return true;
    }

    /**
     * @param  array<string, true>  $bindings
     * @param  array<int, array{path: string, reason: string}>  $errors
     * @return array{name: string, dataset_id: int|null, params: array<string, mixed>}|null|false
     */
    private function validateBinding(ComponentSpec $spec, mixed $rawBinding, string $path, array &$bindings, array &$errors): array|null|false
    {
        if ($rawBinding === null) {
            return null;
        }

        if (! is_array($rawBinding)) {
            $this->fail($errors, $path, 'binding_not_an_object');

            return false;
        }

        $querySpec = QuerySpec::fromArray($rawBinding);

        if ($querySpec === null || ! in_array($querySpec->name, $spec->bindings, true)) {
            $this->fail($errors, $path, 'binding_not_accepted');

            return false;
        }

        if (! isset($bindings[$querySpec->key()])) {
            if (count($bindings) >= self::MAX_BINDINGS) {
                $this->fail($errors, $path, 'binding_budget_exceeded');

                return false;
            }

            $bindings[$querySpec->key()] = true;
        }

        return $querySpec->toArray();
    }

    /**
     * @param  array<int, array{path: string, reason: string}>  $errors
     * @return array{title: string, hidden: bool, origin: string, section: string}|null
     */
    private function validateMeta(mixed $rawMeta, string $path, array &$errors): ?array
    {
        if (! is_array($rawMeta)) {
            $this->fail($errors, $path, 'meta_not_an_object');

            return null;
        }

        $title = $rawMeta['title'] ?? '';
        $hidden = $rawMeta['hidden'] ?? false;
        $origin = $rawMeta['origin'] ?? 'system';
        $section = $rawMeta['section'] ?? 'overview';

        if (! is_string($title) || mb_strlen($title) > 120) {
            $this->fail($errors, $path, 'meta_title_invalid');

            return null;
        }

        if (! is_bool($hidden)) {
            $this->fail($errors, $path, 'meta_hidden_invalid');

            return null;
        }

        if (! is_string($origin) || ! in_array($origin, self::ORIGINS, true)) {
            $this->fail($errors, $path, 'meta_origin_invalid');

            return null;
        }

        if (! is_string($section) || $section === '') {
            $this->fail($errors, $path, 'meta_section_invalid');

            return null;
        }

        return [
            'title' => $title,
            'hidden' => $hidden,
            'origin' => $origin,
            'section' => $section,
        ];
    }

    /**
     * @param  array<int, array{path: string, reason: string}>  $errors
     */
    private function fail(array &$errors, string $path, string $reason): void
    {
        $errors[] = ['path' => $path, 'reason' => $reason];
    }
}
