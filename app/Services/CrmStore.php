<?php

namespace App\Services;

use App\Support\Sealed;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Reads and writes the CPI CRM state in MySQL, safely for several users at once.
 *
 * - Every record / setting row carries the global `revision` of the save that
 *   last changed it. A save names the revision it started from (`base`); if the
 *   row moved on in between, the whole save is refused (CrmConflict) and
 *   nothing is half-written.
 * - Open pages fetch what changed since their revision (changesJson), including
 *   deletions (crm_tombstones).
 * - Invoice numbers / ST IDs stay unique and an invoice cannot be paid twice.
 *
 * JSON is stored exactly as the browser sent it and re-assembled as raw
 * strings, so values such as an empty object `{}` never turn into `[]`. Only phone
 * and NID numbers are encrypted in it (App\Support\Sealed): opened on every read here.
 */
class CrmStore
{
    private const CHUNK = 200;

    /** @return array<string, array<string, mixed>> */
    public function collections(): array
    {
        return config('crm.collections');
    }

    private function settingsTable(): string
    {
        return config('crm.settings_table');
    }

    /** Whether the database has been filled at least once. */
    public function initialized(): bool
    {
        return DB::table($this->settingsTable())->exists();
    }

    public function currentRevision(): int
    {
        return (int) DB::table('crm_meta')->where('meta_key', 'revision')->value('value');
    }

    // ------------------------------------------------------------------ reading

    /**
     * Full state as a JSON string, or null when nothing has been saved yet
     * (the page then creates its starter data and saves it).
     */
    public function stateJson(?CrmAccess $access = null): ?string
    {
        if (! $this->initialized()) {
            return null;
        }

        $parts = [];
        foreach (DB::table($this->settingsTable())->orderBy('id')->get(['setting_key', 'value']) as $row) {
            $parts[] = $this->jsonKey($row->setting_key).':'.($access ? $access->visibleSetting($row->setting_key, $row->value) : $row->value);
        }
        foreach ($this->collections() as $key => $collection) {
            $rows = $this->visibleRows($key, $collection, $access, ['record_key', 'data']);
            if ($collection['type'] === 'list') {
                $parts[] = $this->jsonKey($key).':['.$rows->pluck('data')->implode(',').']';
            } else {
                $items = $rows->map(fn ($r) => $this->jsonKey($r->record_key).':'.$r->data)->implode(',');
                $parts[] = $this->jsonKey($key).':{'.$items.'}';
            }
        }

        return '{'.implode(',', $parts).'}';
    }

