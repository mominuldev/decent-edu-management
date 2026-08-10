<?php

namespace Tests\Feature;

use App\Models\Academic\AcademicYear;
use App\Models\Academic\ClassConfig;
use App\Models\Academic\SchoolClass;
use App\Models\Academic\Section;
use App\Models\Academic\Shift;
use App\Models\Accounting\Voucher;
use App\Models\Accounting\VoucherEntry;
use App\Models\Branch;
use App\Models\Fees\FeeCollection;
use App\Models\Fees\FeeHead;
use App\Models\Fees\FeeSubHead;
use App\Models\Fees\FeeTimeConfig;
use App\Models\Fees\StudentFee;
use App\Models\Organization;
use App\Models\Payments\PaymentGatewayConfig;
use App\Models\Payments\PaymentIntent;
use App\Models\Students\Enrollment;
use App\Models\Students\Student;
use App\Services\Payment\Gateways\SimulatedGateway;
use App\Support\BranchContext;
use App\Support\Fees\FeeCollector;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * W6.2 release gate: "a sandbox payment produces exactly one fee collection and one balanced
 * voucher, a replayed webhook is a no-op, and a failed payment leaves no collection behind."
 *
 * Runs against the built-in simulator, which travels the same code path as a real provider —
 * everything after the adapter (idempotency, settlement, ledger posting) is production code.
 */
class OnlinePaymentTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private Student $student;

    private StudentFee $fee;

    protected function setUp(): void
    {
        parent::setUp();

        $org = Organization::create(['name' => 'Test Org', 'slug' => 'test-org']);
        $this->branch = Branch::create(['organization_id' => $org->id, 'name' => 'Main', 'code' => 'MAIN']);
        app(BranchContext::class)->set($this->branch->id);

        $class = SchoolClass::create(['branch_id' => $this->branch->id, 'name' => 'Six']);
        $shift = Shift::create(['branch_id' => $this->branch->id, 'name' => 'Morning']);
        $section = Section::create(['branch_id' => $this->branch->id, 'name' => 'A']);
        $classConfig = ClassConfig::create([
            'branch_id' => $this->branch->id, 'class_id' => $class->id, 'shift_id' => $shift->id, 'section_id' => $section->id,
        ]);
        $year = AcademicYear::create(['branch_id' => $this->branch->id, 'name' => '2026', 'is_current' => true]);

        $this->student = Student::create([
            'branch_id' => $this->branch->id, 'student_uid' => 'STU-A', 'name' => 'Student A',
            'sex' => 'male', 'fathers_name' => 'Father A', 'mothers_name' => 'Mother A', 'status' => 'active',
        ]);
        Enrollment::create([
            'branch_id' => $this->branch->id, 'student_id' => $this->student->id, 'academic_year_id' => $year->id,
            'class_config_id' => $classConfig->id, 'roll' => '1', 'is_current' => true,
        ]);

        $head = FeeHead::create(['branch_id' => $this->branch->id, 'name' => 'Tuition Fee']);
        $subHead = FeeSubHead::create(['branch_id' => $this->branch->id, 'fee_head_id' => $head->id, 'name' => 'Monthly Tuition']);
        $this->fee = StudentFee::create([
            'branch_id' => $this->branch->id, 'student_id' => $this->student->id, 'class_config_id' => $classConfig->id,
            'fee_sub_head_id' => $subHead->id, 'academic_year_id' => $year->id, 'payable_amount' => 1000,
        ]);

        // Sandbox with no credentials — the simulator.
        PaymentGatewayConfig::create([
            'branch_id' => $this->branch->id, 'provider' => 'sslcommerz',
            'is_enabled' => true, 'mode' => 'sandbox', 'credentials' => [],
        ]);

        $this->actingAsSuperAdmin($this->branch);
    }

    private function startPayment(float $amount = 1000): array
    {
        return $this->postJson('/api/v1/payments/intents', [
            'student_id' => $this->student->id,
            'provider' => 'sslcommerz',
            'items' => [['student_fee_id' => $this->fee->id, 'amount' => $amount]],
        ])->assertStatus(201)->json('data');
    }

    /** @param  array<string, mixed>  $overrides */
    private function notify(string $reference, array $overrides = [])
    {
        return $this->postJson('/api/v1/payments/callback/sslcommerz', array_merge([
            'reference' => $reference,
            'token' => SimulatedGateway::token($reference),
            'outcome' => 'succeeded',
            'provider_ref' => 'SIMTRX-1',
        ], $overrides));
    }

    public function test_a_successful_payment_produces_one_receipt_and_one_balanced_voucher(): void
    {
        $intent = $this->startPayment();

        $this->assertSame('processing', $intent['status']);
        $this->assertStringContainsString('/payments/simulate/', $intent['redirect_url']);

        $this->notify($intent['reference'])->assertStatus(200);

        $this->assertSame(1, FeeCollection::withoutBranchScope()->count());

        $collection = FeeCollection::withoutBranchScope()->firstOrFail();
        $this->assertSame('mobile_banking', $collection->payment_method);
        $this->assertEqualsWithDelta(1000, (float) $collection->total_amount, 0.01);

        // Ledger posting happened through the ordinary FeeCollected listener.
        $voucher = Voucher::withoutBranchScope()->findOrFail($collection->voucher_id);
        $entries = VoucherEntry::where('voucher_id', $voucher->id)->get();
        $this->assertEqualsWithDelta(1000, (float) $entries->sum('debit'), 0.01);
        $this->assertEqualsWithDelta(1000, (float) $entries->sum('credit'), 0.01);

        $this->assertSame('paid', $this->fee->fresh()->status);

        $stored = PaymentIntent::withoutBranchScope()->firstOrFail();
        $this->assertSame('succeeded', $stored->status);
        $this->assertNotNull($stored->fee_collection_id);
    }

    public function test_a_replayed_webhook_is_a_no_op(): void
    {
        $intent = $this->startPayment();

        $this->notify($intent['reference'])->assertStatus(200);
        $this->notify($intent['reference'])->assertStatus(200);
        $this->notify($intent['reference'])->assertStatus(200);

        $this->assertSame(1, FeeCollection::withoutBranchScope()->count());
        $this->assertEqualsWithDelta(1000, (float) $this->fee->fresh()->paid_amount, 0.01);
        $this->assertSame(1, Voucher::withoutBranchScope()->count());
    }

    public function test_a_failed_payment_leaves_no_collection_behind(): void
    {
        $intent = $this->startPayment();

        $this->notify($intent['reference'], ['outcome' => 'failed'])->assertStatus(200);

        $this->assertSame(0, FeeCollection::withoutBranchScope()->count());
        $this->assertEqualsWithDelta(0, (float) $this->fee->fresh()->paid_amount, 0.01);

        $stored = PaymentIntent::withoutBranchScope()->firstOrFail();
        $this->assertSame('failed', $stored->status);
        $this->assertNotNull($stored->failure_reason);
    }

    public function test_a_callback_that_fails_verification_changes_nothing(): void
    {
        $intent = $this->startPayment();

        $this->notify($intent['reference'], ['token' => 'forged'])->assertStatus(422);

        $this->assertSame(0, FeeCollection::withoutBranchScope()->count());
        $this->assertSame('processing', PaymentIntent::withoutBranchScope()->firstOrFail()->status);
    }

    /**
     * Money arrived for a different figure than we asked for. The payment is recorded as paid,
     * but no receipt is invented — it goes to reconciliation instead.
     */
    public function test_an_amount_mismatch_is_left_for_a_human(): void
    {
        $intent = $this->startPayment();

        $this->notify($intent['reference'], ['amount' => 400])->assertStatus(200);

        $stored = PaymentIntent::withoutBranchScope()->firstOrFail();
        $this->assertSame('succeeded', $stored->status);
        $this->assertNull($stored->fee_collection_id);
        $this->assertStringContainsString('reconcile manually', $stored->failure_reason);
        $this->assertSame(0, FeeCollection::withoutBranchScope()->count());

        $this->getJson('/api/v1/payments/intents?unreconciled=1')
            ->assertStatus(200)
            ->assertJsonPath('meta.unreconciled_count', 1)
            ->assertJsonPath('data.0.reference', $intent['reference']);
    }

    public function test_a_payment_cannot_be_started_for_more_than_is_outstanding(): void
    {
        $this->postJson('/api/v1/payments/intents', [
            'student_id' => $this->student->id,
            'provider' => 'sslcommerz',
            'items' => [['student_fee_id' => $this->fee->id, 'amount' => 5000]],
        ])->assertStatus(422)->assertJsonPath('error_code', 'PAYMENT_INITIATION_FAILED');

        $this->assertSame(0, PaymentIntent::withoutBranchScope()->count());
    }

    /**
     * Regression: an overdue fee is quoted with the fine it will attract, but the fine is only
     * written to the row when a payment is taken — so validating against the stored balance
     * refused the exact figure the payer had just been shown.
     */
    public function test_an_overdue_fee_can_be_paid_for_the_amount_that_was_quoted(): void
    {
        FeeTimeConfig::create([
            'branch_id' => $this->branch->id,
            'fee_sub_head_id' => $this->fee->fee_sub_head_id,
            'academic_year_id' => $this->fee->academic_year_id,
            'due_date' => now()->subDays(10)->toDateString(),
            'fine_amount' => 50,
        ]);
        $this->fee->update(['due_date' => now()->subDays(10)->toDateString()]);

        $quoted = $this->getJson("/api/v1/fees/students/{$this->student->id}/dues")
            ->assertStatus(200)->json('data.0.due_amount');

        $this->assertEqualsWithDelta(1050, (float) $quoted, 0.01, 'The quote should include the fine.');

        $intent = $this->startPayment((float) $quoted);
        $this->notify($intent['reference'])->assertStatus(200);

        $this->assertSame('paid', $this->fee->fresh()->status);
        $this->assertEqualsWithDelta(
            1050,
            (float) FeeCollection::withoutBranchScope()->firstOrFail()->total_amount,
            0.01,
        );
    }

    public function test_a_disabled_provider_refuses_to_start(): void
    {
        PaymentGatewayConfig::withoutBranchScope()->where('provider', 'sslcommerz')->update(['is_enabled' => false]);

        $this->postJson('/api/v1/payments/intents', [
            'student_id' => $this->student->id,
            'provider' => 'sslcommerz',
            'items' => [['student_fee_id' => $this->fee->id, 'amount' => 100]],
        ])->assertStatus(422);
    }

    public function test_gateway_credentials_are_never_returned(): void
    {
        $this->putJson('/api/v1/payments/gateways/bkash', [
            'is_enabled' => true,
            'mode' => 'sandbox',
            'credentials' => ['app_key' => 'super-secret-key', 'app_secret' => 'super-secret'],
        ])->assertStatus(200)->assertJsonPath('data.configured_fields', ['app_key', 'app_secret']);

        $body = $this->getJson('/api/v1/payments/gateways')->assertStatus(200)->getContent();

        $this->assertStringNotContainsString('super-secret', $body);

        // Stored encrypted, not as readable JSON.
        $raw = (string) DB::table('payment_gateway_configs')
            ->where('provider', 'bkash')->value('credentials');
        $this->assertStringNotContainsString('super-secret', $raw);
    }

    public function test_live_mode_cannot_be_enabled_without_credentials(): void
    {
        $this->putJson('/api/v1/payments/gateways/nagad', [
            'is_enabled' => true, 'mode' => 'live', 'credentials' => [],
        ])->assertStatus(422);
    }

    /** A settlement blocked by a counter payment stays visible, and can be retried later. */
    public function test_an_unreconciled_payment_can_be_settled_again(): void
    {
        $intent = $this->startPayment();

        // The office collects the same due at the counter while the payer is on the gateway.
        $this->postJson('/api/v1/fees/collections', [
            'student_id' => $this->student->id,
            'payment_method' => 'cash',
            'items' => [['student_fee_id' => $this->fee->id, 'amount' => 1000]],
        ])->assertStatus(201);

        $this->notify($intent['reference'])->assertStatus(200);

        $stored = PaymentIntent::withoutBranchScope()->firstOrFail();
        $this->assertSame('succeeded', $stored->status);
        $this->assertNull($stored->fee_collection_id);
        $this->assertSame(1, FeeCollection::withoutBranchScope()->count());

        // Still blocked while the due is settled, so the retry reports rather than duplicates.
        $this->postJson("/api/v1/payments/intents/{$stored->id}/resettle")
            ->assertStatus(200)
            ->assertJsonPath('data.reconciled', false);

        $this->assertSame(1, FeeCollection::withoutBranchScope()->count());
    }

    /**
     * W3 release gate: money that arrived is recorded as arrived, whatever the receipt side did.
     *
     * Settlement used to catch only FeeCollectionException. Anything else — a deadlock, a
     * constraint violation, a bug in the collector — escaped the surrounding transaction and took
     * `status = 'succeeded'` down with it, so a payer who had genuinely been charged left no trace
     * at all and the reconciliation screen could not show the one case it exists for.
     */
    public function test_an_unexpected_receipt_failure_still_records_that_the_money_arrived(): void
    {
        $intent = $this->startPayment();

        // Stand in for any non-FeeCollectionException the receipt side might raise.
        $this->instance(FeeCollector::class, new class extends FeeCollector
        {
            public function collect(
                int $branchId, int $studentId, array $items, string $paymentMethod,
                ?Carbon $paidAt = null, ?string $note = null, ?int $collectedBy = null,
            ): FeeCollection {
                throw new \RuntimeException('receipt side exploded');
            }
        });

        $this->notify($intent['reference'])->assertStatus(200);

        $stored = PaymentIntent::withoutBranchScope()->firstOrFail();

        $this->assertSame('succeeded', $stored->status, 'The charge happened — it must not be rolled back.');
        $this->assertNull($stored->fee_collection_id);
        $this->assertNotNull($stored->paid_at);
        $this->assertStringContainsString('Reconcile manually', $stored->failure_reason);
        $this->assertSame(0, FeeCollection::withoutBranchScope()->count(), 'No receipt should be invented.');

        // And it surfaces where an accountant will actually see it.
        $this->getJson('/api/v1/payments/intents?unreconciled=1')
            ->assertStatus(200)
            ->assertJsonPath('meta.unreconciled_count', 1);
    }
}
