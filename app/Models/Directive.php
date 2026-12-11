<?php

namespace App\Models;

use Database\Factories\DirectiveFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'organization_id', 'dataset_id', 'key', 'check', 'action', 'priority',
    'status', 'source', 'title', 'summary', 'segment', 'evidence', 'surface',
    'surface_data', 'sample_size', 'rule_fingerprint', 'computed_at', 'ai_phrased_at',
])]
class Directive extends Model
{
    /** @use Factory<DirectiveFactory> */
    use BelongsToOrganization, HasFactory;

    public const ACTIONS = ['discount', 'inventory', 'marketing', 'pricing', 'risk', 'focus'];

    public const STATUSES = ['new', 'dismissed', 'done'];

    public const PRIORITIES = ['high', 'medium', 'low'];

    protected function casts(): array
    {
        return [
            'segment' => 'array',
            'evidence' => 'array',
            'surface' => 'array',
            'surface_data' => 'array',
            'computed_at' => 'datetime',
            'ai_phrased_at' => 'datetime',
        ];
    }

    public function dataset(): BelongsTo
    {
        return $this->belongsTo(Dataset::class);
    }
}
