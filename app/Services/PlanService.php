<?php

namespace App\Services;

use App\Exceptions\PlanLimitReachedException;
use App\Models\Connection;
use App\Models\DataRecord;
use App\Models\Organization;
use App\Models\Pipeline;
use App\Models\PipelineRun;

class PlanService
{
    /**
     * Resolve the plan key for the current organization.
     */
    public static function current(): string
    {
        $organization = Organization::current();

        if ($organization === null) {
            return 'free';
        }

        $subscription = $organization->subscription();

        if ($subscription !== null && $subscription->valid()) {
            $plan = self::planForPrice($subscription->stripe_price);

            if ($plan !== null) {
                return $plan;
            }
        }

        $plan = $organization->plan;

        return is_string($plan) && array_key_exists($plan, self::plans()) ? $plan : 'free';
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function plans(): array
    {
        return config('plans.plans', []);
    }

    /**
     * @return array{connections: int|null, pipelines: int|null, records: int|null, runs_per_month: int|null}
     */
    public static function limits(?string $plan = null): array
    {
        $plan ??= self::current();

        return self::plans()[$plan]['limits'] ?? self::plans()['free']['limits'];
    }

    /**
     * @return array{connections: int, pipelines: int, records: int, runs_this_month: int}
     */
    public static function usage(): array
    {
        $organizationId = Organization::currentId();

        if ($organizationId === null) {
            return ['connections' => 0, 'pipelines' => 0, 'records' => 0, 'runs_this_month' => 0];
        }

        return [
            'connections' => Connection::where('organization_id', $organizationId)->count(),
            'pipelines' => Pipeline::where('organization_id', $organizationId)->count(),
            'records' => DataRecord::whereHas('dataset', fn ($query) => $query->where('organization_id', $organizationId))->count(),
            'runs_this_month' => PipelineRun::whereHas('pipeline', fn ($query) => $query->where('organization_id', $organizationId))
                ->where('started_at', '>=', now()->startOfMonth())
                ->count(),
        ];
    }

    /**
     * @throws PlanLimitReachedException
     */
    public static function assertCanAdd(string $resource): void
    {
        $plan = self::current();
        $limit = self::limits($plan)[$resource] ?? null;

        if ($limit === null) {
            return;
        }

        $used = self::usage()[$resource] ?? 0;

        if ($used >= $limit) {
            throw PlanLimitReachedException::forResource($resource, $plan, $limit);
        }
    }

    /**
     * @throws PlanLimitReachedException
     */
    public static function assertCanRun(): void
    {
        $plan = self::current();
        $limit = self::limits($plan)['runs_per_month'];

        if ($limit === null) {
            return;
        }

        if (self::usage()['runs_this_month'] >= $limit) {
            throw PlanLimitReachedException::forResource('runs per month', $plan, $limit);
        }
    }

    /**
     * Map a Stripe price id to a plan key.
     */
    public static function planForPrice(?string $priceId): ?string
    {
        if ($priceId === null) {
            return null;
        }

        foreach (self::plans() as $key => $plan) {
            if ($plan['price'] === null) {
                continue;
            }

            if ((string) env($plan['price'], '') === (string) $priceId) {
                return $key;
            }
        }

        return null;
    }

    /**
     * Whether all Stripe configuration needed for checkout is present.
     */
    public static function billingConfigured(): bool
    {
        foreach (['STRIPE_KEY', 'STRIPE_SECRET', 'STRIPE_PRICE_PRO', 'STRIPE_PRICE_SCALE'] as $key) {
            if (blank(env($key))) {
                return false;
            }
        }

        return true;
    }

    /**
     * The records cap check used by the ingestion job.
     */
    public static function wouldExceedRecords(int $organizationId, int $incoming): bool
    {
        $limit = self::limits(self::current())['records'];

        if ($limit === null) {
            return false;
        }

        $existing = DataRecord::whereHas('dataset', fn ($query) => $query->where('organization_id', $organizationId))->count();

        return ($existing + $incoming) > $limit;
    }
}
