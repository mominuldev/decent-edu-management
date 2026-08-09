<?php

namespace App\Models\QuestionBank;

use App\Models\Academic\SchoolClass;
use App\Models\Academic\Subject;
use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** One reusable question in the branch's library. */
class Question extends Model
{
    use BelongsToBranch, SoftDeletes;

    public const TYPES = ['mcq', 'short', 'broad', 'true_false', 'fill_blank'];

    public const DIFFICULTIES = ['easy', 'medium', 'hard'];

    protected $fillable = [
        'branch_id', 'subject_id', 'class_id', 'type', 'difficulty', 'marks',
        'body', 'body_bn', 'options', 'answer', 'status', 'created_by',
    ];

    protected function casts(): array
    {
        return ['options' => 'array', 'marks' => 'decimal:2', 'status' => 'boolean'];
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    public function scopeSearch(Builder $query, string $term): Builder
    {
        return $query->where(fn ($q) => $q->where('body', 'like', "%{$term}%")->orWhere('body_bn', 'like', "%{$term}%"));
    }
}
