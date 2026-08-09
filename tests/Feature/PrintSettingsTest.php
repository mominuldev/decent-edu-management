<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Organization;
use App\Models\Reporting\DocumentTemplate;
use App\Support\BranchContext;
use App\Support\Reporting\ReportRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Print Settings: choosing which shipped design a branch prints per document type. */
class PrintSettingsTest extends TestCase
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

    public function test_every_document_type_is_listed_with_its_designs(): void
    {
        $data = $this->getJson('/api/v1/reports/print-settings')->assertOk()->json('data');

        $this->assertCount(count(DocumentTemplate::TYPES), $data);
        $this->assertSame('transcript', $data[0]['type']);
        $this->assertGreaterThanOrEqual(2, count($data[0]['designs']));
    }

    public function test_it_falls_back_to_a_usable_design_before_anything_is_chosen(): void
    {
        $data = $this->getJson('/api/v1/reports/print-settings')->assertOk()->json('data');

        foreach ($data as $type) {
            $this->assertSame(DocumentTemplate::FALLBACK, $type['selected']);
        }
    }

    public function test_choosing_a_design_sticks(): void
    {
        $this->putJson('/api/v1/reports/print-settings', ['type' => 'transcript', 'design_key' => 'design-2'])
            ->assertOk();

        $selected = collect($this->getJson('/api/v1/reports/print-settings')->json('data'))
            ->firstWhere('type', 'transcript')['selected'];

        $this->assertSame('design-2', $selected);
    }

    public function test_only_one_design_is_default_per_type(): void
    {
        $this->putJson('/api/v1/reports/print-settings', ['type' => 'transcript', 'design_key' => 'design-2'])->assertOk();
        $this->putJson('/api/v1/reports/print-settings', ['type' => 'transcript', 'design_key' => 'design-1'])->assertOk();

        $this->assertSame(1, DocumentTemplate::where('type', 'transcript')->where('is_default', true)->count());
        $this->assertSame('design-1', DocumentTemplate::designFor($this->branch->id, 'transcript'));
    }

    public function test_changing_one_document_type_leaves_the_others_alone(): void
    {
        $this->putJson('/api/v1/reports/print-settings', ['type' => 'transcript', 'design_key' => 'design-2'])->assertOk();

        $this->assertSame('design-2', DocumentTemplate::designFor($this->branch->id, 'transcript'));
        $this->assertSame(DocumentTemplate::FALLBACK, DocumentTemplate::designFor($this->branch->id, 'admit_card'));
    }

    public function test_an_unknown_design_is_rejected(): void
    {
        $this->putJson('/api/v1/reports/print-settings', ['type' => 'transcript', 'design_key' => 'design-99'])
            ->assertStatus(422);
    }

    public function test_an_unknown_document_type_is_rejected(): void
    {
        $this->putJson('/api/v1/reports/print-settings', ['type' => 'payslip', 'design_key' => 'design-1'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('type');
    }

    public function test_reports_expose_the_branch_design_to_their_view(): void
    {
        $this->putJson('/api/v1/reports/print-settings', ['type' => 'transcript', 'design_key' => 'design-2'])->assertOk();

        $marksheet = ReportRegistry::resolve('marksheet');
        $this->assertSame('transcript', $marksheet->documentType());
        $this->assertSame('design-2', $marksheet->designKey());
    }

    public function test_a_report_without_design_variants_still_resolves(): void
    {
        $trialBalance = ReportRegistry::resolve('trial-balance');

        $this->assertNull($trialBalance->documentType());
        $this->assertSame(DocumentTemplate::FALLBACK, $trialBalance->designKey());
    }

    public function test_another_branch_choice_does_not_leak(): void
    {
        $other = Branch::create([
            'organization_id' => $this->branch->organization_id, 'name' => 'Second', 'code' => 'SEC',
        ]);
        DocumentTemplate::withoutGlobalScope('branch')->forceCreate([
            'branch_id' => $other->id, 'type' => 'transcript', 'design_key' => 'design-2', 'is_default' => true,
        ]);

        $this->assertSame(DocumentTemplate::FALLBACK, DocumentTemplate::designFor($this->branch->id, 'transcript'));
        $this->assertSame('design-2', DocumentTemplate::designFor($other->id, 'transcript'));
    }
}
