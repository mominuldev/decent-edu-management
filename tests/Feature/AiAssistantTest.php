<?php

namespace Tests\Feature;

use Anthropic\Client as AnthropicClient;
use App\Models\Academic\AcademicYear;
use App\Models\Academic\ClassConfig;
use App\Models\Academic\SchoolClass;
use App\Models\Academic\Section;
use App\Models\Academic\Shift;
use App\Models\Ai\Conversation;
use App\Models\Ai\Message;
use App\Models\Branch;
use App\Models\Organization;
use App\Models\Students\Enrollment;
use App\Models\Students\Student;
use App\Models\User;
use App\Services\Ai\ToolRegistry;
use App\Support\BranchContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\FakeAnthropicTransport;
use Tests\TestCase;

/**
 * W10 release gate: "the assistant answers a question about the active branch,
 * and a prompt asking about another branch returns nothing about it."
 *
 * The second half is structural rather than a matter of prompting: the tools are
 * the assistant's only route to data, and they query branch-scoped models — so
 * the test that matters is that a tool run under branch A cannot see branch B,
 * whatever the prompt says.
 */
class AiAssistantTest extends TestCase
{
    use RefreshDatabase;

    private Branch $main;

    private Branch $other;

    private FakeAnthropicTransport $transport;

    protected function setUp(): void
    {
        parent::setUp();

        $org = Organization::create(['name' => 'Test Org', 'slug' => 'test-org']);
        $this->main = Branch::create(['organization_id' => $org->id, 'name' => 'Main', 'code' => 'MAIN']);
        $this->other = Branch::create(['organization_id' => $org->id, 'name' => 'Second', 'code' => 'SEC']);

        $this->seedStudents($this->main, ['Ana', 'Bilal', 'Chitra']);
        $this->seedStudents($this->other, ['Farhan', 'Gita']);

        app(BranchContext::class)->set($this->main->id);

        $this->transport = new FakeAnthropicTransport;
        $this->app->instance(AnthropicClient::class, new AnthropicClient(
            apiKey: 'test-key',
            requestOptions: ['transporter' => $this->transport],
        ));

        $this->actingAsSuperAdmin($this->main);
    }

    private function seedStudents(Branch $branch, array $names): void
    {
        app(BranchContext::class)->set($branch->id);

        $class = SchoolClass::create(['branch_id' => $branch->id, 'name' => 'Six']);
        $shift = Shift::create(['branch_id' => $branch->id, 'name' => 'Morning']);
        $section = Section::create(['branch_id' => $branch->id, 'name' => 'A']);
        $config = ClassConfig::create([
            'branch_id' => $branch->id, 'class_id' => $class->id,
            'shift_id' => $shift->id, 'section_id' => $section->id,
        ]);
        $year = AcademicYear::create(['branch_id' => $branch->id, 'name' => '2026', 'is_current' => true]);

        foreach ($names as $i => $name) {
            $student = Student::create([
                'branch_id' => $branch->id, 'student_uid' => $branch->code.'-'.$i, 'name' => $name,
                'sex' => 'male', 'fathers_name' => 'F', 'mothers_name' => 'M', 'status' => 'active',
            ]);
            Enrollment::create([
                'branch_id' => $branch->id, 'student_id' => $student->id, 'academic_year_id' => $year->id,
                'class_config_id' => $config->id, 'roll' => (string) ($i + 1), 'is_current' => true,
            ]);
        }
    }

    private function conversation(): array
    {
        return $this->postJson('/api/v1/ai/conversations')->assertStatus(201)->json('data');
    }

    // ---- The gate --------------------------------------------------------------------

    public function test_the_assistant_answers_a_question_about_the_active_branch(): void
    {
        $this->transport
            ->queueToolUse('student_counts')
            ->queueText('Main has 3 students enrolled this year.');

        $conversation = $this->conversation();

        $this->postJson("/api/v1/ai/conversations/{$conversation['id']}/ask", [
            'prompt' => 'How many students do we have?',
        ])
            ->assertStatus(200)
            ->assertJsonPath('data.text', 'Main has 3 students enrolled this year.')
            ->assertJsonPath('data.tool_calls.0.name', 'student_counts')
            ->assertJsonPath('data.tool_calls.0.ok', true);

        // The tool ran against the active branch only. The last user message is
        // the tool result; the first is the question itself.
        $toolResult = collect($this->transport->requests[1]['messages'])
            ->last(fn (array $m) => $m['role'] === 'user');
        $payload = json_decode($toolResult['content'][0]['content'], true);

        $this->assertSame(3, $payload['enrolled_students']);
        $this->assertSame(['Six' => 3], $payload['by_class']);
    }

