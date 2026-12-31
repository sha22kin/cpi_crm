<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * What one staff user may see and change, record by record (config/crm_access.php).
 *
 * Reading: data the user has no View permission for never leaves the server.
 * Writing: every changed field is compared with what the user was shown; a field
 * they may not change makes the save of that data set fail, and fields that were
 * hidden from them always keep the stored value.
 *
 * Super Admins are not limited.
 */
class CrmAccess
{
    private const JSON = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_LINE_TERMINATORS | JSON_THROW_ON_ERROR;

    /** @var array<string, bool> */
    private array $memo = [];

    private ?array $linkedExpenses = null;

    public function __construct(private readonly CrmPermissions $permissions)
    {
    }

    public function isSuper(): bool
    {
        return $this->permissions->isSuper();
    }

    /** @param string[] $list "module.op" */
    public function any(array $list): bool
    {
        foreach ($list as $item) {
            [$module, $op] = explode('.', $item) + [1 => 'view'];
            if ($this->memo["$module.$op"] ??= $this->permissions->can($module, $op)) {
                return true;
            }
        }

        return false;
    }

    /** Changes whenever this user's effective permissions do: the page then reloads its data. */
    public function scope(): string
    {
        if ($this->isSuper()) {
            return 'super';
        }
        $modules = [];
        foreach (config('crm_access.collections') as $rules) {
            array_push($modules, ...$rules['read'], ...($rules['linked'] ?? []));
        }
        $out = [];
        foreach (array_unique($modules) as $m) {
            foreach (CrmPermissions::OPS as $op) {
                $out[] = (int) $this->any(["$m.$op"]);
            }
        }

        return substr(hash('sha256', implode('', $out)), 0, 16);
    }

    // ------------------------------------------------------------------ reading

    /** 'all', 'linked' (only rows made through the user's own module) or 'none'. */
    public function visibility(string $key): string
    {
        if ($this->isSuper() || $key === 'roleUsers') {
            return 'all';
        }
        $rules = (config('crm_access.collections')[$key] ?? null);
        if (! $rules) {
            return 'none';
        }
        if ($this->any($rules['read'])) {
            return 'all';
        }

        return $this->any($rules['linked'] ?? []) ? 'linked' : 'none';
    }

    /** The record as this user may see it, or null when it is hidden. */
    public function visibleJson(string $key, string $rk, string $json): ?string
    {
        if ($this->isSuper()) {
            return $json;
        }
        $visibility = $this->visibility($key);
        if ($visibility === 'none') {
            return null;
        }
        if ($visibility === 'all' && ! $this->redacts($key)) {
            return $json;
        }
        $record = json_decode($json);
        if (! $record instanceof stdClass) {
            return $visibility === 'all' ? $json : null;
        }
        if ($visibility === 'linked' && ! $this->isLinked($key, $rk, $record)) {
            return null;
        }

        return $this->redacts($key) ? json_encode($this->redact($key, $record), self::JSON) : $json;
    }

    /** Settings: users get only their own row of the permission tables. */
    public function visibleSetting(string $key, string $json): string
    {
        if ($this->isSuper() || ! in_array($key, ['roleMatrix', 'userOverrides'], true)) {
            return $json;
        }
        $user = $this->permissions->user();
        $own = $key === 'roleMatrix' ? (string) $user->role : (string) $user->cpi_user_id;
        $all = json_decode($json);
        $out = new stdClass;
        if ($all instanceof stdClass && isset($all->{$own})) {
            $out->{$own} = $all->{$own};
        }

        return json_encode($out, self::JSON);
    }

    private function redacts(string $key): bool
    {
        return match ($key) {
            'roleUsers' => true,
            'students' => ! $this->studentFull() || ! $this->studentPart('money'),
            'staff' => ! $this->any(['staff.view']),
            default => false,
        };
    }

    /** May this user open a student's documents and family photos? */
    public function studentFull(): bool
    {
        return $this->isSuper()
            || $this->any(config('crm_access.student_details.full'))
            // The full profile screen (see viewStudent in app.js).
            || ($this->any(['students.view']) && $this->any(['fees.view']) && $this->any(['academics.view']) && $this->any(['attendance.view']));
    }

    private function studentPart(string $part): bool
    {
        return $this->isSuper() || $this->any(config("crm_access.student_details.$part"));
    }

