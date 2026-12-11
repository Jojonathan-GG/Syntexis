<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $organization_id
 * @property int $user_id
 * @property string $role
 * @property string $content
 *
 * @use Factory<self>
 */
#[Fillable(['organization_id', 'user_id', 'role', 'content'])]
class AiChatMessage extends Model
{
    use BelongsToOrganization, HasFactory;

    private const HISTORY_LIMIT = 100;

    /**
     * @return Collection<int, self>
     */
    public static function historyFor(int $organizationId, int $userId): Collection
    {
        return static::withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->where('user_id', $userId)
            ->latest('id')
            ->limit(self::HISTORY_LIMIT)
            ->get()
            ->sortBy('id')
            ->values();
    }

    public static function pruneFor(int $organizationId, int $userId): void
    {
        $keepIds = static::withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->where('user_id', $userId)
            ->latest('id')
            ->limit(self::HISTORY_LIMIT)
            ->pluck('id');

        static::withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->where('user_id', $userId)
            ->whereNotIn('id', $keepIds)
            ->delete();
    }
}
