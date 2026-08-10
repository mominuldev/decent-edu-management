<?php

namespace App\Models\Assignments;

use App\Models\Academic\ClassConfig;
use App\Models\Academic\Subject;
use App\Models\Cms\Asset;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToBranch;
use App\Models\Hr\Employee;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A piece of homework set for one class in one subject.
 *
 * Authored by an `Employee`, not a `User`: the work belongs to the teaching post and should
 * outlive the login being deactivated.
 */
class Assignment extends Model
{
    use Auditable, BelongsToBranch, SoftDeletes;

    protected $fillable = [
        'branch_id', 'class_config_id', 'subject_id', 'employee_id',
        'title', 'description', 'due_at', 'attachment_asset_id',
        'status', 'published_at', 'created_by',
    ];

    protected function casts(): array
    {
        return ['due_at' => 'datetime', 'published_at' => 'datetime'];
    }

    /** What families may see. Draft work stays with its author. */
    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', 'published');
    }

    public function classConfig(): BelongsTo
    {
        return $this->belongsTo(ClassConfig::class);
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function attachment(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'attachment_asset_id');
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(AssignmentSubmission::class);
    }
}
