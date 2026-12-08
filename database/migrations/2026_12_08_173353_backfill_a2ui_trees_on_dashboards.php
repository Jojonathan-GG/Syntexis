<?php

use App\Models\Dashboard;
use App\Services\A2ui\Catalog;
use App\Services\A2ui\Translation\WidgetTranslator;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Give every dashboard a component tree beside its untouched legacy widgets,
     * so the renderer can flip over without a data loss window.
     */
    public function up(): void
    {
        Dashboard::withoutGlobalScopes()->orderBy('id')->chunkById(100, function ($dashboards): void {
            foreach ($dashboards as $dashboard) {
                $layout = is_array($dashboard->layout) ? $dashboard->layout : [];
                $widgets = is_array($layout['widgets'] ?? null) ? $layout['widgets'] : [];
                $tree = WidgetTranslator::toTree($widgets);

                $dashboard->forceFill([
                    'layout' => [
                        ...$layout,
                        'legacy_widgets' => $widgets,
                        'tree' => ($tree['children'] ?? []) === [] ? null : $tree,
                        'catalog_version' => Catalog::VERSION,
                    ],
                ])->save();
            }
        });
    }

    public function down(): void
    {
        Dashboard::withoutGlobalScopes()->orderBy('id')->chunkById(100, function ($dashboards): void {
            foreach ($dashboards as $dashboard) {
                $layout = is_array($dashboard->layout) ? $dashboard->layout : [];

                unset($layout['legacy_widgets'], $layout['tree'], $layout['catalog_version']);

                $dashboard->forceFill(['layout' => $layout])->save();
            }
        });
    }
};
