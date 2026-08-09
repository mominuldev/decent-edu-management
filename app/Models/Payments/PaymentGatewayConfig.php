<?php

namespace App\Models\Payments;

use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A branch's credentials for one payment provider. `credentials` is encrypted at rest and is
 * never serialised to the API — PaymentGatewayConfigController returns only which keys are set.
 */
class PaymentGatewayConfig extends Model
{
    use BelongsToBranch, HasFactory;

    public const PROVIDERS = ['bkash', 'nagad', 'sslcommerz'];

    protected $fillable = ['branch_id', 'provider', 'is_enabled', 'mode', 'credentials'];

    protected $hidden = ['credentials'];

    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'credentials' => 'encrypted:array',
        ];
    }

    /** @return array<string, string> */
    public function credentialSet(): array
    {
        return array_filter($this->credentials ?? [], fn ($v) => filled($v));
    }

    /**
     * A gateway with no credentials runs against the built-in simulator instead of the real
     * provider — see SimulatedGateway. Live mode without credentials is refused at initiation.
     */
    public function isSimulated(): bool
    {
        return $this->mode === 'sandbox' && $this->credentialSet() === [];
    }
}
