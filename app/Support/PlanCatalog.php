<?php

namespace App\Support;

use App\Services\PlanService;

class PlanCatalog
{
    /**
     * Every plan a visitor may buy or use, in config order, without the internal plan.
     *
     * @return array<int, array{key: string, label: string, monthly: int, features: array<int, string>, limits: array<string, int|null>}>
     */
    public static function publicPlans(): array
    {
        return collect(PlanService::plans())
            ->except('internal')
            ->map(fn (array $definition, string $key): array => [
                'key' => $key,
                'label' => $definition['label'],
                'monthly' => $definition['monthly'],
                'features' => $definition['features'],
                'limits' => $definition['limits'],
            ])
            ->values()
            ->all();
    }

    /**
     * The cheapest paid monthly price, for "from $X" copy.
     */
    public static function fromPrice(): int
    {
        $prices = array_filter(
            array_column(self::publicPlans(), 'monthly'),
            fn (int $price): bool => $price > 0,
        );

        return $prices === [] ? 0 : min($prices);
    }
}
