<?php

namespace App\Models;

use Database\Factories\DashboardProposalFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['organization_id', 'dashboard_id', 'kind', 'origin', 'payload', 'rationale', 'status'])]
class DashboardProposal extends Model
{
    /** @use Factory<DashboardProposalFactory> */
    use BelongsToOrganization, HasFactory;

    protected function casts(): array
    {
        return [
            'payload' => 'array',
        ];
    }

    public function dashboard(): BelongsTo
    {
        return $this->belongsTo(Dashboard::class);
    }
}
