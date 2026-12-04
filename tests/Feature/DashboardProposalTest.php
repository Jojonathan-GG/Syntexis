<?php

namespace Tests\Feature;

use App\Models\Dashboard;
use App\Models\DashboardProposal;
use App\Models\DashboardSnapshot;
use App\Models\Organization;
use App\Models\User;
use App\Services\Dashboard\SnapshotBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DashboardProposalTest extends TestCase
{
    use RefreshDatabase;

    public function test_accepting_a_proposal_appends_the_widget(): void
    {
        [$organization, $user] = $this->workspace();
        $widget = $this->widget();
        $dashboard = $this->dashboard($organization, []);
        $proposal = $this->proposal($organization, $dashboard, $widget);

        $this->actingAs($user)
            ->post(route('dashboard.proposals.accept', $proposal))
            ->assertRedirect();

        $acceptedWidget = $dashboard->fresh()->widgets()[0];
        $this->assertSame('ai_accepted', $acceptedWidget['origin']);
        $this->assertSame($widget['id'], $acceptedWidget['id']);
        $this->assertSame('accepted', $proposal->fresh()->status);
        $this->assertSame(2, $dashboard->fresh()->version);
        $this->assertDatabaseHas('dashboard_snapshots', [
            'dashboard_id' => $dashboard->id,
            'key' => SnapshotBuilder::keyFor($acceptedWidget),
        ]);
    }

    public function test_accepting_an_already_accepted_proposal_is_rejected(): void
    {
        [$organization, $user] = $this->workspace();
        $dashboard = $this->dashboard($organization, []);
        $proposal = $this->proposal($organization, $dashboard, $this->widget());
        $this->actingAs($user)->post(route('dashboard.proposals.accept', $proposal))->assertRedirect();
        $countAfterFirstAcceptance = count($dashboard->fresh()->widgets());

        $this->post(route('dashboard.proposals.accept', $proposal))->assertNotFound();

        $this->assertSame($countAfterFirstAcceptance, count($dashboard->fresh()->widgets()));
    }

    public function test_dismissing_keeps_layout_and_marks_dismissed(): void
    {
        [$organization, $user] = $this->workspace();
        $dashboard = $this->dashboard($organization, [$this->widget()]);
        $layoutBefore = $dashboard->layout;
        $proposal = $this->proposal($organization, $dashboard, $this->widget());

        $this->actingAs($user)
            ->post(route('dashboard.proposals.dismiss', $proposal))
            ->assertRedirect();

        $this->assertSame('dismissed', $proposal->fresh()->status);
        $this->assertSame($layoutBefore, $dashboard->fresh()->layout);
        $this->assertSame(0, DashboardSnapshot::where('dashboard_id', $dashboard->id)->count());
    }

    public function test_foreign_organization_proposal_is_not_accessible(): void
    {
        [$organization, $user] = $this->workspace();
        $dashboard = $this->dashboard($organization, []);
        $proposal = $this->proposal($organization, $dashboard, $this->widget());
        [, $foreignUser] = $this->workspace();

        $this->actingAs($foreignUser)
            ->post(route('dashboard.proposals.accept', $proposal->id))
            ->assertNotFound();

        $this->assertSame('pending', $proposal->fresh()->status);
        $this->assertSame([], $dashboard->fresh()->widgets());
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

    private function dashboard(Organization $organization, array $widgets): Dashboard
    {
        return Dashboard::factory()->create([
            'organization_id' => $organization->id,
            'scope' => 'central',
            'dataset_id' => null,
            'status' => 'confirmed',
            'version' => 1,
            'layout' => ['widgets' => $widgets],
        ]);
    }

    private function proposal(Organization $organization, Dashboard $dashboard, array $widget): DashboardProposal
    {
        return DashboardProposal::factory()->create([
            'organization_id' => $organization->id,
            'dashboard_id' => $dashboard->id,
            'kind' => 'widget',
            'origin' => 'engine',
            'payload' => $widget,
            'rationale' => 'Generated from your data.',
            'status' => 'pending',
        ]);
    }

    private function widget(): array
    {
        return [
            'id' => 'w_abc123def4567',
            'template' => 'pipeline_stats',
            'title' => 'Pipeline health',
            'dataset_id' => null,
            'params' => [],
            'origin' => 'generated',
            'hidden' => false,
            'section' => 'overview',
        ];
    }
}
