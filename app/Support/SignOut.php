<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Staff (`web`) and students (`student`) share one browser session. Signing one
 * of them out must not end the other's session: that would also change the CSRF
 * token under the other tab and give it "419 Page Expired" on its next save.
 */
class SignOut
{
    private const GUARDS = ['web', 'student'];

    public static function guard(Request $request, string $guard): void
    {
        Auth::guard($guard)->logout();
        $session = $request->session();
        $session->forget($guard === 'student' ? ['student_pw', '2fa_student'] : ['staff_pw', '2fa']);

        $othersSignedIn = false;
        foreach (array_diff(self::GUARDS, [$guard]) as $other) {
            $othersSignedIn = $othersSignedIn || Auth::guard($other)->check();
        }

        if ($othersSignedIn) {
            $session->migrate(true);       // new session id, the other sign-in (and its token) stays
        } else {
            $session->invalidate();
            $session->regenerateToken();
        }
    }
}
