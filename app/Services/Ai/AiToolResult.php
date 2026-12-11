<?php

namespace App\Services\Ai;

use App\Services\A2ui\Surface;

/**
 * The payload a tool returns when it produced a renderable surface alongside
 * its normal result.
 */
final class AiToolResult
{
    /**
     * @param  array<string, mixed>  $payload  a compact result the model can read
     */
    public function __construct(
        private readonly Surface $surface,
        private readonly array $payload = [],
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function withSurface(Surface $surface, array $payload = []): self
    {
        return new self($surface, $payload);
    }

    /**
     * The payload comes first: tool results are truncated for the model, and a
     * rendered surface is large enough to push a trailing payload out of view.
     *
     * @return array{result: array<string, mixed>, surface: array<string, mixed>, rendered: bool}
     */
    public function toArray(): array
    {
        return [
            'result' => $this->payload,
            'surface' => $this->surface->toArray(),
            'rendered' => true,
        ];
    }
}
