<?php

namespace App\Http\Controllers;

use App\Services\AuditService;
use App\Services\Billing\MidtransService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class MidtransWebhookController extends Controller
{
    /**
     * Midtrans payment and subscription notifications.
     *
     * Like Stripe's webhook, this is registered outside the `web` group:
     * authenticity comes from the SHA-512 signature, not CSRF.
     */
    public function __invoke(Request $request): Response
    {
        $notification = (object) $request->json()->all();

        if (! MidtransService::signatureIsValid($notification)) {
            return response('Invalid signature', 403);
        }

        MidtransService::applyNotification($notification);

        AuditService::record('billing.midtrans_notification', null, 'Midtrans notification processed.', [
            'order_id' => $notification->order_id ?? null,
            'status' => $notification->transaction_status ?? null,
        ]);

        return response('ok');
    }
}
