<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['organization_id', 'provider', 'base_url', 'model', 'api_key', 'is_enabled', 'managed_disabled'])]
class AiSetting extends Model
{
    /** @use Factory<self> */
    use BelongsToOrganization, HasFactory;

    protected function casts(): array
    {
        return [
            'api_key' => 'encrypted',
            'is_enabled' => 'boolean',
            'managed_disabled' => 'boolean',
        ];
    }

    public static function current(): ?self
    {
        return static::query()->first();
    }
}
