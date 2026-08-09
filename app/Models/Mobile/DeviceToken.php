<?php

namespace App\Models\Mobile;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DeviceToken extends Model
{
    use HasFactory;

    protected $fillable = ['user_id', 'platform', 'token', 'token_hash', 'device_name', 'last_seen_at'];

    protected $hidden = ['token', 'token_hash'];

    protected function casts(): array
    {
        return ['last_seen_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Provider tokens run past MySQL's index key length, so the unique key is a hash of one. */
    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }
}
