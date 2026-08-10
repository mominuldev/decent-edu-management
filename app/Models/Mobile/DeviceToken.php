<?php

namespace App\Models\Mobile;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class DeviceToken extends Model
{
    use HasFactory;

    protected $fillable = ['owner_type', 'owner_id', 'platform', 'token', 'token_hash', 'device_name', 'last_seen_at'];

    protected $hidden = ['token', 'token_hash'];

    protected function casts(): array
    {
        return ['last_seen_at' => 'datetime'];
    }

    /** Staff (`User`) or a family login (`PortalUser`) — a phone belongs to whoever holds it. */
    public function owner(): MorphTo
    {
        return $this->morphTo();
    }

    /** Provider tokens run past MySQL's index key length, so the unique key is a hash of one. */
    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }
}
