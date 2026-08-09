<?php

namespace App\Models\Examinations;

use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A weighted pool of earlier exams feeding into one combined exam.
 * The group's exams are pooled (sum obtained / sum total) and claim `weight_percent`
 * of the final subject mark.
 */
class ExamContributionGroup extends Model
{
    use BelongsToBranch;

    protected $fillable = ['branch_id', 'exam_id', 'label', 'weight_percent', 'serial', 'created_by'];

    protected function casts(): array
    {
        return [
            'weight_percent' => 'decimal:2',
            'serial' => 'integer',
        ];
    }

    /** The combined exam this group feeds into. */
    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }

    /** The earlier exams pooled by this group. */
    public function exams(): BelongsToMany
    {
        return $this->belongsToMany(Exam::class, 'exam_contribution_group_exam', 'exam_contribution_group_id', 'exam_id');
    }
}
