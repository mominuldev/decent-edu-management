<?php

namespace App\Services\Payment\Gateways;

use App\Models\Payments\PaymentGatewayConfig;
use App\Models\Payments\PaymentIntent;
use App\Services\Payment\GatewayException;
use App\Services\Payment\GatewayInitiation;
use App\Services\Payment\GatewayResult;
use App\Services\Payment\PaymentGatewayInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

/**
 * Nagad DFS checkout. Nagad does not sign its callbacks in a way we can verify locally, so the
 * redirect is treated purely as a hint: the verdict always comes from the payment-verify call
 * back to Nagad, keyed by payment_ref_id.
 *
 * The initialize/complete handshake is RSA both ways — request bodies are encrypted with Nagad's
 * public key and signed with the merchant private key. Written against Nagad's published sandbox
 * contract; not yet exercised against a live merchant account.
 *
 * Credentials: merchant_id, merchant_private_key (PEM), nagad_public_key (PEM), account_number.
 */
class NagadGateway implements PaymentGatewayInterface
{
    public function key(): string
    {
        return 'nagad';
    }

    public function initiate(PaymentIntent $intent, PaymentGatewayConfig $config, string $callbackUrl): GatewayInitiation
    {
        $creds = $this->credentials($config);
        $merchantId = $creds['merchant_id'];
        $dateTime = now()->format('YmdHis');

        // Step 1 — initialize. Nagad answers with a payment reference and a challenge that must
        // be echoed back, which is what stops an initialize response being replayed.
        $sensitive = [
            'merchantId' => $merchantId,
            'datetime' => $dateTime,
            'orderId' => $intent->reference,
            'challenge' => bin2hex(random_bytes(10)),
        ];

        $initResponse = Http::timeout(30)
            ->withHeaders($this->headers())
            ->post($this->baseUrl($config)."/check-out/initialize/{$merchantId}/{$intent->reference}", [
                'accountNumber' => $creds['account_number'] ?? '',
                'dateTime' => $dateTime,
                'sensitiveData' => $this->encrypt($sensitive, $creds['nagad_public_key']),
                'signature' => $this->sign($sensitive, $creds['merchant_private_key']),
            ]);

        $decoded = $this->decryptResponse($initResponse->json() ?? [], $creds['merchant_private_key']);
        $paymentReferenceId = $decoded['paymentReferenceId'] ?? null;

        if (blank($paymentReferenceId)) {
            throw new GatewayException('Nagad would not initialize the payment: '
                .($initResponse->json('message') ?? $initResponse->status()));
        }

        // Step 2 — complete, carrying the amount and Nagad's own challenge back.
        $order = [
            'merchantId' => $merchantId,
            'orderId' => $intent->reference,
            'currencyCode' => '050',
            'amount' => number_format((float) $intent->amount, 2, '.', ''),
            'challenge' => $decoded['challenge'] ?? '',
        ];

        $completeResponse = Http::timeout(30)
            ->withHeaders($this->headers())
            ->post($this->baseUrl($config)."/check-out/complete/{$paymentReferenceId}", [
                'sensitiveData' => $this->encrypt($order, $creds['nagad_public_key']),
                'signature' => $this->sign($order, $creds['merchant_private_key']),
                'merchantCallbackURL' => $callbackUrl,
            ]);

        $callbackTarget = $completeResponse->json('callBackUrl');

        if (blank($callbackTarget)) {
            throw new GatewayException('Nagad would not complete the checkout: '
                .($completeResponse->json('message') ?? $completeResponse->status()));
        }

        return new GatewayInitiation(
            redirectUrl: $callbackTarget,
            providerRef: $paymentReferenceId,
            raw: ['payment_reference_id' => $paymentReferenceId],
        );
    }

