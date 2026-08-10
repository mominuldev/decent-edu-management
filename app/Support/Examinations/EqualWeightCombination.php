<?php

namespace App\Support\Examinations;

use App\Models\Academic\ClassConfig;
use App\Models\Examinations\ExamConfig;
use App\Models\Examinations\StudentExamResult;

/**
 * The legacy default, used when no contribution has been configured: an equal-weight average of
 * the percentages scored in the exams listed in the class's ExamConfig.
 *
 * Equal weighting is the documented default rather than a confirmed reproduction of the legacy
 * app — see docs/10 open question #7, resolved by making weighting explicit in
 * {@see WeightedContributionCombination}.
 */
class EqualWeightCombination implements FinalCombination
{
    public function combine(ClassConfig $classConfig, int $examId, ?int $groupId, SubjectResultWriter $writer): void
    {
        $examConfig = ExamConfig::where('class_id', $classConfig->class_id)->with('exams')->first();
        abort_if(! $examConfig, 422, 'No exam config found for this class — configure which exams to combine first.');

        $componentExamIds = $examConfig->exams->pluck('id');
        abort_if($componentExamIds->isEmpty(), 422, 'The class exam config has no component exams selected.');

        $rows = StudentExamResult::where('class_config_id', $classConfig->id)
            ->whereIn('exam_id', $componentExamIds)
            ->get()
            ->groupBy(fn (StudentExamResult $r) => $r->student_id.':'.$r->subject_id);

        // Pass marks for every component exam, read once — this used to be a SUM() query per row,
        // evaluated inside an avg() callback.
        $passMarks = PassMarkTable::forExams($classConfig->id, $componentExamIds);

        foreach ($rows as $key => $group) {
            [$studentId, $subjectId] = explode(':', $key);

            // Averaged as percentages, so component exams marked out of different totals count
            // equally rather than by size.
            $avgPercent = $group->avg(fn (StudentExamResult $r) => $r->total_marks > 0 ? ($r->obtained_marks / $r->total_marks) * 100 : 0);
            $totalMarks = (float) $group->avg('total_marks');
            $passPercent = $group->avg(fn (StudentExamResult $r) => $r->total_marks > 0 ? ($passMarks->for($r) / $r->total_marks) * 100 : 0);

            $writer->add(
                studentId: (int) $studentId,
                subjectId: (int) $subjectId,
                totalMarks: $totalMarks,
                totalPassMark: ($passPercent / 100) * $totalMarks,
                isAbsent: $group->contains('is_absent', true),
                obtainedMarks: ($avgPercent / 100) * $totalMarks,
            );
        }
    }
}
