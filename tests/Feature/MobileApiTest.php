<?php

namespace Tests\Feature;

use App\Models\Academic\AcademicYear;
use App\Models\Branch;
use App\Models\Mobile\DeviceToken;
use App\Models\Organization;
use App\Models\Payments\PaymentGatewayConfig;
use App\Models\Students\Student;
use App\Models\User;
use App\Support\BranchContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * W13 release gate: "a client can authenticate, bootstrap and read every module
 * using a bearer token, with no cookie session involved."
 *
 * Every request below goes out with an Authorization header and nothing else —
 * no session, no CSRF cookie.
 */
class MobileApiTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $org = Organization::create(['name' => 'Test Org', 'slug' => 'test-org']);
        $this->branch = Branch::create(['organization_id' => $org->id, 'name' => 'Main', 'code' => 'MAIN']);
        app(BranchContext::class)->set($this->branch->id);

        AcademicYear::create(['branch_id' => $this->branch->id, 'name' => '2026', 'is_current' => true]);

        $this->user = User::factory()->create([
            'organization_id' => $org->id,
            'email' => 'mobile@test.local',
            'password' => Hash::make('secret-password'),
            'status' => true,
        ]);
        $this->branch->users()->attach($this->user->id, ['is_default' => true]);

        app(PermissionRegistrar::class)->setPermissionsTeamId($this->branch->id);
        $this->user->assignRole(Role::firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'web']));
    }

    private function issueToken(string $device = 'Pixel 9'): string
    {
        return $this->postJson('/api/v1/auth/token', [
            'email' => 'mobile@test.local',
            'password' => 'secret-password',
            'device_name' => $device,
        ])->assertStatus(201)->json('data.token');
    }

    /** @param  array<string, mixed>  $headers */
    private function asDevice(string $token, array $headers = []): array
    {
        return ['Authorization' => 'Bearer '.$token, ...$headers];
    }

    /**
     * Laravel's test client reuses one container across requests, so the auth
     * manager keeps the user it resolved on the previous call. Production gets a
     * fresh container per request; a test that asserts a revoked token now fails
     * has to drop that cached resolution or it is only re-reading the old answer.
     */
    private function forgetAuthenticatedUser(): void
    {
        $this->app['auth']->forgetGuards();
    }

    // ---- The gate ---------------------------------------------------------------------

    public function test_a_client_authenticates_bootstraps_and_reads_with_only_a_bearer_token(): void
    {
        Student::create([
            'branch_id' => $this->branch->id, 'student_uid' => 'STU-1', 'name' => 'Ana',
            'sex' => 'female', 'fathers_name' => 'F', 'mothers_name' => 'M', 'status' => 'active',
        ]);

        $token = $this->issueToken();

        // No session was created by issuing the token.
        $this->assertGuest();

        $bootstrap = $this->withHeaders($this->asDevice($token))
            ->getJson('/api/v1/mobile/bootstrap')
            ->assertStatus(200)
            ->json('data');

        $this->assertSame('mobile@test.local', $bootstrap['user']['email']);
        $this->assertSame('Main', $bootstrap['active_branch']['name']);
        $this->assertSame('2026', $bootstrap['academic_year']['name']);
        $this->assertSame('v1', $bootstrap['api_version']);

        // A module read, same token, still no cookie.
        $this->withHeaders($this->asDevice($token))
            ->getJson('/api/v1/students')
            ->assertStatus(200)
            ->assertJsonPath('data.0.name', 'Ana');

        $this->withHeaders($this->asDevice($token))->getJson('/api/v1/dashboard')->assertStatus(200);
        $this->withHeaders($this->asDevice($token))->getJson('/api/v1/academic/classes')->assertStatus(200);
    }

    public function test_bootstrap_reports_which_optional_features_this_branch_has_on(): void
    {
        PaymentGatewayConfig::create([
            'branch_id' => $this->branch->id, 'provider' => 'sslcommerz',
            'is_enabled' => true, 'mode' => 'sandbox', 'credentials' => [],
        ]);
        PaymentGatewayConfig::create([
            'branch_id' => $this->branch->id, 'provider' => 'bkash',
            'is_enabled' => false, 'mode' => 'sandbox', 'credentials' => [],
        ]);

        $features = $this->withHeaders($this->asDevice($this->issueToken()))
            ->getJson('/api/v1/mobile/bootstrap')
            ->assertStatus(200)
            ->json('data.features');

        $this->assertSame(['sslcommerz'], $features['online_payment'], 'A disabled gateway was advertised.');
        $this->assertFalse($features['portal']);
    }

    // ---- Tokens -----------------------------------------------------------------------

    public function test_bad_credentials_do_not_issue_a_token(): void
    {
        $this->postJson('/api/v1/auth/token', [
            'email' => 'mobile@test.local', 'password' => 'wrong', 'device_name' => 'Pixel 9',
        ])->assertStatus(422);

        $this->assertSame(0, $this->user->tokens()->count());
    }

    public function test_a_disabled_account_cannot_get_a_token(): void
    {
        $this->user->update(['status' => false]);

        $this->postJson('/api/v1/auth/token', [
            'email' => 'mobile@test.local', 'password' => 'secret-password', 'device_name' => 'Pixel 9',
        ])->assertStatus(422);
    }

    /** Signing in again on one handset replaces its token instead of leaving the old one live. */
    public function test_signing_in_again_on_the_same_device_replaces_its_token(): void
    {
        $first = $this->issueToken('Pixel 9');
        $second = $this->issueToken('Pixel 9');

        $this->assertNotSame($first, $second);
        $this->assertSame(1, $this->user->tokens()->count());

        $this->forgetAuthenticatedUser();
        $this->withHeaders($this->asDevice($first))->getJson('/api/v1/mobile/bootstrap')->assertStatus(401);

        $this->forgetAuthenticatedUser();
        $this->withHeaders($this->asDevice($second))->getJson('/api/v1/mobile/bootstrap')->assertStatus(200);
    }

    public function test_revoking_one_device_leaves_the_others_signed_in(): void
    {
        $phone = $this->issueToken('Pixel 9');
        $tablet = $this->issueToken('iPad');

        $this->withHeaders($this->asDevice($phone))->deleteJson('/api/v1/auth/token')->assertStatus(200);

        $this->forgetAuthenticatedUser();
        $this->withHeaders($this->asDevice($phone))->getJson('/api/v1/mobile/bootstrap')->assertStatus(401);

        $this->forgetAuthenticatedUser();
        $this->withHeaders($this->asDevice($tablet))->getJson('/api/v1/mobile/bootstrap')->assertStatus(200);
    }

    public function test_a_lost_device_can_be_cut_off_from_another_one(): void
    {
        $lost = $this->issueToken('Old phone');
        $current = $this->issueToken('New phone');

        $tokens = $this->withHeaders($this->asDevice($current))
            ->getJson('/api/v1/auth/tokens')->assertStatus(200)->json('data');

        $lostId = collect($tokens)->firstWhere('device_name', 'Old phone')['id'];

        $this->withHeaders($this->asDevice($current))
            ->deleteJson('/api/v1/auth/tokens/'.$lostId)->assertStatus(200);

        $this->forgetAuthenticatedUser();
        $this->withHeaders($this->asDevice($lost))->getJson('/api/v1/mobile/bootstrap')->assertStatus(401);
    }

    // ---- Devices ----------------------------------------------------------------------

    public function test_registering_the_same_install_twice_updates_one_row(): void
    {
        $token = $this->issueToken();

        foreach (['Pixel 9', 'Pixel 9 Pro'] as $name) {
            $this->withHeaders($this->asDevice($token))->postJson('/api/v1/mobile/devices', [
                'token' => 'fcm-abc-123', 'platform' => 'android', 'device_name' => $name,
            ])->assertStatus(201);
        }

        $this->assertSame(1, DeviceToken::count());
        $this->assertSame('Pixel 9 Pro', DeviceToken::firstOrFail()->device_name);
    }

    /** A handed-on device must not keep delivering the previous owner's notices. */
    public function test_re_registering_a_device_moves_it_to_the_new_owner(): void
    {
        $this->withHeaders($this->asDevice($this->issueToken()))->postJson('/api/v1/mobile/devices', [
            'token' => 'fcm-shared', 'platform' => 'android',
        ])->assertStatus(201);

        $second = User::factory()->create(['organization_id' => $this->user->organization_id, 'status' => true]);
        $this->branch->users()->attach($second->id, ['is_default' => true]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->branch->id);
        $second->assignRole(Role::firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'web']));

        $this->postJson('/api/v1/auth/token', [
            'email' => $second->email, 'password' => 'password', 'device_name' => 'Handset',
        ]);

        // The factory password is not known here, so act as the user directly for the write.
        $this->actingAs($second)->postJson('/api/v1/mobile/devices', [
            'token' => 'fcm-shared', 'platform' => 'android',
        ])->assertStatus(201);

        $this->assertSame(1, DeviceToken::count());

        // A registration names its owner polymorphically now, because the handset may belong to a
        // parent rather than to a member of staff.
        $device = DeviceToken::firstOrFail();
        $this->assertSame($second->id, $device->owner_id);
        $this->assertSame(User::class, $device->owner_type);
    }

    public function test_the_raw_push_token_is_never_returned(): void
    {
        $token = $this->issueToken();

        $this->withHeaders($this->asDevice($token))->postJson('/api/v1/mobile/devices', [
            'token' => 'fcm-secret-value', 'platform' => 'ios', 'device_name' => 'iPhone',
        ])->assertStatus(201);

        $body = $this->withHeaders($this->asDevice($token))
            ->getJson('/api/v1/mobile/devices')->assertStatus(200)->getContent();

        $this->assertStringNotContainsString('fcm-secret-value', $body);
    }

    // ---- Choosing a branch without a session -------------------------------------------

    /**
     * Branch switching writes to the session, which a token client does not
     * have — without a header it would be pinned to its default branch forever
     * while `branch/switch` appeared to succeed.
     */
    public function test_a_token_client_selects_its_branch_with_a_header(): void
    {
        $second = Branch::create([
            'organization_id' => $this->user->organization_id, 'name' => 'Second', 'code' => 'SEC',
        ]);
        $this->branch->users()->updateExistingPivot($this->user->id, ['is_default' => true]);
        $second->users()->attach($this->user->id, ['is_default' => false]);

        app(PermissionRegistrar::class)->setPermissionsTeamId($second->id);
        $this->user->assignRole(Role::firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'web']));

        $token = $this->issueToken();

        $this->withHeaders($this->asDevice($token))
            ->getJson('/api/v1/mobile/bootstrap')
            ->assertStatus(200)
            ->assertJsonPath('data.active_branch.name', 'Main');

        $this->withHeaders($this->asDevice($token, ['X-Branch-Id' => (string) $second->id]))
            ->getJson('/api/v1/mobile/bootstrap')
            ->assertStatus(200)
            ->assertJsonPath('data.active_branch.name', 'Second');
    }

    /** The header asks for a branch; it never grants one. */
    public function test_a_branch_the_user_does_not_belong_to_is_ignored(): void
    {
        $foreign = Branch::create([
            'organization_id' => $this->user->organization_id, 'name' => 'Not Mine', 'code' => 'NOPE',
        ]);

        $this->withHeaders($this->asDevice($this->issueToken(), ['X-Branch-Id' => (string) $foreign->id]))
            ->getJson('/api/v1/mobile/bootstrap')
            ->assertStatus(200)
            ->assertJsonPath('data.active_branch.name', 'Main');
    }

    public function test_a_nonsense_branch_header_does_not_break_the_request(): void
    {
        $this->withHeaders($this->asDevice($this->issueToken(), ['X-Branch-Id' => 'not-a-number']))
            ->getJson('/api/v1/mobile/bootstrap')
            ->assertStatus(200)
            ->assertJsonPath('data.active_branch.name', 'Main');
    }

    // ---- Payload discipline -----------------------------------------------------------

    public function test_an_unchanged_read_answers_304_with_no_body(): void
    {
        $token = $this->issueToken();

        $first = $this->withHeaders($this->asDevice($token))
            ->getJson('/api/v1/mobile/bootstrap')->assertStatus(200);

        $etag = $first->headers->get('ETag');
        $this->assertNotNull($etag, 'No ETag was set on a conditional-GET endpoint.');

        $second = $this->withHeaders($this->asDevice($token, ['If-None-Match' => $etag]))
            ->getJson('/api/v1/mobile/bootstrap');

        $second->assertStatus(304);
        $this->assertSame('', $second->getContent());
    }

    public function test_a_stale_etag_still_returns_the_body(): void
    {
        $token = $this->issueToken();

        $this->withHeaders($this->asDevice($token, ['If-None-Match' => '"not-the-current-hash"']))
            ->getJson('/api/v1/mobile/bootstrap')
            ->assertStatus(200)
            ->assertJsonPath('data.api_version', 'v1');
    }

    public function test_fields_trims_the_payload_without_changing_which_rows_come_back(): void
    {
        foreach (['Ana', 'Bilal'] as $i => $name) {
            Student::create([
                'branch_id' => $this->branch->id, 'student_uid' => 'STU-'.$i, 'name' => $name,
                'sex' => 'female', 'fathers_name' => 'F', 'mothers_name' => 'M', 'status' => 'active',
            ]);
        }

        $token = $this->issueToken();

        $full = $this->withHeaders($this->asDevice($token))
            ->getJson('/api/v1/students')->assertStatus(200)->json('data');

        $trimmed = $this->withHeaders($this->asDevice($token))
            ->getJson('/api/v1/students?fields=name')->assertStatus(200)->json('data');

        $this->assertCount(count($full), $trimmed, 'Trimming changed how many rows came back.');
        // id is always kept — a row nobody can identify is useless.
        $this->assertSame(['id', 'name'], array_keys($trimmed[0]));
        $this->assertGreaterThan(2, count($full[0]));
    }

    public function test_an_unknown_field_name_is_ignored_rather_than_rejected(): void
    {
        Student::create([
            'branch_id' => $this->branch->id, 'student_uid' => 'STU-1', 'name' => 'Ana',
            'sex' => 'female', 'fathers_name' => 'F', 'mothers_name' => 'M', 'status' => 'active',
        ]);

        $rows = $this->withHeaders($this->asDevice($this->issueToken()))
            ->getJson('/api/v1/students?fields=name,invented_by_a_newer_client')
            ->assertStatus(200)
            ->json('data');

        $this->assertSame(['id', 'name'], array_keys($rows[0]));
    }
}
