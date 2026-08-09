<?php

namespace App\Models\Admissions;

use App\Models\Academic\Subject;
use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** An entrance paper for a drive, carrying a share of the applicant's weighted score. */
class AdmissionExamSubject extends Model
{
    use BelongsToBranch;

    protected $fillable = [
        'branch_id', 'admission_year_id', 'subject_id',
        'total_marks', 'weight_percent', 'serial',
    ];

    protected function casts(): array
    {
        return [
            'total_marks' => 'decimal:2',
            'weight_percent' => 'decimal:2',
            'serial' => 'integer',
        ];
    }

    public function admissionYear(): BelongsTo
    {
        return $this->belongsTo(AdmissionYear::class);
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function marks(): HasMany
    {
        return $this->hasMany(AdmissionApplicationMark::class);
    }
}
