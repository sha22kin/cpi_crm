<?php

namespace Tests\Feature;

use App\Models\StudentAccount;
use App\Models\User;
use App\Notifications\StudentResetPassword;
use App\Services\CrmStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class StudentAccountsTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'secret-pass-123';

    /** 1×1 JPEG. */
    private const JPEG = '/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////wgALCAABAAEBAREA/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxA=';

    protected function setUp(): void
    {
        parent::setUp();

        app(CrmStore::class)->apply([
            ['key' => 'version', 'kind' => 'value', 'value' => '15'],
            ['key' => 'roleMatrix', 'kind' => 'value', 'value' => json_encode([
                'teacher' => [
                    'students' => ['view' => true, 'create' => false, 'edit' => false, 'delete' => false, 'export' => false],
                    'studentAccounts' => ['view' => true, 'create' => true, 'edit' => true, 'delete' => false, 'export' => false],
                ],
                'accounts' => [
                    'fees' => ['view' => true, 'create' => true, 'edit' => true, 'delete' => false, 'export' => true],
                ],
            ])],
            ['key' => 'userOverrides', 'kind' => 'value', 'value' => '{}'],
            ['key' => 'roleUsers', 'kind' => 'list', 'replace' => true, 'delete' => [], 'upsert' => [
                ['USR-001', 0, json_encode(['id' => 'USR-001', 'name' => 'Boss', 'email' => 'boss@cpi.test', 'role' => 'super', 'active' => true, 'staffId' => ''])],
                ['USR-005', 1, json_encode(['id' => 'USR-005', 'name' => 'Teach', 'email' => 'teach@cpi.test', 'role' => 'teacher', 'active' => true, 'staffId' => ''])],
                ['USR-003', 2, json_encode(['id' => 'USR-003', 'name' => 'Acc', 'email' => 'acc@cpi.test', 'role' => 'accounts', 'active' => true, 'staffId' => ''])],
            ]],
        ]);
        foreach (User::all() as $user) {
            $user->forceFill(['password' => self::PASSWORD, 'password_set_at' => now()])->save();
        }
    }

    private function user(string $id): User
    {
        return User::where('cpi_user_id', $id)->firstOrFail();
    }

    private function student(string $id, array $extra = []): array
    {
        return array_replace_recursive([
            'id' => $id, 'name' => 'Student '.$id, 'stId' => $id, 'roll' => '', 'reg' => '', 'phone' => '',
            'technology' => 2, 'semester' => 3, 'session' => '2026-2027', 'status' => 'Active', 'results' => [],
            'profile' => ['email' => strtolower($id).'@mail.test', 'dob' => '2008-01-0'.(strlen($id) % 9 + 1)],
        ], $extra);
    }

    private function rev(string $table, string $rk): int
    {
        return (int) DB::table($table)->where('record_key', $rk)->value('revision');
    }

    private function saveStudents(User $as, array $students, array $delete = [])
    {
        $upsert = [];
        foreach ($students as $i => $s) {
            $upsert[] = [$s['id'], $i, json_encode($s), $this->rev('students', $s['id'])];
        }

        return $this->actingAs($as, 'web')->postJson('/api/sync', ['ops' => [[
            'key' => 'students', 'kind' => 'list', 'upsert' => $upsert,
            'delete' => array_map(fn ($k) => [$k, $this->rev('students', $k)], $delete),
        ]]]);
    }

    private function stored(string $rk): array
    {
        return json_decode(\App\Support\Sealed::open(DB::table('students')->where('record_key', $rk)->value('data')), true);
    }

    private function giveStudentPassword(string $key): void
    {
        StudentAccount::where('student_key', $key)->firstOrFail()
            ->forceFill(['password' => self::PASSWORD, 'password_set_at' => now()])->save();
    }

    public function test_server_records_who_added_a_student_and_keeps_it(): void
    {
        $forged = $this->student('ST1', ['createdBy' => ['id' => 'USR-001', 'name' => 'Boss', 'role' => 'super']]);
        $this->saveStudents($this->user('USR-005'), [$forged])->assertOk()->assertJson(['rewritten' => true]);

        $by = $this->stored('ST1')['createdBy'];
        $this->assertSame(['USR-005', 'Teach', 'teacher'], [$by['id'], $by['name'], $by['role']]);

        // An edit by someone else cannot change or remove it.
        $edit = $this->student('ST1', ['name' => 'Renamed', 'createdBy' => ['id' => 'USR-003', 'name' => 'Acc']]);
        unset($edit['createdBy']['role']);
        $this->saveStudents($this->user('USR-001'), [$edit])->assertOk();
        $this->assertSame('USR-005', $this->stored('ST1')['createdBy']['id']);
        $this->assertSame('Renamed', $this->stored('ST1')['name']);
    }

    public function test_each_student_with_an_email_gets_one_login(): void
    {
        $this->saveStudents($this->user('USR-001'), [$this->student('ST1'), $this->student('ST2', ['profile' => ['email' => '']])])->assertOk();

        $account = StudentAccount::where('student_key', 'ST1')->first();
        $this->assertSame('st1@mail.test', $account->email);
        $this->assertNull($account->password_set_at);
        $this->assertNull(StudentAccount::where('student_key', 'ST2')->first());

        // E-mail changes follow; deleting the student removes the login.
        $this->saveStudents($this->user('USR-001'), [$this->student('ST1', ['profile' => ['email' => 'New@Mail.test']])])->assertOk();
        $this->assertSame('new@mail.test', StudentAccount::where('student_key', 'ST1')->value('email'));
        $this->saveStudents($this->user('USR-001'), [], ['ST1'])->assertOk();
        $this->assertNull(StudentAccount::where('student_key', 'ST1')->first());
    }

    public function test_the_same_student_cannot_be_added_twice(): void
    {
        $boss = $this->user('USR-001');
        $this->saveStudents($boss, [$this->student('ST1', ['phone' => '01711-000111', 'reg' => 'R-1', 'roll' => '101'])])->assertOk();

        $cases = [
            'email' => ['profile' => ['email' => 'ST1@mail.test']],
            'phone' => ['phone' => '+880 1711000111'],
            'reg' => ['reg' => 'r-1'],
            'roll' => ['roll' => '101'],
            'namedob' => ['name' => ' student   st1 ', 'profile' => ['dob' => $this->student('ST1')['profile']['dob']]],
        ];
        foreach ($cases as $field => $extra) {
            $dup = $this->student('ST9', $extra);
            if ($field === 'namedob') {
                $dup['profile']['email'] = 'other@mail.test';
            }
            $this->saveStudents($boss, [$dup])->assertStatus(409)->assertJson(['conflict' => 'duplicate_student', 'keys' => [$field]]);
        }
        $this->assertSame(1, DB::table('students')->count());
        $this->assertSame(1, StudentAccount::count());
    }

    public function test_records_saved_before_the_rule_can_still_be_edited(): void
    {
        // Two old rows with the same mobile, written before the duplicate rule existed.
        $old = fn ($id) => ['record_key' => $id, 'position' => 0, 'data' => json_encode($this->student($id, ['phone' => '01711000111'])),
            'revision' => 1, 'phone_ref' => '1711000111', 'created_at' => now(), 'updated_at' => now()];
        DB::table('students')->insert([$old('ST1'), $old('ST2')]);

        $this->saveStudents($this->user('USR-001'), [$this->student('ST2', ['phone' => '01711000111', 'semester' => 4])])->assertOk();
        $this->assertSame(4, $this->stored('ST2')['semester']);
    }

    public function test_photos_are_stored_as_files_and_only_shown_to_staff_or_their_student(): void
    {
        $s = $this->student('ST1', ['uploads' => ['studentPhoto' => 'data:image/jpeg;base64,'.self::JPEG, 'fatherPhoto' => 'data:text/html;base64,PHNjcmlwdD4=']]);
        $this->saveStudents($this->user('USR-001'), [$s, $this->student('ST2')])->assertOk();

        $uploads = $this->stored('ST1')['uploads'];
        $this->assertArrayNotHasKey('fatherPhoto', $uploads);          // not a picture: dropped
        $url = $uploads['studentPhoto'];
        $this->assertMatchesRegularExpression('#^/media/student-files/ST1/[a-f0-9]{64}$#', $url);
        $this->assertSame(1, DB::table('student_files')->count());

        $this->app['auth']->forgetGuards();
        $this->get($url)->assertNotFound();                              // guest
        $this->actingAs($this->user('USR-005'))->get($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg');

        $this->giveStudentPassword('ST2');
        $this->app['auth']->forgetGuards();
        $this->actingAs(StudentAccount::where('student_key', 'ST2')->first(), 'student');
        $this->get($url)->assertNotFound();                              // another student
        $this->giveStudentPassword('ST1');
        $this->actingAs(StudentAccount::where('student_key', 'ST1')->first(), 'student');
        $this->get($url)->assertOk();

        // Re-saving the link keeps the file; a forged link to another student's file is dropped.
        $again = $this->student('ST1', ['uploads' => ['studentPhoto' => $url]]);
        $forged = $this->student('ST2', ['uploads' => ['studentPhoto' => str_replace('/ST1/', '/ST2/', $url)]]);
        $this->saveStudents($this->user('USR-001'), [$again, $forged])->assertOk();
        $this->assertSame($url, $this->stored('ST1')['uploads']['studentPhoto']);
        $this->assertArrayNotHasKey('studentPhoto', $this->stored('ST2')['uploads']);
    }

    public function test_student_signs_in_only_after_a_password_is_set_and_sees_only_their_data(): void
    {
        $this->saveStudents($this->user('USR-001'), [$this->student('ST1'), $this->student('ST2')])->assertOk();
        app(CrmStore::class)->apply([
            ['key' => 'invoices', 'kind' => 'list', 'upsert' => [
                ['I1', 0, json_encode(['id' => 'I1', 'invoiceNo' => 'INV003001', 'studentId' => 'ST1', 'type' => 'Monthly Tuition', 'period' => '2026-12', 'amount' => 1800, 'dueDate' => '2026-12-10'])],
                ['I2', 1, json_encode(['id' => 'I2', 'invoiceNo' => 'INV003002', 'studentId' => 'ST2', 'type' => 'Lab Fee', 'period' => '2026-12', 'amount' => 777, 'dueDate' => '2026-12-10'])],
            ], 'delete' => []],
            ['key' => 'payments', 'kind' => 'list', 'upsert' => [
                ['P1', 0, json_encode(['id' => 'P1', 'invoiceId' => 'I1', 'amount' => 500, 'date' => '2026-12-05', 'method' => 'Cash'])],
            ], 'delete' => []],
            ['key' => 'attendance', 'kind' => 'map', 'upsert' => [
                ['ST1|2026-12-01', 0, '"P"'], ['ST1|2026-12-03', 1, '"A"'], ['ST2|2026-12-01', 2, '"A"'],
            ], 'delete' => []],
        ]);

        $login = fn () => $this->post('/student-panel/login', ['email' => 'ST1@mail.test', 'password' => self::PASSWORD]);
        $login()->assertRedirect('/student-panel/login')->assertSessionHasErrors(['email' => 'failed']);
        $this->assertGuest('student');

        // Staff sets the password.
        $this->actingAs($this->user('USR-005'))->postJson('/api/student-accounts/ST1/password', ['password' => self::PASSWORD])->assertOk();
        $this->actingAs($this->user('USR-003'))->postJson('/api/student-accounts/ST1/password', ['password' => self::PASSWORD])->assertForbidden();
        auth()->guard('web')->logout();

        $login()->assertRedirect('/student-panel');
        $this->assertAuthenticated('student');
        $page = $this->get('/student-panel')->assertOk();
        $page->assertSee('INV003001')->assertDontSee('INV003002')->assertDontSee('Student ST2');
        $page->assertSee('Tk 1,300');           // due = 1800 − 500
        $page->assertSee('<span data-lang-en>50</span>%', false);   // 1 present of 2 class days

        // A student is not staff.
        $this->get('/')->assertRedirect('/login');
        $this->getJson('/api/student-accounts')->assertUnauthorized();
    }

    public function test_suspended_and_blocked_students_are_refused_and_signed_out(): void
    {
        $this->saveStudents($this->user('USR-001'), [$this->student('ST1')])->assertOk();
        $this->giveStudentPassword('ST1');
        $this->post('/student-panel/login', ['email' => 'st1@mail.test', 'password' => self::PASSWORD])->assertRedirect('/student-panel');

        // Teacher may set passwords but not block (Delete/Void column).
        $this->actingAs($this->user('USR-005'), 'web')->postJson('/api/student-accounts/ST1/status', ['status' => 'blocked'])->assertForbidden();
        $this->actingAs($this->user('USR-001'), 'web')->postJson('/api/student-accounts/ST1/status', ['status' => 'blocked'])->assertOk()->assertJson(['status' => 'blocked']);
        // Next request: accounts are read again from the database (as in a real request).
        $this->app['auth']->forgetGuards();
        $this->get('/student-panel')->assertRedirect('/student-panel/login');
        $this->post('/student-panel/login', ['email' => 'st1@mail.test', 'password' => self::PASSWORD])
            ->assertSessionHasErrors(['email' => 'blocked']);
        // Wrong password does not reveal the status.
        $this->post('/student-panel/login', ['email' => 'st1@mail.test', 'password' => 'wrong-password'])
            ->assertSessionHasErrors(['email' => 'failed']);

        $this->actingAs($this->user('USR-001'), 'web')->postJson('/api/student-accounts/ST1/status', ['status' => 'suspended'])->assertUnprocessable();
        $this->actingAs($this->user('USR-001'), 'web')->postJson('/api/student-accounts/ST1/status', ['status' => 'suspended', 'until' => now()->addDays(3)->toDateString()])->assertOk();
        $this->app['auth']->forgetGuards();
        $this->post('/student-panel/login', ['email' => 'st1@mail.test', 'password' => self::PASSWORD])->assertSessionHasErrors(['email' => 'suspended']);

        $this->travel(5)->days();
        $this->post('/student-panel/login', ['email' => 'st1@mail.test', 'password' => self::PASSWORD])->assertRedirect('/student-panel');
    }

    public function test_forgot_password_sends_a_link_only_to_real_accounts_and_reset_works(): void
    {
        Notification::fake();
        $this->saveStudents($this->user('USR-001'), [$this->student('ST1')])->assertOk();
        auth()->guard('web')->logout();

        $this->post('/student-panel/forgot-password', ['email' => 'nobody@mail.test'])->assertRedirect('/student-panel/forgot-password')->assertSessionHas('sent');
        $this->post('/student-panel/forgot-password', ['email' => 'ST1@mail.test'])->assertRedirect('/student-panel/forgot-password')->assertSessionHas('sent');

        $account = StudentAccount::where('student_key', 'ST1')->first();
        $token = null;
        Notification::assertSentTo($account, StudentResetPassword::class, function ($n) use (&$token, $account) {
            $token = (fn () => $this->token)->call($n);
            $this->assertStringContainsString('/student-panel/reset-password/', $n->toMail($account)->actionUrl);

            return true;
        });
        Notification::assertCount(1);

        $this->post('/student-panel/reset-password', ['token' => $token, 'email' => 'st1@mail.test', 'password' => 'new-pass-456', 'password_confirmation' => 'new-pass-456'])
            ->assertRedirect('/student-panel/login');
        $this->post('/student-panel/login', ['email' => 'st1@mail.test', 'password' => 'new-pass-456'])->assertRedirect('/student-panel');

        // The student changes it again from the panel.
        $this->post('/student-panel/password', ['current_password' => 'new-pass-456', 'password' => 'third-pass-789', 'password_confirmation' => 'third-pass-789'])
            ->assertRedirect('/student-panel#password');
        $this->assertTrue(password_verify('third-pass-789', $account->fresh()->password));
    }

    public function test_staff_can_be_suspended_or_blocked(): void
    {
        $users = fn (array $teacher) => ['key' => 'roleUsers', 'kind' => 'list', 'replace' => true, 'delete' => [], 'upsert' => [
            ['USR-001', 0, json_encode(['id' => 'USR-001', 'name' => 'Boss', 'email' => 'boss@cpi.test', 'role' => 'super', 'active' => true, 'staffId' => ''])],
            ['USR-005', 1, json_encode(['id' => 'USR-005', 'name' => 'Teach', 'email' => 'teach@cpi.test', 'role' => 'teacher', 'staffId' => ''] + $teacher)],
        ]];
        $login = fn () => $this->post('/login', ['email' => 'teach@cpi.test', 'password' => self::PASSWORD]);

        app(CrmStore::class)->apply([$users(['active' => true, 'status' => 'suspended', 'suspendedUntil' => now()->addDay()->toDateString()])]);
        $login()->assertSessionHasErrors(['email' => 'failed']);

        app(CrmStore::class)->apply([$users(['active' => true, 'status' => 'suspended', 'suspendedUntil' => now()->subDay()->toDateString()])]);
        $login()->assertRedirect('/');
        auth()->guard('web')->logout();

        app(CrmStore::class)->apply([$users(['active' => false, 'status' => 'blocked'])]);
        $login()->assertSessionHasErrors(['email' => 'failed']);
        $this->assertSame('blocked', $this->user('USR-005')->effectiveStatus());
    }

    public function test_the_only_super_admin_cannot_be_blocked(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        app(CrmStore::class)->apply([['key' => 'roleUsers', 'kind' => 'list', 'replace' => true, 'delete' => [], 'upsert' => [
            ['USR-001', 0, json_encode(['id' => 'USR-001', 'name' => 'Boss', 'email' => 'boss@cpi.test', 'role' => 'super', 'active' => true, 'status' => 'suspended', 'suspendedUntil' => now()->addDay()->toDateString(), 'staffId' => ''])],
        ]]]);
    }

    public function test_a_student_can_upload_their_own_profile_photo(): void
    {
        $this->saveStudents($this->user('USR-005'), [$this->student('ST1'), $this->student('ST2')])->assertOk();
        $this->giveStudentPassword('ST1');
        $this->app['auth']->forgetGuards();
        $this->actingAs(StudentAccount::where('student_key', 'ST1')->first(), 'student');
        $before = $this->rev('students', 'ST1');

        // Not a picture, and too small, are refused.
        $this->post('/student-panel/photo', ['photo' => UploadedFile::fake()->create('x.php', 10, 'text/plain')])
            ->assertSessionHasErrors('photo', null, 'photo');
        $this->post('/student-panel/photo', ['photo' => UploadedFile::fake()->image('tiny.png', 20, 20)])
            ->assertSessionHasErrors('photo', null, 'photo');
        $this->assertSame($before, $this->rev('students', 'ST1'));

        $this->post('/student-panel/photo', ['photo' => UploadedFile::fake()->image('me.png', 1200, 900)])
            ->assertRedirect(route('student.panel').'#profile')->assertSessionHas('photoChanged');

        $data = $this->stored('ST1');
        $url = $data['uploads']['studentPhoto'];
        $this->assertMatchesRegularExpression('#^/media/student-files/ST1/[a-f0-9]{64}$#', $url);
        $this->assertSame('USR-005', $data['createdBy']['id']);           // who added the student is kept
        $this->assertGreaterThan($before, $this->rev('students', 'ST1'));  // staff pages pick it up on sync
        $file = DB::table('student_files')->where('student_key', 'ST1')->first();
        $this->assertSame('image/jpeg', $file->mime);                      // re-encoded
        [$w, $h] = getimagesizefromstring(is_resource($file->content) ? stream_get_contents($file->content) : $file->content);
        $this->assertSame([600, 450], [$w, $h]);                           // resized
        $this->assertArrayNotHasKey('uploads', $this->stored('ST2'));      // nobody else touched

        // A second upload replaces the first file.
        $this->post('/student-panel/photo', ['photo' => UploadedFile::fake()->image('new.jpg', 300, 300)])->assertRedirect();
        $this->assertSame(1, DB::table('student_files')->where('student_key', 'ST1')->count());

        $this->app['auth']->forgetGuards();
        $this->post('/student-panel/photo', ['photo' => UploadedFile::fake()->image('me.png', 300, 300)])
            ->assertRedirect(route('student.login'));
    }

    public function test_signing_out_of_one_side_keeps_the_other_signed_in(): void
    {
        $this->saveStudents($this->user('USR-001'), [$this->student('ST1')])->assertOk();
        $this->giveStudentPassword('ST1');
        $staff = $this->user('USR-001');
        $this->actingAs($staff, 'web')->actingAs(StudentAccount::where('student_key', 'ST1')->first(), 'student');
        $this->withSession(['_token' => 'kept-token']);

        $this->post('/student-panel/logout')->assertRedirect(route('student.login'));
        $this->assertGuest('student');
        $this->assertAuthenticatedAs($staff, 'web');
        $this->assertSame('kept-token', session()->token());     // the staff tab's saves keep working

        $this->post('/logout')->assertRedirect(route('login'));
        $this->assertGuest('web');
        $this->assertNotSame('kept-token', session()->token());  // nobody left: fully reset
    }

    public function test_an_expired_form_goes_back_to_sign_in_with_a_note_instead_of_419(): void
    {
        \Illuminate\Support\Facades\Route::middleware('web')->post('/student-panel/_expired_probe', fn () => throw new \Illuminate\Session\TokenMismatchException);
        \Illuminate\Support\Facades\Route::middleware('web')->post('/_expired_probe', fn () => throw new \Illuminate\Session\TokenMismatchException);

        $this->post('/student-panel/_expired_probe', ['email' => 'a@b.test', 'password' => 'secret'])
            ->assertRedirect(route('student.login'))->assertSessionHas('expired')
            ->assertSessionHasInput('email', 'a@b.test')->assertSessionMissing('_old_input.password');
        $this->get(route('student.login'))->assertSee('সেশন নতুন করা হয়েছে', false);

        $this->post('/_expired_probe')->assertRedirect(route('login'))->assertSessionHas('expired');
        $this->postJson('/_expired_probe')->assertStatus(419);
    }
}
