<?php

namespace App\Services\Payment;

use App\Models\Payments\PaymentGatewayConfig;
use App\Models\Payments\PaymentIntent;
use Illuminate\Http\Request;

interface PaymentGatewayInterface
{
    /** Provider slug, matching payment_intents.provider. */
    public function key(): string;

    /**
     * Start a payment and return where to send the payer. Throws GatewayException if the
     * provider refuses — the intent stays `pending` and no money has moved.
     */
    public function initiate(PaymentIntent $intent, PaymentGatewayConfig $config, string $callbackUrl): GatewayInitiation;

    /**
     * Turn a callback or server-to-server notification into a verdict.
     *
     * Verification belongs here, not in the controller: each provider proves authenticity
     * differently (a signed IPN field, or a second authenticated call back to the provider), and
     * an adapter that cannot prove the payment is real must not report it as succeeded.
     */
    public function handleCallback(Request $request, PaymentGatewayConfig $config): GatewayResult;
}
