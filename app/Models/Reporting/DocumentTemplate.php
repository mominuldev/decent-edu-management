<?php

namespace App\Models\Reporting;

use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;

/**
 * A branch's chosen design for one kind of printed document.
 *
 * The available designs are shipped by the application, not authored by users — DESIGNS is the
 * source of truth for what exists, and rows here only record which one a branch has selected.
 */
class DocumentTemplate extends Model
{
    use BelongsToBranch;

    public const TYPES = ['transcript', 'admit_card', 'exam_routine', 'seat_plan'];

    /** Shipped designs per document type: key => human description. */
    public const DESIGNS = [
        'transcript' => [
            'design-1' => 'Student details in a sidebar, with the grading scale at its foot.',
            'design-2' => 'Centered header with a photo and details strip above the marks table.',
        ],
        'admit_card' => [
            'design-1' => 'Single card per page, with the exam routine listed beneath.',
            'design-2' => 'Two cards per page, compact, for bulk printing.',
        ],
        'exam_routine' => [
            'design-1' => 'One row per subject, grouped by date.',
            'design-2' => 'Grid laid out by date across, subject down.',
        ],
        'seat_plan' => [
            'design-1' => 'Room chart with a desk grid.',
            'design-2' => 'Plain seat list, one row per candidate.',
        ],
    ];

    public const FALLBACK = 'design-1';

    protected $fillable = ['branch_id', 'type', 'design_key', 'is_default', 'config'];

    protected function casts(): array
    {
        return ['is_default' => 'boolean', 'config' => 'array'];
    }

    /**
     * The design a branch prints for this document type. Falls back to design-1 rather than
     * failing — a report must always render, even before anyone has visited Print Settings.
     */
    public static function designFor(?int $branchId, string $type): string
    {
        if ($branchId === null) {
            return self::FALLBACK;
        }

        $chosen = static::withoutGlobalScope('branch')
            ->where('branch_id', $branchId)
            ->where('type', $type)
            ->where('is_default', true)
            ->value('design_key');

        return $chosen && isset(self::DESIGNS[$type][$chosen]) ? $chosen : self::FALLBACK;
    }
}
