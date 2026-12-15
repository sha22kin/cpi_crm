<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Server-side copy of the portal's permission rules (can() in public/js/app.js):
 * Super Admin may do everything; everyone else follows the role matrix, with
 * per-user overrides, and any write also needs View on that module.
 *
 * The matrix is read from MySQL, which only a Super Admin can change.
 */
class CrmPermissions
{
    public const OPS = ['view', 'create', 'edit', 'delete', 'export'];

    public const WRITE_OPS = ['create', 'edit', 'delete'];

    private ?array $matrix = null;

    private ?array $overrides = null;

    public function __construct(private readonly User $user)
    {
    }

    public function user(): User
    {
        return $this->user;
    }

    public function isSuper(): bool
    {
        return $this->user->active && $this->user->isSuper();
    }

    public function can(string $module, string $op = 'view'): bool
    {
        if (! $this->user->active) {
            return false;
        }
        if ($this->isSuper()) {
            return true;
        }
        if ($module === 'roleMgmt' || ! in_array($op, self::OPS, true)) {
            return false;
        }

        $rolePerm = (bool) ($this->matrix()[$this->user->role][$module][$op] ?? false);
        $override = $this->overrides()[$this->user->cpi_user_id][$module][$op] ?? null;
        $allowed = is_bool($override) ? $override : $rolePerm;

        return $op === 'view' ? $allowed : ($allowed && $this->can($module, 'view'));
    }

    /** Add, Edit or Delete permission on at least one of the modules. */
    public function canWriteAny(array $modules): bool
    {
        if ($this->isSuper()) {
            return true;
        }
        foreach ($modules as $module) {
            foreach (self::WRITE_OPS as $op) {
                if ($this->can($module, $op)) {
                    return true;
                }
            }
        }

        return false;
    }

    /** May this user save a change to the given top-level data key? */
    public function canWriteKey(string $key): bool
    {
        if ($this->isSuper()) {
            return true;
        }
        if (in_array($key, config('crm.super_only_keys'), true)) {
            return false;
        }
        if (in_array($key, config('crm.open_keys'), true)) {
            return true;
        }
        $collection = config('crm.collections')[$key] ?? null;
        $modules = $collection['modules'] ?? (config('crm.setting_modules')[$key] ?? ['settings']);

        return $this->canWriteAny($modules);
    }

    private function matrix(): array
    {
        return $this->matrix ??= $this->setting('roleMatrix');
    }

    private function overrides(): array
    {
        return $this->overrides ??= $this->setting('userOverrides');
    }

    private function setting(string $key): array
    {
        $raw = DB::table(config('crm.settings_table'))->where('setting_key', $key)->value('value');
        $value = $raw ? json_decode($raw, true) : null;

        return is_array($value) ? $value : [];
    }
}
