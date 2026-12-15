<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegistrationRolesTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_makes_the_founder_an_admin_on_a_free_ledger_coloured_workspace(): void
    {
        $this->post('/register', [
            'name' => 'Dana Okafor',
            'email' => 'dana@example.test',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertRedirect(route('dashboard', absolute: false));

        $user = User::where('email', 'dana@example.test')->firstOrFail();

        $this->assertSame('admin', $user->role, 'The first user of a new workspace must be an admin.');
        $this->assertSame('#D6462F', $user->avatar_color);
        $this->assertSame('free', $user->organization->plan);
        $this->assertSame('#D6462F', $user->organization->brand_color);
    }

    public function test_legacy_plan_and_colour_values_are_backfilled(): void
    {
        $organization = Organization::factory()->create(['plan' => 'growth', 'brand_color' => '#6366f1']);
        $user = User::factory()->create(['organization_id' => $organization->id, 'avatar_color' => '#6366f1']);

        ($this->backfillMigration())->up();

        $this->assertSame('free', $organization->fresh()->plan);
        $this->assertSame('#D6462F', $organization->fresh()->brand_color);
        $this->assertSame('#D6462F', $user->fresh()->avatar_color);
    }

    public function test_a_workspace_without_an_admin_gets_its_founder_promoted(): void
    {
        $organization = Organization::factory()->create();
        $founder = User::factory()->create(['organization_id' => $organization->id, 'role' => 'viewer']);
        $later = User::factory()->create(['organization_id' => $organization->id, 'role' => 'viewer']);

        $this->promotionMigration()->up();

        $this->assertSame('admin', $founder->fresh()->role, 'Without an admin, billing is unreachable.');
        $this->assertSame('viewer', $later->fresh()->role);
    }

    private function promotionMigration(): object
    {
        $path = collect(glob(database_path('migrations/*.php')))
            ->first(fn (string $file) => str_contains(file_get_contents($file), 'Every workspace needs an admin'));

        $this->assertNotNull($path, 'The founder-promotion migration must exist.');

        return require $path;
    }

    private function backfillMigration(): object
    {
        $path = collect(glob(database_path('migrations/*.php')))
            ->first(fn (string $file) => str_contains(file_get_contents($file), 'Legacy plan values'));

        $this->assertNotNull($path, 'The legacy plan backfill migration must exist.');

        return require $path;
    }
}
