<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Keeps login accounts (`users` table) in step with the `roleUsers`
 * collection that the Users & Roles screen edits.
 */
class UserDirectory
{
    /** @return array<int, array<string, mixed>> */
    public function roleUsers(): array
    {
        $table = config('crm.collections.roleUsers.table');

        return DB::table($table)->orderBy('position')->orderBy('id')->pluck('data')
            ->map(fn ($json) => json_decode($json, true))
            ->filter(fn ($u) => is_array($u) && ! empty($u['id']))
            ->values()
            ->all();
    }

    /** Throws when the saved Users & Roles list would be unusable. */
    public function validate(array $users): void
    {
        $roles = $this->roleKeys();
        $emails = [];
        $activeSuper = false;

        foreach ($users as $u) {
            $email = strtolower(trim((string) ($u['email'] ?? '')));
            if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new InvalidArgumentException('Invalid user email.');
            }
            if (isset($emails[$email])) {
                throw new InvalidArgumentException('Duplicate user email.');
            }
            $emails[$email] = true;
            if (! in_array($u['role'] ?? '', $roles, true)) {
                throw new InvalidArgumentException('Unknown user role.');
            }
            $status = self::status($u);
            if (($u['status'] ?? 'active') === 'suspended' && ! preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($u['suspendedUntil'] ?? ''))) {
                throw new InvalidArgumentException('A suspension needs an end date.');
            }
            if (($u['role'] ?? '') === 'super' && $status === 'active') {
                $activeSuper = true;
            }
        }

        if ($users && ! $activeSuper) {
            throw new InvalidArgumentException('At least one active Super Admin is required.');
        }
    }

    /** Mirror name / email / role / active of every roleUsers record into `users`. */
    public function syncFromRoleUsers(): void
    {
        $users = $this->roleUsers();
        $this->validate($users);
        $byId = collect($users)->keyBy(fn ($u) => (string) $u['id']);

        // Free e-mail addresses first so renames/swaps never hit the unique index.
        foreach (User::whereNotNull('cpi_user_id')->get() as $account) {
            $target = $byId->get($account->cpi_user_id);
            $email = $target ? strtolower(trim($target['email'])) : null;
            if ($email !== $account->email) {
                $account->forceFill(['email' => '__'.$account->id.'@cpi.invalid'])->save();
            }
            if (! $target) {
                $account->forceFill(['active' => false])->save();
            }
        }

        foreach ($byId as $id => $u) {
            $account = User::firstWhere('cpi_user_id', $id) ?? new User([
                'cpi_user_id' => $id,
                // Unusable until a Super Admin sets a password.
                'password' => Str::random(64),
            ]);
            $account->forceFill([
                'name' => mb_substr(trim((string) ($u['name'] ?? '')), 0, 190) ?: $id,
                'email' => strtolower(trim((string) $u['email'])),
                'role' => (string) $u['role'],
                'active' => ($u['active'] ?? true) !== false && ($u['status'] ?? 'active') !== 'blocked',
                'status' => in_array($u['status'] ?? 'active', User::STATUSES, true) ? ($u['status'] ?? 'active') : 'active',
                'suspended_until' => ($u['status'] ?? '') === 'suspended' ? Carbon::parse((string) $u['suspendedUntil'])->endOfDay() : null,
            ])->save();
        }
    }

    /** Status a roleUsers record gives its account right now (active / suspended / blocked). */
    public static function status(array $u): string
    {
        if (($u['active'] ?? true) === false) {
            return 'blocked';
        }
        $status = (string) ($u['status'] ?? 'active');
        if ($status === 'suspended') {
            $until = (string) ($u['suspendedUntil'] ?? '');

            return preg_match('/^\d{4}-\d{2}-\d{2}$/', $until) && Carbon::parse($until)->endOfDay()->isPast() ? 'active' : 'suspended';
        }

        return in_array($status, User::STATUSES, true) ? $status : 'active';
    }

    /** @return string[] */
    public function roleKeys(): array
    {
        $raw = DB::table(config('crm.settings_table'))->where('setting_key', 'customRoles')->value('value');
        $custom = $raw ? json_decode($raw, true) : [];

        return array_merge(config('crm.builtin_roles'), is_array($custom) ? array_map('strval', array_keys($custom)) : []);
    }

    /** cpi_user_id => status, last sign-in and creation time of each account. */
    public function accountDetails(): object
    {
        $out = [];
        foreach (User::whereNotNull('cpi_user_id')->get() as $u) {
            $out[$u->cpi_user_id] = [
                'status' => $u->effectiveStatus(),
                'lastLoginAt' => $u->last_login_at?->toIso8601String(),
                'createdAt' => $u->created_at?->toIso8601String(),
                'passwordSet' => $u->password_set_at !== null,
            ];
        }

        return (object) $out;
    }

    /** The user's own employee card for their profile page (staff data itself may be hidden from them). */
    public function ownStaff(User $user): ?array
    {
        $own = collect($this->roleUsers())->firstWhere('id', $user->cpi_user_id);
        $data = empty($own['staffId']) ? null : DB::table(config('crm.collections.staff.table'))->where('record_key', $own['staffId'])->value('data');
        $staff = $data ? json_decode(\App\Support\Sealed::open($data), true) : null;

        return is_array($staff) ? array_intersect_key($staff, array_flip(['id', 'name', 'designation', 'department', 'phone', 'photo'])) : null;
    }

    /** cpi_user_id of every account that has a password. */
    public function idsWithPassword(): array
    {
        return User::whereNotNull('password_set_at')->whereNotNull('cpi_user_id')->pluck('cpi_user_id')->all();
    }
}
