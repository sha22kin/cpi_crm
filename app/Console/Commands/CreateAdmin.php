<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\UserDirectory;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use App\Support\PasswordRules;

/**
 * Create the first Super Admin, or reset the password of any existing user.
 *
 *   php artisan cpi:admin admin@example.com --name="Principal"
 */
class CreateAdmin extends Command
{
    protected $signature = 'cpi:admin
        {email : Login email}
        {--name= : Name (new Super Admin only)}
        {--password= : Password (asked for when omitted)}';

    protected $description = 'Create a Super Admin login, or reset the password of an existing user';

    public function handle(UserDirectory $directory): int
    {
        $email = strtolower(trim((string) $this->argument('email')));
        $password = (string) ($this->option('password') ?? '');
        if ($password === '') {
            $password = (string) $this->secret('Password (min. 8 characters, letters and digits)');
            if ($password !== (string) $this->secret('Repeat password')) {
                $this->error('Passwords do not match.');

                return self::FAILURE;
            }
        }

        $v = Validator::make(compact('email', 'password'), [
            'email' => ['required', 'email', 'max:191'],
            'password' => PasswordRules::rules(),
        ]);
        if ($v->fails()) {
            foreach ($v->errors()->all() as $msg) {
                $this->error($msg);
            }

            return self::FAILURE;
        }

        DB::transaction(function () use ($email, $password, $directory) {
            $roleUsers = collect($directory->roleUsers());
            $existing = $roleUsers->first(fn ($u) => strtolower((string) ($u['email'] ?? '')) === $email);

            if ($existing) {
                $directory->syncFromRoleUsers();
                $this->info("Existing user {$existing['name']} ({$existing['role']}): password updated.");
                $cpiId = (string) $existing['id'];
            } else {
                $cpiId = 'USR-ADMIN-'.now()->format('YmdHis');
                $name = (string) ($this->option('name') ?: 'Super Admin');
                if ($roleUsers->isNotEmpty()) {
                    // Add to the Users & Roles list the portal shows.
                    $table = config('crm.collections.roleUsers.table');
                    DB::table($table)->insert([
                        'record_key' => $cpiId,
                        'position' => $roleUsers->count(),
                        'data' => json_encode(['id' => $cpiId, 'name' => $name, 'email' => $email, 'role' => 'super', 'active' => true, 'staffId' => ''], JSON_UNESCAPED_UNICODE),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                    $directory->syncFromRoleUsers();
                } else {
                    // Empty database: the portal adds this user to Users & Roles on first sign-in.
                    User::create(['cpi_user_id' => $cpiId, 'name' => $name, 'email' => $email, 'role' => 'super', 'active' => true, 'password' => $password]);
                }
                $this->info("Super Admin {$name} <{$email}> created.");
            }

            User::where('cpi_user_id', $cpiId)->firstOrFail()
                ->forceFill(['password' => $password, 'password_set_at' => now()])->save();
        });

        return self::SUCCESS;
    }
}
