<?php

namespace App\Http\Controllers;

use App\Models\Organization;
use App\Services\AuditService;
use App\Services\Billing\MidtransService;
use App\Services\Billing\NowPaymentsService;
use App\Services\PlanService;
use App\Services\TrialService;
use App\Support\PlanMapper;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class BillingController extends Controller
{
    public function checkout(Request $request): RedirectResponse
    {
        $request->validate([
            'plan' => ['required', 'in:pro,pro_plus,apex'],
            'provider' => ['nullable', 'in:stripe,midtrans,crypto'],
        ]);

        $provider = $request->string('provider', 'stripe')->toString();

        if ($provider === 'midtrans') {
            return $this->midtransCheckout($request);
        }

        if ($provider === 'crypto') {
            return $this->cryptoCheckout($request);
        }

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

    /**
     * Indonesian methods (QRIS, VA, e-wallets, cards) — recurring via
     * Midtrans' Subscriptions API once the first Snap charge lands.
     */
    private function midtransCheckout(Request $request): RedirectResponse
    {
        if (! MidtransService::configured()) {
            return back()->with('error', 'Midtrans is not configured yet. Add your sandbox server key to continue.');
        }

        $organization = Organization::current();

        $existing = $organization->gatewaySubscription()->where('provider', 'midtrans')->first();

        if ($existing !== null && $existing->status === 'active') {
            return back()->with('error', 'You already have an active Midtrans subscription.');
        }

        $snapUrl = MidtransService::createCheckout($organization, $request->string('plan')->toString());

        return redirect()->away($snapUrl);
    }

    /**
     * Crypto via NOWPayments — one invoice per 30-day period, renewed manually.
     */
    private function cryptoCheckout(Request $request): RedirectResponse
    {
        if (! NowPaymentsService::configured()) {
            return back()->with('error', 'Crypto billing is not configured yet. Add your NOWPayments sandbox key to continue.');
        }

        $snapUrl = NowPaymentsService::createCheckout(Organization::current(), $request->string('plan')->toString());

        return redirect()->away($snapUrl);
    }

    /**
     * Stop the auto-charge; entitlements run until the paid period ends.
     */
    public function cancelGatewaySubscription(Request $request): RedirectResponse
    {
        $organization = Organization::current();
        $row = $organization->gatewaySubscription()->where('provider', $request->string('provider')->toString())->first();

        if ($row === null || ! in_array($row->status, ['active', 'canceling', 'pending'], true)) {
            return back()->with('error', 'No active gateway subscription to cancel.');
        }

        MidtransService::cancel($row);

        AuditService::record('billing.gateway_canceled', $organization, "Cancelled the {$row->provider} subscription; runs until period end.");

        return back()->with('success', 'Subscription cancelled — your plan stays active until the end of the paid period.');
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
