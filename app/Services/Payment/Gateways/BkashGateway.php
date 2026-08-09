<?php

namespace App\Services\Payment\Gateways;

use App\Models\Payments\PaymentGatewayConfig;
use App\Models\Payments\PaymentIntent;
use App\Services\Payment\GatewayException;
use App\Services\Payment\GatewayInitiation;
use App\Services\Payment\GatewayResult;
use App\Services\Payment\PaymentGatewayInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * bKash Tokenized Checkout (v1.2.0-beta): grant a token, create the payment, send the payer to
 * bKash, then *execute* on return — bKash only debits the wallet on execute, so a callback alone
 * proves nothing and this adapter never reports success without it.
 *
 * Written against bKash's published sandbox contract. It has not been run against a live merchant
 * account — this project has no bKash credentials — so treat the first real sandbox run as the
 * verification step. The parts that decide what happens to money afterwards (idempotency,
 * settlement, reconciliation) do not live here; see PaymentSettlement.
 *
 * Credentials: app_key, app_secret, username, password.
 */
class BkashGateway implements PaymentGatewayInterface
{
    public function key(): string
    {
        return 'bkash';
    }

    public function initiate(PaymentIntent $intent, PaymentGatewayConfig $config, string $callbackUrl): GatewayInitiation
    {
        $creds = $this->credentials($config);

        $response = Http::timeout(30)
            ->withHeaders($this->authHeaders($config, $creds))
            ->post($this->baseUrl($config).'/create', [
                'mode' => '0011',                       // checkout (URL) mode
                'payerReference' => $intent->reference,
                'callbackURL' => $callbackUrl,
                'amount' => number_format((float) $intent->amount, 2, '.', ''),
                'currency' => 'BDT',
                'intent' => 'sale',
                'merchantInvoiceNumber' => $intent->reference,
            ]);

        $body = $response->json() ?? [];

        if (! $response->successful() || blank($body['bkashURL'] ?? null)) {
            throw new GatewayException('bKash refused the payment: '.($body['statusMessage'] ?? $response->status()));
        }

        return new GatewayInitiation(
            redirectUrl: $body['bkashURL'],
            providerRef: $body['paymentID'] ?? null,
            raw: $body,
        );
    }

    public function handleCallback(Request $request, PaymentGatewayConfig $config): GatewayResult
    {
        $paymentId = (string) $request->input('paymentID');
        $status = strtolower((string) $request->input('status'));

        if ($paymentId === '') {
            throw new GatewayException('bKash callback carried no paymentID.');
        }

        if ($status !== 'success') {
            return new GatewayResult(
                reference: (string) $request->input('merchantInvoiceNumber', $request->input('reference', '')),
                status: $status === 'cancel' ? GatewayResult::CANCELLED : GatewayResult::FAILED,
                providerRef: $paymentId,
                failureReason: 'bKash reported "'.$status.'".',
                raw: $request->all(),
            );
        }

        $creds = $this->credentials($config);
        $body = $this->execute($config, $creds, $paymentId);

        // execute is not idempotent — a repeated callback gets an error, and the authoritative
        // answer is then the status query.
        if (blank($body['transactionStatus'] ?? null)) {
            $body = $this->queryStatus($config, $creds, $paymentId);
        }

        $completed = ($body['transactionStatus'] ?? null) === 'Completed';

        return new GatewayResult(
            reference: (string) ($body['merchantInvoiceNumber'] ?? $request->input('merchantInvoiceNumber', '')),
            status: $completed ? GatewayResult::SUCCEEDED : GatewayResult::FAILED,
            providerRef: $body['trxID'] ?? $paymentId,
            amount: isset($body['amount']) ? (float) $body['amount'] : null,
            failureReason: $completed ? null : ($body['statusMessage'] ?? 'bKash did not complete the transaction.'),
            raw: $body,
        );
    }

    /** @return array<string, mixed> */
    private function execute(PaymentGatewayConfig $config, array $creds, string $paymentId): array
    {
        $response = Http::timeout(30)
            ->withHeaders($this->authHeaders($config, $creds))
            ->post($this->baseUrl($config).'/execute', ['paymentID' => $paymentId]);

        return $response->json() ?? [];
    }

    /** @return array<string, mixed> */
    private function queryStatus(PaymentGatewayConfig $config, array $creds, string $paymentId): array
    {
        $response = Http::timeout(30)
            ->withHeaders($this->authHeaders($config, $creds))
            ->post($this->baseUrl($config).'/payment/status', ['paymentID' => $paymentId]);

        return $response->json() ?? [];
    }

    /**
     * Grant tokens last an hour; cache just under that, per branch, so a burst of payments does
     * not spend a token grant each.
     */
    private function token(PaymentGatewayConfig $config, array $creds): string
    {
        return Cache::remember(
            "bkash:token:{$config->branch_id}:{$config->mode}",
            now()->addMinutes(50),
            function () use ($config, $creds) {
                $response = Http::timeout(30)
                    ->withHeaders(['username' => $creds['username'], 'password' => $creds['password']])
                    ->post($this->baseUrl($config).'/token/grant', [
                        'app_key' => $creds['app_key'],
                        'app_secret' => $creds['app_secret'],
                    ]);

                $token = $response->json('id_token');
                if (blank($token)) {
                    throw new GatewayException('bKash would not issue a token: '.$response->status());
                }

                return $token;
            },
        );
    }

    /** @return array<string, string> */
    private function authHeaders(PaymentGatewayConfig $config, array $creds): array
    {
        return [
            'Authorization' => $this->token($config, $creds),
            'X-APP-Key' => $creds['app_key'],
            'Accept' => 'application/json',
        ];
    }

    private function baseUrl(PaymentGatewayConfig $config): string
    {
        return $config->mode === 'live'
            ? 'https://tokenized.pay.bka.sh/v1.2.0-beta/tokenized/checkout'
            : 'https://tokenized.sandbox.bka.sh/v1.2.0-beta/tokenized/checkout';
    }

    /** @return array<string, string> */
    private function credentials(PaymentGatewayConfig $config): array
    {
        $creds = $config->credentialSet();

        foreach (['app_key', 'app_secret', 'username', 'password'] as $key) {
            if (blank($creds[$key] ?? null)) {
                throw new GatewayException("bKash is missing the \"{$key}\" credential for this branch.");
            }
        }

        return $creds;
    }
}
