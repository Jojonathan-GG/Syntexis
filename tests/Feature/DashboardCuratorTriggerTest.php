<?php

namespace Tests\Feature;

use App\Models\AiSetting;
use App\Models\Dashboard;
use App\Models\DashboardProposal;
use App\Models\Dataset;
use App\Models\Organization;
use App\Services\Dashboard\DashboardGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DashboardCuratorTriggerTest extends TestCase
{
    use RefreshDatabase;

    public function test_generating_the_first_draft_triggers_curation_when_ai_configured(): void
    {
        [$organization, $dataset] = $this->workspaceWithAi();
        $this->fakeCuratorResponse(json_encode(['proposals' => [[
            'op' => 'insert',
            'parent_id' => 'root',
            'index' => 0,
            'node' => [
                'id' => 'n_region',
                'component' => 'table',
                'props' => ['title' => 'Records by region'],
                'binding' => ['name' => 'breakdown', 'dataset_id' => $dataset->id, 'params' => ['field' => 'region', 'agg' => 'count']],
            ],
            'rationale' => 'Your data varies by region.',
        ]]]));

        (new DashboardGenerator)->generateForOrganization($organization->id);

        $proposal = DashboardProposal::withoutGlobalScopes()->where('organization_id', $organization->id)->where('origin', 'ai')->first();
        $this->assertNotNull($proposal, 'Expected the sync curator to create an AI proposal.');
        $this->assertSame('table', $proposal->payload['node']['component']);
    }

    public function test_generation_without_ai_configured_skips_curation(): void
    {
        $organization = Organization::factory()->create();
        Dataset::factory()->create(['organization_id' => $organization->id]);

        (new DashboardGenerator)->generateForOrganization($organization->id);

        $this->assertSame(0, DashboardProposal::withoutGlobalScopes()->where('organization_id', $organization->id)->where('origin', 'ai')->count());
    }

    public function test_curate_command_processes_configured_organizations(): void
    {
        [$organization, $dataset] = $this->workspaceWithAi();
        $unconfigured = Organization::factory()->create();
        Dataset::factory()->create(['organization_id' => $unconfigured->id]);
        $this->fakeCuratorResponse(json_encode(['proposals' => [[
            'op' => 'insert',
            'parent_id' => 'root',
            'index' => 0,
            'node' => [
                'id' => 'n_pick',
                'component' => 'metric',
                'props' => ['label' => 'AI pick'],
                'binding' => ['name' => 'stat_aggregate', 'dataset_id' => $dataset->id, 'params' => ['agg' => 'count']],
            ],
            'rationale' => 'Why.',
        ]]]));

        (new DashboardGenerator)->generateForOrganization($organization->id);
        (new DashboardGenerator)->generateForOrganization($unconfigured->id);

        $this->artisan('dashboard:curate')->assertExitCode(0);
        $this->assertSame(1, DashboardProposal::withoutGlobalScopes()->where('organization_id', $organization->id)->where('origin', 'ai')->count(), 'debug: proposals after command');

        $this->assertSame(1, DashboardProposal::withoutGlobalScopes()->where('organization_id', $organization->id)->where('origin', 'ai')->count());
        $this->assertSame(0, DashboardProposal::withoutGlobalScopes()->where('organization_id', $unconfigured->id)->where('origin', 'ai')->count());
    }

    public function test_provider_error_does_not_break_generation(): void
    {
        $organization = Organization::factory()->create();
        AiSetting::factory()->create([
            'organization_id' => $organization->id,
            'is_enabled' => true,
            'api_key' => 'k',
            'base_url' => 'https://api.test/v1',
            'model' => 'm',
        ]);
        Dataset::factory()->create(['organization_id' => $organization->id]);
        Http::fake(['*' => Http::response(['error' => ['message' => 'boom']], 500)]);

        (new DashboardGenerator)->generateForOrganization($organization->id);

        $this->assertSame('draft', Dashboard::centralFor($organization->id)->status);
        $this->assertSame(0, DashboardProposal::withoutGlobalScopes()->where('organization_id', $organization->id)->where('origin', 'ai')->count());
    }

    /** @return array{0: Organization, 1: Dataset} */
    private function workspaceWithAi(): array
    {
        $organization = Organization::factory()->create();
        AiSetting::factory()->create([
            'organization_id' => $organization->id,
            'is_enabled' => true,
            'api_key' => 'k',
            'base_url' => 'https://api.test/v1',
            'model' => 'm',
        ]);
        $dataset = Dataset::factory()->create(['organization_id' => $organization->id]);

        return [$organization, $dataset];
    }

    private function fakeCuratorResponse(string $body): void
    {
        Http::fake([
            'https://api.test/v1/chat/completions' => Http::response([
                'choices' => [['message' => ['content' => $body]]],
            ], 200),
        ]);
    }
}
