<?php

namespace App\Services\A2ui;

/**
 * One renderable region: a component tree plus the data model its components
 * read from, keyed by node id.
 */
final class Surface
{
    /**
     * @param  array<string, mixed>  $tree
     * @param  array<string, array<string, mixed>|null>  $data
     * @param  array<string, string>  $bindings  node id => query key
     */
    public function __construct(
        public readonly string $id,
        public readonly array $tree,
        public readonly array $data,
        public readonly array $bindings,
        public readonly int $catalogVersion,
    ) {}

    /**
     * @return array{id: string, tree: array<string, mixed>, data: array<string, mixed>, bindings: array<string, string>, catalog_version: int}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'tree' => $this->tree,
            'data' => $this->data,
            'bindings' => $this->bindings,
            'catalog_version' => $this->catalogVersion,
        ];
    }
}
