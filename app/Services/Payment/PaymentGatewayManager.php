<?php

namespace App\Services\Payment;

use App\Models\Payments\PaymentGatewayConfig;
use App\Services\Payment\Gateways\BkashGateway;
use App\Services\Payment\Gateways\NagadGateway;
use App\Services\Payment\Gateways\SimulatedGateway;
use App\Services\Payment\Gateways\SslCommerzGateway;
use Illuminate\Support\Collection;

/**
 * Resolves the adapter a branch should use for a provider. A sandbox branch with no credentials
 * gets the simulator instead of the real provider, so online payment is demonstrable on day one
 * and only becomes a live integration once someone enters merchant keys.
 */
class PaymentGatewayManager
{
    private const ADAPTERS = [
        'bkash' => BkashGateway::class,
        'nagad' => NagadGateway::class,
        'sslcommerz' => SslCommerzGateway::class,
    ];

    public function driver(PaymentGatewayConfig $config): PaymentGatewayInterface
    {
        if ($config->isSimulated()) {
            return new SimulatedGateway($config->provider);
        }

        $adapter = self::ADAPTERS[$config->provider] ?? null;

        if ($adapter === null) {
            throw new GatewayException("No adapter is registered for \"{$config->provider}\".");
        }

        return app($adapter);
    }

    /** The config a payment must run through, or a clear refusal. */
    public function configFor(int $branchId, string $provider): PaymentGatewayConfig
    {
        $config = PaymentGatewayConfig::withoutBranchScope()
            ->where('branch_id', $branchId)
            ->where('provider', $provider)
            ->first();

        if (! $config || ! $config->is_enabled) {
            throw new GatewayException(ucfirst($provider).' is not enabled for this branch.');
        }

        if ($config->mode === 'live' && $config->credentialSet() === []) {
            throw new GatewayException(ucfirst($provider).' is in live mode but has no credentials.');
        }

        return $config;
    }

    /** @return Collection<int, PaymentGatewayConfig> */
    public function enabled(int $branchId): Collection
    {
        return PaymentGatewayConfig::withoutBranchScope()
            ->where('branch_id', $branchId)
            ->where('is_enabled', true)
            ->orderBy('provider')
            ->get();
    }
}
