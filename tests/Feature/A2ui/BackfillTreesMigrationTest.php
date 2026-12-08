<?php

namespace Tests\Feature\A2ui;

use App\Models\Dashboard;
use App\Models\Organization;
use App\Services\A2ui\Catalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BackfillTreesMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_migration_copies_widgets_and_derives_a_tree(): void
    {
        $widget = $this->statCardWidget();
        $dashboard = Dashboard::factory()->create(['layout' => ['widgets' => [$widget]]]);

        $this->migration()->up();

        $layout = $dashboard->refresh()->layout;

        $this->assertSame([$widget], $layout['legacy_widgets']);
        $this->assertNotNull($layout['tree']);
        $this->assertSame(Catalog::VERSION, $layout['catalog_version']);
    }

    public function test_untranslatable_dashboard_keeps_a_null_tree(): void
    {
        $dashboard = Dashboard::factory()->create(['layout' => ['widgets' => [['template' => 'retired_template']]]]);

        $this->migration()->up();

        $layout = $dashboard->refresh()->layout;

        $this->assertNull($layout['tree']);
        $this->assertCount(1, $layout['legacy_widgets']);
    }

    public function test_migration_is_idempotent(): void
    {
        Dashboard::factory()->create(['layout' => ['widgets' => [$this->statCardWidget()]]]);

        $this->migration()->up();
        $first = Dashboard::first()->layout;
        $this->migration()->up();

        $this->assertSame($first, Dashboard::first()->layout);
    }

    public function test_migration_touches_every_organization(): void
    {
        Organization::factory()->create(['id' => 901]);
        Organization::factory()->create(['id' => 902]);
        Dashboard::factory()->create(['organization_id' => 901, 'layout' => ['widgets' => [$this->statCardWidget()]]]);
        Dashboard::factory()->create(['organization_id' => 902, 'layout' => ['widgets' => []]]);

        $this->migration()->up();

        $this->assertSame(2, Dashboard::whereNotNull('layout')->count());
        $this->assertNull(Dashboard::where('organization_id', 902)->first()->layout['tree']);
    }

    public function test_down_removes_the_backfilled_keys(): void
    {
        Dashboard::factory()->create(['layout' => ['widgets' => [$this->statCardWidget()]]]);

        $this->migration()->up();
        $this->migration()->down();

        $layout = Dashboard::first()->layout;

        $this->assertArrayNotHasKey('tree', $layout);
        $this->assertArrayNotHasKey('legacy_widgets', $layout);
        $this->assertArrayNotHasKey('catalog_version', $layout);
    }

    private function migration(): Migration
    {
        $path = (string) collect(glob(database_path('migrations/*_backfill_a2ui_trees_on_dashboards.php')))->first();

        return require $path;
    }

    /**
     * @return array<string, mixed>
     */
    private function statCardWidget(): array
    {
        return [
            'id' => 'w_backfill01',
            'template' => 'stat_card',
            'title' => 'Revenue',
            'dataset_id' => 3,
            'params' => ['agg' => 'sum', 'field' => 'total'],
            'origin' => 'generated',
            'hidden' => false,
            'section' => 'overview',
        ];
    }
}
