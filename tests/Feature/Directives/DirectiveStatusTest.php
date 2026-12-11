<?php

namespace Tests\Feature\Directives;

use App\Models\Dataset;
use App\Models\Directive;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DirectiveStatusTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_member_can_dismiss_a_directive(): void
    {
        [$user, $directive] = $this->context();

        $this->actingAs($user)
            ->patch(route('directives.update', $directive), ['status' => 'dismissed'])
            ->assertRedirect();

        $this->assertSame('dismissed', $directive->fresh()->status);
    }

    public function test_a_member_can_mark_a_directive_done(): void
    {
        [$user, $directive] = $this->context();

        $this->actingAs($user)
            ->patch(route('directives.update', $directive), ['status' => 'done'])
            ->assertRedirect();

        $this->assertSame('done', $directive->fresh()->status);
    }

    public function test_a_directive_from_another_workspace_is_not_found(): void
    {
        [$user] = $this->context();

        $otherOrganization = Organization::factory()->create();
        $foreign = Directive::factory()->create([
            'organization_id' => $otherOrganization->id,
            'dataset_id' => Dataset::factory()->create(['organization_id' => $otherOrganization->id])->id,
        ]);

        $this->actingAs($user)
            ->patch(route('directives.update', $foreign), ['status' => 'dismissed'])
            ->assertNotFound();

        $this->assertSame('new', $foreign->fresh()->status);
    }

    public function test_an_invalid_status_is_rejected(): void
    {
        [$user, $directive] = $this->context();

        $this->actingAs($user)
            ->patch(route('directives.update', $directive), ['status' => 'archived'])
            ->assertSessionHasErrors('status');

        $this->assertSame('new', $directive->fresh()->status);
    }

    /**
     * @return array{0: User, 1: Directive}
     */
    private function context(): array
    {
        $organization = Organization::factory()->create();
        $user = User::factory()->create([
            'organization_id' => $organization->id,
            'role' => 'admin',
            'email_verified_at' => now(),
            'password' => Hash::make('password'),
        ]);
        $dataset = Dataset::factory()->create(['organization_id' => $organization->id]);
        $directive = Directive::factory()->create([
            'organization_id' => $organization->id,
            'dataset_id' => $dataset->id,
        ]);

        return [$user, $directive];
    }
}
