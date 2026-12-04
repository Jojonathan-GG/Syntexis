<?php

namespace App\Models;

use Database\Factories\DashboardFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['organization_id', 'scope', 'dataset_id', 'status', 'version', 'layout'])]
class Dashboard extends Model
{
    /** @use Factory<DashboardFactory> */
    use BelongsToOrganization, HasFactory;

    protected function casts(): array
    {
        return [
            'layout' => 'array',
        ];
    }

    public function dataset(): BelongsTo
    {
        return $this->belongsTo(Dataset::class);
    }

    public function proposals(): HasMany
    {
        return $this->hasMany(DashboardProposal::class);
    }

    public function snapshots(): HasMany
    {
        return $this->hasMany(DashboardSnapshot::class);
    }

    public static function centralFor(int $organizationId): ?self
    {
        return self::withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->where('scope', 'central')
            ->first();
    }

    public static function forDataset(int $organizationId, int $datasetId): ?self
    {
        return self::withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->where('scope', 'dataset')
            ->where('dataset_id', $datasetId)
            ->first();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function widgets(): array
    {
        $layout = is_array($this->layout) ? $this->layout : [];

        return is_array($layout['widgets'] ?? null) ? $layout['widgets'] : [];
    }
}
