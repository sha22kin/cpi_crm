<?php

namespace App\Services;

use App\Models\StudentAccount;
use App\Models\User;
use App\Notifications\SecurityAlert;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Notices sign-ins from a new browser and repeated wrong passwords, and tells the account's owner by e-mail. */
class LoginGuard
{
    private const COOKIE = 'cpi_device';

    /** Call after a complete sign-in. */
    public function signedIn(Request $request, User|StudentAccount $account): void
    {
        $guard = $account instanceof User ? 'web' : 'student';
        $id = $request->cookie(self::COOKIE);
        if (! is_string($id) || ! preg_match('/^[A-Za-z0-9]{40}$/', $id)) {
            $id = Str::random(40);
        }
        Cookie::queue(cookie(self::COOKIE, $id, 60 * 24 * 400));

        $mine = DB::table('login_devices')->where(['guard' => $guard, 'account_id' => $account->getKey()]);
        $row = ['ip' => $request->ip(), 'agent' => mb_substr((string) $request->userAgent(), 0, 250), 'last_seen_at' => now()];
        $hash = hash('sha256', $id);
        if ((clone $mine)->where('device_hash', $hash)->update($row)) {
            return;
        }
        $first = ! (clone $mine)->exists();
        DB::table('login_devices')->insertOrIgnore($row + ['guard' => $guard, 'account_id' => $account->getKey(), 'device_hash' => $hash]);
        if (! $first) {
            ActivityLog::event('new_device', $account instanceof User ? $account : null, (string) $account->name, (string) ($account->cpi_user_id ?? $account->student_key));
            self::alert($account, 'new_device', $request);
        }
    }

    /** The account's wrong-password limit was just reached. */
    public function locked(Request $request, User|StudentAccount|null $account, string $email): void
    {
        ActivityLog::event('locked', null, $email, (string) ($account->cpi_user_id ?? $account->student_key ?? ''));
        if ($account) {
            self::alert($account, 'locked', $request);
        }
    }

    public static function alert(User|StudentAccount $account, string $kind, Request $request): void
    {
        if ((string) $account->email === '') {
            return;
        }
        $alert = new SecurityAlert($kind, now()->format('d/m/Y H:i'), (string) $request->ip(), mb_substr((string) $request->userAgent(), 0, 250));
        // After the answer went out: a slow mail server must not hold up the sign-in.
        app()->terminating(function () use ($account, $alert) {
            try {
                $account->notify($alert);
            } catch (\Throwable $e) {
                report($e);
            }
        });
    }
}