    private function redact(string $key, stdClass $r): stdClass
    {
        $r = clone $r;
        if ($key === 'roleUsers') {
            if (($r->id ?? null) !== $this->permissions->user()->cpi_user_id) {
                $r = (object) ['id' => $r->id ?? '', 'name' => $r->name ?? '', 'email' => '', 'role' => $r->role ?? '',
                    'active' => ($r->active ?? true) !== false, 'staffId' => ''];
            }
        } elseif ($key === 'staff') {
            $r = (object) array_intersect_key((array) $r, array_flip(['id', 'name', 'designation', 'department', 'status', 'leaveQuota', 'photo']));
        } elseif ($key === 'students') {
            if (! $this->studentPart('money')) {
                unset($r->discounts, $r->customFees);
            }
            if (! $this->studentFull()) {
                unset($r->guardian);
                if (! $this->studentPart('phone')) {
                    unset($r->phone);
                }
                if (isset($r->profile)) {
                    $email = $r->profile->email ?? null;
                    unset($r->profile);
                    if ($email !== null && $this->studentPart('email')) {
                        $r->profile = (object) ['email' => $email];
                    }
                }
                if (isset($r->uploads)) {
                    $photo = $r->uploads->studentPhoto ?? null;
                    unset($r->uploads);
                    if ($photo !== null) {
                        $r->uploads = (object) ['studentPhoto' => $photo];
                    }
                }
            }
        }

        return $r;
    }

    private function isLinked(string $key, string $rk, stdClass $r): bool
    {
        if (! empty($r->marketingActivityId)) {
            return $this->any(['marketing.view']);
        }
        if ($key === 'institutionExpenses') {
            return ! empty($r->inventoryMoveId) && $this->any(['inventory.view']);
        }
        if ($key === 'institutionExpensePayments') {
            return isset($this->linkedExpenses()[(string) ($r->expenseId ?? '')]);
        }

        return false;
    }

    /** Expenses this user sees only because their own module created them. */
    private function linkedExpenses(): array
    {
        if ($this->linkedExpenses === null) {
            $this->linkedExpenses = [];
            foreach (DB::table(config('crm.collections.institutionExpenses.table'))->get(['record_key', 'data']) as $row) {
                $e = json_decode($row->data);
                if ($e instanceof stdClass && $this->isLinked('institutionExpenses', $row->record_key, $e)) {
                    $this->linkedExpenses[$row->record_key] = true;
                }
            }
        }

        return $this->linkedExpenses;
    }

    // ------------------------------------------------------------------ writing

    public function canWriteSetting(string $key, ?string $json): bool
    {
        if ($this->isSuper()) {
            return true;
        }
        if (in_array($key, config('crm.super_only_keys'), true) || isset(config('crm.collections')[$key])) {
            return false;
        }
        if (in_array($key, config('crm.open_keys'), true)) {
            // Written by the page itself; nothing else may be stored there.
            return $json !== null && preg_match('/^(true|false|\d{1,3})$/', $json) === 1;
        }

        return $json !== null && $this->any(config('crm_access.settings')[$key] ?? ['settings.edit']);
    }

    /**
     * Check one normalised collection op and replace its data with what may really be stored.
     * Returns null when the user may not make one of the changes.
     *
     * @param  array<string, object>  $current  record_key => row (data, revision)
     */
    public function filterWrite(array $op, array $current): ?array
    {
        if ($this->isSuper()) {
            return $op;
        }
        $key = $op['key'];
        $rules = (config('crm_access.collections')[$key] ?? null);
        if (! $rules || in_array($key, config('crm.super_only_keys'), true) || $op['replace']) {
            return null;
        }

        foreach ($op['upsert'] as $rk => $u) {
            $rk = (string) $rk;
            if (str_starts_with($rk, '#')) {
                return null;                         // records without an id cannot be checked
            }
            $row = $current[$rk] ?? null;
            if ($row === null) {
                if (! $this->mayCreate($key, $rules, json_decode($u['data']))) {
                    return null;
                }

                continue;
            }
            if ((int) $row->revision !== $u['base'] && $row->data !== $u['data']) {
                continue;                            // out of date: CrmStore refuses it as a conflict
            }
            $data = $this->mergeEdit($key, $rk, $rules, $row->data, $u['data']);
            if ($data === null) {
                return null;
            }
            $op['upsert'][$rk]['data'] = $data;
        }
        if ($op['delete'] && ! $this->any($rules['delete'])) {
            return null;
        }
        if ($op['order'] !== null && ! $this->any([...$rules['create'], ...$rules['edit'], ...$rules['delete']])) {
            $op['order'] = null;
        }

        return $op;
    }