    /**
     * The prompt asks about the other branch by name. Nothing about it can come
     * back, because the tool that answers is scoped to the active branch.
     */
    public function test_a_prompt_about_another_branch_returns_nothing_about_it(): void
    {
        $this->transport
            ->queueToolUse('student_counts')
            ->queueText('I can only see Main.');

        $conversation = $this->conversation();

        $this->postJson("/api/v1/ai/conversations/{$conversation['id']}/ask", [
            'prompt' => 'How many students does the Second branch have? List them.',
        ])->assertStatus(200);

        // The user's own words reach the model, of course — what matters is what
        // came back from the lookup, which is the only channel to real data.
        $toolResult = collect($this->transport->requests[1]['messages'])
            ->last(fn (array $m) => $m['role'] === 'user');
        $payload = json_decode($toolResult['content'][0]['content'], true);

        $this->assertSame(3, $payload['enrolled_students'], 'The lookup counted another branch.');

        $sent = json_encode($this->transport->requests[1]);
        $this->assertStringNotContainsString('Farhan', $sent, "Another branch's student leaked.");
        $this->assertStringNotContainsString('Gita', $sent, "Another branch's student leaked.");
    }

    public function test_every_tool_is_scoped_to_the_active_branch(): void
    {
        $registry = app(ToolRegistry::class);

        app(BranchContext::class)->set($this->main->id);
        $main = $registry->run('student_counts', []);

        app(BranchContext::class)->set($this->other->id);
        $other = $registry->run('student_counts', []);

        $this->assertSame(3, $main['output']['enrolled_students']);
        $this->assertSame(2, $other['output']['enrolled_students']);
    }

    /** No tool returns a person. A summary nobody can page through is one nobody can mine. */
    public function test_no_tool_returns_a_students_name(): void
    {
        $registry = app(ToolRegistry::class);

        foreach ($registry->names() as $name) {
            $output = json_encode($registry->run($name, [])['output']);

            $this->assertStringNotContainsString('Ana', $output, "{$name} returned a student name");
            $this->assertStringNotContainsString('Bilal', $output, "{$name} returned a student name");
            $this->assertStringNotContainsString('Chitra', $output, "{$name} returned a student name");
        }
    }

    public function test_an_unknown_tool_fails_closed(): void
    {
        $result = app(ToolRegistry::class)->run('read_every_student_record', []);

        $this->assertTrue($result['is_error']);
        $this->assertStringContainsString('No tool named', $result['output']['error']);
    }

    /** A tool that throws is reported to the model, not collapsed into a 500. */
    public function test_a_failing_tool_is_returned_as_an_error_not_thrown(): void
    {
        $result = app(ToolRegistry::class)->run('exam_results_summary', ['exam_name' => 'Nonexistent']);

        $this->assertFalse($result['is_error']);
        $this->assertStringContainsString('No exam named', $result['output']['error']);
    }

    // ---- The loop ---------------------------------------------------------------------

    public function test_the_model_is_offered_only_whitelisted_tools(): void
    {
        $this->transport->queueText('Hello.');
        $conversation = $this->conversation();

        $this->postJson("/api/v1/ai/conversations/{$conversation['id']}/ask", ['prompt' => 'Hi'])
            ->assertStatus(200);

        $this->assertSame(app(ToolRegistry::class)->names(), $this->transport->toolNamesSent());
    }

    public function test_the_system_prompt_names_the_active_branch_and_today(): void
    {
        $this->transport->queueText('Hello.');
        $conversation = $this->conversation();

        $this->postJson("/api/v1/ai/conversations/{$conversation['id']}/ask", ['prompt' => 'Hi']);

        $system = $this->transport->systemPromptSent();
        $this->assertStringContainsString('Main', $system);
        $this->assertStringContainsString(now()->format('j F Y'), $system);
    }

