<?php

namespace Tests\Feature;

use App\Jobs\AiDashboardCurator;
use App\Models\Dashboard;
use App\Models\DashboardProposal;
use App\Models\Dataset;
use App\Models\Organization;
use App\Services\Ai\AiException;
use App\Services\Ai\AiService;
use App\Services\Dashboard\AiDashboardCuratorAiResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AiDashboardCuratorTest extends TestCase
{
    use RefreshDatabase;

    public function test_curator_no_ops_when_ai_is_not_configured(): void
    {
        $organization = Organization::factory()->create();
        Dashboard::factory()->create(['organization_id' => $organization->id]);

        dispatch_sync(new AiDashboardCurator($organization->id));

        $this->assertSame(0, DashboardProposal::withoutGlobalScopes()->where('organization_id', $organization->id)->count());
    }

    public function test_curator_creates_a_node_proposal_from_model_output(): void
    {
        [$organization, $dashboard, $dataset] = $this->workspaceWithDashboard();
        $this->fakeAi($organization->id, json_encode(['proposals' => [[
            'op' => 'insert',
            'parent_id' => 'root',
            'index' => 0,
            'node' => $this->breakdownNode($dataset->id, 'Records by region'),
            'rationale' => 'Your data varies by region.',
        ]]]));

        dispatch_sync(new AiDashboardCurator($organization->id));

        $proposal = DashboardProposal::withoutGlobalScopes()->where('organization_id', $organization->id)->firstOrFail();
        $this->assertSame('insert', $proposal->kind);
        $this->assertSame('ai', $proposal->origin);
        $this->assertSame('pending', $proposal->status);
        $this->assertSame('table', $proposal->payload['node']['component']);
        $this->assertSame('Your data varies by region.', $proposal->rationale);
    }

    public function test_curator_drops_proposals_with_an_unknown_component(): void
    {
        [$organization, $dashboard, $dataset] = $this->workspaceWithDashboard();
        $this->fakeAi($organization->id, json_encode(['proposals' => [
            ['op' => 'insert', 'parent_id' => 'root', 'index' => 0, 'node' => ['id' => 'n1', 'component' => 'nonsense', 'props' => []], 'rationale' => 'Why.'],
            ['op' => 'insert', 'parent_id' => 'root', 'index' => 0, 'node' => $this->breakdownNode($dataset->id, 'Keep me'), 'rationale' => 'Why.'],
        ]]));

        dispatch_sync(new AiDashboardCurator($organization->id));

        $proposals = DashboardProposal::withoutGlobalScopes()->where('organization_id', $organization->id)->get();
        $this->assertCount(1, $proposals);
        $this->assertSame('Keep me', $proposals[0]->payload['node']['props']['title']);
    }

    public function test_curator_does_not_duplicate_pending_proposals(): void
    {
        [$organization, $dashboard, $dataset] = $this->workspaceWithDashboard();
        $this->fakeAi($organization->id, json_encode(['proposals' => [[
            'op' => 'insert',
            'parent_id' => 'root',
            'index' => 0,
            'node' => $this->breakdownNode($dataset->id, 'Once'),
            'rationale' => 'Why.',
        ]]]));

        dispatch_sync(new AiDashboardCurator($organization->id));
        dispatch_sync(new AiDashboardCurator($organization->id));

        $this->assertSame(1, DashboardProposal::withoutGlobalScopes()->where('organization_id', $organization->id)->where('status', 'pending')->count());
    }

    public function test_curator_caps_proposals_per_run(): void
    {
        [$organization, $dashboard, $dataset] = $this->workspaceWithDashboard();

        $entries = [];
        foreach (range(1, 7) as $index) {
            $entries[] = ['op' => 'insert', 'parent_id' => 'root', 'index' => 0, 'node' => $this->breakdownNode($dataset->id, 'Widget '.$index), 'rationale' => 'Why.'];
        }
        $this->fakeAi($organization->id, json_encode(['proposals' => $entries]));

        dispatch_sync(new AiDashboardCurator($organization->id));

        $this->assertSame(5, DashboardProposal::withoutGlobalScopes()->where('organization_id', $organization->id)->count());
    }

    public function test_curator_survives_a_provider_exception(): void
    {
        [$organization, $dashboard] = $this->workspaceWithDashboard();
        $stub = new class(null) extends AiService
        {
            public function runForJson(array $messages): string
            {
                throw new AiException('Provider down.');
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

        dispatch_sync(new AiDashboardCurator($organization->id));

        $this->assertSame(0, DashboardProposal::withoutGlobalScopes()->where('organization_id', $organization->id)->count());
    }

    public function test_curator_ignores_workspace_without_dashboard(): void
    {
        $organization = Organization::factory()->create();
        $this->fakeAi($organization->id, json_encode(['proposals' => []]));

        dispatch_sync(new AiDashboardCurator($organization->id));

        $this->assertSame(0, DashboardProposal::withoutGlobalScopes()->where('organization_id', $organization->id)->count());
    }

    /**
     * @return array{0: Organization, 1: Dashboard, 2: Dataset}
     */
    private function workspaceWithDashboard(): array
    {
        $organization = Organization::factory()->create();
        $dataset = Dataset::factory()->create(['organization_id' => $organization->id]);
        $dashboard = Dashboard::factory()->create([
            'organization_id' => $organization->id,
            'status' => 'draft',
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

        return [$organization, $dashboard, $dataset];
    }

    private function fakeAi(int $organizationId, string $responseJson): void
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

    /**
     * @return array<string, mixed>
     */
    private function breakdownNode(int $datasetId, string $title): array
    {
        return [
            'id' => 'n_'.substr(sha1($title), 0, 13),
            'component' => 'table',
            'props' => ['title' => $title],
            'binding' => ['name' => 'breakdown', 'dataset_id' => $datasetId, 'params' => ['field' => 'region', 'agg' => 'count']],
            'children' => [],
            'meta' => ['title' => $title, 'hidden' => false, 'origin' => 'ai_accepted', 'section' => 'overview'],
        ];
    }
}
