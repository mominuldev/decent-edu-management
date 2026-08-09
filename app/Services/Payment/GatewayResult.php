<?php

namespace App\Services\Payment;

/**
 * A provider's verdict on one payment attempt, normalised across providers. Produced by an
 * adapter from a callback or IPN and consumed by PaymentSettlement — which is the only code that
 * decides what happens next, so provider quirks stop at this boundary.
 */
class GatewayResult
{
    public const SUCCEEDED = 'succeeded';

    public const FAILED = 'failed';

    public const CANCELLED = 'cancelled';

    public const PENDING = 'processing';

    public function __construct(
        public readonly string $reference,
        public readonly string $status,
        public readonly ?string $providerRef = null,
        public readonly ?float $amount = null,
        public readonly ?string $failureReason = null,
        public readonly array $raw = [],
    ) {}

    public function succeeded(): bool
    {
        return $this->status === self::SUCCEEDED;
    }
}
