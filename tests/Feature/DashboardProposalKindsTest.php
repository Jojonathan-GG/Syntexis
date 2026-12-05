<?php

namespace Tests\Feature;

use App\Models\Dashboard;
use App\Models\DashboardProposal;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DashboardProposalKindsTest extends TestCase
{
    use RefreshDatabase;

    public function test_accepting_a_retitle_proposal_renames_the_widget(): void
    {
        [$organization, $user] = $this->workspace();
        $dashboard = $this->dashboard($organization, [$this->widget('amount total')]);
        $proposal = $this->proposal($organization, $dashboard, 'retitle', [
            'target_title' => 'amount total',
            'title' => 'Revenue',
        ]);

        $this->actingAs($user)
            ->post(route('dashboard.proposals.accept', $proposal))
            ->assertRedirect();

        $this->assertSame('Revenue', $dashboard->fresh()->widgets()[0]['title']);
        $this->assertSame('accepted', $proposal->fresh()->status);
        $this->assertSame(2, $dashboard->fresh()->version);
        $this->assertCount(1, $dashboard->fresh()->widgets());
    }

    public function test_accepting_a_reorder_proposal_moves_the_widget(): void
    {
        [$organization, $user] = $this->workspace();
        $dashboard = $this->dashboard($organization, [
            $this->widget('Alpha'),
            $this->widget('Beta'),
            $this->widget('Gamma'),
        ]);
        $proposal = $this->proposal($organization, $dashboard, 'reorder', [
            'target_title' => 'Alpha',
            'position' => 2,
        ]);

        $this->actingAs($user)
            ->post(route('dashboard.proposals.accept', $proposal))
            ->assertRedirect();

        $titles = array_map(fn (array $widget): string => $widget['title'], $dashboard->fresh()->widgets());
        $this->assertSame(['Beta', 'Gamma', 'Alpha'], $titles);
        $this->assertSame(2, $dashboard->fresh()->version);
    }

    public function test_accepting_a_retitle_proposal_without_a_matching_widget_dismisses_it(): void
    {
        [$organization, $user] = $this->workspace();
        $dashboard = $this->dashboard($organization, [$this->widget('amount total')]);
        $layoutBefore = $dashboard->layout;
        $proposal = $this->proposal($organization, $dashboard, 'retitle', [
            'target_title' => 'Ghost widget',
            'title' => 'Revenue',
        ]);

        $this->actingAs($user)
            ->post(route('dashboard.proposals.accept', $proposal))
            ->assertRedirect();

        $this->assertSame('dismissed', $proposal->fresh()->status);
        $this->assertSame($layoutBefore, $dashboard->fresh()->layout);
        $this->assertSame(1, $dashboard->fresh()->version);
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

    private function proposal(Organization $organization, Dashboard $dashboard, string $kind, array $payload): DashboardProposal
    {
        return DashboardProposal::factory()->create([
            'organization_id' => $organization->id,
            'dashboard_id' => $dashboard->id,
            'kind' => $kind,
            'origin' => 'ai',
            'payload' => $payload,
            'rationale' => 'Suggested by AI.',
            'status' => 'pending',
        ]);
    }

    private function widget(string $title): array
    {
        return [
            'id' => 'w_'.uniqid(),
            'template' => 'stat_card',
            'title' => $title,
            'dataset_id' => null,
            'params' => ['agg' => 'count'],
            'origin' => 'generated',
            'hidden' => false,
            'section' => 'overview',
        ];
    }
}
