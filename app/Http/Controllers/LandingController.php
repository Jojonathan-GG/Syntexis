<?php

namespace App\Http\Controllers;

use App\Support\PlanCatalog;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class LandingController extends Controller
{
    /**
     * Paid tiers in the order the pricing section shows them.
     *
     * @var array<int, string>
     */
    private const PAID_PLANS = ['pro', 'pro_plus', 'apex'];

    /**
     * Marketing page on the apex domain.
     */
    public function index(Request $request): Response
    {
        return Inertia::render('Landing/Index', [
            'plans' => $this->paidPlans(),
            'fromPrice' => PlanCatalog::fromPrice(),
            'authUser' => $request->user() !== null,
        ]);
    }

    /**
     * Plan cards straight from config, so page pricing cannot drift from checkout.
     *
     * @return array<int, array{key: string, label: string, monthly: int, features: array<int, string>}>
     */
    private function paidPlans(): array
    {
        $plans = config('plans.plans', []);

        return array_values(array_map(
            fn (string $key): array => [
                'key' => $key,
                'label' => $plans[$key]['label'],
                'monthly' => $plans[$key]['monthly'],
                'features' => $plans[$key]['features'],
            ],
            array_intersect(self::PAID_PLANS, array_keys($plans)),
        ));
    }
}
