<?php

namespace Tests\Feature\A2ui;

use App\Models\Alert;
use App\Models\Dashboard;
use App\Models\Organization;
use App\Models\User;
use App\Services\A2ui\Translation\WidgetTranslator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ActionTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $user;

    private Dashboard $dashboard;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organization = Organization::factory()->create();
        $this->user = User::factory()->create([
            'organization_id' => $this->organization->id,
            'email_verified_at' => now(),
        ]);
        $this->actingAs($this->user);

        $alerts = [
            'id' => 'w_alerts',
            'template' => 'alerts_feed',
            'title' => 'Alerts',
            'dataset_id' => null,
            'params' => [],
            'origin' => 'generated',
            'hidden' => false,
            'section' => 'overview',
        ];

        $this->dashboard = Dashboard::factory()->create([
            'organization_id' => $this->organization->id,
            'layout' => ['widgets' => [$alerts], 'tree' => WidgetTranslator::toTree([$alerts])],
        ]);
    }

    public function test_acknowledging_an_alert_returns_a_patch_and_audits(): void
    {
        $alert = Alert::factory()->create(['organization_id' => $this->organization->id, 'status' => 'open']);

        $response = $this->postJson(route('dashboard.actions.invoke', 'acknowledge_alert'), ['target' => (string) $alert->id]);

        $response->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonStructure(['patch', 'invalidated_queries']);

        $this->assertSame('acknowledged', $alert->refresh()->status);
        $this->assertDatabaseHas('audit_logs', ['organization_id' => $this->organization->id, 'action' => 'updated']);
    }

    public function test_the_patch_points_at_the_alert_row_in_each_bound_list(): void
    {
        $alert = Alert::factory()->create(['organization_id' => $this->organization->id, 'status' => 'open']);

        $patch = $this->postJson(route('dashboard.actions.invoke', 'acknowledge_alert'), ['target' => (string) $alert->id])
            ->json('patch');

        $this->assertNotEmpty($patch);
        $pointer = array_key_first($patch);

        $this->assertStringStartsWith('/w_alerts/alerts/', $pointer);
        $this->assertStringEndsWith('/status', $pointer);
        $this->assertSame('acknowledged', $patch[$pointer]);
    }

    public function test_cross_organization_alert_is_forbidden_and_unchanged(): void
    {
        $foreign = Alert::factory()->create([
            'organization_id' => Organization::factory()->create()->id,
            'status' => 'open',
        ]);

        $this->postJson(route('dashboard.actions.invoke', 'acknowledge_alert'), ['target' => (string) $foreign->id])
            ->assertForbidden();

        $this->assertSame('open', $foreign->refresh()->status);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_unknown_function_is_rejected_before_a_handler_exists(): void
    {
        $this->postJson(route('dashboard.actions.invoke', 'delete_everything'), ['target' => '1'])->assertNotFound();
    }

    public function test_missing_target_is_a_validation_error(): void
    {
        $this->postJson(route('dashboard.actions.invoke', 'acknowledge_alert'), [])->assertStatus(422);
    }

    public function test_a_non_numeric_target_is_rejected(): void
    {
        $this->postJson(route('dashboard.actions.invoke', 'acknowledge_alert'), ['target' => 'DROP TABLE'])->assertStatus(422);
    }

    public function test_action_requires_authentication(): void
    {
        auth()->logout();

        $this->postJson(route('dashboard.actions.invoke', 'acknowledge_alert'), ['target' => '1'])->assertUnauthorized();
    }
}
