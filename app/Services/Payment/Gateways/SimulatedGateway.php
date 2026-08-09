<?php

namespace App\Services\Payment\Gateways;

use App\Models\Payments\PaymentGatewayConfig;
use App\Models\Payments\PaymentIntent;
use App\Services\Payment\GatewayException;
use App\Services\Payment\GatewayInitiation;
use App\Services\Payment\GatewayResult;
use App\Services\Payment\PaymentGatewayInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Stands in for a real provider when a branch is in sandbox mode with no credentials — the same
 * position LogSmsGateway occupies for SMS. It exercises the entire production path (intent →
 * redirect → verified callback → settlement → receipt → ledger), so the parts of online payment
 * that are ours can be demonstrated and tested end to end without a merchant account.
 *
 * The callback is still signed: the token is an HMAC of the reference under the app key, so even
 * the simulator cannot be driven by anyone who has only guessed a reference.
 */
class SimulatedGateway implements PaymentGatewayInterface
{
    public function __construct(private readonly string $provider) {}

    public function key(): string
    {
        return $this->provider;
    }

    public function initiate(PaymentIntent $intent, PaymentGatewayConfig $config, string $callbackUrl): GatewayInitiation
    {
        // A checkout page served by the SPA, offering "paid" and "failed" outcomes. It posts back
        // to the same callback route a real provider would, so nothing downstream is bypassed.
        $url = rtrim(config('app.url'), '/').'/payments/simulate/'.$intent->reference
            .'?token='.self::token($intent->reference)
            .'&provider='.$this->provider
            .'&amount='.number_format((float) $intent->amount, 2, '.', '');

        return new GatewayInitiation(
            redirectUrl: $url,
            providerRef: 'SIM-'.strtoupper(Str::random(10)),
            raw: ['simulated' => true],
        );
    }

    public function handleCallback(Request $request, PaymentGatewayConfig $config): GatewayResult
    {
        $reference = (string) $request->input('reference');
        $token = (string) $request->input('token');

        if ($reference === '' || ! hash_equals(self::token($reference), $token)) {
            throw new GatewayException('Simulated callback signature is invalid.');
        }

        $outcome = $request->input('outcome') === 'failed' ? GatewayResult::FAILED : GatewayResult::SUCCEEDED;

        return new GatewayResult(
            reference: $reference,
            status: $outcome,
            providerRef: (string) $request->input('provider_ref', 'SIMTRX'.strtoupper(Str::random(8))),
            amount: $request->filled('amount') ? (float) $request->input('amount') : null,
            failureReason: $outcome === GatewayResult::FAILED ? 'Declined in simulator.' : null,
            raw: $request->all(),
        );
    }

    public static function token(string $reference): string
    {
        return hash_hmac('sha256', 'payment-sim:'.$reference, (string) config('app.key'));
    }
}
