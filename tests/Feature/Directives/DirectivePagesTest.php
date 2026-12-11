<?php

namespace Tests\Feature\Directives;

use App\Models\Dataset;
use App\Models\Directive;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class DirectivePagesTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $user;

    private Dataset $dataset;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        $this->organization = Organization::factory()->create();
        $this->user = User::factory()->create([
            'organization_id' => $this->organization->id,
            'role' => 'admin',
            'email_verified_at' => now(),
            'password' => Hash::make('password'),
        ]);
        $this->dataset = Dataset::factory()->create(['organization_id' => $this->organization->id]);
    }

    public function test_the_dataset_page_lists_active_directives(): void
    {
        $directive = $this->directive(['priority' => 'high', 'title' => 'Review pricing in EMEA']);

        $this->actingAs($this->user)
            ->get(route('datasets.show', $this->dataset))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Datasets/Show')
                ->has('directives.active', 1)
                ->where('directives.active.0.title', $directive->title)
                ->has('directives.active.0.surface')
                ->where('directives.active.0.status', 'new'));
    }

    public function test_the_dataset_page_separates_resolved_directives(): void
    {
        $this->directive(['status' => 'new']);
        $this->directive(['status' => 'dismissed', 'title' => 'Already handled']);

        $this->actingAs($this->user)
            ->get(route('datasets.show', $this->dataset))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('directives.active', 1)
                ->has('directives.resolved', 1)
                ->where('directives.resolved_count', 1));
    }

    public function test_the_insights_page_shows_the_top_three(): void
    {
        $this->directive(['priority' => 'low', 'title' => 'Low one']);
        $this->directive(['priority' => 'medium', 'title' => 'Medium one']);
        $this->directive(['priority' => 'high', 'title' => 'High one']);
        $this->directive(['priority' => 'high', 'title' => 'High two']);
        $this->directive(['priority' => 'high', 'title' => 'Dismissed one', 'status' => 'dismissed']);

        $this->actingAs($this->user)
            ->get(route('insights.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Insights/Index')
                ->has('directives', 3)
                ->where('directives.0.priority', 'high')
                ->has('directives.0.dataset_name'));
    }

    public function test_the_resolved_list_is_capped_but_counted_in_full(): void
    {
        $this->directive(['status' => 'new']);

        foreach (range(1, 30) as $index) {
            $this->directive(['status' => 'dismissed', 'title' => 'Resolved '.$index]);
        }

        $this->actingAs($this->user)
            ->get(route('datasets.show', $this->dataset))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('directives.resolved', 25)
                ->where('directives.resolved_count', 30));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function directive(array $attributes = []): Directive
    {
        return Directive::factory()->create([
            'organization_id' => $this->organization->id,
            'dataset_id' => $this->dataset->id,
            ...$attributes,
        ]);
    }
}
