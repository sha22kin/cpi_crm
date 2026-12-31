<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Server-side copy of the portal's permission rules (can() in public/js/app.js):
 * Super Admin may do everything; everyone else follows the role matrix, with
 * per-user overrides, and any write also needs View on that module.
 *
 * What each permission opens is listed in config/crm_access.php (CrmAccess).
 *
 * The matrix is read from MySQL, which only a Super Admin can change.
 */
class CrmPermissions
{
    public const OPS = ['view', 'create', 'edit', 'delete', 'export'];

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
