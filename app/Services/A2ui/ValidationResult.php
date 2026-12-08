<?php

namespace App\Services\A2ui;

/**
 * The outcome of validating a component tree.
 *
 * A tree that survives is still renderable even when errors were recorded:
 * rejection is per node, and siblings of a rejected node are kept.
 */
final class ValidationResult
{
    /**
     * @param  array<string, mixed>|null  $tree
     * @param  array<int, array{path: string, reason: string}>  $errors
     */
    public function __construct(
        private readonly ?array $tree,
        private readonly array $errors = [],
    ) {}

    /**
     * @return array<string, mixed>|null
     */
    public function tree(): ?array
    {
        return $this->tree;
    }

    /**
     * @return array<int, array{path: string, reason: string}>
     */
    public function errors(): array
    {
        return $this->errors;
    }

    public function isValid(): bool
    {
        return $this->errors === [];
    }
}
