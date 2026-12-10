<?php

namespace App\Services\Ai;

final class ResolvedAiProvider
{
    public function __construct(
        public readonly ?AiService $service,
        public readonly ?string $reason,
    ) {}
}
