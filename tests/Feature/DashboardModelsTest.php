<?php

namespace Tests\Feature;

use App\Models\Dashboard;
use App\Models\DashboardProposal;
use App\Models\DashboardSnapshot;
use App\Models\Dataset;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DashboardModelsTest extends TestCase
{
    use RefreshDatabase;

    private function userFor(Organization $organization): User
    {
        return User::factory()->create([
            'organization_id' => $organization->id,
            'role' => 'admin',
            'email_verified_at' => now(),
            'password' => Hash::make('password'),
        ]);
    }

    public function test_central_dashboard_can_be_stored_and_read_back(): void
    {
        $organization = Organization::factory()->create();
        $this->actingAs($this->userFor($organization));

        Dashboard::create([
            'scope' => 'central',
            'dataset_id' => null,
            'status' => 'draft',
            'version' => 1,
            'layout' => ['widgets' => [['id' => 'w_abc', 'template' => 'stat_card']]],
        ]);

        $dashboard = Dashboard::centralFor($organization->id);

        $this->assertNotNull($dashboard);
        $this->assertSame('central', $dashboard->scope);
        $this->assertSame('stat_card', $dashboard->widgets()[0]['template']);
    }

    public function test_dataset_dashboard_helper_scopes_by_dataset(): void
    {
        $organization = Organization::factory()->create();
        $this->actingAs($this->userFor($organization));

        $firstDataset = Dataset::factory()->create(['organization_id' => $organization->id]);
        $secondDataset = Dataset::factory()->create(['organization_id' => $organization->id]);

        $first = Dashboard::create(['scope' => 'dataset', 'dataset_id' => $firstDataset->id, 'status' => 'draft', 'version' => 1, 'layout' => ['widgets' => []]]);
        Dashboard::create(['scope' => 'dataset', 'dataset_id' => $secondDataset->id, 'status' => 'draft', 'version' => 1, 'layout' => ['widgets' => []]]);

        $found = Dashboard::forDataset($organization->id, $firstDataset->id);

        $this->assertNotNull($found);
        $this->assertSame($first->id, $found->id);
        $this->assertNull(Dashboard::forDataset($organization->id, 999999));
    }

    public function test_proposal_belongs_to_dashboard(): void
    {
        $organization = Organization::factory()->create();
        $this->actingAs($this->userFor($organization));
        $dashboard = Dashboard::factory()->create(['organization_id' => $organization->id]);

        $proposal = DashboardProposal::create([
            'dashboard_id' => $dashboard->id,
            'kind' => 'widget',
            'origin' => 'engine',
            'payload' => ['template' => 'stat_card'],
            'status' => 'pending',
        ]);

        $this->assertSame($dashboard->id, $proposal->dashboard->id);
        $this->assertSame('stat_card', $proposal->payload['template']);
    }

    public function test_snapshots_unique_per_dashboard_and_key(): void
    {
        $organization = Organization::factory()->create();
        $this->actingAs($this->userFor($organization));
        $dashboard = Dashboard::factory()->create(['organization_id' => $organization->id]);

        DashboardSnapshot::create([
            'dashboard_id' => $dashboard->id,
            'dataset_id' => null,
            'key' => 'stat_card:3:abc',
            'data' => ['value' => 1],
            'computed_at' => now(),
        ]);

        $this->expectException(UniqueConstraintViolationException::class);

        DashboardSnapshot::create([
            'dashboard_id' => $dashboard->id,
            'dataset_id' => null,
            'key' => 'stat_card:3:abc',
            'data' => ['value' => 2],
            'computed_at' => now(),
        ]);
    }
}
