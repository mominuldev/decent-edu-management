<?php

namespace Tests\Feature;

use App\Models\Academic\AcademicYear;
use App\Models\Academic\ClassConfig;
use App\Models\Academic\SchoolClass;
use App\Models\Academic\Section;
use App\Models\Academic\Shift;
use App\Models\Academic\Subject;
use App\Models\Branch;
use App\Models\Examinations\Exam;
use App\Models\Examinations\Mark;
use App\Models\Examinations\MarkConfig;
use App\Models\Examinations\ShortCode;
use App\Models\Examinations\StudentExamResult;
use App\Models\Organization;
use App\Models\Students\Enrollment;
use App\Models\Students\Student;
use App\Support\BranchContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Weighted contribution: earlier exams pooled into groups that each claim a share of the
 * final subject mark, with the remainder carried by the target exam's own papers.
 * Resolves docs/10 open question #7.
 */
class ExamContributionTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private ClassConfig $classConfig;

    private Subject $bangla;

    private ShortCode $written;

    private Student $student;

    private Exam $first;

    private Exam $second;

    private Exam $finalExam;

    protected function setUp(): void
    {
        parent::setUp();
        $org = Organization::create(['name' => 'Test Org', 'slug' => 'test-org']);
        $this->branch = Branch::create(['organization_id' => $org->id, 'name' => 'Main', 'code' => 'MAIN']);
        app(BranchContext::class)->set($this->branch->id);

        $b = $this->branch->id;
        $year = AcademicYear::create(['branch_id' => $b, 'name' => '2026', 'is_current' => true]);
        $class = SchoolClass::create(['branch_id' => $b, 'name' => 'Six']);
        $shift = Shift::create(['branch_id' => $b, 'name' => 'Morning']);
        $section = Section::create(['branch_id' => $b, 'name' => 'A']);
        $this->classConfig = ClassConfig::create([
            'branch_id' => $b, 'class_id' => $class->id, 'shift_id' => $shift->id, 'section_id' => $section->id,
        ]);

        $this->bangla = Subject::create(['branch_id' => $b, 'name' => 'Bangla', 'serial' => 1]);
        $this->written = ShortCode::create(['branch_id' => $b, 'name' => 'Written', 'serial' => 1]);

        $this->first = Exam::create(['branch_id' => $b, 'name' => 'First Term', 'type' => 'monthly', 'status' => true]);
        $this->second = Exam::create(['branch_id' => $b, 'name' => 'Second Term', 'type' => 'monthly', 'status' => true]);
        $this->finalExam = Exam::create(['branch_id' => $b, 'name' => 'Annual', 'type' => 'final', 'status' => true]);

        $this->student = Student::create([
            'branch_id' => $b, 'student_uid' => 'S-1', 'name' => 'Rahim', 'sex' => 'male',
            'fathers_name' => 'Father', 'mothers_name' => 'Mother', 'status' => 'active',
        ]);
        Enrollment::create([
            'branch_id' => $b, 'student_id' => $this->student->id, 'academic_year_id' => $year->id,
            'class_config_id' => $this->classConfig->id, 'roll' => '1', 'is_current' => true,
        ]);

        $this->actingAsSuperAdmin($this->branch);
    }

    /** A processed subject result for a contributing exam. */
    private function contributingResult(Exam $exam, float $obtained, float $total = 100): void
    {
        StudentExamResult::create([
            'branch_id' => $this->branch->id,
            'student_id' => $this->student->id,
            'exam_id' => $exam->id,
            'subject_id' => $this->bangla->id,
            'class_config_id' => $this->classConfig->id,
            'class_id' => $this->classConfig->class_id,
            'total_marks' => $total,
            'obtained_marks' => $obtained,
            'is_pass' => true,
            'is_absent' => false,
            'processed_at' => now(),
        ]);
    }

    /** Own papers for the final exam: a component plus this student's mark on it. */
    private function ownPaper(float $obtained, float $total = 100): void
    {
        $config = MarkConfig::create([
            'branch_id' => $this->branch->id,
            'class_config_id' => $this->classConfig->id,
            'exam_id' => $this->finalExam->id,
            'subject_id' => $this->bangla->id,
            'short_code_id' => $this->written->id,
            'total_marks' => $total,
            'pass_mark' => 33,
            'status' => true,
        ]);

        Mark::create([
            'branch_id' => $this->branch->id,
            'student_id' => $this->student->id,
            'mark_config_id' => $config->id,
            'exam_id' => $this->finalExam->id,
            'obtained' => $obtained,
            'is_absent' => false,
        ]);
    }

    private function saveContribution(array $groups): void
    {
        $this->postJson('/api/v1/examinations/contribution', [
            'exam_id' => $this->finalExam->id,
            'groups' => $groups,
        ])->assertOk();
    }

    private function runFinal(): void
    {
        $this->postJson('/api/v1/examinations/results/final-process', [
            'class_config_id' => $this->classConfig->id,
            'exam_id' => $this->finalExam->id,
        ])->assertOk();
    }

    private function combinedMark(): float
    {
        return (float) StudentExamResult::where('exam_id', $this->finalExam->id)
            ->where('student_id', $this->student->id)
            ->firstOrFail()
            ->obtained_marks;
    }

    // ---- Configuration ------------------------------------------------------------------

    public function test_saving_groups_reports_the_claimed_and_own_share(): void
    {
        $this->postJson('/api/v1/examinations/contribution', [
            'exam_id' => $this->finalExam->id,
            'groups' => [
                ['label' => 'Terms', 'weight_percent' => 30, 'exam_ids' => [$this->first->id, $this->second->id]],
            ],
        ])->assertOk()
            ->assertJsonPath('data.claimed_percent', 30)
            ->assertJsonPath('data.own_percent', 70);
    }

    public function test_weights_over_one_hundred_percent_are_rejected(): void
    {
        $this->postJson('/api/v1/examinations/contribution', [
            'exam_id' => $this->finalExam->id,
            'groups' => [
                ['label' => 'A', 'weight_percent' => 60, 'exam_ids' => [$this->first->id]],
                ['label' => 'B', 'weight_percent' => 60, 'exam_ids' => [$this->second->id]],
            ],
        ])->assertStatus(422);
    }

    public function test_an_exam_cannot_contribute_to_itself(): void
    {
        $this->postJson('/api/v1/examinations/contribution', [
            'exam_id' => $this->finalExam->id,
            'groups' => [['label' => 'Self', 'weight_percent' => 50, 'exam_ids' => [$this->finalExam->id]]],
        ])->assertStatus(422);
    }

    public function test_saving_replaces_the_previous_set(): void
    {
        $this->saveContribution([['label' => 'Old', 'weight_percent' => 40, 'exam_ids' => [$this->first->id]]]);
        $this->saveContribution([['label' => 'New', 'weight_percent' => 25, 'exam_ids' => [$this->second->id]]]);

        $this->getJson('/api/v1/examinations/contribution?exam_id='.$this->finalExam->id)
            ->assertOk()
            ->assertJsonCount(1, 'data.groups')
            ->assertJsonPath('data.groups.0.label', 'New');
    }

    // ---- Weighted maths -----------------------------------------------------------------

    public function test_one_group_plus_own_papers_combines_by_weight(): void
    {
        // Terms group pools 60 and 80 of 100 each -> 140/200 = 70%. Claims 30%.
        // Own paper 90/100 = 90%, carries the remaining 70%.
        // (70 x 0.30) + (90 x 0.70) = 21 + 63 = 84% of the 100-mark own scale.
        $this->contributingResult($this->first, 60);
        $this->contributingResult($this->second, 80);
        $this->ownPaper(90);
        $this->saveContribution([
            ['label' => 'Terms', 'weight_percent' => 30, 'exam_ids' => [$this->first->id, $this->second->id]],
        ]);

        $this->runFinal();

        $this->assertEqualsWithDelta(84, $this->combinedMark(), 0.01);
    }

    public function test_two_groups_are_weighted_independently(): void
    {
        // First 50% claims 20 -> 10. Second 100% claims 30 -> 30. Own 60% carries 50 -> 30.
        // Total 70% of 100 = 70.
        $this->contributingResult($this->first, 50);
        $this->contributingResult($this->second, 100);
        $this->ownPaper(60);
        $this->saveContribution([
            ['label' => 'First', 'weight_percent' => 20, 'exam_ids' => [$this->first->id]],
            ['label' => 'Second', 'weight_percent' => 30, 'exam_ids' => [$this->second->id]],
        ]);

        $this->runFinal();

        $this->assertEqualsWithDelta(70, $this->combinedMark(), 0.01);
    }

    public function test_groups_claiming_everything_ignore_own_papers(): void
    {
        // 100% claimed by the group; the own paper's 10 must not pull the result down.
        $this->contributingResult($this->first, 80);
        $this->ownPaper(10);
        $this->saveContribution([
            ['label' => 'All', 'weight_percent' => 100, 'exam_ids' => [$this->first->id]],
        ]);

        $this->runFinal();

        $this->assertEqualsWithDelta(80, $this->combinedMark(), 0.01);
    }

    public function test_a_group_pools_its_exams_rather_than_averaging_percentages(): void
    {
        // Different scales: 30/50 and 90/100 pool to 120/150 = 80%, not (60% + 90%)/2 = 75%.
        $this->contributingResult($this->first, 30, total: 50);
        $this->contributingResult($this->second, 90, total: 100);
        $this->ownPaper(0);
        $this->saveContribution([
            ['label' => 'Terms', 'weight_percent' => 100, 'exam_ids' => [$this->first->id, $this->second->id]],
        ]);

        $this->runFinal();

        $this->assertEqualsWithDelta(80, $this->combinedMark(), 0.01);
    }

    public function test_reprocessing_is_idempotent(): void
    {
        $this->contributingResult($this->first, 60);
        $this->ownPaper(90);
        $this->saveContribution([
            ['label' => 'Terms', 'weight_percent' => 50, 'exam_ids' => [$this->first->id]],
        ]);

        $this->runFinal();
        $firstPass = $this->combinedMark();
        $this->runFinal();

        $this->assertEqualsWithDelta($firstPass, $this->combinedMark(), 0.01);
        $this->assertEqualsWithDelta(75, $firstPass, 0.01); // (60 x 0.5) + (90 x 0.5)
    }

    public function test_a_group_with_nothing_recorded_contributes_zero_not_a_redistribution(): void
    {
        // Second term never sat. Its 50% claim contributes 0 rather than handing the weight
        // to the other group — a missing exam should visibly cost marks, not vanish.
        $this->contributingResult($this->first, 100);
        $this->ownPaper(100);
        $this->saveContribution([
            ['label' => 'First', 'weight_percent' => 50, 'exam_ids' => [$this->first->id]],
            ['label' => 'Second', 'weight_percent' => 50, 'exam_ids' => [$this->second->id]],
        ]);

        $this->runFinal();

        $this->assertEqualsWithDelta(50, $this->combinedMark(), 0.01);
    }
}
