<?php

namespace Tests\Feature;

use App\Models\AiUsageLog;
use App\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AiUsagePruneCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_prune_deletes_logs_older_than_the_retention_window(): void
    {
        $organization = Organization::factory()->create();

        $old = AiUsageLog::create([
            'organization_id' => $organization->id,
            'kind' => 'chat',
            'status' => 'ok',
            'duration_ms' => 10,
        ]);
        $old->forceFill(['created_at' => now()->subDays(40)])->save();

        $recent = AiUsageLog::create([
            'organization_id' => $organization->id,
            'kind' => 'chat',
            'status' => 'ok',
            'duration_ms' => 10,
        ]);

        $this->artisan('ai:prune-usage', ['--days' => 30])->assertSuccessful();

        $this->assertDatabaseMissing('ai_usage_logs', ['id' => $old->id]);
        $this->assertDatabaseHas('ai_usage_logs', ['id' => $recent->id]);
    }
}
