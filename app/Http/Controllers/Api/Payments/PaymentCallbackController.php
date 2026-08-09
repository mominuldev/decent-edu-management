<?php

namespace App\Http\Controllers\Api\Payments;

use App\Http\Controllers\Controller;
use App\Models\Payments\PaymentGatewayConfig;
use App\Models\Payments\PaymentIntent;
use App\Services\Payment\GatewayException;
use App\Services\Payment\PaymentGatewayManager;
use App\Services\Payment\PaymentSettlement;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * The one public, unauthenticated payment endpoint.
 *
 * Every provider reaches it: bKash and Nagad as a browser redirect, SSLCommerz as both a browser
 * POST and a server-to-server IPN. All four arrivals are the same operation and settlement is
 * idempotent, so it does not matter which lands first or how many times.
 *
 * Authentication is per-provider and lives in the adapter (a signed IPN field, or a second
 * authenticated call back to the provider). Nothing here trusts the request body: the branch and
 * the amount come from the stored intent, found by our own reference.
 */
class PaymentCallbackController extends Controller
{
    public function __construct(
        private readonly PaymentGatewayManager $gateways,
        private readonly PaymentSettlement $settlement,
    ) {}

    public function handle(Request $request, string $provider): JsonResponse|RedirectResponse
    {
        abort_unless(in_array($provider, PaymentGatewayConfig::PROVIDERS, true), 404, 'Unknown payment provider.');

        $intent = $this->findIntent($request, $provider);

        if (! $intent) {
            Log::warning('payment.callback.unknown_intent', ['provider' => $provider, 'params' => $request->all()]);

            return $this->respond($request, null, 'This payment could not be matched to a request.', 404);
        }

        $config = PaymentGatewayConfig::withoutBranchScope()
            ->where('branch_id', $intent->branch_id)
            ->where('provider', $provider)
            ->first();

        if (! $config) {
            return $this->respond($request, $intent, 'This branch is no longer configured for '.$provider.'.', 409);
        }

        try {
            $result = $this->gateways->driver($config)->handleCallback($request, $config);
        } catch (GatewayException $e) {
            // Verification failed — a forged or corrupted callback. The intent is untouched.
            Log::warning('payment.callback.rejected', ['intent' => $intent->id, 'reason' => $e->getMessage()]);

            return $this->respond($request, $intent, 'Payment verification failed.', 422);
        }

        $intent = $this->settlement->settle($intent, $result);

        return $this->respond($request, $intent, 'Payment processed.', 200);
    }

    /**
     * Locate the intent from whichever field this provider echoes our reference back in. Falls
     * back to the provider's own id for a repeat notification that omits ours.
     */
    private function findIntent(Request $request, string $provider): ?PaymentIntent
    {
        $reference = collect(['tran_id', 'merchantInvoiceNumber', 'order_id', 'reference', 'payerReference'])
            ->map(fn (string $key) => $request->input($key))
            ->first(fn ($v) => filled($v));

        if (filled($reference)) {
            $intent = PaymentIntent::withoutBranchScope()->where('reference', $reference)->first();

            if ($intent) {
                return $intent;
            }
        }

        $providerRef = collect(['paymentID', 'payment_ref_id', 'val_id', 'provider_ref'])
            ->map(fn (string $key) => $request->input($key))
            ->first(fn ($v) => filled($v));

        return filled($providerRef)
            ? PaymentIntent::withoutBranchScope()->where('provider', $provider)->where('provider_ref', $providerRef)->first()
            : null;
    }

    /**
     * A browser gets sent back to the SPA's result screen; a server-to-server notification gets
     * JSON. A 302 answer to an IPN would just be followed and logged as noise.
     */
    private function respond(Request $request, ?PaymentIntent $intent, string $message, int $status): JsonResponse|RedirectResponse
    {
        if (str_contains((string) $request->header('Accept'), 'text/html')) {
            return redirect()->away(
                rtrim(config('app.url'), '/').'/payments/'.($intent?->reference ?? 'unknown').'/result'
            );
        }

        return $status < 400
            ? ApiResponse::success(['reference' => $intent?->reference, 'status' => $intent?->status], $message)
            : ApiResponse::error($message, 'PAYMENT_CALLBACK_REJECTED', $status);
    }

    /**
     * Lets the payer's own screen poll for the outcome without logging in — the reference is a
     * 12-character random token, and this returns only whether it worked.
     */
    public function status(string $reference): JsonResponse
    {
        $intent = PaymentIntent::withoutBranchScope()->where('reference', $reference)->firstOrFail();

        return ApiResponse::success([
            'reference' => $intent->reference,
            'provider' => $intent->provider,
            'amount' => (float) $intent->amount,
            'status' => $intent->status,
            'reconciled' => $intent->fee_collection_id !== null,
        ], 'Payment status retrieved.');
    }
}
