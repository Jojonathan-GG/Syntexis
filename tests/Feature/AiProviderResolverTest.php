<?php

namespace Tests\Feature;

use App\Models\AiSetting;
use App\Models\AiUsageLog;
use App\Models\Organization;
use App\Services\Ai\AiProviderResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AiProviderResolverTest extends TestCase
{
    use RefreshDatabase;

    private function enableManaged(): void
    {
        config([
            'ai.managed.enabled' => true,
            'ai.managed.account_id' => 'acct123',
            'ai.managed.api_token' => 'cf-token',
            'ai.managed.daily_request_cap' => 25,
        ]);
    }

    public function test_byok_wins_over_managed_and_is_not_capped(): void
    {
        $this->enableManaged();
        $setting = AiSetting::factory()->create(['api_key' => 'sk-secret', 'is_enabled' => true]);

        AiUsageLog::factory()->count(99)->create([
            'organization_id' => $setting->organization_id,
            'source' => 'managed',
        ]);

        $resolved = (new AiProviderResolver)->resolveWithReason($setting->organization_id);

        $this->assertSame('byok', $resolved->service?->source());
        $this->assertNull($resolved->reason);
    }

    public function test_managed_fallback_when_no_byok(): void
    {
        $this->enableManaged();
        $organization = Organization::factory()->create();

        $resolved = (new AiProviderResolver)->resolveWithReason($organization->id);

        $this->assertSame('managed', $resolved->service?->source());
        $this->assertNull($resolved->reason);
    }

    public function test_cap_reached_returns_cap_reached_reason(): void
    {
        $this->enableManaged();
        config(['ai.managed.daily_request_cap' => 2]);
        $organization = Organization::factory()->create();

        AiUsageLog::factory()->count(2)->create([
            'organization_id' => $organization->id,
            'source' => 'managed',
        ]);

        $resolved = (new AiProviderResolver)->resolveWithReason($organization->id);

        $this->assertNull($resolved->service);
        $this->assertSame('cap_reached', $resolved->reason);
    }

    public function test_error_rows_count_toward_cap(): void
    {
        $this->enableManaged();
        config(['ai.managed.daily_request_cap' => 1]);
        $organization = Organization::factory()->create();

        AiUsageLog::factory()->create([
            'organization_id' => $organization->id,
            'source' => 'managed',
            'status' => 'error',
        ]);

        $this->assertSame('cap_reached', (new AiProviderResolver)->resolveWithReason($organization->id)->reason);
    }

    public function test_yesterday_usage_does_not_count(): void
    {
        $this->enableManaged();
        config(['ai.managed.daily_request_cap' => 1]);
        $organization = Organization::factory()->create();

        AiUsageLog::factory()->create([
            'organization_id' => $organization->id,
            'source' => 'managed',
            'created_at' => now()->subDay(),
        ]);

        $resolved = (new AiProviderResolver)->resolveWithReason($organization->id);

        $this->assertNotNull($resolved->service);
        $this->assertSame(1, (new AiProviderResolver)->remainingToday($organization->id));
    }

    public function test_managed_disabled_opts_out_even_with_managed_available(): void
    {
        $this->enableManaged();
        $organization = Organization::factory()->create();
        AiSetting::factory()->create(['organization_id' => $organization->id, 'managed_disabled' => true]);

        $resolved = (new AiProviderResolver)->resolveWithReason($organization->id);

        $this->assertNull($resolved->service);
        $this->assertSame('managed_disabled', $resolved->reason);
    }

    public function test_not_configured_when_no_managed_and_no_byok(): void
    {
        config(['ai.managed.enabled' => false]);
        $organization = Organization::factory()->create();

        $resolved = (new AiProviderResolver)->resolveWithReason($organization->id);

        $this->assertNull($resolved->service);
        $this->assertSame('not_configured', $resolved->reason);
    }
}
