<?php

namespace App\Services\Ai;

final class ResolvedAiProvider
{
    public function __construct(
        public readonly ?AiService $service,
        public readonly ?string $reason,
    ) {}

    /**
     * User-facing message for a non-resolved reason. The single source for
     * every consumer (HTTP controllers, console, curator routes).
     */
    public function message(): string
    {
        return match ($this->reason) {
            'cap_reached' => 'Managed AI quota reached for today — add your own provider in Settings to keep going.',
            'managed_disabled' => 'Managed AI is disabled for this workspace. Configure your own provider in Settings.',
            default => 'AI is not configured yet. Add a provider and API key in Settings → Admin.',
        };
    }
}
