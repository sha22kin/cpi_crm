<?php

namespace App\Http\Middleware;

use App\Models\StudentAccount;
use App\Support\SignOut;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Signs a student out when their account is suspended, blocked or removed
 * after they signed in, or when the password was changed elsewhere.
 */
class EnsureStudentCanSignIn
{
    public function handle(Request $request, Closure $next): Response
    {
        $account = Auth::guard('student')->user();
        $session = $request->session();
        if ($account && ! $session->has('student_pw')) {
            $session->put('student_pw', self::fingerprint($account));
        }
        if ($account && (! $account->canSignIn() || ! hash_equals($session->get('student_pw'), self::fingerprint($account)))) {
            SignOut::guard($request, 'student');

            return redirect()->route('student.login');
        }

        return $next($request);
    }

    public static function fingerprint(StudentAccount $account): string
    {
        return hash_hmac('sha256', (string) $account->getAuthPassword(), (string) config('app.key'));
    }
}
