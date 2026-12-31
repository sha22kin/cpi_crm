<?php

namespace Tests\Feature;

use App\Models\StudentAccount;
use App\Models\User;
use App\Notifications\SecurityAlert;
use App\Services\CrmStore;
use App\Services\FileCheck;
use App\Support\BackupCrypt;
use App\Support\Sealed;
use App\Support\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;
use ZipArchive;

/** Required two-step sign-in, alerts, encrypted numbers and backups, uploaded files, students' two-step sign-in. */
class SecurityPartTwoTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'secret-pass-123';

    private const STUDENT = ['id' => 'S1', 'stId' => 'ST1', 'name' => 'Rahim', 'phone' => '01711000111', 'semester' => 1, 'status' => 'Active', 'results' => [],
        'profile' => ['nid' => '1998877665544', 'email' => 's1@mail.test', 'fatherPhone' => '01811222333', 'religion' => 'Islam']];

    protected function setUp(): void
    {
        parent::setUp();
        app(CrmStore::class)->apply([
            ['key' => 'version', 'kind' => 'value', 'value' => '15'],
            ['key' => 'roleMatrix', 'kind' => 'value', 'value' => '{}'],
            ['key' => 'roleUsers', 'kind' => 'list', 'replace' => true, 'delete' => [], 'upsert' => [
                ['U1', 0, json_encode(['id' => 'U1', 'name' => 'Boss', 'email' => 'boss@cpi.test', 'role' => 'super', 'active' => true])],
                ['U2', 1, json_encode(['id' => 'U2', 'name' => 'Teach', 'email' => 'teach@cpi.test', 'role' => 'teacher', 'active' => true])],
            ]],
            ['key' => 'students', 'kind' => 'list', 'replace' => true, 'delete' => [], 'upsert' => [['S1', 0, json_encode(self::STUDENT)]]],
        ]);
        foreach ([...User::all(), ...StudentAccount::all()] as $a) {
            $a->forceFill(['password' => self::PASSWORD, 'password_set_at' => now()])->save();
        }
    }

    private function user(string $id): User
    {
        return User::where('cpi_user_id', $id)->firstOrFail();
    }

    private function save(array $student, string $rk = 'S1')
    {
        return $this->actingAs($this->user('U1'))->postJson('/api/sync', ['ops' => [['key' => 'students', 'kind' => 'list', 'delete' => [], 'upsert' => [
            [$rk, 0, json_encode($student), (int) DB::table('students')->where('record_key', $rk)->value('revision')],
        ]]]]);
    }

    public function test_super_admin_must_turn_on_two_step_sign_in(): void
    {
        config(['crm.require_two_factor' => true]);
        $this->actingAs($this->user('U1'))->get('/')->assertRedirect('/security');
        $this->getJson('/api/changes?since=0')->assertForbidden()->assertJsonStructure(['setup']);
        $this->get('/activity')->assertRedirect('/security');
        $this->get('/security')->assertOk();
        $this->user('U1')->enableTwoFactor(Totp::secret(), 1);
        $this->actingAs($this->user('U1'))->get('/')->assertOk();
        // Other roles may choose.
        $this->actingAs($this->user('U2'))->get('/')->assertOk();
    }

    public function test_two_step_sign_in_can_be_switched_off_for_everyone(): void
    {
        config(['crm.two_factor' => false, 'crm.require_two_factor' => true]);
        $this->user('U1')->enableTwoFactor(Totp::secret(), 1);
        StudentAccount::firstOrFail()->enableTwoFactor(Totp::secret(), 1);
        // Even accounts that had it on sign in with the password alone.
        $this->post('/login', ['email' => 'boss@cpi.test', 'password' => self::PASSWORD])->assertRedirect('/');
        $this->get('/')->assertOk()->assertSee('securityUrl: null', false);
        $this->get('/security')->assertNotFound();
        $this->get('/activity')->assertOk()->assertDontSee('/security');
        $this->post('/student-panel/login', ['email' => 's1@mail.test', 'password' => self::PASSWORD])->assertRedirect('/student-panel');
        $this->get('/student-panel')->assertOk()->assertDontSee('/student-panel/security');
        $this->get('/student-panel/security')->assertNotFound();
    }

    public function test_owner_is_told_about_a_new_device_and_repeated_wrong_passwords(): void
    {
        Notification::fake();
        $login = fn (string $pw, array $cookies = []) => $this->withCookies($cookies)->post('/login', ['email' => 'boss@cpi.test', 'password' => $pw]);

        $device = $login(self::PASSWORD)->assertRedirect('/')->getCookie('cpi_device')->getValue();
        Notification::assertNothingSent();                               // the very first device
        auth('web')->logout();
        $login(self::PASSWORD, ['cpi_device' => $device]);
        Notification::assertNothingSent();                               // the same one again
        auth('web')->logout();
        $login(self::PASSWORD, ['cpi_device' => str_repeat('x', 40)]);
        Notification::assertSentTo($this->user('U1'), SecurityAlert::class, fn ($n) => $n->kind === 'new_device' && $n->toMail($this->user('U1')) !== null);
        $this->assertSame(1, DB::table('activity_log')->where('action', 'new_device')->count());
        auth('web')->logout();

        for ($i = 0; $i < 20; $i++) {
            $this->travel(61)->seconds();                                // past the short limit; the 15-minute one keeps counting
            if ($i === 0 || $i % 4 === 0) {
                $this->travelBack();
            }
            $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.$i"])->post('/login', ['email' => 'boss@cpi.test', 'password' => 'wrong']);
        }
        Notification::assertSentTo($this->user('U1'), SecurityAlert::class, fn ($n) => $n->kind === 'locked');
    }

    public function test_phone_and_nid_are_encrypted_in_the_database_only(): void
    {
        $raw = fn () => (string) DB::table('students')->where('record_key', 'S1')->value('data');
        foreach (['01711000111', '1998877665544', '01811222333'] as $secret) {
            $this->assertStringNotContainsString($secret, $raw());
        }
        $this->assertStringContainsString('Rahim', $raw());
        $this->assertStringNotContainsString('1711000111', (string) DB::table('students')->value('phone_ref'));
        $this->assertStringContainsString('"results":[]', $raw());       // the rest stays as sent
        $this->actingAs($this->user('U1'))->get('/')->assertOk()->assertSee('01711000111')->assertSee('1998877665544')->assertDontSee('enc:v1:');
        $this->assertStringContainsString('01811222333', $this->getJson('/api/changes?since=0')->getContent());

        // Editing keeps them, the duplicate check still sees them, the log only shows the end.
        $this->save(['name' => 'Rahim U', 'phone' => '01799000999'] + self::STUDENT)->assertOk();
        $this->assertSame('01799000999', json_decode(Sealed::open($raw()), true)['phone']);
        $this->save(['id' => 'S2', 'stId' => 'ST2', 'name' => 'Other', 'phone' => '+8801799000999'], 'S2')->assertStatus(409)->assertJson(['conflict' => 'duplicate_student', 'keys' => ['phone']]);
        $log = DB::table('activity_log')->where('data_key', 'students')->where('action', 'edit')->latest('id')->value('changes');
        $this->assertSame(['•••111', '•••999'], json_decode($log, true)['phone']);

        $this->save(['name' => 'Rahim U', 'phone' => '01799000999', 'profile' => ['nid' => '111222333'] + self::STUDENT['profile']] + self::STUDENT)->assertOk();
        $log = json_decode(DB::table('activity_log')->where('data_key', 'students')->latest('id')->value('changes'), true)['profile'];
        $this->assertSame(['{"nid":"•••544"}', '{"nid":"•••333"}'], $log);
    }

    public function test_the_migration_encrypts_old_rows_and_can_be_undone(): void
    {
        $plain = json_encode(self::STUDENT);
        DB::table('students')->update(['data' => $plain, 'phone_ref' => '1711000111']);
        $m = require database_path('migrations/2026_12_31_000200_security_part_two.php');
        $rewrite = new \ReflectionMethod($m, 'rewrite');
        $rewrite->invoke($m, fn ($key, $json) => Sealed::seal($key, $json));
        $row = DB::table('students')->first();
        $this->assertStringNotContainsString('01711000111', $row->data);
        $this->assertSame(Sealed::blind('1711000111'), $row->phone_ref);
        $rewrite->invoke($m, fn ($key, $json) => Sealed::open($json));
        $this->assertSame($plain, DB::table('students')->value('data'));
    }

    public function test_unsafe_documents_are_refused(): void
    {
        $zip = function (array $files): string {
            $path = tempnam(sys_get_temp_dir(), 'zip');
            $z = new ZipArchive;
            $z->open($path, ZipArchive::OVERWRITE);
            foreach ($files as $name => $data) {
                $z->addFromString($name, $data);
            }
            $z->close();
            $bytes = file_get_contents($path);
            unlink($path);

            return $bytes;
        };
        $check = fn (string $name, string $bytes) => (new FileCheck)->problem($name, $bytes);
        $this->assertNull($check('a.pdf', "%PDF-1.4\n1 0 obj << /Type /Catalog >>"));
        $this->assertNull($check('a.zip', $zip(['ssc.jpg' => 'x'])));
        $this->assertNull($check('a.docx', $zip(['word/document.xml' => '<x/>'])));
        $this->assertSame('type', $check('a.pdf', "MZ\x90\x00 program"));
        $this->assertSame('type', $check('a.exe', "MZ\x90\x00"));
        $this->assertSame('type', $check('a.docx', $zip(['x.txt' => 'x'])));
        $this->assertSame('active', $check('a.pdf', "%PDF-1.4 << /OpenAction << /S /JavaScript /JS (app.alert(1)) >> >>"));
        $this->assertSame('active', $check('a.pdf', "%PDF-1.4 << /S /J#61vaScript >>"));
        $this->assertSame('active', $check('a.zip', $zip(['photo.jpg.exe' => 'x'])));
        $this->assertSame('active', $check('a.docx', $zip(['word/document.xml' => '<x/>', 'word/vbaProject.bin' => 'x'])));

        $with = fn (string $bytes) => ['uploads' => ['documentFile' => ['name' => 'a.pdf', 'size' => 1, 'type' => 'application/pdf', 'data' => 'data:application/pdf;base64,'.base64_encode($bytes)]]] + self::STUDENT;
        $this->save($with('MZ program'))->assertStatus(409)->assertJson(['conflict' => 'bad_file']);
        $this->assertSame(0, DB::table('student_files')->count());
        $this->save($with('%PDF-1.4 fine'))->assertOk();
        $this->assertSame(1, DB::table('student_files')->count());
    }

    public function test_encrypted_backup_opens_only_with_its_password(): void
    {
        $dir = sys_get_temp_dir().'/cpi-'.bin2hex(random_bytes(4));
        mkdir($dir);
        // Around the 1 MB block size, where mistakes would show.
        foreach ([0, 1048576, 1048577] as $size) {
            file_put_contents("$dir/a", $data = $size ? random_bytes($size) : '');
            BackupCrypt::encrypt("$dir/a", "$dir/b", 'right');
            BackupCrypt::decrypt("$dir/b", "$dir/c", 'right');
            $this->assertSame(md5($data), md5_file("$dir/c"), "size $size");
        }
        file_put_contents("$dir/x.sql.gz", gzencode('SELECT 1'));
        BackupCrypt::encrypt("$dir/x.sql.gz", "$dir/y.sql.gz.enc", 'right');
        $this->artisan('cpi:backup-open', ['file' => "$dir/y.sql.gz.enc", '--password' => 'wrong'])->assertFailed();
        $this->assertFileDoesNotExist("$dir/y.sql.gz");
        $this->artisan('cpi:backup-open', ['file' => "$dir/y.sql.gz.enc", '--password' => 'right'])->assertSuccessful();
        $this->assertSame('SELECT 1', gzdecode(file_get_contents("$dir/y.sql.gz")));
        array_map('unlink', glob("$dir/*"));
        rmdir($dir);
    }

    public function test_student_two_step_sign_in(): void
    {
        $account = StudentAccount::firstOrFail();
        $this->actingAs($account, 'student')->get('/student-panel/security')->assertOk();
        $this->post('/student-panel/security/start', ['current_password' => self::PASSWORD])->assertRedirect('/student-panel/security');
        $secret = session('2fa_student.new');
        $codes = $this->post('/student-panel/security/confirm', ['code' => Totp::code($secret, intdiv(time(), 30))])->getSession()->get('recovery');
        $this->assertCount(8, $codes);
        $this->get('/student-panel')->assertOk();
        $this->post('/student-panel/logout');

        $login = fn () => $this->post('/student-panel/login', ['email' => 's1@mail.test', 'password' => self::PASSWORD]);
        $login()->assertRedirect('/student-panel/login/code');
        $this->assertGuest('student');
        $this->get('/student-panel/login/code')->assertOk();
        $this->post('/student-panel/login/code', ['code' => '000000'])->assertSessionHasErrors('code');
        // It opens the student panel only, never the staff side.
        $this->post('/login/code', ['code' => $codes[0]])->assertRedirect('/login');
        $this->post('/student-panel/login/code', ['code' => $codes[0]])->assertRedirect('/student-panel');
        $this->assertAuthenticatedAs($account, 'student');
        $this->post('/student-panel/logout');

        // Lost phone: the office sets a new password, which turns it off.
        $this->actingAs($this->user('U1'), 'web')->postJson('/api/student-accounts/S1/password', ['password' => 'mango-tree-42'])->assertOk();
        $this->post('/student-panel/login', ['email' => 's1@mail.test', 'password' => 'mango-tree-42'])->assertRedirect('/student-panel');
    }

    public function test_every_page_has_an_overall_request_limit(): void
    {
        $this->get('/student-panel/login')->assertOk()->assertHeader('X-RateLimit-Limit', 600);
        $this->actingAs($this->user('U1'))->get('/')->assertOk()->assertHeader('X-RateLimit-Limit', 900);
    }
}