    private function mayCreate(string $key, array $rules, mixed $new): bool
    {
        if (! $this->any($rules['create'])) {
            return false;
        }
        if ($new instanceof stdClass) {
            foreach ($rules['guard_on_create'] ?? [] as $field) {
                if (self::canonical($new->{$field} ?? null) !== null && ! $this->any($rules['fields'][$field] ?? $rules['edit'])) {
                    return false;
                }
            }
            if ($key === 'students' && ($new->status ?? '') === 'Disabled' && ! $this->any(['disabledStudents.edit'])) {
                return false;
            }
            if ($key === 'payments' && ! ((float) ($new->amount ?? 0) > 0)) {
                return false;
            }
        }

        return true;
    }

    /** The stored record with this user's permitted changes, or null when one is not permitted. */
    private function mergeEdit(string $key, string $rk, array $rules, string $storedJson, string $sentJson): ?string
    {
        if ($storedJson === $sentJson) {
            return $storedJson;
        }
        $shownJson = $this->visibleJson($key, $rk, $storedJson);
        if ($shownJson === null) {
            return null;
        }
        $stored = json_decode($storedJson);
        $sent = json_decode($sentJson);
        if (! $stored instanceof stdClass || ! $sent instanceof stdClass) {
            return $this->any($rules['edit']) ? $sentJson : null;      // plain values (attendance marks)
        }
        $shown = json_decode($shownJson);

        $changed = false;
        foreach (array_unique([...array_keys((array) $shown), ...array_keys((array) $sent)]) as $field) {
            $field = (string) $field;
            if ($field === 'createdBy') {
                continue;                            // set by the server only
            }
            $old = self::canonical($shown->{$field} ?? null);
            $new = self::canonical($sent->{$field} ?? null);
            // Same as shown, or same as stored: the page of whoever just added the record still has all of it.
            if ($old === $new || $new === self::canonical($stored->{$field} ?? null)) {
                continue;
            }
            if (! $this->mayChange($key, $rules, $field, $shown->{$field} ?? null, $sent->{$field} ?? null)) {
                if (self::canonical($stored->{$field} ?? null) === null && in_array($field, $rules['defaults'] ?? [], true)) {
                    continue;                        // filled in by the page, not by the user
                }
                if ($old === null && self::canonical($stored->{$field} ?? null) !== null) {
                    continue;                        // hidden from the user: keep the stored value
                }

                return null;
            }
            if (property_exists($sent, $field)) {
                $stored->{$field} = $sent->{$field};
            } else {
                unset($stored->{$field});
            }
            $changed = true;
        }

        return $changed ? json_encode($stored, self::JSON) : $storedJson;
    }

    private function mayChange(string $key, array $rules, string $field, mixed $old, mixed $new): bool
    {
        if ($field === 'id' || ! $this->any($rules['fields'][$field] ?? $rules['edit'])) {
            return false;
        }
        if ($key === 'students' && $field === 'status' && ($old === 'Disabled' || $new === 'Disabled')) {
            return $this->any(['disabledStudents.edit']);
        }
        if ($key === 'staffLoans' && $field === 'repayments') {
            return $this->repaymentsAllowed((array) $old, (array) $new);
        }

        return true;
    }

    /** Instalments may be added (create) or voided (delete), never rewritten or removed. */
    private function repaymentsAllowed(array $old, array $new): bool
    {
        $byId = [];
        foreach ($new as $r) {
            $byId[(string) ($r->id ?? '')] = $r;
        }
        foreach ($old as $r) {
            $id = (string) ($r->id ?? '');
            $now = $byId[$id] ?? null;
            if ($now === null) {
                return false;
            }
            unset($byId[$id]);
            if (self::canonical($r) === self::canonical($now)) {
                continue;
            }
            $a = clone $r;
            $b = clone $now;
            unset($a->voided, $a->voidedAt, $b->voided, $b->voidedAt);
            if (self::canonical($a) !== self::canonical($b) || ! $this->any(['empLoans.delete'])) {
                return false;
            }
        }

        return ! $byId || $this->any(['empLoans.create']);
    }

    /** Comparable form: key order and "empty" ({}, [], "", null, false, missing) do not matter. */
    private static function canonical(mixed $v): mixed
    {
        if ($v === null || $v === '' || $v === false) {
            return null;
        }
        if (is_array($v) || $v instanceof stdClass) {
            $out = [];
            foreach ((array) $v as $k => $item) {
                if (($item = self::canonical($item)) !== null) {
                    $out[(string) $k] = $item;
                }
            }
            ksort($out);

            return $out ? json_encode($out, self::JSON) : null;
        }

        return is_float($v) && floor($v) === $v && abs($v) < 1e15 ? (int) $v : $v;
    }
}
