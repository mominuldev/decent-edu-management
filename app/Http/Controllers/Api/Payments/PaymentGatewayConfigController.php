<?php

namespace App\Http\Controllers\Api\Payments;

use App\Http\Controllers\Controller;
use App\Models\Payments\PaymentGatewayConfig;
use App\Support\ApiResponse;
use App\Support\BranchContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Per-branch merchant credentials. Write-only by design: the API says which credential keys are
 * set, never their values, and an omitted key on update leaves the stored value alone so an admin
 * can toggle live mode without re-typing secrets.
 */
class PaymentGatewayConfigController extends Controller
{
    /** The credential keys each provider needs, in the order the form should show them. */
    public const FIELDS = [
        'bkash' => ['app_key', 'app_secret', 'username', 'password'],
        'nagad' => ['merchant_id', 'account_number', 'merchant_private_key', 'nagad_public_key'],
        'sslcommerz' => ['store_id', 'store_passwd'],
    ];

    public function index(): JsonResponse
    {
        $branchId = app(BranchContext::class)->idOrFail();

        $existing = PaymentGatewayConfig::query()->get()->keyBy('provider');

        $rows = collect(PaymentGatewayConfig::PROVIDERS)->map(function (string $provider) use ($existing) {
            $config = $existing->get($provider);
            $set = array_keys($config?->credentialSet() ?? []);

            return [
                'provider' => $provider,
                'is_enabled' => (bool) $config?->is_enabled,
                'mode' => $config?->mode ?? 'sandbox',
                'fields' => self::FIELDS[$provider],
                'configured_fields' => $set,
                // No credentials in sandbox means the built-in simulator, not a broken gateway.
                'simulated' => $config ? $config->isSimulated() : true,
            ];
        });

        return ApiResponse::success($rows, 'Payment gateways retrieved.', ['branch_id' => $branchId]);
    }

    public function update(Request $request, string $provider): JsonResponse
    {
        $branchId = app(BranchContext::class)->idOrFail();
        abort_unless(in_array($provider, PaymentGatewayConfig::PROVIDERS, true), 404, 'Unknown payment provider.');

        $data = $request->validate([
            'is_enabled' => ['required', 'boolean'],
            'mode' => ['required', Rule::in(['sandbox', 'live'])],
            'credentials' => ['nullable', 'array'],
            'credentials.*' => ['nullable', 'string', 'max:4000'],
        ]);

        $config = PaymentGatewayConfig::firstOrNew(['branch_id' => $branchId, 'provider' => $provider]);

        // Merge rather than replace: the form sends only the fields someone actually retyped.
        $credentials = $config->credentials ?? [];
        foreach ($data['credentials'] ?? [] as $key => $value) {
            if (! in_array($key, self::FIELDS[$provider], true)) {
                continue;
            }
            if ($value === null || $value === '') {
                unset($credentials[$key]);   // an explicitly emptied field is a deletion
            } else {
                $credentials[$key] = $value;
            }
        }

        abort_if(
            $data['is_enabled'] && $data['mode'] === 'live' && array_filter($credentials, fn ($v) => filled($v)) === [],
            422,
            'Live mode needs credentials before it can be enabled.',
        );

        $config->fill([
            'branch_id' => $branchId,
            'is_enabled' => $data['is_enabled'],
            'mode' => $data['mode'],
            'credentials' => $credentials,
        ])->save();

        return ApiResponse::success([
            'provider' => $provider,
            'is_enabled' => $config->is_enabled,
            'mode' => $config->mode,
            'configured_fields' => array_keys($config->credentialSet()),
            'simulated' => $config->isSimulated(),
        ], ucfirst($provider).' settings saved.');
    }
}
