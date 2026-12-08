<?php

namespace Tests\Feature;

use App\Models\Dashboard;
use App\Models\DashboardProposal;
use App\Models\Dataset;
use App\Models\Organization;
use App\Models\User;
use App\Services\Ai\AiService;
use App\Services\Dashboard\AiDashboardCuratorAiResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DashboardCurateButtonTest extends TestCase
{
    use RefreshDatabase;

    public function test_curate_endpoint_creates_proposals_from_the_model(): void
    {
        [$organization, $user, $dashboard, $dataset] = $this->workspace();
        $this->fakeAi(json_encode(['proposals' => [[
            'op' => 'insert',
            'parent_id' => 'root',
            'index' => 0,
            'node' => [
                'id' => 'n_region',
                'component' => 'table',
                'props' => ['title' => 'Records by region'],
                'binding' => ['name' => 'breakdown', 'dataset_id' => $dataset->id, 'params' => ['field' => 'region', 'agg' => 'count']],
            ],
            'rationale' => 'Your data varies by region.',
        ]]]));

        $this->actingAs($user)
            ->post(route('dashboard.curate'))
            ->assertRedirect();

        $this->assertSame(1, DashboardProposal::withoutGlobalScopes()->where('organization_id', $organization->id)->where('origin', 'ai')->count());
    }

    public function test_curate_endpoint_requires_a_dashboard(): void
    {
        [$organization, $user] = $this->workspace(false);

        $this->actingAs($user)
            ->post(route('dashboard.curate'))
            ->assertNotFound();
    }

    public function test_curate_endpoint_is_gated_on_ai_configuration(): void
    {
        [$organization, $user, $dashboard] = $this->workspace();

        // No rebinding: the default resolver returns null without AiSetting.
        $this->actingAs($user)
            ->post(route('dashboard.curate'))
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSame(0, DashboardProposal::withoutGlobalScopes()->where('organization_id', $organization->id)->where('origin', 'ai')->count());
    }

    public function test_curate_endpoint_reports_when_the_model_yields_nothing(): void
    {
        [$organization, $user, $dashboard] = $this->workspace();
        $this->fakeAi(json_encode(['proposals' => []]));

        $this->actingAs($user)
            ->post(route('dashboard.curate'))
            ->assertRedirect()
            ->assertSessionHas('success', 'No suggestions right now — your dashboard looks good.');

        $this->assertSame(0, DashboardProposal::withoutGlobalScopes()->where('organization_id', $organization->id)->where('origin', 'ai')->count());
    }

    public function test_curate_endpoint_scopes_to_the_acting_users_organization(): void
    {
        [$organization, $user, $dashboard] = $this->workspace();
        [$foreignOrg, $foreignUser, $foreignDashboard] = $this->workspace();
        $this->fakeAi(json_encode(['proposals' => []]));

        $this->actingAs($foreignUser)
            ->post(route('dashboard.curate'))
            ->assertRedirect();

        // Curation only touched the foreign org's dashboard, never org A's proposals.
        $this->assertSame(0, DashboardProposal::withoutGlobalScopes()->where('organization_id', $organization->id)->where('origin', 'ai')->count());
    }

    /**
     * @return array{0: Organization, 1: User, 2: Dashboard|null, 3: Dataset|null}
     */
    private function workspace(bool $withDashboard = true): array
    {
        $organization = Organization::factory()->create();
        $user = User::factory()->create([
            'organization_id' => $organization->id,
            'role' => 'admin',
            'email_verified_at' => now(),
            'password' => Hash::make('password'),
        ]);
        $dashboard = null;
        $dataset = null;

        if ($withDashboard) {
            $dataset = Dataset::factory()->create(['organization_id' => $organization->id]);
            $dashboard = Dashboard::factory()->create([
                'organization_id' => $organization->id,
                'status' => 'confirmed',
                'layout' => ['widgets' => [[
                    'id' => 'w_existing',
                    'template' => 'stat_card',
                    'title' => 'amount total',
                    'dataset_id' => $dataset->id,
                    'params' => ['agg' => 'sum', 'field' => 'amount'],
                    'origin' => 'generated',
                    'hidden' => false,
                    'section' => 'overview',
                ]]],
            ]);
        }

        return [$organization, $user, $dashboard, $dataset];
    }

    private function fakeAi(string $responseJson): void
    {
        $stub = new class($responseJson) extends AiService
        {
            public function __construct(private readonly string $responseJson)
            {
                parent::__construct(null);
            }

            public function runForJson(array $messages): string
            {
                return $this->responseJson;
            }
        };
        $this->app->instance(AiDashboardCuratorAiResolver::class, new class($stub) implements AiDashboardCuratorAiResolver
        {
            public function __construct(private readonly ?AiService $service) {}

            public function resolve(int $organizationId): ?AiService
            {
                return $this->service;
            }
        });
    }
}
