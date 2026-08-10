<?php

namespace App\Models\Hr;

use App\Models\Academic\Subject;
use App\Models\Concerns\BelongsToBranch;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Employee extends Model
{
    use BelongsToBranch, HasFactory, SoftDeletes;

    protected $fillable = [
        'branch_id',
        'user_id',
        'employee_uid',
        'name',
        'name_bn',
        'employee_type',
        'designation_id',
        'hr_section_id',
        'education',
        'is_department_head',
        'monthly_salary',
        'sex',
        'religion',
        'blood_group',
        'dob',
        'mobile',
        'email',
        'nid',
        'photo_path',
        'present_address',
        'permanent_address',
        'joining_date',
        'leaving_date',
        'employment_type',
        'status',
        'qualifications',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'dob' => 'date',
            'joining_date' => 'date',
            'leaving_date' => 'date',
            'qualifications' => 'array',
            'is_department_head' => 'boolean',
            'monthly_salary' => 'decimal:2',
        ];
    }

    /** The login this person signs in with, if one has been issued. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function designation(): BelongsTo
    {
        return $this->belongsTo(Designation::class);
    }

    public function hrSection(): BelongsTo
    {
        return $this->belongsTo(HrSection::class);
    }

    public function subjects(): BelongsToMany
    {
        return $this->belongsToMany(Subject::class, 'subject_teacher', 'employee_id', 'subject_id')
            ->withPivot('class_config_id', 'is_active')
            ->withTimestamps();
    }

    public function subjectTeachers()
    {
        return $this->hasMany(SubjectTeacher::class, 'employee_id');
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updatedBy()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    // Scope for active employees
    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    /**
     * Teaching staff. Keyed off employee_type, not off having subject assignments — a teacher
     * hired today with nothing timetabled yet is still a teacher, and used to be invisible here.
     */
    public function scopeTeachers($query)
    {
        return $query->where('employee_type', 'teacher');
    }

    /** Non-teaching staff. */
    public function scopeStaff($query)
    {
        return $query->where('employee_type', 'staff');
    }

    // Scope for specific employment type
    public function scopeEmploymentType($query, $type)
    {
        return $query->where('employment_type', $type);
    }

    // Scope for searching employees
    public function scopeSearch($query, $term)
    {
        return $query->where(function ($q) use ($term) {
            $q->where('name', 'like', "%{$term}%")
                ->orWhere('name_bn', 'like', "%{$term}%")
                ->orWhere('employee_uid', 'like', "%{$term}%")
                ->orWhere('mobile', 'like', "%{$term}%");
        });
    }

    // Get classes this employee teaches
    public function getClassesAttribute()
    {
        return $this->subjectTeachers()
            ->with('classConfig')
            ->get()
            ->pluck('classConfig')
            ->unique('id');
    }
}
