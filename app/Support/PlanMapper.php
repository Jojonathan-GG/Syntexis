<?php

namespace App\Support;

use App\Services\PlanService;

class PlanMapper
{
    /**
     * Resolve a plan key from a Stripe price id.
     */
    public static function fromPrice(?string $priceId): ?string
    {
        return PlanService::planForPrice($priceId);
    }

    /**
     * The Stripe price id configured for a paid plan key.
     */
    public static function priceFor(string $plan): ?string
    {
        $definition = PlanService::plans()[$plan] ?? null;

        if ($definition === null || $definition['price'] === null) {
            return null;
        }

        return env($definition['price']) ?: null;
    }
}
