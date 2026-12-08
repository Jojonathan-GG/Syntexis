<?php

namespace Tests\Feature;

use App\Models\Dashboard;
use App\Models\DashboardProposal;
use App\Models\DashboardSnapshot;
use App\Models\Dataset;
use App\Models\Organization;
use App\Models\User;
use App\Services\Dashboard\SnapshotBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class DashboardPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_serves_generated_draft_with_widget_data(): void
    {
        [$organization, $user] = $this->workspace();
        $dataset = Dataset::factory()->create([
            'organization_id' => $organization->id,
            'record_count' => 3,
        ]);
        $widget = $this->widget($dataset->id);
        $dashboard = $this->dashboard($organization, [$widget]);
        DashboardSnapshot::create([
            'organization_id' => $organization->id,
            'dashboard_id' => $dashboard->id,
            'dataset_id' => $dataset->id,
            'key' => $this->snapshotKey($widget),
            'data' => ['value' => 600, 'series' => [100, 200, 300]],
            'computed_at' => now(),
        ]);

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Dashboard')
                ->where('dashboard.status', 'draft')
                ->has('dashboard.widgets', 1)
                ->where('dashboard.widgets.0.data.value', 600)
                ->where('datasets.0.id', $dataset->id));
    }

    public function test_serves_null_dashboard_when_nothing_generated(): void
    {
        [$organization, $user] = $this->workspace();

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Dashboard')
                ->where('dashboard', null)
                ->where('proposals', [])
                ->where('datasets', []));
    }

    public function test_serves_pending_proposals_but_not_dismissed_ones(): void
    {
        [$organization, $user] = $this->workspace();
        $dashboard = $this->dashboard($organization, []);
        $payload = $this->widget(77);
        DashboardProposal::factory()->create([
            'organization_id' => $organization->id,
            'dashboard_id' => $dashboard->id,
            'payload' => $payload,
            'status' => 'pending',
        ]);
        DashboardProposal::factory()->create([
            'organization_id' => $organization->id,
            'dashboard_id' => $dashboard->id,
            'payload' => $this->widget(88),
            'status' => 'dismissed',
        ]);

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('proposals', 1)
                ->where('proposals.0.payload.template', 'stat_card')
                ->where('proposals.0.payload.dataset_id', 77));
    }

    public function test_draft_dashboard_page_holds_review_and_proposal_markers(): void
    {
        [$organization, $user] = $this->workspace();
        $dashboard = $this->dashboard($organization, [$this->widget(501)]);
        DashboardProposal::factory()->create([
            'organization_id' => $organization->id,
            'dashboard_id' => $dashboard->id,
            'payload' => $this->widget(502),
            'status' => 'pending',
        ]);

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('dashboard.status', 'draft')
                ->has('proposals', 1));
    }

    public function test_widgets_for_deleted_dataset_are_served_with_null_data(): void
    {
        [$organization, $user] = $this->workspace();
        $dataset = Dataset::factory()->create(['organization_id' => $organization->id]);
        $widget = $this->widget($dataset->id);
        $dashboard = $this->dashboard($organization, [$widget]);
        Dataset::withoutGlobalScopes()->whereKey($dataset->id)->delete();

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('dashboard.widgets.0.data', null));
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

    /** @param array<int, array<string, mixed>> $widgets */
    private function dashboard(Organization $organization, array $widgets): Dashboard
    {
        return Dashboard::factory()->create([
            'organization_id' => $organization->id,
            'scope' => 'central',
            'dataset_id' => null,
            'status' => 'draft',
            'layout' => ['widgets' => $widgets],
        ]);
    }

    private function widget(int $datasetId): array
    {
        return [
            'id' => 'w_'.uniqid(),
            'template' => 'stat_card',
            'title' => 'Amount total',
            'dataset_id' => $datasetId,
            'params' => ['agg' => 'sum', 'field' => 'amount'],
            'origin' => 'generated',
            'hidden' => false,
            'section' => 'overview',
        ];
    }

    private function snapshotKey(array $widget): string
    {
        return SnapshotBuilder::keyFor($widget);
    }
}
