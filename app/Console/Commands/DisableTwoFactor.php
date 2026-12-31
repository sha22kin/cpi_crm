<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\ActivityLog;
use Illuminate\Console\Command;

/** Way back in when the phone and the recovery codes are both lost: php artisan cpi:2fa-off admin@example.com */
class DisableTwoFactor extends Command
{
    protected $signature = 'cpi:2fa-off {email : Login email}';

    protected $description = 'Turn off two-step sign-in for one staff user';

    public function handle(): int
    {
        $user = User::where('email', strtolower(trim((string) $this->argument('email'))))->first();
        if (! $user) {
            $this->error('No such user.');

            return self::FAILURE;
        }
        $user->disableTwoFactor();
        ActivityLog::event('two_factor_off', null, $user->name, (string) $user->cpi_user_id);
        $this->info("Two-step sign-in is off for {$user->email}.");

        return self::SUCCESS;
    }
}
