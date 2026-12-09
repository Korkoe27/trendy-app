<?php

namespace App\Http\Controllers;

use App\Services\OnlineOrderService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Paystack's payment notifications. Not behind login (Paystack has no session); the signature is the check. */
class PaystackWebhookController extends Controller
{
    public function __invoke(Request $request, OnlineOrderService $online): Response
    {
        try {
            $online->handleWebhook($request->getContent(), $request->header('Paystack-Signature'), $request->header('x-paystack-signature'));
        } catch (\InvalidArgumentException) {
            return response('Invalid signature.', 401);
        }

        // Acknowledged even when the event is not one we act on, so Paystack stops retrying.
        return response('OK', 200);
    }
}
