<?php

namespace Tests\Feature\A2ui;

use App\Models\Dashboard;
use App\Models\Dataset;
use App\Models\Organization;
use App\Models\User;
use App\Services\A2ui\Translation\WidgetTranslator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class DashboardRenderPathTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organization = Organization::factory()->create();
        $this->user = User::factory()->create(['organization_id' => $this->organization->id]);
    }

    public function test_dashboard_page_passes_a_surface_when_a_tree_exists(): void
    {
        $dataset = Dataset::factory()->create(['organization_id' => $this->organization->id]);
        $widget = [
            'id' => 'w_render01',
            'template' => 'stat_card',
            'title' => 'Revenue',
            'dataset_id' => $dataset->id,
            'params' => ['agg' => 'sum', 'field' => 'total'],
            'origin' => 'generated',
            'hidden' => false,
            'section' => 'overview',
        ];
        $dashboard = Dashboard::factory()->create([
            'organization_id' => $this->organization->id,
            'layout' => ['widgets' => [$widget], 'tree' => WidgetTranslator::toTree([$widget])],
        ]);

        $this->actingAs($this->user)
            ->get(route('dashboard'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('dashboard.surface.id', 'dashboard:'.$dashboard->id)
                ->has('dashboard.surface.tree')
                ->has('dashboard.surface.bindings'));
    }

    public function test_dashboard_page_passes_null_surface_for_an_untranslatable_dashboard(): void
    {
        Dashboard::factory()->create([
            'organization_id' => $this->organization->id,
            'layout' => ['widgets' => [], 'tree' => null],
        ]);

        $this->actingAs($this->user)
            ->get(route('dashboard'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('dashboard.surface', null));
    }

    public function test_legacy_widgets_are_still_sent_while_the_fallback_exists(): void
    {
        $widget = [
            'id' => 'w_render02',
            'template' => 'stat_card',
            'title' => 'Revenue',
            'dataset_id' => null,
            'params' => ['agg' => 'count'],
            'origin' => 'generated',
            'hidden' => false,
            'section' => 'overview',
        ];
        Dashboard::factory()->create([
            'organization_id' => $this->organization->id,
            'layout' => ['widgets' => [$widget], 'tree' => WidgetTranslator::toTree([$widget])],
        ]);

        $this->actingAs($this->user)
            ->get(route('dashboard'))
            ->assertInertia(fn (AssertableInertia $page) => $page->has('dashboard.widgets', 1));
    }
}
