<?php

namespace App\Services\Payment;

/**
 * What a provider gives back when a payment is started: where to send the payer, and the
 * provider's own handle for the attempt (if it issues one this early).
 */
class GatewayInitiation
{
    public function __construct(
        public readonly string $redirectUrl,
        public readonly ?string $providerRef = null,
        public readonly array $raw = [],
    ) {}
}