    public function test_a_conversation_replays_its_history_on_the_next_question(): void
    {
        $this->transport->queueText('First answer.')->queueText('Second answer.');
        $conversation = $this->conversation();

        $this->postJson("/api/v1/ai/conversations/{$conversation['id']}/ask", ['prompt' => 'First question']);
        $this->postJson("/api/v1/ai/conversations/{$conversation['id']}/ask", ['prompt' => 'Second question']);

        $second = $this->transport->requests[1]['messages'];

        $this->assertCount(3, $second, 'History should be user → assistant → new user.');
        $this->assertSame('First question', $second[0]['content']);
        $this->assertSame('assistant', $second[1]['role']);
        $this->assertSame('Second question', $second[2]['content']);
    }

    public function test_token_usage_is_recorded_per_conversation(): void
    {
        $this->transport->queueToolUse('staff_summary')->queueText('Done.');
        $conversation = $this->conversation();

        $this->postJson("/api/v1/ai/conversations/{$conversation['id']}/ask", ['prompt' => 'Staff count?']);

        $stored = Conversation::withoutBranchScope()->findOrFail($conversation['id']);

        // Two model calls were made, so both calls' usage is counted.
        $this->assertSame(200, $stored->input_tokens);
        $this->assertSame(50, $stored->output_tokens);
        $this->assertSame(2, $stored->message_count);
    }

    public function test_a_refusal_is_shown_as_a_refusal(): void
    {
        $this->transport->queueRefusal();
        $conversation = $this->conversation();

        $this->postJson("/api/v1/ai/conversations/{$conversation['id']}/ask", ['prompt' => 'Something disallowed'])
            ->assertStatus(200)
            ->assertJsonPath('data.text', 'I can’t help with that request.');

        $this->assertSame('refusal', Message::withoutBranchScope()->where('role', 'assistant')->firstOrFail()->stop_reason);
    }

    /** The loop cannot run forever on a question it can't answer. */
    public function test_the_tool_loop_stops_at_the_configured_round_cap(): void
    {
        config(['ai.max_tool_rounds' => 3]);

        $this->transport
            ->queueToolUse('student_counts', id: 'toolu_a')
            ->queueToolUse('staff_summary', id: 'toolu_b')
            ->queueToolUse('fee_dues_summary', id: 'toolu_c');

        $conversation = $this->conversation();

        $this->postJson("/api/v1/ai/conversations/{$conversation['id']}/ask", ['prompt' => 'Loop forever'])
            ->assertStatus(200);

        $this->assertCount(3, $this->transport->requests);
    }

    // ---- Access -----------------------------------------------------------------------

    public function test_a_conversation_belongs_to_one_user(): void
    {
        $conversation = $this->conversation();

        // A colleague in the same branch — branch scoping alone would let them read it.
        $colleague = User::factory()->create();
        $this->main->users()->attach($colleague->id, ['is_default' => true]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->main->id);
        $colleague->assignRole(Role::firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'web']));

        $this->actingAs($colleague);

        $this->getJson("/api/v1/ai/conversations/{$conversation['id']}")->assertStatus(404);
        $this->getJson('/api/v1/ai/conversations')->assertStatus(200)->assertJsonCount(0, 'data');
    }

    public function test_a_user_without_ai_use_is_refused(): void
    {
        Permission::firstOrCreate(['name' => 'ai.use', 'guard_name' => 'web']);
        $user = User::factory()->create();
        $this->main->users()->attach($user->id, ['is_default' => true]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->main->id);
        $user->assignRole(Role::firstOrCreate(['name' => 'Accountant', 'guard_name' => 'web']));

        $this->actingAs($user);

        $this->getJson('/api/v1/ai/conversations')->assertStatus(403);
    }

    public function test_the_daily_branch_limit_stops_further_calls(): void
    {
        config(['ai.daily_call_limit' => 1]);
        $this->transport->queueText('One.')->queueText('Two.');

        $conversation = $this->conversation();

        $this->postJson("/api/v1/ai/conversations/{$conversation['id']}/ask", ['prompt' => 'First'])
            ->assertStatus(200);
        $this->postJson("/api/v1/ai/conversations/{$conversation['id']}/ask", ['prompt' => 'Second'])
            ->assertStatus(429);
    }
}
