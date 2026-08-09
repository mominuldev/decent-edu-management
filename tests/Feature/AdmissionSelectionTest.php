<?php

namespace Tests\Feature;

use App\Models\Academic\ClassConfig;
use App\Models\Academic\SchoolClass;
use App\Models\Academic\Section;
use App\Models\Academic\Shift;
use App\Models\Academic\Subject;
use App\Models\Admissions\AdmissionApplication;
use App\Models\Admissions\AdmissionExamSubject;
use App\Models\Admissions\AdmissionYear;
use App\Models\Admissions\Quota;
use App\Models\Branch;
use App\Models\Organization;
use App\Support\BranchContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Ranking applicants and filling seats by examination, lottery or first-come order. */
class AdmissionSelectionTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private AdmissionYear $drive;

    private ClassConfig $classConfig;

    private Subject $bangla;

    private Subject $maths;

    protected function setUp(): void
    {
        parent::setUp();
        $org = Organization::create(['name' => 'Test Org', 'slug' => 'test-org']);
        $this->branch = Branch::create(['organization_id' => $org->id, 'name' => 'Main', 'code' => 'MAIN']);
        app(BranchContext::class)->set($this->branch->id);

        $b = $this->branch->id;
        $class = SchoolClass::create(['branch_id' => $b, 'name' => 'Six']);
        $shift = Shift::create(['branch_id' => $b, 'name' => 'Day']);
        $section = Section::create(['branch_id' => $b, 'name' => 'A']);
        $this->classConfig = ClassConfig::create([
            'branch_id' => $b, 'class_id' => $class->id, 'shift_id' => $shift->id, 'section_id' => $section->id,
        ]);

        $this->bangla = Subject::create(['branch_id' => $b, 'name' => 'Bangla', 'serial' => 1]);
        $this->maths = Subject::create(['branch_id' => $b, 'name' => 'Mathematics', 'serial' => 2]);

        $this->drive = AdmissionYear::create([
            'branch_id' => $b, 'title' => 'Admission 2027',
            'status' => 'open', 'selection_method' => 'examination', 'total_seats' => 2,
        ]);

        $this->actingAsSuperAdmin($this->branch);
    }

    private function applicant(string $no, ?int $quotaId = null): AdmissionApplication
    {
        return AdmissionApplication::create([
            'branch_id' => $this->branch->id,
            'admission_year_id' => $this->drive->id,
            'class_config_id' => $this->classConfig->id,
            'quota_id' => $quotaId,
            'application_no' => $no,
            'name' => 'Applicant '.$no,
            'sex' => 'male',
            'fathers_name' => 'Father',
            'mothers_name' => 'Mother',
            'status' => 'pending',
        ]);
    }

    private function papers(): array
    {
        $this->postJson('/api/v1/admissions/exam-papers', [
            'admission_year_id' => $this->drive->id,
            'papers' => [
                ['subject_id' => $this->bangla->id, 'total_marks' => 100, 'weight_percent' => 60],
                ['subject_id' => $this->maths->id, 'total_marks' => 50, 'weight_percent' => 40],
            ],
        ])->assertOk();

        return AdmissionExamSubject::where('admission_year_id', $this->drive->id)
            ->get()->keyBy('subject_id')->all();
    }

    private function marks(AdmissionApplication $a, array $papers, float $bangla, float $maths): void
    {
        $this->postJson('/api/v1/admissions/application-marks', [
            'admission_application_id' => $a->id,
            'marks' => [
                ['admission_exam_subject_id' => $papers[$this->bangla->id]->id, 'obtained' => $bangla],
                ['admission_exam_subject_id' => $papers[$this->maths->id]->id, 'obtained' => $maths],
            ],
        ])->assertOk();
    }

    private function select(array $body = []): array
    {
        return $this->postJson("/api/v1/admissions/years/{$this->drive->id}/select", $body)
            ->assertOk()->json('data');
    }

    // ---- Paper configuration -------------------------------------------------------------

    public function test_paper_weights_must_total_one_hundred(): void
    {
        $this->postJson('/api/v1/admissions/exam-papers', [
            'admission_year_id' => $this->drive->id,
            'papers' => [['subject_id' => $this->bangla->id, 'total_marks' => 100, 'weight_percent' => 70]],
        ])->assertStatus(422);
    }

    public function test_a_subject_cannot_appear_twice(): void
    {
        $this->postJson('/api/v1/admissions/exam-papers', [
            'admission_year_id' => $this->drive->id,
            'papers' => [
                ['subject_id' => $this->bangla->id, 'total_marks' => 100, 'weight_percent' => 50],
                ['subject_id' => $this->bangla->id, 'total_marks' => 100, 'weight_percent' => 50],
            ],
        ])->assertStatus(422);
    }

    public function test_a_mark_above_the_paper_total_is_rejected(): void
    {
        $papers = $this->papers();
        $a = $this->applicant('A-1');

        $this->postJson('/api/v1/admissions/application-marks', [
            'admission_application_id' => $a->id,
            'marks' => [['admission_exam_subject_id' => $papers[$this->maths->id]->id, 'obtained' => 999]],
        ])->assertStatus(422);
    }

    // ---- Examination ---------------------------------------------------------------------

    public function test_examination_ranks_by_weighted_score_across_different_scales(): void
    {
        $papers = $this->papers();

        // Weaker on the big paper but perfect on the small one:
        // (50/100 x 60) + (50/50 x 40) = 30 + 40 = 70
        $b = $this->applicant('A-2');
        $this->marks($b, $papers, 50, 50);

        // Strong on the big paper, weak on the small one:
        // (90/100 x 60) + (10/50 x 40) = 54 + 8 = 62
        $a = $this->applicant('A-1');
        $this->marks($a, $papers, 90, 10);

        $this->select();

        $this->assertEqualsWithDelta(70, (float) $b->fresh()->score, 0.01);
        $this->assertEqualsWithDelta(62, (float) $a->fresh()->score, 0.01);

        $merit = $this->getJson("/api/v1/admissions/years/{$this->drive->id}/merit-list")->assertOk()->json('data');
        $this->assertSame('A-2', $merit[0]['application_no']);
    }

    public function test_seats_cap_who_is_selected_and_the_rest_wait_in_rank_order(): void
    {
        $papers = $this->papers();
        $top = $this->applicant('A-1');
        $mid = $this->applicant('A-2');
        $low = $this->applicant('A-3');
        $this->marks($top, $papers, 100, 50);
        $this->marks($mid, $papers, 80, 40);
        $this->marks($low, $papers, 10, 5);

        $result = $this->select();

        $this->assertSame(2, $result['selected']);   // total_seats = 2
        $this->assertSame(1, $result['waiting']);
        $this->assertSame('selected', $top->fresh()->status);
        $this->assertSame('selected', $mid->fresh()->status);
        $this->assertSame('waiting', $low->fresh()->status);
    }

    public function test_an_applicant_with_no_marks_scores_zero_rather_than_being_excluded(): void
    {
        $papers = $this->papers();
        $marked = $this->applicant('A-1');
        $this->marks($marked, $papers, 90, 45);
        $unmarked = $this->applicant('A-2');

        $this->select();

        $this->assertEqualsWithDelta(0, (float) $unmarked->fresh()->score, 0.01);
        $this->assertSame('selected', $marked->fresh()->status);
    }

    public function test_selection_refuses_to_run_without_papers(): void
    {
        $this->applicant('A-1');

        $this->postJson("/api/v1/admissions/years/{$this->drive->id}/select")->assertStatus(422);
    }

    // ---- Quotas ---------------------------------------------------------------------------

    public function test_a_quota_reserves_seats_out_of_the_total(): void
    {
        $quota = Quota::create([
            'branch_id' => $this->branch->id, 'name' => 'Freedom Fighter', 'capacity' => 1, 'status' => true,
        ]);
        $papers = $this->papers();

        // Two strong general applicants would otherwise take both seats.
        $g1 = $this->applicant('G-1');
        $g2 = $this->applicant('G-2');
        $this->marks($g1, $papers, 100, 50);
        $this->marks($g2, $papers, 95, 48);

        // A weak quota applicant still gets the reserved seat.
        $q = $this->applicant('Q-1', $quota->id);
        $this->marks($q, $papers, 10, 5);

        $result = $this->select();

        $this->assertSame(2, $result['selected']);
        $this->assertSame('selected', $q->fresh()->status);
        $this->assertSame('selected', $g1->fresh()->status);
        // The reservation came out of the two seats, so the second general applicant waits.
        $this->assertSame('waiting', $g2->fresh()->status);
    }

    public function test_an_unclaimed_quota_releases_its_seats_to_the_general_pool(): void
    {
        Quota::create([
            'branch_id' => $this->branch->id, 'name' => 'Sibling', 'capacity' => 1, 'status' => true,
        ]);
        $papers = $this->papers();
        $g1 = $this->applicant('G-1');
        $g2 = $this->applicant('G-2');
        $this->marks($g1, $papers, 100, 50);
        $this->marks($g2, $papers, 90, 45);

        // Nobody claimed the quota, so both seats stay general.
        $this->assertSame(2, $this->select()['selected']);
        $this->assertSame('selected', $g2->fresh()->status);
    }

    // ---- Lottery and FCFS -------------------------------------------------------------------

    public function test_a_lottery_is_reproducible_from_its_stored_seed(): void
    {
        $this->drive->update(['selection_method' => 'lottery']);
        foreach (range(1, 6) as $i) {
            $this->applicant('L-'.$i);
        }

        $first = $this->select();
        $winners = AdmissionApplication::where('status', 'selected')->orderBy('id')->pluck('id')->all();

        // Re-running with the stored seed must reproduce exactly the same draw.
        $this->select(['seed' => $first['seed']]);
        $again = AdmissionApplication::where('status', 'selected')->orderBy('id')->pluck('id')->all();

        $this->assertSame($winners, $again);
        $this->assertSame(2, count($winners));
        $this->assertSame($first['seed'], $this->drive->fresh()->lottery_seed);
    }

    public function test_fcfs_selects_in_application_order(): void
    {
        $this->drive->update(['selection_method' => 'fcfs']);
        $first = $this->applicant('F-1');
        $second = $this->applicant('F-2');
        $third = $this->applicant('F-3');

        $this->select();

        $this->assertSame('selected', $first->fresh()->status);
        $this->assertSame('selected', $second->fresh()->status);
        $this->assertSame('waiting', $third->fresh()->status);
    }

    public function test_an_already_admitted_applicant_is_left_alone_and_consumes_a_seat(): void
    {
        $this->drive->update(['selection_method' => 'fcfs']);
        $admitted = $this->applicant('F-0');
        $admitted->update(['status' => 'admitted']);

        $a = $this->applicant('F-1');
        $b = $this->applicant('F-2');

        $result = $this->select();

        $this->assertSame(1, $result['seats']); // 2 total, 1 taken by the admitted applicant
        $this->assertSame('admitted', $admitted->fresh()->status);
        $this->assertSame('selected', $a->fresh()->status);
        $this->assertSame('waiting', $b->fresh()->status);
    }

    public function test_uncapped_drives_select_everyone(): void
    {
        $this->drive->update(['selection_method' => 'fcfs', 'total_seats' => null]);
        foreach (range(1, 5) as $i) {
            $this->applicant('U-'.$i);
        }

        $result = $this->select();

        $this->assertSame(5, $result['selected']);
        $this->assertSame(0, $result['waiting']);
    }
}
