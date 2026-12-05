<?php

namespace Tests\Feature;

use App\Models\Dashboard;
use App\Models\Dataset;
use App\Models\Organization;
use App\Models\User;
use App\Services\Dashboard\DashboardGenerator;
use App\Services\Dashboard\SnapshotBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class DatasetDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_dataset_show_serves_its_dashboard_when_generated(): void
    {
        [$organization, $user] = $this->workspace();
        $dataset = Dataset::factory()->create([
            'organization_id' => $organization->id,
            'record_count' => 2,
            'schema_json' => [['name' => 'amount', 'type' => 'number']],
        ]);

        (new DashboardGenerator)->generateForOrganization($organization->id);
        $dashboard = Dashboard::forDataset($organization->id, $dataset->id);
        (new SnapshotBuilder)->buildForDashboard($dashboard);

        $this->actingAs($user)
            ->get(route('datasets.show', $dataset))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Datasets/Show')
                ->has('dashboard.widgets', 1)
                ->where('dashboard.widgets.0.data.record_count', 2));
    }

    public function test_dataset_show_serves_null_dashboard_without_generation(): void
    {
        [$organization, $user] = $this->workspace();
        $dataset = Dataset::factory()->create(['organization_id' => $organization->id]);

        $this->actingAs($user)
            ->get(route('datasets.show', $dataset))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Datasets/Show')
                ->where('dashboard', null));
    }

    /** @return array{Organization, User} */
    private function workspace(): array
    {
        $organization = Organization::factory()->create();
        $user = User::factory()->create([
            'organization_id' => $organization->id,
            'role' => 'admin',
            'email_verified_at' => now(),
            'password' => Hash::make('password'),
        ]);

        return [$organization, $user];
    }
}
