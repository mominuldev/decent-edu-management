<?php

namespace App\Models\Assignments;

use App\Models\Cms\Asset;
use App\Models\Concerns\BelongsToBranch;
use App\Models\Students\Student;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One student's response to one assignment. Marks are optional — plenty of homework is checked, not scored. */
class AssignmentSubmission extends Model
{
    use BelongsToBranch;

    protected $fillable = [
        'branch_id', 'assignment_id', 'student_id', 'submitted_at',
        'remarks', 'attachment_asset_id', 'marks', 'status', 'marked_by',
    ];

    protected function casts(): array
    {
        return ['submitted_at' => 'datetime', 'marks' => 'decimal:2'];
    }

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(Assignment::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function attachment(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'attachment_asset_id');
    }

    public function markedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'marked_by');
    }
}
