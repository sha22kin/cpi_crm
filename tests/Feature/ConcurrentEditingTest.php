<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\CrmStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Two people working at once: nobody silently overwrites someone else,
 * numbers stay unique and an invoice cannot be paid twice.
 */
class ConcurrentEditingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(CrmStore::class)->apply([
            ['key' => 'version', 'kind' => 'value', 'value' => '15'],
            ['key' => 'roleUsers', 'kind' => 'list', 'replace' => true, 'delete' => [], 'upsert' => [
                ['USR-001', 0, json_encode(['id' => 'USR-001', 'name' => 'A', 'email' => 'a@cpi.test', 'role' => 'super', 'active' => true])],
                ['USR-002', 1, json_encode(['id' => 'USR-002', 'name' => 'B', 'email' => 'b@cpi.test', 'role' => 'super', 'active' => true])],
            ]],
            ['key' => 'students', 'kind' => 'list', 'replace' => true, 'delete' => [], 'upsert' => [
                ['S1', 0, json_encode(['id' => 'S1', 'stId' => 'ST100001', 'name' => 'Rahim', 'phone' => '1'])],
            ]],
            ['key' => 'invoices', 'kind' => 'list', 'replace' => true, 'delete' => [], 'upsert' => [
                ['I1', 0, json_encode(['id' => 'I1', 'invoiceNo' => 'INV003000', 'studentId' => 'S1', 'baseAmount' => 1000, 'discountAmount' => 100, 'fineAmount' => 50])],
            ]],
        ]);
        foreach (User::all() as $u) {
            $u->forceFill(['password' => 'pass-12345', 'password_set_at' => now()])->save();
        }
    }

    private function rev(string $table, string $rk): int
    {
        return (int) DB::table($table)->where('record_key', $rk)->value('revision');
    }

    private function as(string $id): static
    {
        return $this->actingAs(User::where('cpi_user_id', $id)->firstOrFail());
    }

    private function sync(array $ops)
    {
        return $this->postJson('/api/sync', ['ops' => $ops]);
    }

    private function editStudent(array $data, int $base): array
    {
        return ['key' => 'students', 'kind' => 'list', 'delete' => [], 'upsert' => [['S1', 0, json_encode(['id' => 'S1', 'stId' => 'ST100001'] + $data), $base]]];
    }

    public function test_second_edit_from_stale_page_is_refused(): void
    {
        $base = $this->rev('students', 'S1');

        $this->as('USR-001')->sync([$this->editStudent(['name' => 'Rahim', 'phone' => '0171'], $base)])
            ->assertOk()->assertJsonPath('revs.students.S1', $base + 1);

        // B's page still has the old revision: their address edit must not wipe A's phone.
        $this->as('USR-002')->sync([$this->editStudent(['name' => 'Rahim', 'phone' => '1', 'address' => 'Dhaka'], $base)])
            ->assertStatus(409)->assertJson(['conflict' => 'changed', 'keys' => ['students']]);

        $saved = json_decode(\App\Support\Sealed::open(DB::table('students')->where('record_key', 'S1')->value('data')), true);
        $this->assertSame('0171', $saved['phone']);
    }

    public function test_refused_save_writes_nothing_at_all(): void
    {
        $base = $this->rev('students', 'S1');
        $this->as('USR-001')->sync([$this->editStudent(['name' => 'A edit'], $base)])->assertOk();

        $this->as('USR-002')->sync([
            ['key' => 'fees', 'kind' => 'value', 'value' => '{"Lab Fee":9}', 'base' => 0],
            $this->editStudent(['name' => 'B edit'], $base),
        ])->assertStatus(409);

        $this->assertNull(DB::table('app_settings')->where('setting_key', 'fees')->value('value'));
    }

    public function test_identical_change_is_not_a_conflict(): void
    {
        $base = $this->rev('students', 'S1');
        $same = $this->editStudent(['name' => 'Same'], $base);
        $this->as('USR-001')->sync([$same])->assertOk();
        $this->as('USR-002')->sync([$same])->assertOk();
    }

    public function test_editing_a_record_someone_deleted_is_refused(): void
    {
        $base = $this->rev('students', 'S1');
        $this->as('USR-001')->sync([['key' => 'students', 'kind' => 'list', 'upsert' => [], 'delete' => [['S1', $base]]]])->assertOk();
        $this->as('USR-002')->sync([$this->editStudent(['name' => 'X'], $base)])->assertStatus(409);
    }

    public function test_deleting_a_record_someone_just_edited_is_refused(): void
    {
        $base = $this->rev('students', 'S1');
        $this->as('USR-001')->sync([$this->editStudent(['name' => 'New'], $base)])->assertOk();
        $this->as('USR-002')->sync([['key' => 'students', 'kind' => 'list', 'upsert' => [], 'delete' => [['S1', $base]]]])
            ->assertStatus(409);
        $this->assertTrue(DB::table('students')->where('record_key', 'S1')->exists());
    }

    public function test_settings_from_stale_page_are_refused(): void
    {
        $this->as('USR-001')->sync([['key' => 'fees', 'kind' => 'value', 'value' => '{"Lab Fee":700}', 'base' => 0]])->assertOk();
        $this->as('USR-002')->sync([['key' => 'fees', 'kind' => 'value', 'value' => '{"Lab Fee":800}', 'base' => 0]])->assertStatus(409);
    }

    public function test_invoice_number_cannot_be_used_twice(): void
    {
        $this->as('USR-002')->sync([['key' => 'invoices', 'kind' => 'list', 'delete' => [], 'upsert' => [
            ['I2', 1, json_encode(['id' => 'I2', 'invoiceNo' => 'inv003000', 'studentId' => 'S1', 'baseAmount' => 500]), 0],
        ]]])->assertStatus(409)->assertJson(['conflict' => 'duplicate']);

        $this->assertSame(1, DB::table('invoices')->count());
    }

    public function test_student_st_id_cannot_be_used_twice(): void
    {
        $this->as('USR-002')->sync([['key' => 'students', 'kind' => 'list', 'delete' => [], 'upsert' => [
            ['S2', 1, json_encode(['id' => 'S2', 'stId' => 'ST100001', 'name' => 'Karim']), 0],
        ]]])->assertStatus(409)->assertJson(['conflict' => 'duplicate']);
    }

    public function test_numbers_may_move_between_records_in_one_save(): void
    {
        $this->as('USR-001')->sync([['key' => 'students', 'kind' => 'list', 'delete' => [], 'upsert' => [
            ['S2', 1, json_encode(['id' => 'S2', 'stId' => 'ST100002', 'name' => 'Karim']), 0],
        ]]])->assertOk();

        // Swap the two ST IDs in a single save.
        $this->sync([['key' => 'students', 'kind' => 'list', 'delete' => [], 'upsert' => [
            ['S1', 0, json_encode(['id' => 'S1', 'stId' => 'ST100002', 'name' => 'Rahim', 'phone' => '1']), $this->rev('students', 'S1')],
            ['S2', 1, json_encode(['id' => 'S2', 'stId' => 'ST100001', 'name' => 'Karim']), $this->rev('students', 'S2')],
        ]]])->assertOk();

        $this->assertSame('ST100002', DB::table('students')->where('record_key', 'S1')->value('unique_ref'));
        $this->assertSame('ST100001', DB::table('students')->where('record_key', 'S2')->value('unique_ref'));

        // Taking someone else's number without them giving it up is still refused.
        $this->sync([['key' => 'students', 'kind' => 'list', 'delete' => [], 'upsert' => [
            ['S1', 0, json_encode(['id' => 'S1', 'stId' => 'ST100001', 'name' => 'Rahim']), $this->rev('students', 'S1')],
        ]]])->assertStatus(409)->assertJson(['conflict' => 'duplicate']);
    }

    public function test_invoice_cannot_be_collected_twice(): void
    {
        // Bill total = 1000 - 100 + 50 = 950.
        $pay = fn ($id, $amount) => ['key' => 'payments', 'kind' => 'list', 'delete' => [], 'upsert' => [
            [$id, 0, json_encode(['id' => $id, 'invoiceId' => 'I1', 'amount' => $amount]), 0],
        ]];
        $this->as('USR-001')->sync([$pay('P1', 950)])->assertOk();
        $this->as('USR-002')->sync([$pay('P2', 950)])->assertStatus(409)->assertJson(['conflict' => 'overpaid']);
        $this->assertSame(1, DB::table('payments')->count());
    }

    public function test_partial_payments_up_to_the_total_are_fine(): void
    {
        $pay = fn ($id, $amount) => ['key' => 'payments', 'kind' => 'list', 'delete' => [], 'upsert' => [
            [$id, 0, json_encode(['id' => $id, 'invoiceId' => 'I1', 'amount' => $amount]), 0],
        ]];
        $this->as('USR-001')->sync([$pay('P1', 500)])->assertOk();
        $this->as('USR-002')->sync([$pay('P2', 450)])->assertOk();
        $this->as('USR-002')->sync([$pay('P3', 1)])->assertStatus(409);
    }

    public function test_open_pages_receive_changes_and_deletions(): void
    {
        $this->as('USR-001');
        $since = app(CrmStore::class)->currentRevision();
        $base = $this->rev('students', 'S1');

        $this->sync([
            $this->editStudent(['name' => 'Updated'], $base),
            ['key' => 'invoices', 'kind' => 'list', 'upsert' => [], 'delete' => [['I1', $this->rev('invoices', 'I1')]]],
            ['key' => 'attendance', 'kind' => 'map', 'delete' => [], 'upsert' => [['S1|2026-12-01', 0, '"P"', 0]]],
        ])->assertOk();

        $res = $this->as('USR-002')->getJson('/api/changes?scope=super&since='.$since)->assertOk();
        $res->assertJsonPath('full', false)
            ->assertJsonPath('collections.students.upsert.0.0', 'S1')
            ->assertJsonPath('collections.students.upsert.0.2.name', 'Updated')
            ->assertJsonPath('collections.invoices.delete', ['I1'])
            ->assertJsonPath('collections.attendance.upsert.0.2', 'P');
        $this->assertArrayNotHasKey('roleUsers', $res->json('collections'));

        $this->getJson('/api/changes?scope=super&since='.$res->json('revision'))->assertOk()->assertJsonPath('collections', []);
        $this->getJson('/api/changes?scope=super&since=0')->assertOk()->assertJsonPath('full', true);
    }

    public function test_changes_need_login(): void
    {
        $this->getJson('/api/changes?since=0')->assertUnauthorized();
    }
}
