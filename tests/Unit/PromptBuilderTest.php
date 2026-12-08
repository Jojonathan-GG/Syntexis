<?php

namespace Tests\Unit;

use App\Models\Dashboard;
use App\Models\DashboardProposal;
use App\Models\Dataset;
use App\Models\Organization;
use App\Services\A2ui\Catalog;
use App\Services\Dashboard\PromptBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PromptBuilderTest extends TestCase
{
    use RefreshDatabase;

    public function test_build_returns_system_and_user_prompts(): void
    {
        $organization = Organization::factory()->create();
        $dataset = Dataset::factory()->create([
            'organization_id' => $organization->id,
            'schema_json' => [
                ['name' => 'amount', 'type' => 'number'],
                ['name' => 'region', 'type' => 'string'],
            ],
        ]);

        $prompts = (new PromptBuilder)->build($organization->id);

        $this->assertArrayHasKey('system', $prompts);
        $this->assertArrayHasKey('user', $prompts);
        $this->assertIsString($prompts['system']);
        $this->assertIsString($prompts['user']);

        $payload = json_decode($prompts['user'], true);
        $this->assertSame($dataset->name, $payload['datasets'][0]['name']);
        $this->assertSame([], $payload['current_widgets']);
        $this->assertSame([], $payload['recent_proposals']);

        $this->assertArrayHasKey('catalog', $payload);
        $this->assertSame(Catalog::VERSION, $payload['catalog']['version']);
        $this->assertArrayHasKey('metric', $payload['catalog']['components']);
        $this->assertSame(['stat_aggregate'], $payload['catalog']['components']['metric']['bindings']);
        $this->assertArrayHasKey('acknowledge_alert', $payload['catalog']['functions']);
    }

    public function test_build_includes_current_widgets_and_recent_proposals(): void
    {
        $organization = Organization::factory()->create();
        $dataset = Dataset::factory()->create(['organization_id' => $organization->id]);
        $dashboard = Dashboard::factory()->create([
            'organization_id' => $organization->id,
            'layout' => ['widgets' => [[
                'id' => 'w_abc',
                'template' => 'stat_card',
                'title' => 'amount total',
                'dataset_id' => $dataset->id,
                'params' => ['agg' => 'sum', 'field' => 'amount'],
                'origin' => 'generated',
                'hidden' => false,
                'section' => 'overview',
            ]]],
        ]);
        DashboardProposal::factory()->create([
            'organization_id' => $organization->id,
            'dashboard_id' => $dashboard->id,
            'status' => 'dismissed',
            'rationale' => 'Dismissed idea.',
        ]);
        DashboardProposal::factory()->create([
            'organization_id' => $organization->id,
            'dashboard_id' => $dashboard->id,
            'status' => 'pending',
            'rationale' => 'Pending idea.',
        ]);
        DashboardProposal::factory()->create([
            'organization_id' => $organization->id,
            'dashboard_id' => $dashboard->id,
            'status' => 'accepted',
            'rationale' => 'Accepted idea.',
        ]);

        $payload = json_decode((new PromptBuilder)->build($organization->id)['user'], true);

        $this->assertSame('stat_card', $payload['current_widgets'][0]['template']);
        $this->assertSame('amount total', $payload['current_widgets'][0]['title']);

        $this->assertCount(2, $payload['recent_proposals']);
        $this->assertSame('Pending idea.', $payload['recent_proposals'][0]['rationale']);
        $this->assertSame('Dismissed idea.', $payload['recent_proposals'][1]['rationale']);
    }

    public function test_build_respects_recent_proposal_cap(): void
    {
        $organization = Organization::factory()->create();
        $dashboard = Dashboard::factory()->create(['organization_id' => $organization->id]);

        foreach (range(1, 7) as $index) {
            DashboardProposal::factory()->create([
                'organization_id' => $organization->id,
                'dashboard_id' => $dashboard->id,
                'status' => 'dismissed',
                'rationale' => 'Idea '.$index,
            ]);
        }

        $payload = json_decode((new PromptBuilder)->build($organization->id)['user'], true);

        $this->assertCount(5, $payload['recent_proposals']);
    }

    public function test_build_for_dataset_limits_datasets(): void
    {
        $organization = Organization::factory()->create();
        Dataset::factory()->create(['organization_id' => $organization->id, 'name' => 'First']);
        $second = Dataset::factory()->create(['organization_id' => $organization->id, 'name' => 'Second']);

        $payload = json_decode((new PromptBuilder)->buildForDataset($organization->id, $second->id)['user'], true);

        $this->assertCount(1, $payload['datasets']);
        $this->assertSame('Second', $payload['datasets'][0]['name']);
    }
}
