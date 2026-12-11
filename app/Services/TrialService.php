<?php

namespace App\Services;

use App\Models\Organization;

class TrialService
{
    /**
     * The configured length of a Pro trial, in days.
     */
    public static function days(): int
    {
        return (int) config('plans.trial_days', 30);
    }

    /**
     * Start a fresh trial on a workspace.
     */
    public static function start(Organization $organization): void
    {
        $organization->forceFill(['trial_ends_at' => now()->addDays(self::days())])->save();
    }

    /**
     * Whether the workspace is inside an unexpired trial.
     */
    public static function active(?Organization $organization): bool
    {
        return $organization?->trial_ends_at?->isFuture() ?? false;
    }

    /**
     * The trial state the UI renders, or null when there is nothing to show.
     *
     * @return array{active: bool, expired: bool, daysLeft: int, endsAt: string}|null
     */
    public static function state(?Organization $organization): ?array
    {
        $endsAt = $organization?->trial_ends_at;

        if ($endsAt === null || $organization->subscribed()) {
            return null;
        }

        $active = $endsAt->isFuture();

        return [
            'active' => $active,
            'expired' => ! $active,
            'daysLeft' => $active ? max(0, (int) ceil(now()->diffInSeconds($endsAt, false) / 86400)) : 0,
            'endsAt' => $endsAt->toIso8601String(),
        ];
    }

    /**
     * End the trial early; the workspace keeps whatever plan it has.
     */
    public static function decline(Organization $organization): void
    {
        $organization->forceFill(['trial_ends_at' => null])->save();
    }
}
