<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['organization_id', 'path', 'original_name', 'size', 'contents'])]
class ConnectionFile extends Model
{
    /**
     * The workspace-owned directory that holds uploaded CSV files.
     */
    public static function directoryFor(?int $organizationId): string
    {
        return "organizations/{$organizationId}/uploads";
    }
}
