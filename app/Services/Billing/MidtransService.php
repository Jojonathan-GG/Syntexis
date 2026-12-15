<?php

namespace App\Services\Billing;

use App\Models\GatewaySubscription;
use App\Models\Organization;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Midtrans billing: Snap checkout with card tokenization, then the
 * Subscriptions API auto-charges the saved card monthly. Sandbox-only by
 * configuration; every call runs against app.sandbox.midtrans.com until
 * MIDTRANS_IS_SANDBOX is false.
 */
class MidtransService
{
    private const SUBSCRIPTION_PERIOD_DAYS = 30;

    public static function configured(): bool
    {
        return (bool) config('services.midtrans.server_key');
    }

    public static function snapBaseUrl(): string
    {
        return config('services.midtrans.is_sandbox')
            ? 'https://app.sandbox.midtrans.com/snap/v1/transactions'
            : 'https://app.midtrans.com/snap/v1/transactions';
    }

    public static function apiBaseUrl(): string
    {
        return config('services.midtrans.is_sandbox')
            ? 'https://api.sandbox.midtrans.com/v1'
            : 'https://api.midtrans.com/v1';
    }

    /**
     * Open a Snap checkout that (on success) yields a saved card token, from
     * which the recurring subscription is created in the webhook.
     *
     * @return string the Snap redirect URL
     */
    public static function createCheckout(Organization $organization, string $planKey): string
    {
        $amount = self::idrMonthly($planKey);

        $orderId = self::orderPrefix().'-'.$organization->id.'-'.Str::lower(Str::random(8));

        $organization->gatewaySubscription()->updateOrCreate(
            ['provider' => 'midtrans'],
            [
                'plan_key' => $planKey,
                'status' => 'pending',
                'provider_subscription_id' => null,
                'provider_order_id' => $orderId,
            ],
        );

        $payload = [
            'transaction_details' => [
                'order_id' => $orderId,
                'gross_amount' => $amount,
            ],
            'item_details' => [[
                'id' => $planKey,
                'price' => $amount,
                'quantity' => 1,
                'name' => 'Syntexis '.config('plans.plans.'.$planKey.'.label', $planKey).' (1 month)',
            ]],
            'customer_details' => [
                'first_name' => $organization->name,
                'email' => $organization->users()->value('email') ?? '',
            ],
            'credit_card' => [
                'secure' => true,
                'save_token' => true,
            ],
            'callbacks' => [
                'finish' => route('profile.edit').'?tab=billing&checkout=midtrans-success',
                'error' => route('profile.edit').'?tab=billing&checkout=failed',
            ],
            'expiry' => [
                'unit' => 'hours',
                'duration' => 24,
            ],
        ];

        $response = Http::withBasicAuth(config('services.midtrans.server_key'), '')
            ->post(self::snapBaseUrl(), $payload)
            ->throw();

        return (string) $response->json('redirect_url');
    }

    /**
     * Verify a notification's SHA-512 signature
     * (order_id + status_code + gross_amount + server key).
     */
    public static function signatureIsValid(object $notification): bool
    {
        $serverKey = (string) config('services.midtrans.server_key');

        $expected = hash(
            'sha512',
            $notification->order_id.$notification->status_code.$notification->gross_amount.$serverKey,
        );

        return hash_equals($expected, (string) ($notification->signature_key ?? ''));
    }

    /**
     * Apply a payment notification to the organization's Midtrans row.
     */
    public static function applyNotification(object $notification): void
    {
        // Order ids look like syntexis-sub-{organization_id}-{random}.
        $parts = explode('-', (string) $notification->order_id);
        $organization = Organization::find((int) ($parts[2] ?? 0));

        if ($organization === null) {
            Log::warning('Midtrans notification for unknown organization.', ['order_id' => $notification->order_id]);

            return;
        }

        $row = $organization->gatewaySubscription()->where('provider', 'midtrans')->first();

        if ($row === null) {
            Log::warning('Midtrans notification without a pending checkout.', ['order_id' => $notification->order_id]);

            return;
        }

        $row->provider_order_id = $notification->order_id;

        match ($notification->transaction_status) {
            'capture', 'settlement' => self::activate($organization, $row, $notification),
            'pending' => $row->status = 'pending',
            'deny', 'cancel' => $row->status = 'canceled',
            'expire' => $row->status = 'expired',
            'failure' => $row->status = 'past_due',
            default => Log::info('Unhandled Midtrans transaction status.', [
                'status' => $notification->transaction_status,
                'order_id' => $notification->order_id,
            ]),
        };

        $row->save();
    }

    /**
     * First successful charge: activate the period and start the recurring
     * subscription from the saved card token, charging from next period on.
     */
    private static function activate(Organization $organization, GatewaySubscription $row, object $notification): void
    {
        $row->status = 'active';
        $row->period_ends_at = now()->addDays(self::SUBSCRIPTION_PERIOD_DAYS);

        $savedToken = $notification->saved_token_id ?? null;

        if ($row->provider_subscription_id !== null || $savedToken === null) {
            return;
        }

        self::createMidtransSubscription($organization, $row, $savedToken);
    }

    private static function createMidtransSubscription(
        Organization $organization,
        GatewaySubscription $row,
        string $cardToken,
    ): void {
        $amount = self::idrMonthly($row->plan_key);

        try {
            $response = Http::withBasicAuth(config('services.midtrans.server_key'), '')
                ->post(self::apiBaseUrl().'/subscriptions', [
                    'name' => 'Syntexis '.$row->plan_key,
                    'amount' => $amount,
                    'currency' => 'IDR',
                    'payment_type' => 'credit_card',
                    'token' => $cardToken,
                    'schedule' => [
                        'interval' => 1,
                        'interval_unit' => 'month',
                        // The initial Snap charge covers the first period.
                        'start_at' => $row->period_ends_at->copy()->addDay()->toDateString(),
                    ],
                    'metadata' => ['organization_id' => $organization->id, 'plan_key' => $row->plan_key],
                ])
                ->throw();

            $row->provider_subscription_id = (string) $response->json('id');
        } catch (\Throwable $exception) {
            // The paid period is already secured; the recurring piece can be
            // re-created on the next notification or manually.
            Log::error('Failed to create Midtrans subscription.', [
                'organization_id' => $organization->id,
                'error' => $exception->getMessage(),
            ]);
        }
    }

    /**
     * Deactivate the recurring piece at Midtrans on cancellation.
     */
    public static function cancel(GatewaySubscription $row): void
    {
        // Stop the auto-charge; the paid period (period_ends_at) still runs.
        if ($row->provider_subscription_id !== null && self::configured()) {
            Http::withBasicAuth(config('services.midtrans.server_key'), '')
                ->delete(self::apiBaseUrl().'/subscriptions/'.$row->provider_subscription_id)
                ->throw();
        }

        $row->status = 'canceling';
        $row->save();
    }

    private static function idrMonthly(string $planKey): int
    {
        $plan = config('plans.plans.'.$planKey);

        if (! is_array($plan) || ! isset($plan['idr_monthly'])) {
            throw new \InvalidArgumentException("Plan [{$planKey}] has no Indonesian price.");
        }

        return (int) $plan['idr_monthly'];
    }

    private static function orderPrefix(): string
    {
        return 'syntexis-sub';
    }
}
