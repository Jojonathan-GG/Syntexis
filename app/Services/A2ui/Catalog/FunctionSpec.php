<?php

namespace App\Services\A2ui\Catalog;

/**
 * One action a rendered surface may call back into the server with.
 */
final class FunctionSpec
{
    /**
     * @param  array<string, array{type: string, required?: bool}>  $arguments
     */
    public function __construct(
        public readonly string $name,
        public readonly array $arguments = [],
        public readonly bool $requiresUserActivation = false,
    ) {}

    /**
     * @return array{name: string, arguments: array<string, mixed>, requires_user_activation: bool}
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'arguments' => $this->arguments,
            'requires_user_activation' => $this->requiresUserActivation,
        ];
    }
}
