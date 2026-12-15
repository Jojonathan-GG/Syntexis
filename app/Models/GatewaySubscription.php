<?php

namespace App\Models;

use Database\Factories\GatewaySubscriptionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A subscription held at a non-Stripe gateway (Midtrans, NOWPayments).
 *
 * Stripe stays in Cashier's own tables; this row is the equivalent record
 * for gateway billing, resolved by PlanService after the Stripe check.
 *
 * @property string $provider midtrans|nowpayments
 * @property string $status pending|active|canceling|canceled|past_due|expired
 */
#[Fillable([
    'organization_id',
    'provider',
    'plan_key',
    'status',
    'provider_subscription_id',
    'provider_order_id',
    'period_ends_at',
])]
class GatewaySubscription extends Model
{
    /** @use HasFactory<GatewaySubscriptionFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'period_ends_at' => 'datetime',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /**
     * Whether this row currently grants its plan's entitlements.
     */
    public function entitles(): bool
    {
        return in_array($this->status, ['active', 'canceling'], true)
            && $this->period_ends_at !== null
            && $this->period_ends_at->isFuture();
    }
}