    /**
     * Revisions the page starts from: {"revision":R,"records":{key:{rk:rev}},"settings":{key:rev}}.
     * Rows still at revision 0 (saved before revisions existed) are left out.
     */
    public function revisionsJson(int $revision, ?CrmAccess $access = null): string
    {
        $records = [];
        foreach ($this->collections() as $key => $collection) {
            $visibility = $access?->visibility($key) ?? 'all';
            if ($visibility === 'none') {
                continue;
            }
            if ($visibility === 'linked') {
                $revs = $this->visibleRows($key, $collection, $access, ['record_key', 'data', 'revision'])->where('revision', '>', 0)->pluck('revision', 'record_key');
                if ($revs->isNotEmpty()) {
                    $records[$key] = $revs->map(fn ($r) => (int) $r)->all();
                }

                continue;
            }
            $revs = DB::table($collection['table'])->where('revision', '>', 0)->pluck('revision', 'record_key');
            if ($revs->isNotEmpty()) {
                $records[$key] = $revs->map(fn ($r) => (int) $r)->all();
            }
        }
        $settings = DB::table($this->settingsTable())->where('revision', '>', 0)->pluck('revision', 'setting_key')
            ->map(fn ($r) => (int) $r)->all();

        return json_encode([
            'revision' => $revision,
            'records' => (object) $records,
            'settings' => (object) $settings,
        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    /** Rows of a collection as the user may see them (hidden rows left out, hidden fields removed). */
    private function visibleRows(string $key, array $collection, ?CrmAccess $access, array $columns, int $since = 0): Collection
    {
        if ($access && $access->visibility($key) === 'none') {
            return collect();
        }
        $q = DB::table($collection['table'])->orderBy('position')->orderBy('id');
        if ($since > 0) {
            $q->where('revision', '>', $since);
        }
        $rows = $q->get($columns)->each(function ($r) {
            $r->data = Sealed::open($r->data);
        });
        if (! $access || $access->isSuper()) {
            return $rows;
        }

        return $rows->filter(function ($r) use ($key, $access) {
            $r->data = $access->visibleJson($key, (string) $r->record_key, $r->data);

            return $r->data !== null;
        })->values();
    }

    /**
     * Everything changed after revision $since, as raw JSON:
     * {"revision":R,"full":bool,"settings":{key:[value,rev]},"removedSettings":[key],
     *  "collections":{key:{"upsert":[[rk,pos,data,rev]],"delete":[rk]}}}
     * $since = 0 returns the complete data set ("full": true).
     */
    public function changesJson(int $since, ?CrmAccess $access = null): string
    {
        $revision = $this->currentRevision();
        // A page older than the pruned deletion markers cannot be patched: send everything.
        $prunedTo = (int) DB::table('crm_meta')->where('meta_key', 'tombstones_pruned_to')->value('value');
        $full = $since <= 0 || $since > $revision || $since < $prunedTo;

        $settings = [];
        $q = DB::table($this->settingsTable())->orderBy('id');
        if (! $full) {
            $q->where('revision', '>', $since);
        }
        foreach ($q->get(['setting_key', 'value', 'revision']) as $row) {
            $value = $access ? $access->visibleSetting($row->setting_key, $row->value) : $row->value;
            $settings[] = $this->jsonKey($row->setting_key).':['.$value.','.(int) $row->revision.']';
        }

        $tombs = $full ? collect() : DB::table('crm_tombstones')->where('revision', '>', $since)
            ->orderBy('id')->get(['data_key', 'record_key'])->groupBy('data_key');

        $removedSettings = [];
        $collections = [];
        foreach ($tombs as $key => $items) {
            if (! isset($this->collections()[$key])) {
                $removedSettings[] = $this->jsonKey((string) $key);
            }
        }
        foreach ($this->collections() as $key => $collection) {
            $up = $this->visibleRows($key, $collection, $access, ['record_key', 'position', 'data', 'revision'], $full ? 0 : $since)
                ->map(fn ($r) => '['.$this->jsonKey($r->record_key).','.(int) $r->position.','.$r->data.','.(int) $r->revision.']');
            $del = ($access?->visibility($key) === 'none' ? collect() : collect($tombs->get($key, [])))->map(fn ($t) => $this->jsonKey($t->record_key));
            if ($full || $up->isNotEmpty() || $del->isNotEmpty()) {
                $collections[] = $this->jsonKey($key).':{"upsert":['.$up->implode(',').'],"delete":['.$del->implode(',').']}';
            }
        }

        return '{"scope":'.$this->jsonKey($access?->scope() ?? '').',"revision":'.$revision.',"full":'.($full ? 'true' : 'false')
            .',"settings":{'.implode(',', $settings).'}'
            .',"removedSettings":['.implode(',', $removedSettings).']'
            .',"collections":{'.implode(',', $collections).'}}';
    }

    // ------------------------------------------------------------------ writing

    /**
     * Apply the change list sent by public/js/cpi-sync.js in one transaction.
     *
     * Ops the user has no permission for are skipped (their keys returned).
     * If anything else changed underneath the save, nothing is written and a
     * CrmConflict is thrown.
     *
     * @param  array<int, array<string, mixed>>  $ops
     * @return array{revision: int, rejected: string[], revs: object, settingRevs: object}
     */
    public function apply(array $ops, ?CrmPermissions $permissions = null): array
    {
        return DB::transaction(function () use ($ops, $permissions) {
            // Serialises saves: one revision number per save.
            $revision = 1 + (int) DB::table('crm_meta')->where('meta_key', 'revision')->lockForUpdate()->value('value');
            DB::table('crm_meta')->where('meta_key', 'revision')->update(['value' => $revision]);

            $access = $permissions === null || $permissions->isSuper() ? null : new CrmAccess($permissions);
            $rewritten = false;
            $rejected = [];
            $allowed = [];
            foreach ($ops as $op) {
                $key = (string) ($op['key'] ?? '');
                $op = $this->normalise($op);
                if ($access) {
                    $sent = $op;
                    $op = isset($op['collection'])
                        ? $access->filterWrite($op, $this->currentRows($op['collection']['table'], array_keys($op['upsert'])))
                        : ($access->canWriteSetting($key, $op['value'] ?? null) ? $op : null);
                    $rewritten = $rewritten || ($op !== null && $op !== $sent);
                }
                if ($op !== null) {
                    if ($op['key'] === 'students' && isset($op['collection'])) {
                        $op = $this->students()->prepare($op, $permissions?->user());
                    }
                    $allowed[] = $op;
                } else {
                    $rejected[] = $key;
                }
            }

            // 1. check everything first …
            $conflicts = [];
            foreach ($allowed as $op) {
                if ($this->conflicts($op)) {
                    $conflicts[] = $op['key'];
                }
            }
            if ($conflicts) {
                throw new CrmConflict('changed', array_values(array_unique($conflicts)));
            }
            $this->checkUnique($allowed);
            foreach ($allowed as $op) {
                if ($op['key'] === 'students' && isset($op['collection'])) {
                    $this->students()->checkDuplicates($op);
                }
            }
            $paidBefore = $this->paidTotals($this->touchedInvoices($allowed));

            // 2. … then write.
            $usersChanged = false;
            $actor = ActivityLog::actor($permissions?->user());
            foreach ($allowed as $op) {
                $this->write($op, $revision, $actor);
                $usersChanged = $usersChanged || in_array($op['key'], ['roleUsers', 'customRoles'], true);
            }

            $this->checkOverpayment($paidBefore);
            foreach ($allowed as $op) {
                if ($op['key'] === 'students' && isset($op['collection'])) {
                    $this->students()->syncAccounts($op);
                    $this->students()->pruneFiles($op);
                    $rewritten = $rewritten || ! empty($op['rewritten']);
                }
            }
            if ($usersChanged) {
                app(UserDirectory::class)->syncFromRoleUsers();
            }

            // Tell the page the revision each saved row now has, for its next save.
            $revs = [];
            $settingRevs = [];
            foreach ($allowed as $op) {
                if (! isset($op['collection'])) {
                    if ($op['kind'] === 'value') {
                        $settingRevs[$op['key']] = (int) DB::table($this->settingsTable())->where('setting_key', $op['key'])->value('revision');
                    }
                } elseif ($op['upsert']) {
                    $revs[$op['key']] = (object) array_map(
                        fn ($row) => (int) $row->revision,
                        $this->currentRows($op['collection']['table'], array_keys($op['upsert']))
                    );
                }
            }

            return [
                'revision' => $revision,
                'rejected' => array_values(array_unique($rejected)),
                'revs' => (object) $revs,
                'settingRevs' => (object) $settingRevs,
                // The server changed what was sent (e.g. who added a student): the page should fetch it.
                'rewritten' => $rewritten,
            ];
        });
    }

    /** Validate shape; returns the op with typed fields. */
    private function normalise(array $op): array
    {
        $key = (string) ($op['key'] ?? '');
        $kind = (string) ($op['kind'] ?? '');
        if ($key === '' || strlen($key) > 191) {
            throw new InvalidArgumentException('Invalid key.');
        }
        $collection = $this->collections()[$key] ?? null;
        $out = ['key' => $key, 'kind' => $kind, 'base' => max(0, (int) ($op['base'] ?? 0))];

        if ($kind === 'value') {
            $out['value'] = $this->validJson($op['value'] ?? null, $key);

            return $out;
        }
        if ($kind === 'remove') {
            return $out;
        }
        if (! $collection || $collection['type'] !== $kind) {
            throw new InvalidArgumentException("Unknown collection [$key] for kind [$kind].");
        }

        $out['collection'] = $collection;
        $out['replace'] = ! empty($op['replace']);
        $out['upsert'] = [];
        foreach ((array) ($op['upsert'] ?? []) as $item) {
            [$rk, $pos, $data, $base] = array_pad(array_values((array) $item), 4, 0);
            $rk = (string) $rk;
            if ($rk === '' || strlen($rk) > 191) {
                throw new InvalidArgumentException("Invalid record key in [$key].");
            }
            $out['upsert'][$rk] = ['pos' => max(0, (int) $pos), 'data' => $this->validJson($data, "$key/$rk"), 'base' => max(0, (int) $base)];
        }
        $out['delete'] = [];
        foreach ((array) ($op['delete'] ?? []) as $item) {
            [$rk, $base] = is_array($item) ? array_pad(array_values($item), 2, 0) : [$item, 0];
            $out['delete'][(string) $rk] = max(0, (int) $base);
        }
        $out['order'] = isset($op['order']) && is_array($op['order']) ? array_map('strval', $op['order']) : null;

        return $out;
    }

    /** Did someone else change what this op is based on? */
    private function conflicts(array $op): bool
    {
        if (! isset($op['collection'])) {
            $row = DB::table($this->settingsTable())->where('setting_key', $op['key'])->first(['value', 'revision']);
            if ($op['kind'] === 'remove') {
                return $row !== null && (int) $row->revision !== $op['base'];
            }
            if ($row === null) {
                return $op['base'] > 0;          // removed by someone else
            }

            return $row->value !== $op['value'] && (int) $row->revision !== $op['base'];
        }
        if ($op['replace']) {
            return false;                         // Super Admin restore / first save
        }

        $current = $this->currentRows($op['collection']['table'], [...array_keys($op['upsert']), ...array_keys($op['delete'])]);
        foreach ($op['upsert'] as $rk => $u) {
            if ($this->unversioned($rk)) {
                continue;
            }
            $cur = $current[$rk] ?? null;
            if ($cur === null) {
                if ($u['base'] > 0) {
                    return true;                  // deleted by someone else
                }
            } elseif ($cur->data !== $u['data'] && (int) $cur->revision !== $u['base']) {
                return true;                      // edited by someone else (or same new ID)
            }
        }
        foreach ($op['delete'] as $rk => $base) {
            $cur = $current[(string) $rk] ?? null;
            if ($cur !== null && ! $this->unversioned((string) $rk) && (int) $cur->revision !== $base) {
                return true;                      // edited after this page loaded it
            }
        }

        return false;
    }

    /** Lists without record ids (e.g. the permission log) are keyed "#index" and append-only. */
    private function unversioned(string $rk): bool
    {
        return str_starts_with($rk, '#');
    }

    /** @return array<string, object> record_key => {revision, data, position} */
    private function currentRows(string $table, array $keys): array
    {
        $out = [];
        foreach (array_chunk(array_values(array_unique(array_map('strval', $keys))), 500) as $chunk) {
            foreach (DB::table($table)->whereIn('record_key', $chunk)->get(['record_key', 'revision', 'data', 'position']) as $row) {
                $row->data = Sealed::open($row->data);
                $out[$row->record_key] = $row;
            }
        }

        return $out;
    }

    /** Invoice numbers / ST IDs must not collide with another record. */
    private function checkUnique(array $ops): void
    {
        foreach ($ops as $op) {
            $field = $op['collection']['unique'] ?? null;
            if (! $field || ! $op['upsert']) {
                continue;
            }
            $seen = [];
            foreach ($op['upsert'] as $rk => $u) {
                $ref = $this->uniqueRef($op['collection'], $u['data']);
                if ($ref === null) {
                    continue;
                }
                // Rows changed or deleted by this same save are judged by their new value ($seen), not the old one.
                $taken = isset($seen[$ref]) || (! $op['replace'] && DB::table($op['collection']['table'])
                    ->where('unique_ref', $ref)
                    ->whereNotIn('record_key', array_map('strval', [...array_keys($op['upsert']), ...array_keys($op['delete'])]))
                    ->exists());
                if ($taken) {
                    throw new CrmConflict('duplicate', [$op['key']]);
                }
                $seen[$ref] = true;
            }
        }
    }

    private function write(array $op, int $revision, array $actor): void
    {
        $now = now();
        $log = [];
        $key = $op['key'];

        if (! isset($op['collection'])) {
            if ($op['kind'] === 'remove') {
                $old = DB::table($this->settingsTable())->where('setting_key', $key)->value('value');
                if (DB::table($this->settingsTable())->where('setting_key', $key)->delete()) {
                    ActivityLog::insert([ActivityLog::row($key, '', $old, null, $actor)]);
                    $this->tombstone($key, [''], $revision);
                }

                return;
            }
            $exists = DB::table($this->settingsTable())->where('setting_key', $key)->first(['value']);
            ActivityLog::insert([ActivityLog::row($key, '', $exists?->value, $op['value'], $actor)]);
            if ($exists === null) {
                DB::table($this->settingsTable())->insert(['setting_key' => $key, 'value' => $op['value'], 'revision' => $revision, 'created_at' => $now, 'updated_at' => $now]);
            } elseif ($exists->value !== $op['value']) {
                DB::table($this->settingsTable())->where('setting_key', $key)->update(['value' => $op['value'], 'revision' => $revision, 'updated_at' => $now]);
            }

            return;
        }

        $table = $op['collection']['table'];
        if ($op['replace']) {
            // A restore or first save: one line instead of one per record.
            $log[] = $actor + ['action' => 'replace', 'data_key' => $key, 'record_key' => '', 'label' => count($op['upsert']).' records', 'changes' => null];
            $this->tombstone($key, DB::table($table)->pluck('record_key')->all(), $revision);
            DB::table($table)->delete();
        }

        $deleted = [];
        foreach (array_chunk(array_map('strval', array_keys($op['delete'])), 500) as $chunk) {
            $rows = DB::table($table)->whereIn('record_key', $chunk)->pluck('data', 'record_key');
            $existing = array_map('strval', $rows->keys()->all());
            foreach ($rows as $rk => $data) {
                $log[] = ActivityLog::row($key, (string) $rk, Sealed::open($data), null, $actor);
            }
            DB::table($table)->whereIn('record_key', $chunk)->delete();
            $deleted = array_merge($deleted, $existing);
        }
        $this->tombstone($key, $deleted, $revision);

        $current = $op['replace'] ? [] : $this->currentRows($table, array_keys($op['upsert']));
        if (! empty($op['collection']['unique']) && $current) {
            // Release the numbers of rows in this save first, so two rows may swap numbers.
            foreach (array_chunk(array_map('strval', array_keys($current)), 500) as $chunk) {
                DB::table($table)->whereIn('record_key', $chunk)->update(['unique_ref' => null]);
            }
        }
        $inserts = [];
        foreach ($op['upsert'] as $rk => $u) {
            $rk = (string) $rk;
            $cur = $current[$rk] ?? null;
            $refs = [
                'unique_ref' => $this->uniqueRef($op['collection'], $u['data']),
                'link_ref' => $this->linkRef($op['collection'], $u['data']),
            ] + $this->extraRefs($op['collection'], $u);
            if (! $op['replace']) {
                $log[] = ActivityLog::row($key, $rk, $cur?->data, $u['data'], $actor);
            }
            if ($cur === null) {
                $inserts[] = ['record_key' => $rk, 'position' => $u['pos'], 'data' => Sealed::seal($key, $u['data']), 'revision' => $revision, 'created_at' => $now, 'updated_at' => $now] + $refs;
            } elseif ($cur->data !== $u['data']) {
                DB::table($table)->where('record_key', $rk)->update(['position' => $u['pos'], 'data' => Sealed::seal($key, $u['data']), 'revision' => $revision, 'updated_at' => $now] + $refs);
            } else {
                // Same data: keep the revision, restore the number, move if needed.
                DB::table($table)->where('record_key', $rk)->update(['position' => $u['pos']] + $refs);
            }
        }
        foreach (array_chunk($inserts, self::CHUNK) as $chunk) {
            DB::table($table)->insert($chunk);
        }
        ActivityLog::insert($log);

        if ($op['order'] !== null) {
            $this->reorder($table, $op['order']);
        }
    }

    /** @param string[] $recordKeys */
    private function tombstone(string $key, array $recordKeys, int $revision): void
    {
        $rows = array_map(fn ($rk) => ['data_key' => $key, 'record_key' => (string) $rk, 'revision' => $revision], $recordKeys);
        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('crm_tombstones')->insert($chunk);
        }
    }

    /** @param  string[]  $order */
    private function reorder(string $table, array $order): void
    {
        foreach (array_chunk($order, 500, true) as $chunk) {
            $cases = [];
            $bindings = [];
            foreach ($chunk as $position => $recordKey) {
                $cases[] = 'WHEN ? THEN ?';
                array_push($bindings, $recordKey, $position);
            }
            $in = implode(',', array_fill(0, count($chunk), '?'));
            DB::update(
                "UPDATE `$table` SET `position` = CASE `record_key` ".implode(' ', $cases)." END WHERE `record_key` IN ($in)",
                [...$bindings, ...array_values($chunk)]
            );
        }
    }

    // ---------------------------------------------------------- double payment

    /** Invoices whose payments this save adds to or changes. */
    private function touchedInvoices(array $ops): array
    {
        $ids = [];
        foreach ($ops as $op) {
            if (($op['collection']['link'] ?? null) === null || $op['key'] !== 'payments') {
                continue;
            }
            $current = $op['replace'] ? [] : $this->currentRows($op['collection']['table'], array_keys($op['upsert']));
            foreach ($op['upsert'] as $rk => $u) {
                $cur = $current[$rk] ?? null;
                if ($cur !== null && $cur->data === $u['data']) {
                    continue;
                }
                if ($ref = $this->linkRef($op['collection'], $u['data'])) {
                    $ids[$ref] = true;
                }
            }
        }

        return array_keys($ids);
    }

    /** @return array<string, float> invoice id => total paid */
    private function paidTotals(array $invoiceIds): array
    {
        $totals = array_fill_keys($invoiceIds, 0.0);
        if (! $invoiceIds) {
            return $totals;
        }
        $table = $this->collections()['payments']['table'];
        foreach (array_chunk($invoiceIds, 500) as $chunk) {
            foreach (DB::table($table)->whereIn('link_ref', $chunk)->get(['link_ref', 'data']) as $row) {
                $totals[$row->link_ref] += (float) (json_decode($row->data, true)['amount'] ?? 0);
            }
        }

        return $totals;
    }

    /**
     * Same rule as the portal (due() in app.js): payments may not exceed
     * base − discount + fine. Only checked where this save added money.
     */
    private function checkOverpayment(array $paidBefore): void
    {
        if (! $paidBefore) {
            return;
        }
        $after = $this->paidTotals(array_keys($paidBefore));
        $invoices = $this->currentRows($this->collections()['invoices']['table'], array_keys($paidBefore));
        foreach ($after as $id => $paid) {
            if ($paid <= $paidBefore[$id] + 0.005) {
                continue;
            }
            $inv = isset($invoices[$id]) ? (json_decode($invoices[$id]->data, true) ?: []) : null;
            if ($inv === null) {
                continue;
            }
            $base = (float) ($inv['baseAmount'] ?? $inv['amount'] ?? 0);
            $total = max(0, $base - (float) ($inv['discountAmount'] ?? 0) + (float) ($inv['fineAmount'] ?? 0));
            if ($paid > $total + 0.01) {
                throw new CrmConflict('overpaid', ['payments']);
            }
        }
    }

    // ------------------------------------------------------------------ helpers

    private function uniqueRef(array $collection, string $json): ?string
    {
        $field = $collection['unique'] ?? null;
        if (! $field) {
            return null;
        }
        $value = trim((string) ((json_decode($json, true) ?: [])[$field] ?? ''));

        return $value === '' ? null : mb_substr(strtoupper($value), 0, 191);
    }

    /** owner_ref (student of an invoice / custody row) and the students' duplicate-check columns. */
    private function extraRefs(array $collection, array $u): array
    {
        $out = $u['refs'] ?? [];
        if ($field = $collection['owner'] ?? null) {
            $value = (string) ((json_decode($u['data'], true) ?: [])[$field] ?? '');
            $out['owner_ref'] = $value === '' ? null : mb_substr($value, 0, 191);
        }

        return $out;
    }

    private function students(): StudentRecords
    {
        return app(StudentRecords::class);
    }

    private function linkRef(array $collection, string $json): ?string
    {
        $field = $collection['link'] ?? null;
        if (! $field) {
            return null;
        }
        $value = (string) ((json_decode($json, true) ?: [])[$field] ?? '');

        return $value === '' ? null : mb_substr($value, 0, 191);
    }

    private function validJson(mixed $json, string $label): string
    {
        if (! is_string($json) || $json === '') {
            throw new InvalidArgumentException("Missing JSON for [$label].");
        }
        json_decode($json);
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new InvalidArgumentException("Invalid JSON for [$label].");
        }

        return $json;
    }

    private function jsonKey(string $key): string
    {
        return json_encode($key, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }
}
