<?php

namespace Tests\Feature;

use App\Models\Academic\AcademicYear;
use App\Models\Academic\ClassConfig;
use App\Models\Academic\SchoolClass;
use App\Models\Academic\Section;
use App\Models\Academic\Shift;
use App\Models\Academic\Subject;
use App\Models\Attendance\Holiday;
use App\Models\Branch;
use App\Models\Examinations\Exam;
use App\Models\Examinations\ExamRoutine;
use App\Models\Organization;
use App\Support\BranchContext;
use Database\Seeders\BangladeshHolidaySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** One feed merging holidays, exam dates and CMS events for a branch. */
class AcademicCalendarTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();
        $org = Organization::create(['name' => 'Test Org', 'slug' => 'test-org']);
        $this->branch = Branch::create(['organization_id' => $org->id, 'name' => 'Main', 'code' => 'MAIN']);
        app(BranchContext::class)->set($this->branch->id);
        $this->actingAsSuperAdmin($this->branch);
    }

    private function calendar(string $from = '2026-08-01', string $to = '2026-08-31'): array
    {
        return $this->getJson("/api/v1/academic/calendar?from={$from}&to={$to}")->assertOk()->json('data');
    }

    private function holiday(string $date, string $title = 'Victory Day'): Holiday
    {
        return Holiday::create([
            'branch_id' => $this->branch->id,
            'date' => $date,
            'title' => $title,
            'type' => 'public',
            'status' => true,
        ]);
    }

    public function test_holidays_appear_with_their_source(): void
    {
        $this->holiday('2026-08-15', 'National Mourning Day');

        $entries = $this->calendar()['entries'];

        $this->assertCount(1, $entries);
        $this->assertSame('holiday', $entries[0]['source']);
        $this->assertSame('National Mourning Day', $entries[0]['title']);
    }

    public function test_entries_outside_the_range_are_excluded(): void
    {
        $this->holiday('2026-07-15');

        $this->assertCount(0, $this->calendar()['entries']);
    }

    public function test_a_multi_subject_exam_day_collapses_to_one_entry(): void
    {
        $b = $this->branch->id;
        $class = SchoolClass::create(['branch_id' => $b, 'name' => 'Six']);
        $shift = Shift::create(['branch_id' => $b, 'name' => 'Day']);
        $section = Section::create(['branch_id' => $b, 'name' => 'A']);
        $classConfig = ClassConfig::create([
            'branch_id' => $b, 'class_id' => $class->id, 'shift_id' => $shift->id, 'section_id' => $section->id,
        ]);
        $exam = Exam::create(['branch_id' => $b, 'name' => 'Half Yearly', 'type' => 'monthly', 'status' => true]);
        $year = AcademicYear::create(['branch_id' => $b, 'name' => '2026', 'is_current' => true]);

        foreach (['Bangla', 'English', 'Maths'] as $i => $name) {
            $subject = Subject::create(['branch_id' => $b, 'name' => $name, 'serial' => $i]);
            ExamRoutine::create([
                'branch_id' => $b,
                'academic_year_id' => $year->id,
                'class_config_id' => $classConfig->id,
                'exam_id' => $exam->id,
                'subject_id' => $subject->id,
                'exam_date' => '2026-08-10',
                'start_time' => '10:00:00',
                'end_time' => '13:00:00',
            ]);
        }

        $entries = collect($this->calendar()['entries'])->where('source', 'exam')->values();

        $this->assertCount(1, $entries);
        $this->assertSame(3, $entries[0]['subject_count']);
        $this->assertSame('Half Yearly', $entries[0]['title']);
    }

    public function test_weekend_days_default_to_friday_and_follow_branch_settings(): void
    {
        $this->assertSame(['friday'], $this->calendar()['weekend_days']);

        $this->branch->update(['settings' => ['weekend_days' => ['friday', 'saturday']]]);

        $this->assertSame(['friday', 'saturday'], $this->calendar()['weekend_days']);
    }

    public function test_another_branch_entries_are_not_visible(): void
    {
        $other = Branch::create([
            'organization_id' => $this->branch->organization_id, 'name' => 'Second', 'code' => 'SEC',
        ]);
        Holiday::withoutGlobalScope('branch')->forceCreate([
            'branch_id' => $other->id, 'date' => '2026-08-15',
            'title' => 'Other branch holiday', 'type' => 'public', 'status' => true,
        ]);

        $this->assertCount(0, $this->calendar()['entries']);
    }

    public function test_the_range_must_be_the_right_way_round(): void
    {
        $this->getJson('/api/v1/academic/calendar?from=2026-08-31&to=2026-08-01')
            ->assertStatus(422)
            ->assertJsonValidationErrors('to');
    }

    public function test_the_seeder_provisions_fixed_national_holidays(): void
    {
        (new BangladeshHolidaySeeder)->run(2026, $this->branch);

        $entries = $this->calendar('2026-01-01', '2026-12-31')['entries'];
        $titles = collect($entries)->pluck('title');

        $this->assertTrue($titles->contains('Victory Day'));
        $this->assertTrue($titles->contains('International Mother Language Day'));

        // Re-running must not duplicate them.
        (new BangladeshHolidaySeeder)->run(2026, $this->branch);
        $this->assertCount(count($entries), $this->calendar('2026-01-01', '2026-12-31')['entries']);
    }
}
