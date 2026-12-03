<?php

namespace App\Http\Controllers;

use App\Models\Organization;
use App\Services\PlanService;
use App\Support\PlanMapper;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class BillingController extends Controller
{
    public function index(): Response
    {
        $organization = Organization::current();
        $plan = PlanService::current();
        $subscription = $organization?->subscription();

        return Inertia::render('Billing/Index', [
            'plan' => $plan,
            'planLabel' => PlanService::plans()[$plan]['label'] ?? ucfirst($plan),
            'plans' => collect(PlanService::plans())
                ->except('internal')
                ->map(fn (array $definition, string $key): array => [
                    'key' => $key,
                    'label' => $definition['label'],
                    'monthly' => $definition['monthly'],
                    'features' => $definition['features'],
                    'limits' => $definition['limits'],
                ])
                ->values()
                ->all(),
            'limits' => PlanService::limits($plan),
            'usage' => PlanService::usage(),
            'billingConfigured' => PlanService::billingConfigured(),
            'hasSubscription' => $organization?->subscribed() ?? false,
            'renewalDate' => $subscription?->ends_at?->toIso8601String(),
            'paymentMethod' => $organization === null ? null : [
                'brand' => $organization->pm_type,
                'last_four' => $organization->pm_last_four,
            ],
            'invoices' => $this->invoices($organization),
        ]);
    }

    public function checkout(Request $request): RedirectResponse
    {
        $request->validate(['plan' => ['required', 'in:pro,scale']]);

        if (! PlanService::billingConfigured()) {
            return back()->with('error', 'Billing is not configured yet. Add your Stripe test keys to continue.');
        }

        $organization = Organization::current();

        if ($organization->subscribed()) {
            abort(403, 'Change your existing plan instead of starting a new subscription.');
        }

        $priceId = PlanMapper::priceFor($request->string('plan')->toString());

        $checkout = $organization->newSubscription('default', $priceId)
            ->checkout([
                'success_url' => route('billing.index').'?checkout=success',
                'cancel_url' => route('billing.index'),
            ]);

        return redirect($checkout->url);
    }

    public function swap(Request $request): RedirectResponse
    {
        $request->validate(['plan' => ['required', 'in:pro,scale']]);

        if (! PlanService::billingConfigured()) {
            return back()->with('error', 'Billing is not configured yet. Add your Stripe test keys to continue.');
        }

        $organization = Organization::current();
        $subscription = $organization->subscription();

        if ($subscription === null) {
            return back()->with('error', 'Start a subscription before changing plans.');
        }

        $priceId = PlanMapper::priceFor($request->string('plan')->toString());

        $subscription->swap($priceId);

        return back()->with('success', 'Your plan is being updated.');
    }

    public function portal(): RedirectResponse
    {
        if (! PlanService::billingConfigured()) {
            return back()->with('error', 'Billing is not configured yet. Add your Stripe test keys to continue.');
        }

        return Organization::current()->redirectToBillingPortal(route('billing.index'));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function invoices(?Organization $organization): array
    {
        if ($organization === null || ! $organization->hasStripeId() || ! PlanService::billingConfigured()) {
            return [];
        }

        try {
            return collect($organization->invoices())
                ->take(12)
                ->map(fn ($invoice): array => [
                    'id' => $invoice->id,
                    'date' => $invoice->date()->toIso8601String(),
                    'amount' => $invoice->total() / 100,
                    'status' => $invoice->status,
                    'pdf_url' => null,
                ])
                ->all();
        } catch (\Throwable) {
            return [];
        }
    }
}
