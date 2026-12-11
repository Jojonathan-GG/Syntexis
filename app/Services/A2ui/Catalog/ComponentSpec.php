<?php

namespace App\Services\A2ui\Catalog;

/**
 * One renderable component and the props and data bindings it accepts.
 */
final class ComponentSpec
{
    /**
     * @param  array<string, array{type: string, values?: array<int, string>, required?: bool}>  $props
     * @param  array<int, string>  $bindings  query names this component may bind
     */
    public function __construct(
        public readonly string $name,
        public readonly bool $isContainer,
        public readonly array $props = [],
        public readonly array $bindings = [],
        public readonly bool $isSystemOnly = false,
    ) {}

    /**
     * @return array{name: string, is_container: bool, props: array<string, mixed>, bindings: array<int, string>, system_only: bool}
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'is_container' => $this->isContainer,
            'props' => $this->props,
            'bindings' => $this->bindings,
            'system_only' => $this->isSystemOnly,
        ];
    }
}
