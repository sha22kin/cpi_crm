<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Services\ActivityLog;
use App\Support\PasswordRules;

class AccountController extends Controller
{
    /** Signed-in user changes their own password. */
    public function changePassword(Request $request): JsonResponse
    {
        $request->validate([
            'current_password' => ['required', 'string', 'current_password'],
            'password' => [...PasswordRules::rules(), 'confirmed'],
        ]);

        $user = $request->user();
        $user->forceFill(['password' => $request->input('password'), 'password_set_at' => now()])->save();
        $this->logoutOtherDevices($user, $request);
        $request->session()->put('staff_pw', $user->sessionFingerprint());
        ActivityLog::event('password_changed', $user);

        return response()->json(['ok' => true]);
    }

    /** Super Admin sets the password of any user from Users & Roles. */
    public function setUserPassword(Request $request, string $cpiUserId): JsonResponse
    {
        abort_unless($request->user()->isSuper(), 403);
        $request->validate(['password' => PasswordRules::rules()]);

        $user = User::where('cpi_user_id', $cpiUserId)->first();
        abort_if($user === null, 404);

        $user->forceFill(['password' => $request->input('password'), 'password_set_at' => now()])->save();
        if ($user->isNot($request->user())) {
            // End any session that was signed in with the old password.
            DB::table('sessions')->where('user_id', $user->id)->delete();
        } else {
            $request->session()->put('staff_pw', $user->sessionFingerprint());
        }
        ActivityLog::event('password_set', $request->user(), $user->name, $cpiUserId);

        return response()->json(['ok' => true]);
    }

    private function logoutOtherDevices(User $user, Request $request): void
    {
        DB::table('sessions')
            ->where('user_id', $user->id)
            ->where('id', '!=', $request->session()->getId())
            ->delete();
    }
}
