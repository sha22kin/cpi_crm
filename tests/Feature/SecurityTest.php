<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\CrmStore;
use App\Support\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** What each role receives and may change, two-step sign-in, sessions, the activity log and headers. */
class SecurityTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'secret-pass-123';

    protected function setUp(): void
    {
        parent::setUp();
        $all = ['view' => true, 'create' => true, 'edit' => true, 'delete' => false, 'export' => false];
        $view = ['view' => true, 'create' => false, 'edit' => false, 'delete' => false, 'export' => false];
        $list = fn (string $key, array $records) => ['key' => $key, 'kind' => 'list', 'replace' => true, 'delete' => [],
            'upsert' => array_map(fn ($r, $i) => [$r['id'], $i, json_encode($r)], $records, array_keys($records))];
        app(CrmStore::class)->apply([
            ['key' => 'version', 'kind' => 'value', 'value' => '15'],
            ['key' => 'roleMatrix', 'kind' => 'value', 'value' => json_encode([
                'teacher' => ['attendance' => $all, 'academics' => $all],
                'accounts' => ['fees' => $all, 'students' => $view],
            ])],
            ['key' => 'userOverrides', 'kind' => 'value', 'value' => '{}'],
            $list('roleUsers', [
                ['id' => 'U1', 'name' => 'Boss', 'email' => 'boss@cpi.test', 'role' => 'super', 'active' => true],
                ['id' => 'U2', 'name' => 'Teach', 'email' => 'teach@cpi.test', 'role' => 'teacher', 'active' => true],
                ['id' => 'U3', 'name' => 'Money', 'email' => 'money@cpi.test', 'role' => 'accounts', 'active' => true],
            ]),
            $list('students', [['id' => 'S1', 'stId' => 'ST1', 'name' => 'Rahim', 'phone' => '01711000111', 'guardian' => 'Father X', 'semester' => 1,
                'status' => 'Active', 'discounts' => ['1' => 500], 'profile' => ['nid' => 'NID-998877', 'email' => 's1@mail.test']]]),
            $list('invoices', [['id' => 'I1', 'invoiceNo' => 'INV1', 'studentId' => 'S1', 'baseAmount' => 777111, 'discountAmount' => 0, 'fineAmount' => 0]]),
            $list('staff', [['id' => 'E1', 'name' => 'Karim', 'salary' => 654321]]),
        ]);
        foreach (User::all() as $u) {
            $u->forceFill(['password' => self::PASSWORD, 'password_set_at' => now()])->save();
        }
    }

    private function user(string $id): User
    {
        return User::where('cpi_user_id', $id)->firstOrFail();
    }

    private function record(string $table, string $rk): array
    {
        return json_decode(\App\Support\Sealed::open(DB::table($table)->where('record_key', $rk)->value('data')), true);
    }

    private function save(string $as, string $key, string $table, string $rk, array $record)
    {
        return $this->actingAs($this->user($as))->postJson('/api/sync', ['ops' => [['key' => $key, 'kind' => 'list', 'delete' => [], 'upsert' => [
            [$rk, 0, json_encode($record), (int) DB::table($table)->where('record_key', $rk)->value('revision')],
        ]]]])->assertOk();
    }

    public function test_each_role_only_receives_the_data_it_may_view(): void
    {
        $this->actingAs($this->user('U1'))->get('/')->assertOk()->assertSee('NID-998877')->assertSee('777111')->assertSee('654321');

        $page = $this->actingAs($this->user('U2'))->get('/')->assertOk()->assertSee('Rahim');
        foreach (['NID-998877', '01711000111', 'Father X', '777111', '654321', 'boss@cpi.test', 's1@mail.test'] as $hidden) {
            $page->assertDontSee($hidden);
        }
        $this->actingAs($this->user('U3'))->get('/')->assertOk()->assertSee('777111')->assertSee('01711000111')->assertDontSee('NID-998877')->assertDontSee('654321');
    }

    public function test_live_updates_follow_the_same_limits_and_reload_when_permissions_change(): void
    {
        $body = $this->actingAs($this->user('U2'))->getJson('/api/changes?since=0')->assertOk()->getContent();
        $this->assertStringNotContainsString('777111', $body);
        $this->assertStringNotContainsString('NID-998877', $body);
        $first = json_decode($body, true);
        $this->assertNotEmpty($first['scope']);
        $url = '/api/changes?since='.$first['revision'].'&scope='.$first['scope'];
        $this->getJson($url)->assertOk()->assertJsonPath('full', false);

        DB::table('app_settings')->where('setting_key', 'roleMatrix')->update(['value' => json_encode(['teacher' => ['fees' => ['view' => true]]])]);
        $next = $this->actingAs($this->user('U2'))->getJson($url)->assertOk();
        $this->assertTrue((bool) $next->json('full'));
        $this->assertNotSame($first['scope'], $next->json('scope'));
    }

    public function test_changes_are_checked_field_by_field(): void
    {
        $shown = ['id' => 'S1', 'stId' => 'ST1', 'name' => 'Rahim', 'semester' => 1, 'status' => 'Active'];

        // A teacher promotes: allowed, and details they never saw stay.
        $this->save('U2', 'students', 'students', 'S1', ['semester' => 2, 'results' => ['1' => '3.50']] + $shown)->assertJson(['rejected' => []]);
        $saved = $this->record('students', 'S1');
        $this->assertSame([2, '01711000111', 'NID-998877', ['1' => 500]], [$saved['semester'], $saved['phone'], $saved['profile']['nid'], $saved['discounts']]);

        // The name, a discount and an invoice are not theirs to change.
        $now = ['semester' => 2, 'results' => ['1' => '3.50']] + $shown;
        $this->save('U2', 'students', 'students', 'S1', ['name' => 'Changed'] + $now)->assertJson(['rejected' => ['students']]);
        $this->save('U2', 'students', 'students', 'S1', ['discounts' => ['1' => 9000], 'phone' => '999'] + $now);   // hidden fields: ignored
        $this->save('U2', 'invoices', 'invoices', 'I1', ['id' => 'I1', 'invoiceNo' => 'INV1', 'studentId' => 'S1', 'baseAmount' => 1])->assertJson(['rejected' => ['invoices']]);
        $saved = $this->record('students', 'S1');
        $this->assertSame(['Rahim', ['1' => 500], '01711000111'], [$saved['name'], $saved['discounts'], $saved['phone']]);
        $this->assertSame(777111, $this->record('invoices', 'I1')['baseAmount']);
    }

    public function test_who_adds_a_record_can_go_on_with_it_before_the_page_reloads(): void
    {
        DB::table('app_settings')->where('setting_key', 'roleMatrix')->update(['value' => json_encode(['teacher' => [
            'studentAccounts' => ['view' => true, 'create' => true], 'academics' => ['view' => true, 'edit' => true]]])]);
        $new = ['id' => 'S2', 'stId' => 'ST2', 'name' => 'Karima', 'phone' => '01811', 'guardian' => 'F', 'semester' => 1, 'status' => 'Active',
            'profile' => ['email' => 's2@mail.test', 'nid' => 'N2']];
        $this->save('U2', 'students', 'students', 'S2', $new)->assertJson(['rejected' => []]);
        $this->save('U2', 'students', 'students', 'S2', ['results' => ['1' => '3.00']] + $new)->assertJson(['rejected' => []]);
        $this->save('U2', 'students', 'students', 'S2', ['profile' => ['email' => 's2@mail.test', 'nid' => 'changed']] + $new)->assertJson(['rejected' => ['students']]);
        $this->assertSame('N2', $this->record('students', 'S2')['profile']['nid']);
    }

    public function test_deleting_needs_the_delete_permission(): void
    {
        $delete = fn (string $as) => $this->actingAs($this->user($as))->postJson('/api/sync', ['ops' => [['key' => 'invoices', 'kind' => 'list', 'upsert' => [],
            'delete' => [['I1', (int) DB::table('invoices')->value('revision')]]]]]);
        $delete('U3')->assertJson(['rejected' => ['invoices']]);
        $this->assertSame(1, DB::table('invoices')->count());
        $delete('U1')->assertOk()->assertJson(['rejected' => []]);
        $this->assertSame(0, DB::table('invoices')->count());
    }

    public function test_every_change_is_logged_and_only_super_admins_read_it(): void
    {
        $this->save('U3', 'invoices', 'invoices', 'I1', ['fineAmount' => 50] + $this->record('invoices', 'I1'));
        $row = DB::table('activity_log')->where('data_key', 'invoices')->where('action', 'edit')->latest('id')->first();
        $this->assertSame(['U3', 'Money', 'accounts', 'I1'], [$row->user_id, $row->user_name, $row->role, $row->record_key]);
        $this->assertSame(['fineAmount' => ['0', '50']], json_decode($row->changes, true));

        $this->actingAs($this->user('U3'))->get('/activity')->assertForbidden();
        $this->actingAs($this->user('U1'))->get('/activity?user=U3&data=invoices&q=INV1')->assertOk()->assertSee('INV1');
    }

    public function test_a_password_change_signs_out_other_devices(): void
    {
        $user = $this->user('U2');
        $user->setRememberToken('old-token');
        $user->save();
        $this->actingAs($user)->get('/')->assertOk();

        $other = User::find($user->id);
        $other->forceFill(['password' => 'another-pass-9'])->save();
        $this->assertNotSame('old-token', $other->fresh()->getRememberToken());

        // This browser still holds the session from before the change.
        auth('web')->setUser($other->fresh());
        $this->get('/')->assertRedirect('/login');
    }

    public function test_weak_passwords_are_refused(): void
    {
        $this->actingAs($this->user('U1'));
        foreach (['short1', 'onlyletters', '1234567890', 'password123', 'Admin@2026'] as $weak) {
            $this->postJson('/api/users/U2/password', ['password' => $weak])->assertStatus(422);
        }
        $this->postJson('/api/users/U2/password', ['password' => 'mango-tree-42'])->assertOk();
    }

    public function test_two_step_sign_in(): void
    {
        $user = $this->user('U1');
        $this->actingAs($user)->post('/security/start', ['current_password' => 'wrong'])->assertRedirect('/security')->assertSessionHasErrors('current_password');
        $this->post('/security/start', ['current_password' => self::PASSWORD])->assertRedirect('/security');
        $this->get('/security')->assertOk()->assertSee('data:image/svg+xml;base64', false);
        $secret = session('2fa.new');
        $this->post('/security/confirm', ['code' => '12'])->assertSessionHasErrors('code');
        $this->assertNull($user->fresh()->two_factor_confirmed_at);
        $codes = $this->post('/security/confirm', ['code' => $this->totp($secret)])->assertRedirect('/security')->getSession()->get('recovery');
        $this->assertNotEmpty($codes);
        $this->assertStringNotContainsString($secret, (string) DB::table('users')->where('id', $user->id)->value('two_factor_secret'));
        $this->post('/logout');

        // The password alone is not enough any more.
        $login = fn () => $this->post('/login', ['email' => 'boss@cpi.test', 'password' => self::PASSWORD]);
        $login()->assertRedirect('/login/code');
        $this->assertGuest('web');
        $this->get('/')->assertRedirect('/login');
        $this->get('/login/code')->assertOk();
        // A code that was already used does not work again.
        $this->post('/login/code', ['code' => $this->totp($secret)])->assertSessionHasErrors('code');
        $this->travel(60)->seconds();
        $this->post('/login/code', ['code' => $codes[0]])->assertRedirect('/');
        $this->assertAuthenticatedAs($user, 'web');
        $this->post('/logout');

        // Each recovery code works once.
        $login();
        $this->post('/login/code', ['code' => $codes[0]])->assertSessionHasErrors('code');
        $this->artisan('cpi:2fa-off', ['email' => 'boss@cpi.test'])->assertSuccessful();
        $this->assertNull($user->fresh()->two_factor_confirmed_at);
        $login()->assertRedirect('/');
    }

    /** RFC 6238 worked out here, not with the code under test. */
    private function totp(string $secret): string
    {
        $bits = '';
        foreach (str_split($secret) as $c) {
            $bits .= str_pad(decbin(strpos('ABCDEFGHIJKLMNOPQRSTUVWXYZ234567', $c)), 5, '0', STR_PAD_LEFT);
        }
        $key = implode('', array_map(fn ($b) => chr(bindec($b)), array_filter(str_split($bits, 8), fn ($b) => strlen($b) === 8)));
        $h = hash_hmac('sha1', pack('J', intdiv(time(), 30)), $key, true);
        $o = ord($h[19]) & 15;

        return str_pad((string) ((unpack('N', substr($h, $o, 4))[1] & 0x7fffffff) % 1000000), 6, '0', STR_PAD_LEFT);
    }

    public function test_pages_only_run_their_own_scripts(): void
    {
        $csp = $this->actingAs($this->user('U1'))->get('/')->assertOk()->headers->get('Content-Security-Policy');
        $this->assertMatchesRegularExpression("/script-src [^;]*'nonce-/", $csp);
        preg_match('/script-src ([^;]*)/', $csp, $m);
        $this->assertStringNotContainsString('unsafe-inline', $m[1]);
    }
}
