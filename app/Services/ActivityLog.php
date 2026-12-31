<?php

namespace App\Services;

use App\Models\User;
use App\Support\Sealed;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/** Who did what and when. Written by the server only; the portal cannot change it. */
class ActivityLog
{
    /** Too noisy or already a log of its own. */
    private const SKIP = ['version', 'demo', 'permissionAudit'];

    private const MAX_VALUE = 200;

    /** Sign-ins, passwords and other events that are not a data change. */
    public static function event(string $action, ?User $actor = null, string $label = '', string $record = ''): void
    {
        DB::table('activity_log')->insert(self::actor($actor) + [
            'action' => $action, 'data_key' => 'account', 'record_key' => mb_substr($record, 0, 191),
            'label' => mb_substr($label, 0, 191), 'changes' => null,
        ]);
    }

    /** One line for a stored change; null when there is nothing worth logging. */
    public static function row(string $key, string $rk, ?string $before, ?string $after, array $actor): ?array
    {
        if (in_array($key, self::SKIP, true) || $before === $after) {
            return null;
        }
        $old = $before === null ? null : json_decode($before, true);
        $new = $after === null ? null : json_decode($after, true);
        // Compared as they are, written down with phone and NID numbers masked.
        $oldShown = Sealed::mask($key, $old);
        $newShown = Sealed::mask($key, $new);
        $changes = [];
        if ($before !== null && $after !== null) {
            if (is_array($old) && is_array($new)) {
                foreach (array_unique([...array_keys($old), ...array_keys($new)]) as $field) {
                    // Missing, "" and [] are the same: the page fills such fields in by itself.
                    $was = in_array($old[$field] ?? null, ['', []], true) ? null : ($old[$field] ?? null);
                    $now = in_array($new[$field] ?? null, ['', []], true) ? null : ($new[$field] ?? null);
                    if ($was !== $now) {
                        $changes[$field] = self::pair($field, $was, $now, $oldShown[$field] ?? null, $newShown[$field] ?? null);
                    }
                }
                if (! $changes) {
                    return null;
                }
            } else {
                $changes['value'] = [self::short('value', $old), self::short('value', $new)];
            }
        } elseif (! is_array($old ?? $new)) {
            $changes['value'] = [self::short('value', $old), self::short('value', $new)];
        } else {
            foreach (['studentId', 'invoiceId', 'type', 'amount', 'baseAmount', 'status', 'date'] as $field) {
                if (isset(($old ?? $new)[$field])) {
                    $v = self::short($field, ($old ?? $new)[$field]);
                    $changes[$field] = $before === null ? [null, $v] : [$v, null];
                }
            }
        }
        $r = is_array($new ?? $old) ? ($new ?? $old) : [];
        $label = trim(implode(' · ', array_filter([
            is_scalar($r['name'] ?? null) ? (string) $r['name'] : '',
            is_scalar($r['stId'] ?? $r['invoiceNo'] ?? null) ? (string) ($r['stId'] ?? $r['invoiceNo']) : '',
        ])));

        return $actor + [
            'action' => $before === null ? 'create' : ($after === null ? 'delete' : 'edit'),
            'data_key' => mb_substr($key, 0, 191), 'record_key' => mb_substr($rk, 0, 191), 'label' => mb_substr($label, 0, 191),
            'changes' => $changes ? json_encode($changes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) : null,
        ];
    }

    /** Old and new value as written down; of a group of fields (profile, results) only the changed ones. */
    private static function pair(string|int $field, mixed $was, mixed $now, mixed $wasShown, mixed $nowShown): array
    {
        if (is_array($was) && is_array($now) && ! array_is_list($was) && ! array_is_list($now)) {
            $same = array_filter(array_intersect_key($was, $now), fn ($v, $k) => $v === $now[$k], ARRAY_FILTER_USE_BOTH);
            $wasShown = array_diff_key($wasShown, $same) ?: null;
            $nowShown = array_diff_key($nowShown, $same) ?: null;
        }

        return [self::short($field, $was === null ? null : $wasShown), self::short($field, $now === null ? null : $nowShown)];
    }

    /** @param array<int, array|null> $rows */
    public static function insert(array $rows): void
    {
        foreach (array_chunk(array_values(array_filter($rows)), 200) as $chunk) {
            DB::table('activity_log')->insert($chunk);
        }
    }

    public static function actor(?User $user): array
    {
        $student = $user ? null : Auth::guard('student')->user();

        return [
            'created_at' => now(),
            'user_id' => (string) ($user->cpi_user_id ?? $student->student_key ?? ''),
            'user_name' => mb_substr((string) ($user->name ?? $student->name ?? ''), 0, 191),
            'role' => $user ? (string) $user->role : ($student ? 'student' : 'system'),
            'ip' => app()->runningInConsole() && ! app()->runningUnitTests() ? null : request()->ip(),
        ];
    }

    private static function short(string|int $field, mixed $v): ?string
    {
        if ($v === null) {
            return null;
        }
        if (in_array($field, ['uploads', 'photo'], true)) {
            return '(file)';
        }

        return mb_strimwidth(is_scalar($v) ? (is_bool($v) ? ($v ? 'true' : 'false') : (string) $v)
            : json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE), 0, self::MAX_VALUE, '…');
    }
}
