<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['organization_id', 'user_id', 'kind', 'status', 'model', 'duration_ms', 'error'])]
class AiUsageLog extends Model
{
    use BelongsToOrganization, HasFactory;

    public static function record(
        string $kind,
        string $status,
        int $durationMs,
        ?string $error = null,
        ?string $model = null,
    ): self {
        return static::create([
            'organization_id' => Organization::currentId(),
            'user_id' => auth()->id(),
            'kind' => $kind,
            'status' => $status,
            'model' => $model,
            'duration_ms' => $durationMs,
            'error' => $error,
        ]);
    }
}
