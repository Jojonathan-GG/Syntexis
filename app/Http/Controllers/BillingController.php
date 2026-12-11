<?php

namespace App\Http\Controllers;

use App\Models\Organization;
use App\Services\AuditService;
use App\Services\PlanService;
use App\Services\TrialService;
use App\Support\PlanMapper;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class BillingController extends Controller
{
    public function checkout(Request $request): RedirectResponse
    {
        $request->validate(['plan' => ['required', 'in:pro,pro_plus,apex']]);

        if (! PlanService::billingConfigured()) {
            return back()->with('error', 'Billing is not configured yet. Add your Stripe test keys to continue.');
        }

        $organization = Organization::current();

        if ($organization->subscribed()) {
            abort(403, 'Change your existing plan instead of starting a new subscription.');
        }

        $checkout = $organization->newSubscription('default', PlanMapper::priceFor($request->string('plan')->toString()))
            ->checkout([
                'success_url' => route('profile.edit').'?tab=billing&checkout=success',
                'cancel_url' => route('profile.edit').'?tab=billing',
            ]);

        return redirect($checkout->url);
    }

    public function swap(Request $request): RedirectResponse
    {
        $request->validate(['plan' => ['required', 'in:pro,pro_plus,apex']]);

        if (! PlanService::billingConfigured()) {
            return back()->with('error', 'Billing is not configured yet. Add your Stripe test keys to continue.');
        }

        $subscription = Organization::current()->subscription();

        if ($subscription === null) {
            return back()->with('error', 'Start a subscription before changing plans.');
        }

        $subscription->swap(PlanMapper::priceFor($request->string('plan')->toString()));

        return back()->with('success', 'Your plan is being updated.');
    }

    public function declineTrial(): RedirectResponse
    {
        $organization = Organization::current();

        if ($organization !== null && $organization->trial_ends_at !== null) {
            TrialService::decline($organization);
            AuditService::record('billing.trial_declined', $organization, 'Trial ended; workspace continues on the Free plan.');
        }

        return back();
    }

    public function portal(): RedirectResponse
    {
        if (! PlanService::billingConfigured()) {
            return back()->with('error', 'Billing is not configured yet. Add your Stripe test keys to continue.');
        }

        return Organization::current()->redirectToBillingPortal(route('profile.edit').'?tab=billing');
    }
}
