<?php

namespace App\Models\Admissions;

use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One applicant's mark on one entrance paper. */
class AdmissionApplicationMark extends Model
{
    use BelongsToBranch;

    protected $fillable = [
        'branch_id', 'admission_application_id', 'admission_exam_subject_id', 'obtained',
    ];

    protected function casts(): array
    {
        return ['obtained' => 'decimal:2'];
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(AdmissionApplication::class, 'admission_application_id');
    }

    public function examSubject(): BelongsTo
    {
        return $this->belongsTo(AdmissionExamSubject::class, 'admission_exam_subject_id');
    }
}
