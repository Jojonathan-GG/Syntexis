<?php

namespace App\Services\Ai;

use App\Services\A2ui\Surface;

/**
 * The payload a tool returns when it produced a renderable surface alongside
 * its normal result.
 */
final class AiToolResult
{
    public function __construct(private readonly Surface $surface) {}

    public static function withSurface(Surface $surface): self
    {
        return new self($surface);
    }

    /**
     * @return array{surface: array<string, mixed>, rendered: bool}
     */
    public function toArray(): array
    {
        return [
            'surface' => $this->surface->toArray(),
            'rendered' => true,
        ];
    }
}
