<?php

namespace App\Models\Ai;

use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Message extends Model
{
    use BelongsToBranch, HasFactory;

    protected $table = 'ai_messages';

    protected $fillable = [
        'branch_id', 'conversation_id', 'role', 'text', 'blocks',
        'tool_calls', 'input_tokens', 'output_tokens', 'stop_reason',
    ];

    protected function casts(): array
    {
        return ['blocks' => 'array', 'tool_calls' => 'array'];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class, 'conversation_id');
    }
}
