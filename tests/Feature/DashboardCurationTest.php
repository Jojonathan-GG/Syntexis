<?php

namespace Tests\Feature;

use App\Models\Dashboard;
use App\Models\Dataset;
use App\Models\Organization;
use App\Models\User;
use App\Services\Dashboard\SnapshotBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DashboardCurationTest extends TestCase
{
    use RefreshDatabase;

    public function test_confirm_transitions_draft_to_confirmed_and_bumps_version(): void
    {
        [$organization, $user] = $this->workspace();
        $dashboard = $this->dashboard($organization, [$this->widget(1)]);

        $this->actingAs($user)->post(route('dashboard.confirm'))->assertRedirect();

        $this->assertDatabaseHas('dashboards', [
            'id' => $dashboard->id,
            'status' => 'confirmed',
            'version' => 2,
        ]);
    }

    public function test_layout_update_rejects_invalid_widget_and_preserves_layout(): void
    {
        [$organization, $user] = $this->workspace();
        $widget = $this->widget(1);
        $dashboard = $this->dashboard($organization, [$widget]);

        $this->actingAs($user)
            ->patchJson(route('dashboard.layout.update'), ['widgets' => [$this->widget(1, 'nonsense')]])
            ->assertUnprocessable();

        $this->assertSame(['widgets' => [$widget]], $dashboard->fresh()->layout);
    }

    public function test_layout_update_stamps_user_origin_and_bumps_version(): void
    {
        [$organization, $user] = $this->workspace();
        $firstDataset = Dataset::factory()->create(['organization_id' => $organization->id]);
        $secondDataset = Dataset::factory()->create(['organization_id' => $organization->id]);
        $first = $this->widget($firstDataset->id);
        $second = $this->widget($secondDataset->id);
        $dashboard = $this->dashboard($organization, [$first, $second]);
        $editedSecond = array_merge($second, ['title' => 'Updated title']);

        $this->actingAs($user)
            ->patchJson(route('dashboard.layout.update'), ['widgets' => [$editedSecond, $first]])
            ->assertRedirect();

        $updated = $dashboard->fresh();
        $this->assertSame(2, $updated->version);
        $this->assertSame([$second['id'], $first['id']], array_column($updated->widgets(), 'id'));
        $this->assertSame('user', $updated->widgets()[0]['origin']);
    }

    public function test_store_widget_adds_instance_and_snapshot(): void
    {
        [$organization, $user] = $this->workspace();
        $dataset = Dataset::factory()->create([
            'organization_id' => $organization->id,
            'record_count' => 2,
        ]);
        $dashboard = $this->dashboard($organization, []);

        $this->actingAs($user)
            ->post(route('dashboard.widgets.store'), [
                'template' => 'stat_card',
                'title' => 'Total amount',
                'dataset_id' => $dataset->id,
                'params' => ['agg' => 'sum', 'field' => 'amount'],
            ])
            ->assertRedirect();

        $widget = $dashboard->fresh()->widgets()[0];
        $this->assertSame('user', $widget['origin']);
        $this->assertDatabaseHas('dashboard_snapshots', [
            'dashboard_id' => $dashboard->id,
            'key' => SnapshotBuilder::keyFor($widget),
        ]);
    }

    public function test_store_widget_rejects_a_dataset_from_another_organization(): void
    {
        [$organization, $user] = $this->workspace();
        $dashboard = $this->dashboard($organization, []);
        $foreignOrganization = Organization::factory()->create();
        $foreignDataset = Dataset::factory()->create(['organization_id' => $foreignOrganization->id]);

        $this->actingAs($user)
            ->postJson(route('dashboard.widgets.store'), [
                'template' => 'stat_card',
                'title' => 'Foreign data',
                'dataset_id' => $foreignDataset->id,
                'params' => ['agg' => 'sum', 'field' => 'amount'],
            ])
            ->assertUnprocessable();

        $this->assertSame([], $dashboard->fresh()->widgets());
    }

    public function test_destroy_widget_removes_only_that_widget(): void
    {
        [$organization, $user] = $this->workspace();
        $first = $this->widget(1);
        $second = $this->widget(2);
        $dashboard = $this->dashboard($organization, [$first, $second]);

        $this->actingAs($user)
            ->delete(route('dashboard.widgets.destroy', $first['id']))
            ->assertRedirect();

        $this->assertSame([$second['id']], array_column($dashboard->fresh()->widgets(), 'id'));
        $this->assertSame(2, $dashboard->fresh()->version);
    }

    public function test_other_organization_dashboard_is_not_mutable(): void
    {
        [$organization, $user] = $this->workspace();
        $dashboard = $this->dashboard($organization, [$this->widget(1)]);
        [$otherOrganization, $otherUser] = $this->workspace();

        $this->actingAs($otherUser)
            ->post(route('dashboard.confirm'))
            ->assertNotFound();

        $this->assertDatabaseHas('dashboards', [
            'id' => $dashboard->id,
            'organization_id' => $organization->id,
            'status' => 'draft',
            'version' => 1,
        ]);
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
            'version' => 1,
            'layout' => ['widgets' => $widgets],
        ]);
    }

    private function widget(int $datasetId, string $template = 'stat_card'): array
    {
        return [
            'id' => 'w_'.uniqid(),
            'template' => $template,
            'title' => 'Amount total',
            'dataset_id' => $datasetId,
            'params' => ['agg' => 'sum', 'field' => 'amount'],
            'origin' => 'generated',
            'hidden' => false,
            'section' => 'overview',
        ];
    }
}
