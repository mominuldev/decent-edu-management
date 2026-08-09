<?php

namespace App\Models\QuestionBank;

use App\Models\Academic\ClassConfig;
use App\Models\Academic\Subject;
use App\Models\Concerns\BelongsToBranch;
use App\Models\Examinations\Exam;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** A paper assembled from the bank. */
class QuestionPaper extends Model
{
    use BelongsToBranch, SoftDeletes;

    protected $fillable = [
        'branch_id', 'exam_id', 'class_config_id', 'subject_id',
        'title', 'total_marks', 'duration_minutes', 'instructions', 'created_by',
    ];

    protected function casts(): array
    {
        return ['total_marks' => 'decimal:2', 'duration_minutes' => 'integer'];
    }

    public function items(): HasMany
    {
        return $this->hasMany(QuestionPaperItem::class)->orderBy('serial');
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }

    public function classConfig(): BelongsTo
    {
        return $this->belongsTo(ClassConfig::class);
    }

    /** Sum of what this paper actually awards, honouring per-item overrides. */
    public function recalculateTotal(): void
    {
        $total = $this->items()->with('question')->get()
            ->sum(fn (QuestionPaperItem $i) => (float) ($i->marks_override ?? $i->question?->marks ?? 0));

        $this->update(['total_marks' => round($total, 2)]);
    }
}
