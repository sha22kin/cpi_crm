<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\CrmStore;
use App\Services\UserDirectory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AuthAndPermissionsTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'secret-pass-123';

    protected function setUp(): void
    {
        parent::setUp();

        // Users & Roles as the portal saves them, plus a role matrix.
        $store = app(CrmStore::class);
        $store->apply([
            ['key' => 'version', 'kind' => 'value', 'value' => '15'],
            ['key' => 'roleMatrix', 'kind' => 'value', 'value' => json_encode([
                'teacher' => [
                    'attendance' => ['view' => true, 'create' => true, 'edit' => true, 'delete' => false, 'export' => true],
                    'fees' => ['view' => false, 'create' => false, 'edit' => false, 'delete' => false, 'export' => false],
                ],
            ])],
            ['key' => 'userOverrides', 'kind' => 'value', 'value' => '{}'],
            ['key' => 'roleUsers', 'kind' => 'list', 'replace' => true, 'delete' => [], 'upsert' => [
                ['USR-001', 0, json_encode(['id' => 'USR-001', 'name' => 'Boss', 'email' => 'boss@cpi.test', 'role' => 'super', 'active' => true, 'staffId' => ''])],
                ['USR-005', 1, json_encode(['id' => 'USR-005', 'name' => 'Teach', 'email' => 'teach@cpi.test', 'role' => 'teacher', 'active' => true, 'staffId' => ''])],
            ]],
        ]);

        foreach (User::all() as $user) {
            $user->forceFill(['password' => self::PASSWORD, 'password_set_at' => now()])->save();
        }
    }

    private function super(): User
    {
        return User::where('cpi_user_id', 'USR-001')->firstOrFail();
    }

    private function teacher(): User
    {
        return User::where('cpi_user_id', 'USR-005')->firstOrFail();
    }

    private function rev(string $rk): int
    {
        return (int) DB::table('role_users')->where('record_key', $rk)->value('revision');
    }

    private function valueOp(string $key, mixed $value): array
    {
        return ['key' => $key, 'kind' => 'value', 'value' => json_encode($value)];
    }

    public function test_role_users_create_login_accounts(): void
    {
        $this->assertSame('super', $this->super()->role);
        $this->assertSame('teach@cpi.test', $this->teacher()->email);
    }

    public function test_portal_and_api_require_login(): void
    {
        $this->get('/')->assertRedirect('/login');
        $this->getJson('/api/state')->assertUnauthorized();
        $this->postJson('/api/sync', ['ops' => [$this->valueOp('fees', [])]])->assertUnauthorized();
    }

    public function test_login_with_correct_password(): void
    {
        $this->post('/login', ['email' => 'BOSS@cpi.test', 'password' => self::PASSWORD])->assertRedirect('/');
        $this->assertAuthenticatedAs($this->super());
        $this->get('/')->assertOk()->assertSee('"isSuper":true', false);
    }

    public function test_wrong_password_is_rejected_and_throttled(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => 'boss@cpi.test', 'password' => 'wrong'])->assertSessionHasErrors(['email' => 'failed']);
        }
        $this->post('/login', ['email' => 'boss@cpi.test', 'password' => self::PASSWORD])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_user_without_password_cannot_log_in(): void
    {
        $this->teacher()->forceFill(['password_set_at' => null])->save();
        $this->post('/login', ['email' => 'teach@cpi.test', 'password' => self::PASSWORD])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_teacher_can_save_attendance_but_not_fees(): void
    {
        $this->actingAs($this->teacher());
        $res = $this->postJson('/api/sync', ['ops' => [
            ['key' => 'attendance', 'kind' => 'map', 'upsert' => [['ST1|2026-12-01', 0, '"P"']], 'delete' => []],
            $this->valueOp('fees', ['Monthly Tuition' => 1]),
        ]])->assertOk();

        $res->assertJson(['rejected' => ['fees']]);
        $this->assertSame('"P"', DB::table('student_attendance')->where('record_key', 'ST1|2026-12-01')->value('data'));
        $this->assertNull(DB::table('app_settings')->where('setting_key', 'fees')->value('value'));
    }

    public function test_disabled_students_permission_alone_can_save_a_student(): void
    {
        $permission = fn (bool $edit) => $this->valueOp('roleMatrix', ['teacher' => [
            'disabledStudents' => ['view' => true, 'create' => false, 'edit' => $edit, 'delete' => false, 'export' => false],
        ]]);
        $save = function (array $change) {
            $record = ['id' => 'ST1', 'name' => 'A', 'stId' => 'ST1', 'status' => 'Active'];

            return $this->actingAs($this->teacher())->postJson('/api/sync', ['ops' => [['key' => 'students', 'kind' => 'list', 'upsert' => [
                ['ST1', 0, json_encode($change + $record), (int) DB::table('students')->value('revision')],
            ], 'delete' => []]]])->assertOk();
        };
        $status = fn () => json_decode(DB::table('students')->value('data'), true)['status'];

        app(CrmStore::class)->apply([['key' => 'students', 'kind' => 'list', 'replace' => true, 'delete' => [], 'upsert' => [
            ['ST1', 0, json_encode(['id' => 'ST1', 'name' => 'A', 'stId' => 'ST1', 'status' => 'Active'])],
        ]]]);

        DB::table('app_settings')->updateOrInsert(['setting_key' => 'roleMatrix'], ['value' => $permission(false)['value']]);
        $save(['status' => 'Disabled'])->assertJson(['rejected' => ['students']]);
        $this->assertSame('Active', $status());

        DB::table('app_settings')->updateOrInsert(['setting_key' => 'roleMatrix'], ['value' => $permission(true)['value']]);
        $save(['status' => 'Disabled'])->assertJson(['rejected' => []]);
        $this->assertSame('Disabled', $status());
        // The same permission does not open the rest of the record.
        $save(['status' => 'Disabled', 'name' => 'Other'])->assertJson(['rejected' => ['students']]);
    }

    public function test_teacher_cannot_change_roles_or_promote_self(): void
    {
        $this->actingAs($this->teacher());
        $this->postJson('/api/sync', ['ops' => [
            $this->valueOp('roleMatrix', ['teacher' => ['fees' => ['view' => true, 'create' => true]]]),
            ['key' => 'roleUsers', 'kind' => 'list', 'delete' => [], 'upsert' => [
                ['USR-005', 1, json_encode(['id' => 'USR-005', 'name' => 'Teach', 'email' => 'teach@cpi.test', 'role' => 'super', 'active' => true])],
            ]],
        ]])->assertOk()->assertJson(['rejected' => ['roleMatrix', 'roleUsers']]);

        $this->assertSame('teacher', $this->teacher()->fresh()->role);
        $this->getJson('/api/state')->assertForbidden();
    }

    public function test_super_admin_changes_sync_to_login_accounts(): void
    {
        $this->actingAs($this->super());
        $this->postJson('/api/sync', ['ops' => [
            ['key' => 'roleUsers', 'kind' => 'list', 'delete' => [], 'upsert' => [
                ['USR-005', 1, json_encode(['id' => 'USR-005', 'name' => 'Teacher Two', 'email' => 'new@cpi.test', 'role' => 'admin', 'active' => false, 'staffId' => '']), $this->rev('USR-005')],
            ]],
        ]])->assertOk()->assertJson(['rejected' => []]);

        $teacher = $this->teacher()->fresh();
        $this->assertSame(['new@cpi.test', 'admin', false], [$teacher->email, $teacher->role, $teacher->active]);
    }

    public function test_last_super_admin_cannot_be_removed(): void
    {
        $this->actingAs($this->super());
        $this->postJson('/api/sync', ['ops' => [
            ['key' => 'roleUsers', 'kind' => 'list', 'delete' => [], 'upsert' => [
                ['USR-001', 0, json_encode(['id' => 'USR-001', 'name' => 'Boss', 'email' => 'boss@cpi.test', 'role' => 'super', 'active' => false]), $this->rev('USR-001')],
            ]],
        ]])->assertStatus(422);

        $this->assertTrue($this->super()->fresh()->active);
    }

    public function test_deactivated_user_is_signed_out(): void
    {
        // The session guard reloads the account from MySQL on every request.
        $this->teacher()->forceFill(['active' => false])->save();
        $this->actingAs($this->teacher()->fresh());
        $this->postJson('/api/sync', ['ops' => [$this->valueOp('version', '15')]])->assertStatus(401);

        $this->actingAs($this->teacher()->fresh());
        $this->get('/')->assertRedirect('/login');
    }

    public function test_change_own_password(): void
    {
        $this->actingAs($this->teacher());
        $this->postJson('/api/password', ['current_password' => 'nope', 'password' => 'new-pass-456', 'password_confirmation' => 'new-pass-456'])
            ->assertStatus(422)->assertJsonValidationErrors('current_password');
        $this->postJson('/api/password', ['current_password' => self::PASSWORD, 'password' => 'new-pass-456', 'password_confirmation' => 'new-pass-456'])
            ->assertOk();

        auth()->logout();
        $this->post('/login', ['email' => 'teach@cpi.test', 'password' => 'new-pass-456'])->assertRedirect('/');
    }

    public function test_only_super_admin_sets_other_passwords(): void
    {
        $this->actingAs($this->teacher());
        $this->postJson('/api/users/USR-001/password', ['password' => 'hijack-pass-1'])->assertForbidden();

        $this->actingAs($this->super());
        $this->postJson('/api/users/USR-005/password', ['password' => 'short'])->assertStatus(422);
        $this->postJson('/api/users/USR-005/password', ['password' => 'fresh-pass-789'])->assertOk();
        $this->assertTrue(password_verify('fresh-pass-789', $this->teacher()->fresh()->password));
    }

    public function test_create_admin_command_on_empty_database(): void
    {
        DB::table('role_users')->delete();
        User::query()->delete();

        $this->artisan('cpi:admin', ['email' => 'Owner@cpi.test', '--name' => 'Owner', '--password' => 'owner-pass-1'])->assertSuccessful();

        $owner = User::where('email', 'owner@cpi.test')->firstOrFail();
        $this->assertTrue($owner->isSuper());
        $this->assertTrue($owner->canSignIn());
    }

    public function test_create_admin_command_resets_existing_password(): void
    {
        $this->artisan('cpi:admin', ['email' => 'teach@cpi.test', '--password' => 'reset-pass-1'])->assertSuccessful();
        $this->assertTrue(password_verify('reset-pass-1', $this->teacher()->fresh()->password));
        $this->assertSame('teacher', $this->teacher()->fresh()->role);
    }
}
