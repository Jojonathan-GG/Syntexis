<?php

namespace App\Http\Controllers;

use App\Models\Organization;
use App\Services\PlanService;
use App\Services\TrialService;
use App\Support\PlanCatalog;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PricingController extends Controller
{
    /**
     * The public pricing page on the marketing domain.
     */
    public function index(Request $request): Response
    {
        $organization = Organization::current();

        return Inertia::render('Landing/Pricing', [
            'plans' => PlanCatalog::publicPlans(),
            'fromPrice' => PlanCatalog::fromPrice(),
            'trialDays' => TrialService::days(),
            'authUser' => $request->user() !== null,
            'currentPlan' => $request->user() !== null ? PlanService::current() : null,
            'trialActive' => TrialService::active($organization),
            'canManageBilling' => $request->user()?->isAdmin() ?? false,
            'subscribed' => $organization?->subscribed() ?? false,
        ]);
    }
}
