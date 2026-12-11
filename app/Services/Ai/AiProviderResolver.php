<?php

namespace App\Services\Ai;

use App\Models\AiSetting;
use App\Models\AiUsageLog;
use App\Models\Organization;
use App\Services\Dashboard\AiDashboardCuratorAiResolver;

/**
 * Single resolution point for every AI consumer: BYOK first, explicit
 * managed opt-out second, managed AI under the daily cap third.
 */
class AiProviderResolver implements AiDashboardCuratorAiResolver
{
    public function resolve(?int $organizationId = null): ?AiService
    {
        return $this->resolveWithReason($organizationId)->service;
    }

    public function resolveWithReason(?int $organizationId = null): ResolvedAiProvider
    {
        $organizationId ??= Organization::currentId();

        if ($organizationId === null) {
            return new ResolvedAiProvider(null, 'not_configured');
        }

        // 1. BYOK wins when present and fully configured. No cap, no fallback.
        $byok = AiService::forOrganization($organizationId);

        if ($byok->isConfigured()) {
            return new ResolvedAiProvider($byok, null);
        }

        // 2. Explicit opt-out: this org refuses managed AI.
        if ($this->managedDisabled($organizationId)) {
            return new ResolvedAiProvider(null, 'managed_disabled');
        }

        $managed = AiService::managed();

        if ($managed === null) {
            return new ResolvedAiProvider(null, 'not_configured');
        }

        // 3/4. Managed AI, gated by the hard daily cap.
        if ($this->remainingToday($organizationId) <= 0) {
            return new ResolvedAiProvider(null, 'cap_reached');
        }

        return new ResolvedAiProvider($managed, null);
    }

    public function managedAvailable(): bool
    {
        return AiService::managed() !== null;
    }

    public function managedDisabled(?int $organizationId = null): bool
    {
        $organizationId ??= Organization::currentId();

        if ($organizationId === null) {
            return false;
        }

        return AiSetting::withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->where('managed_disabled', true)
            ->exists();
    }

    public function managedUsedToday(int $organizationId): int
    {
        return AiUsageLog::withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->where('source', 'managed')
            ->where('created_at', '>=', now()->startOfDay())
            ->count();
    }

    public function remainingToday(int $organizationId): int
    {
        $cap = max(0, (int) config('ai.managed.daily_request_cap', 25));

        return max(0, $cap - $this->managedUsedToday($organizationId));
    }
}
