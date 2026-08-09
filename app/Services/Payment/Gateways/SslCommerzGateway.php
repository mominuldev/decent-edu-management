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
 * SSLCommerz hosted checkout. The IPN is signed (verify_sign / verify_key), and this adapter
 * checks that signature *and* re-validates through SSLCommerz's own validation API before
 * reporting success — the signature proves the message is theirs, the validation call proves the
 * amount, because an attacker replaying a genuine older IPN would pass the first test alone.
 *
 * Written against SSLCommerz's published sandbox contract; not yet exercised against a live
 * store account.
 *
 * Credentials: store_id, store_passwd.
 */
class SslCommerzGateway implements PaymentGatewayInterface
{
    public function key(): string
    {
        return 'sslcommerz';
    }

    public function initiate(PaymentIntent $intent, PaymentGatewayConfig $config, string $callbackUrl): GatewayInitiation
    {
        $creds = $this->credentials($config);
        $student = $intent->student;

        $response = Http::timeout(30)->asForm()->post($this->baseUrl($config).'/gwprocess/v4/api.php', [
            'store_id' => $creds['store_id'],
            'store_passwd' => $creds['store_passwd'],
            'total_amount' => number_format((float) $intent->amount, 2, '.', ''),
            'currency' => 'BDT',
            'tran_id' => $intent->reference,
            'success_url' => $callbackUrl,
            'fail_url' => $callbackUrl,
            'cancel_url' => $callbackUrl,
            'ipn_url' => $callbackUrl,
            'cus_name' => $student?->name ?? 'Student',
            'cus_email' => 'noreply@'.parse_url((string) config('app.url'), PHP_URL_HOST),
            'cus_phone' => $student?->mobile ?? $student?->father_mobile ?? '00000000000',
            'cus_add1' => $student?->present_address ?? 'N/A',
            'cus_city' => 'Dhaka',
            'cus_country' => 'Bangladesh',
            'shipping_method' => 'NO',
            'product_name' => 'Tuition fees',
            'product_category' => 'Education',
            'product_profile' => 'non-physical-goods',
        ]);

        $body = $response->json() ?? [];

        if (($body['status'] ?? null) !== 'SUCCESS' || blank($body['GatewayPageURL'] ?? null)) {
            throw new GatewayException('SSLCommerz refused the session: '.($body['failedreason'] ?? $response->status()));
        }

        return new GatewayInitiation(
            redirectUrl: $body['GatewayPageURL'],
            providerRef: $body['sessionkey'] ?? null,
            raw: $body,
        );
    }

    public function handleCallback(Request $request, PaymentGatewayConfig $config): GatewayResult
    {
        $creds = $this->credentials($config);
        $payload = $request->all();
        $reference = (string) $request->input('tran_id');
        $status = strtoupper((string) $request->input('status'));

        if ($reference === '') {
            throw new GatewayException('SSLCommerz callback carried no tran_id.');
        }

        if ($status !== 'VALID' && $status !== 'VALIDATED') {
            return new GatewayResult(
                reference: $reference,
                status: $status === 'CANCELLED' ? GatewayResult::CANCELLED : GatewayResult::FAILED,
                providerRef: $request->input('bank_tran_id') ?: $request->input('val_id'),
                failureReason: 'SSLCommerz reported "'.($status ?: 'no status').'".',
                raw: $payload,
            );
        }

        if (! $this->signatureIsValid($payload, $creds['store_passwd'])) {
            throw new GatewayException('SSLCommerz callback failed signature verification.');
        }

        // Authoritative amount and status, straight from SSLCommerz rather than the POST body.
        $validation = $this->validate($config, $creds, (string) $request->input('val_id'));
        $validated = in_array(strtoupper((string) ($validation['status'] ?? '')), ['VALID', 'VALIDATED'], true);

        return new GatewayResult(
            reference: (string) ($validation['tran_id'] ?? $reference),
            status: $validated ? GatewayResult::SUCCEEDED : GatewayResult::FAILED,
            providerRef: $validation['bank_tran_id'] ?? $request->input('bank_tran_id') ?: $request->input('val_id'),
            amount: isset($validation['amount']) ? (float) $validation['amount'] : null,
            failureReason: $validated ? null : 'SSLCommerz validation did not confirm the transaction.',
            raw: $validation ?: $payload,
        );
    }

    /**
     * SSLCommerz's documented scheme: hash the fields named in verify_key, plus an md5 of the
     * store password, in key order, and compare with verify_sign.
     */
    private function signatureIsValid(array $payload, string $storePassword): bool
    {
        $verifySign = (string) ($payload['verify_sign'] ?? '');
        $verifyKey = (string) ($payload['verify_key'] ?? '');

        if ($verifySign === '' || $verifyKey === '') {
            return false;
        }

        $fields = [];
        foreach (explode(',', $verifyKey) as $key) {
            $key = trim($key);
            $fields[$key] = (string) ($payload[$key] ?? '');
        }
        $fields['store_passwd'] = md5($storePassword);
        ksort($fields);

        $hashString = collect($fields)->map(fn ($v, $k) => $k.'='.$v)->implode('&');

        return hash_equals(md5($hashString), $verifySign);
    }

    /** @return array<string, mixed> */
    private function validate(PaymentGatewayConfig $config, array $creds, string $valId): array
    {
        if ($valId === '') {
            return [];
        }

        $response = Http::timeout(30)->get($this->baseUrl($config).'/validator/api/validationserverAPI.php', [
            'val_id' => $valId,
            'store_id' => $creds['store_id'],
            'store_passwd' => $creds['store_passwd'],
            'format' => 'json',
        ]);

        return $response->json() ?? [];
    }

    private function baseUrl(PaymentGatewayConfig $config): string
    {
        return $config->mode === 'live'
            ? 'https://securepay.sslcommerz.com'
            : 'https://sandbox.sslcommerz.com';
    }

    /** @return array<string, string> */
    private function credentials(PaymentGatewayConfig $config): array
    {
        $creds = $config->credentialSet();

        foreach (['store_id', 'store_passwd'] as $key) {
            if (blank($creds[$key] ?? null)) {
                throw new GatewayException("SSLCommerz is missing the \"{$key}\" credential for this branch.");
            }
        }

        return $creds;
    }
}