    public function handleCallback(Request $request, PaymentGatewayConfig $config): GatewayResult
    {
        $config = $config->fresh() ?? $config;
        $paymentRefId = (string) $request->input('payment_ref_id');
        $reference = (string) $request->input('order_id');

        if ($paymentRefId === '') {
            throw new GatewayException('Nagad callback carried no payment_ref_id.');
        }

        // The redirect's own status field is advisory; Nagad is asked directly.
        $verified = Http::timeout(30)
            ->withHeaders($this->headers())
            ->get($this->baseUrl($config)."/verify/payment/{$paymentRefId}")
            ->json() ?? [];

        $succeeded = strtolower((string) ($verified['status'] ?? '')) === 'success';

        return new GatewayResult(
            reference: (string) ($verified['orderId'] ?? $reference),
            status: $succeeded ? GatewayResult::SUCCEEDED : GatewayResult::FAILED,
            providerRef: $verified['issuerPaymentRefNo'] ?? $paymentRefId,
            amount: isset($verified['amount']) ? (float) $verified['amount'] : null,
            failureReason: $succeeded ? null : ($verified['statusMessage'] ?? 'Nagad did not confirm the payment.'),
            raw: $verified ?: $request->all(),
        );
    }

    private function encrypt(array $payload, string $publicKeyPem): string
    {
        $key = openssl_pkey_get_public($this->pem($publicKeyPem, 'PUBLIC KEY'));
        if ($key === false) {
            throw new GatewayException('The Nagad public key stored for this branch could not be read.');
        }

        openssl_public_encrypt(json_encode($payload), $encrypted, $key);

        return base64_encode((string) $encrypted);
    }

    private function sign(array $payload, string $privateKeyPem): string
    {
        $key = openssl_pkey_get_private($this->pem($privateKeyPem, 'PRIVATE KEY'));
        if ($key === false) {
            throw new GatewayException('The merchant private key stored for this branch could not be read.');
        }

        openssl_sign(json_encode($payload), $signature, $key, OPENSSL_ALGO_SHA256);

        return base64_encode((string) $signature);
    }

    /** @return array<string, mixed> */
    private function decryptResponse(array $body, string $privateKeyPem): array
    {
        if (blank($body['sensitiveData'] ?? null)) {
            return [];
        }

        $key = openssl_pkey_get_private($this->pem($privateKeyPem, 'PRIVATE KEY'));
        if ($key === false) {
            throw new GatewayException('The merchant private key stored for this branch could not be read.');
        }

        openssl_private_decrypt(base64_decode($body['sensitiveData']), $decrypted, $key);

        return json_decode((string) $decrypted, true) ?: [];
    }

    /** Accept keys pasted either bare or already wrapped in PEM armour. */
    private function pem(string $key, string $label): string
    {
        $key = trim($key);

        if (str_starts_with($key, '-----BEGIN')) {
            return $key;
        }

        return "-----BEGIN {$label}-----\n".chunk_split($key, 64, "\n")."-----END {$label}-----\n";
    }

    /** @return array<string, string> */
    private function headers(): array
    {
        return [
            'Content-Type' => 'application/json',
            'X-KM-Api-Version' => 'v-0.2.0',
            'X-KM-IP-V4' => request()->ip() ?? '127.0.0.1',
            'X-KM-Client-Type' => 'PC_WEB',
        ];
    }

    private function baseUrl(PaymentGatewayConfig $config): string
    {
        return $config->mode === 'live'
            ? 'https://api.mynagad.com/api/dfs'
            : 'https://sandbox.mynagad.com:10060/remote-payment-gateway-1.0/api/dfs';
    }

    /** @return array<string, string> */
    private function credentials(PaymentGatewayConfig $config): array
    {
        $creds = $config->credentialSet();

        foreach (['merchant_id', 'merchant_private_key', 'nagad_public_key'] as $key) {
            if (blank($creds[$key] ?? null)) {
                throw new GatewayException("Nagad is missing the \"{$key}\" credential for this branch.");
            }
        }

        return $creds;
    }
}
