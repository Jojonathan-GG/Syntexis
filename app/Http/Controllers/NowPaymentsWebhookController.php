<?php

namespace App\Http\Controllers;

use App\Services\Billing\NowPaymentsService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class NowPaymentsWebhookController extends Controller
{
    /**
     * NOWPayments IPN callbacks (crypto invoices).
     *
     * Authenticity comes from the HMAC-SHA512 body signature against the IPN
     * secret; registered outside the `web` group like Stripe's webhook.
     */
    public function __invoke(Request $request): Response
    {
        $rawBody = $request->getContent();
        $signature = (string) $request->header('x-nowpayments-sig', '');

        if (! NowPaymentsService::ipnIsValid($rawBody, $signature)) {
            return response('Invalid signature', 403);
        }

        NowPaymentsService::applyPayment((object) $request->json()->all());

        return response('ok');
    }
}
