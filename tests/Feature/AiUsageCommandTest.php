<?php

namespace Tests\Feature;

use App\Models\AiUsageLog;
use App\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AiUsageCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_usage_command_reports_requests_and_errors_per_organization(): void
    {
        $organization = Organization::factory()->create([
            'name' => 'Acme Workspace',
            'slug' => 'acme-'.uniqid(),
        ]);

        AiUsageLog::create([
            'organization_id' => $organization->id,
            'kind' => 'chat',
            'status' => 'ok',
            'duration_ms' => 120,
        ]);

        AiUsageLog::create([
            'organization_id' => $organization->id,
            'kind' => 'analyze',
            'status' => 'error',
            'duration_ms' => 80,
            'error' => 'Rejected',
        ]);

        $this->artisan('ai:usage')
            ->expectsOutputToContain('Acme Workspace: 2 requests, 1 error(s)')
            ->assertSuccessful();
    }

    public function test_usage_command_reports_when_there_is_no_activity(): void
    {
        $this->artisan('ai:usage')
            ->expectsOutputToContain('No AI usage')
            ->assertSuccessful();
    }
}
