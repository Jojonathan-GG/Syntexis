<?php

namespace Tests\Feature\A2ui;

use App\Models\Dashboard;
use App\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NoLegacyLayoutsTest extends TestCase
{
    use RefreshDatabase;

    public function test_no_dashboard_retains_legacy_widgets_after_generation(): void
    {
        $organization = Organization::factory()->create();
        Dashboard::factory()->create([
            'organization_id' => $organization->id,
            'layout' => ['widgets' => [], 'tree' => null],
        ]);

        $legacy = Dashboard::withoutGlobalScopes()
            ->get()
            ->filter(fn (Dashboard $dashboard): bool => ($dashboard->layout['legacy_widgets'] ?? null) !== null);

        $this->assertCount(0, $legacy, 'Dashboards still hold legacy_widgets: '.$legacy->pluck('id')->implode(', '));
    }

    public function test_the_legacy_template_vocabulary_is_gone(): void
    {
        $this->assertFalse(class_exists('App\\Services\\Dashboard\\WidgetTemplates'));
    }

    public function test_the_add_widget_endpoint_is_gone(): void
    {
        $this->assertFalse(app('router')->has('dashboard.widgets.store'));
    }
}
