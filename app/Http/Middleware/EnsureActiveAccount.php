<?php

namespace App\Http\Middleware;

use Closure;
use App\Support\SignOut;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Signs out accounts that were deactivated (or lost their password) after
 * they logged in. Runs after `auth` on every portal request.
 */
class EnsureActiveAccount
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        $session = $request->session();
        if ($user && ! $session->has('staff_pw')) {
            $session->put('staff_pw', $user->sessionFingerprint());
        }

        // Also when the password was changed elsewhere after this sign-in.
        if ($user && (! $user->canSignIn() || ! hash_equals($session->get('staff_pw'), $user->sessionFingerprint()))) {
            SignOut::guard($request, 'web');

            return $request->expectsJson()
                ? response()->json(['message' => 'Unauthenticated.'], 401)
                : redirect()->route('login');
        }

        // Super Admins must have two-step sign-in: until then only its set-up page opens.
        if ($user?->isSuper() && config('crm.two_factor') && config('crm.require_two_factor') && $user->two_factor_confirmed_at === null
            && ! $request->routeIs('security', 'security.start', 'security.confirm', 'logout')) {
            return $request->expectsJson()
                ? response()->json(['message' => 'Two-step sign-in is required.', 'setup' => route('security')], 403)
                : redirect()->route('security');
        }

        return $next($request);
    }
}
