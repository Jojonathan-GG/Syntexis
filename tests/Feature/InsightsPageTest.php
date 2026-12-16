<?php

namespace Tests\Feature;

use App\Models\DataRecord;
use App\Models\Dataset;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class InsightsPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_insights_page_groups_records_by_status(): void
    {
        $organization = Organization::factory()->create();
        $user = User::factory()->create(['organization_id' => $organization->id]);
        $dataset = Dataset::factory()->create(['organization_id' => $organization->id]);

        DataRecord::factory()->count(2)->create([
            'organization_id' => $organization->id,
            'dataset_id' => $dataset->id,
            'data' => ['status' => 'paid', 'amount' => 100],
        ]);
        DataRecord::factory()->create([
            'organization_id' => $organization->id,
            'dataset_id' => $dataset->id,
            'data' => ['status' => 'pending', 'amount' => 200],
        ]);
        DataRecord::factory()->create([
            'organization_id' => $organization->id,
            'dataset_id' => $dataset->id,
            'data' => ['amount' => 300],
        ]);

        $this->actingAs($user)
            ->get(route('insights.index'))
            ->assertOk()
            ->assertInertia(
                fn (AssertableInertia $page) => $page
                    ->component('Insights/Index')
                    ->where('statusMix', fn ($mix): bool => ($mix['paid'] ?? 0) === 2 && ($mix['pending'] ?? 0) === 1),
            );
    }
}
