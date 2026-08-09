<?php

namespace Tests\Feature;

use App\Models\Academic\SchoolClass;
use App\Models\Academic\Subject;
use App\Models\Accounting\Voucher;
use App\Models\Accounting\VoucherEntry;
use App\Models\Branch;
use App\Models\Messaging\Campaign;
use App\Models\Messaging\Contact;
use App\Models\Messaging\SmsBalance;
use App\Models\Messaging\SmsMessage;
use App\Models\Organization;
use App\Models\QuestionBank\Question;
use App\Models\QuestionBank\QuestionPaper;
use App\Support\BranchContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Phase 6: cashbook screens over vouchers, marketing campaigns, and the question bank. */
class Phase6Test extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private Subject $bangla;

    protected function setUp(): void
    {
        parent::setUp();
        $org = Organization::create(['name' => 'Test Org', 'slug' => 'test-org']);
        $this->branch = Branch::create(['organization_id' => $org->id, 'name' => 'Main', 'code' => 'MAIN']);
        app(BranchContext::class)->set($this->branch->id);
        $this->bangla = Subject::create(['branch_id' => $this->branch->id, 'name' => 'Bangla', 'serial' => 1]);
        $this->actingAsSuperAdmin($this->branch);
    }

    // ---- Cashbook (expenses & funds) ----------------------------------------------------

    private function expense(array $overrides = []): array
    {
        return $this->postJson('/api/v1/accounting/expense', array_merge([
            'title' => 'Stationery', 'amount' => 400, 'date' => '2026-08-01', 'payment_method' => 'cash',
        ], $overrides))->assertStatus(201)->json('data');
    }

    public function test_an_expense_posts_a_balanced_voucher(): void
    {
        $this->expense();

        $voucher = Voucher::where('kind', 'expense')->firstOrFail();
        $entries = VoucherEntry::where('voucher_id', $voucher->id)->get();

        $this->assertSame('payment', $voucher->type);
        $this->assertEqualsWithDelta(400, (float) $entries->sum('debit'), 0.01);
        $this->assertEqualsWithDelta(400, (float) $entries->sum('credit'), 0.01);
    }

    public function test_a_fund_posts_the_mirror_of_an_expense(): void
    {
        $this->postJson('/api/v1/accounting/fund', [
            'title' => 'Alumni donation', 'amount' => 5000, 'date' => '2026-08-01',
            'payment_method' => 'bank', 'contributor' => 'Alumni Association',
        ])->assertStatus(201)->assertJsonPath('data.contributor', 'Alumni Association');

        $voucher = Voucher::where('kind', 'fund')->firstOrFail();
        $this->assertSame('receive', $voucher->type);

        // Cash/bank is debited on a fund; on an expense it is credited.
        $entries = VoucherEntry::where('voucher_id', $voucher->id)->get();
        $this->assertEqualsWithDelta(5000, (float) $entries->sum('debit'), 0.01);
        $this->assertEqualsWithDelta(5000, (float) $entries->sum('credit'), 0.01);
    }

    public function test_a_contributor_is_rejected_on_an_expense(): void
    {
        $this->postJson('/api/v1/accounting/expense', [
            'title' => 'Stationery', 'amount' => 400, 'date' => '2026-08-01',
            'payment_method' => 'cash', 'contributor' => 'Somebody',
        ])->assertStatus(422);
    }

    public function test_removing_an_expense_hides_it_but_keeps_the_voucher(): void
    {
        $row = $this->expense();

        $this->deleteJson("/api/v1/accounting/expense/{$row['id']}")->assertOk();

        $this->getJson('/api/v1/accounting/expense')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/accounting/expense?show_removed=1')->assertOk()->assertJsonCount(1, 'data');
        $this->assertSame(1, Voucher::withTrashed()->where('kind', 'expense')->count());

        $this->postJson("/api/v1/accounting/expense/{$row['id']}/restore")->assertOk();
        $this->getJson('/api/v1/accounting/expense')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_the_two_cashbooks_do_not_see_each_other(): void
    {
        $this->expense();

        $this->getJson('/api/v1/accounting/fund')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/accounting/expense')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_an_unknown_cashbook_is_a_404(): void
    {
        $this->getJson('/api/v1/accounting/petty-cash')->assertNotFound();
    }

    // ---- Question bank -------------------------------------------------------------------

    private function question(array $overrides = []): array
    {
        return $this->postJson('/api/v1/question-bank/questions', array_merge([
            'subject_id' => $this->bangla->id,
            'type' => 'short',
            'marks' => 5,
            'body' => 'Explain the significance of Ekushey February.',
        ], $overrides))->assertStatus(201)->json('data');
    }

    public function test_a_question_is_stored_and_filterable(): void
    {
        $this->question();
        $this->question(['type' => 'broad', 'marks' => 10, 'body' => 'Write an essay.']);

        $this->getJson('/api/v1/question-bank/questions?type=broad')
            ->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_a_multiple_choice_question_needs_a_correct_option(): void
    {
        $this->postJson('/api/v1/question-bank/questions', [
            'subject_id' => $this->bangla->id, 'type' => 'mcq', 'body' => 'Pick one',
            'options' => [['text' => 'A'], ['text' => 'B']],
        ])->assertStatus(422);

        $this->postJson('/api/v1/question-bank/questions', [
            'subject_id' => $this->bangla->id, 'type' => 'mcq', 'body' => 'Pick one',
            'options' => [['text' => 'A', 'is_correct' => true], ['text' => 'B']],
        ])->assertStatus(201);
    }

    public function test_a_multiple_choice_question_needs_two_options(): void
    {
        $this->postJson('/api/v1/question-bank/questions', [
            'subject_id' => $this->bangla->id, 'type' => 'mcq', 'body' => 'Pick one',
            'options' => [['text' => 'A', 'is_correct' => true]],
        ])->assertStatus(422);
    }

    private function paper(): array
    {
        return $this->postJson('/api/v1/question-bank/papers', [
            'subject_id' => $this->bangla->id, 'title' => 'Half Yearly — Bangla', 'duration_minutes' => 120,
        ])->assertStatus(201)->json('data');
    }

    public function test_a_paper_totals_the_marks_of_its_questions(): void
    {
        $a = $this->question(['marks' => 5]);
        $b = $this->question(['marks' => 10, 'body' => 'Second']);
        $paper = $this->paper();

        $this->postJson("/api/v1/question-bank/papers/{$paper['id']}/items", [
            'items' => [['question_id' => $a['id']], ['question_id' => $b['id']]],
        ])->assertOk()->assertJsonPath('data.total_marks', 15);
    }

    public function test_a_per_paper_mark_override_wins_over_the_bank_default(): void
    {
        $q = $this->question(['marks' => 5]);
        $paper = $this->paper();

        $this->postJson("/api/v1/question-bank/papers/{$paper['id']}/items", [
            'items' => [['question_id' => $q['id'], 'marks_override' => 8]],
        ])->assertOk()->assertJsonPath('data.total_marks', 8);

        // The bank's own copy is untouched.
        $this->assertEqualsWithDelta(5, (float) Question::find($q['id'])->marks, 0.01);
    }

    public function test_the_same_question_cannot_appear_twice_on_a_paper(): void
    {
        $q = $this->question();
        $paper = $this->paper();

        $this->postJson("/api/v1/question-bank/papers/{$paper['id']}/items", [
            'items' => [['question_id' => $q['id']], ['question_id' => $q['id']]],
        ])->assertStatus(422);
    }

    public function test_auto_fill_draws_towards_the_target_without_overshooting(): void
    {
        foreach (range(1, 8) as $i) {
            $this->question(['marks' => 10, 'body' => "Question {$i}"]);
        }
        $paper = $this->paper();

        $data = $this->postJson("/api/v1/question-bank/papers/{$paper['id']}/auto-fill", ['target_marks' => 50])
            ->assertOk()->json('data');

        $this->assertEqualsWithDelta(50, $data['total_marks'], 0.01);
        $this->assertCount(5, $data['items']);
    }

    public function test_auto_fill_refuses_when_nothing_matches(): void
    {
        $this->question(['difficulty' => 'easy']);
        $paper = $this->paper();

        $this->postJson("/api/v1/question-bank/papers/{$paper['id']}/auto-fill", [
            'target_marks' => 50, 'difficulty' => 'hard',
        ])->assertStatus(422);
    }

    public function test_replacing_a_papers_items_clears_the_previous_set(): void
    {
        $a = $this->question(['marks' => 5]);
        $b = $this->question(['marks' => 7, 'body' => 'Second']);
        $paper = $this->paper();

        $this->postJson("/api/v1/question-bank/papers/{$paper['id']}/items", ['items' => [['question_id' => $a['id']]]])->assertOk();
        $this->postJson("/api/v1/question-bank/papers/{$paper['id']}/items", ['items' => [['question_id' => $b['id']]]])
            ->assertOk()
            ->assertJsonPath('data.total_marks', 7)
            ->assertJsonCount(1, 'data.items');

        $this->assertSame(1, QuestionPaper::find($paper['id'])->items()->count());
    }

    // ---- Campaigns -------------------------------------------------------------------------

    private function contacts(int $n, string $type = 'guardian'): void
    {
        foreach (range(1, $n) as $i) {
            Contact::create([
                'branch_id' => $this->branch->id,
                'name' => "Contact {$i}",
                'phone' => '0171000'.str_pad((string) $i, 4, '0', STR_PAD_LEFT),
                'type' => $type,
                'status' => true,
            ]);
        }
    }

    private function campaign(array $overrides = []): array
    {
        return $this->postJson('/api/v1/messaging/campaigns', array_merge([
            'name' => 'Admission open', 'body' => 'Hello {name}, admissions are open.',
        ], $overrides))->assertStatus(201)->json('data');
    }

    public function test_an_estimate_counts_recipients_and_cost(): void
    {
        $this->contacts(4);
        $c = $this->campaign();

        $this->getJson("/api/v1/messaging/campaigns/{$c['id']}/estimate")
            ->assertOk()
            ->assertJsonPath('data.recipient_count', 4)
            ->assertJsonPath('data.affordable', false);
    }

    public function test_sending_is_refused_when_the_balance_will_not_cover_it(): void
    {
        $this->contacts(10);
        $c = $this->campaign();

        $this->postJson("/api/v1/messaging/campaigns/{$c['id']}/send")->assertStatus(422);
        $this->assertSame('draft', Campaign::find($c['id'])->status);
        $this->assertSame(0, SmsMessage::count());
    }

    public function test_sending_queues_one_personalised_message_per_recipient(): void
    {
        $this->contacts(3);
        SmsBalance::create(['branch_id' => $this->branch->id, 'balance' => 100]);
        $c = $this->campaign();

        $this->postJson("/api/v1/messaging/campaigns/{$c['id']}/send")
            ->assertOk()
            ->assertJsonPath('data.status', 'sent')
            ->assertJsonPath('data.recipient_count', 3);

        $this->assertSame(3, SmsMessage::count());
        $this->assertStringContainsString('Contact 1', SmsMessage::first()->message);
        // Balance debited by 3 x unit cost.
        $this->assertEqualsWithDelta(
            100 - (3 * (float) config('sms.unit_cost')),
            (float) SmsBalance::first()->balance,
            0.01,
        );
    }

    public function test_targeting_by_contact_type_narrows_the_audience(): void
    {
        $this->contacts(3, 'guardian');
        $this->contacts(2, 'employee');
        SmsBalance::create(['branch_id' => $this->branch->id, 'balance' => 100]);

        $c = $this->campaign(['audience_type' => 'type', 'audience_filter' => ['type' => 'employee']]);

        $this->postJson("/api/v1/messaging/campaigns/{$c['id']}/send")
            ->assertOk()
            ->assertJsonPath('data.recipient_count', 2);
    }

    public function test_a_sent_campaign_cannot_be_resent_or_edited(): void
    {
        $this->contacts(1);
        SmsBalance::create(['branch_id' => $this->branch->id, 'balance' => 100]);
        $c = $this->campaign();

        $this->postJson("/api/v1/messaging/campaigns/{$c['id']}/send")->assertOk();

        $this->postJson("/api/v1/messaging/campaigns/{$c['id']}/send")->assertStatus(422);
        $this->putJson("/api/v1/messaging/campaigns/{$c['id']}", ['name' => 'Changed'])->assertStatus(422);
        $this->deleteJson("/api/v1/messaging/campaigns/{$c['id']}")->assertStatus(422);
    }

    public function test_a_campaign_with_no_recipients_is_refused(): void
    {
        SmsBalance::create(['branch_id' => $this->branch->id, 'balance' => 100]);
        $c = $this->campaign();

        $this->postJson("/api/v1/messaging/campaigns/{$c['id']}/send")->assertStatus(422);
    }

    public function test_duplicate_numbers_receive_only_one_message(): void
    {
        foreach (['a', 'b'] as $name) {
            Contact::create([
                'branch_id' => $this->branch->id, 'name' => $name,
                'phone' => '01711111111', 'type' => 'guardian', 'status' => true,
            ]);
        }
        SmsBalance::create(['branch_id' => $this->branch->id, 'balance' => 100]);
        $c = $this->campaign();

        $this->postJson("/api/v1/messaging/campaigns/{$c['id']}/send")
            ->assertOk()
            ->assertJsonPath('data.recipient_count', 1);
    }

    public function test_class_scoped_question_filter_works(): void
    {
        $class = SchoolClass::create(['branch_id' => $this->branch->id, 'name' => 'Six', 'serial' => 1]);
        $this->question(['class_id' => $class->id]);
        $this->question(['body' => 'No class']);

        $this->getJson('/api/v1/question-bank/questions?class_id='.$class->id)
            ->assertOk()->assertJsonCount(1, 'data');
    }
}
