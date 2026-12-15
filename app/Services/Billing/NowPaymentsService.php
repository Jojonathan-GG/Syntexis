<?php

namespace App\Services\Billing;

use App\Models\Organization;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Crypto billing through NOWPayments: an invoice per 30-day period, renewed
 * manually (crypto cannot be auto-charged — the billing tab surfaces a fresh
 * invoice as the period runs out). Sandbox-only by configuration.
 */
class NowPaymentsService
{
    private const SUBSCRIPTION_PERIOD_DAYS = 30;

    public static function configured(): bool
    {
        return (bool) config('services.nowpayments.api_key');
    }

    public static function baseUrl(): string
    {
        return config('services.nowpayments.is_sandbox')
            ? 'https://api-sandbox.nowpayments.io/v1'
            : 'https://api.nowpayments.io/v1';
    }

    /**
     * Create (or reuse the pending row for) a crypto invoice for one period.
     *
     * @return string the hosted invoice URL to redirect to
     */
    public static function createCheckout(Organization $organization, string $planKey): string
    {
        $usd = (int) config('plans.plans.'.$planKey.'.monthly', 0);
        $orderId = 'syntexis-crypto-'.$organization->id.'-'.Str::lower(Str::random(8));

        $row = $organization->gatewaySubscription()->updateOrCreate(
            ['provider' => 'nowpayments'],
            [
                'plan_key' => $planKey,
                'status' => 'pending',
                'provider_order_id' => $orderId,
            ],
        );

        $response = Http::withHeader('x-api-key', (string) config('services.nowpayments.api_key'))
            ->post(self::baseUrl().'/invoice', [
                'price_amount' => $usd,
                'price_currency' => 'usd',
                'order_id' => $orderId,
                'order_description' => 'Syntexis '.$planKey.' — 30 days (crypto)',
                'ipn_callback_url' => route('webhooks.nowpayments'),
                'success_url' => route('profile.edit').'?tab=billing&checkout=crypto-success',
                'cancel_url' => route('profile.edit').'?tab=billing&checkout=failed',
            ])
            ->throw();

        return (string) $response->json('invoice_url');
    }

    /**
     * Verify the IPN callback: NOWPayments signs the sorted JSON body with
     * HMAC-SHA512 against the IPN secret.
     */
    public static function ipnIsValid(string $rawBody, string $signature): bool
    {
        $secret = (string) config('services.nowpayments.ipn_secret');

        if ($secret === '' || $signature === '') {
            return false;
        }

        $data = json_decode($rawBody, true);

        if (! is_array($data)) {
            return false;
        }

        ksort($data);

        $sorted = json_encode($data, JSON_UNESCAPED_SLASHES);
        $expected = hash_hmac('sha512', $sorted !== false ? $sorted : '', $secret);

        return hash_equals($expected, $signature);
    }

    /**
     * Apply a finished crypto payment: activate/extend the period.
     *
     * @param  object  $payment  decoded IPN payload (payment_id, order_id, actually_paid...)
     */
    public static function applyPayment(object $payment): void
    {
        // Order ids look like syntexis-crypto-{organization_id}-{random}.
        $parts = explode('-', (string) $payment->order_id);
        $organization = Organization::find((int) ($parts[2] ?? 0));

        if ($organization === null) {
            Log::warning('NOWPayments IPN for unknown organization.', ['order_id' => $payment->order_id ?? null]);

            return;
        }

        $row = $organization->gatewaySubscription()->where('provider', 'nowpayments')->first();

        if ($row === null) {
            Log::warning('NOWPayments IPN without a pending checkout.', ['order_id' => $payment->order_id ?? null]);

            return;
        }

        if (($payment->payment_status ?? '') !== 'finished') {
            if (in_array($payment->payment_status ?? '', ['failed', 'refunded', 'expired'], true)) {
                $row->status = 'pending';
                $row->save();
            }

            return;
        }

        $row->status = 'active';
        $row->provider_order_id = (string) ($payment->invoice_id ?? $payment->order_id);
        // A renewal extends from wherever the current period ends, so paying
        // early never loses days.
        $row->period_ends_at = $row->period_ends_at?->isFuture()
            ? $row->period_ends_at->copy()->addDays(self::SUBSCRIPTION_PERIOD_DAYS)
            : now()->addDays(self::SUBSCRIPTION_PERIOD_DAYS);
        $row->save();
    }
}
