<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Services\ActivityLog;
use App\Services\LoginGuard;
use App\Support\Totp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Two-step sign-in a student turns on or off for themself. */
class StudentSecurityController extends Controller
{
    public function show(Request $request): View
    {
        abort_unless(config('crm.two_factor'), 404);
        $account = Auth::guard('student')->user();
        $secret = $account->two_factor_confirmed_at === null ? $request->session()->get('2fa_student.new') : null;

        return view('student.security', ['account' => $account, 'secret' => $secret, 'qr' => $secret ? Totp::qr($secret, (string) $account->email) : null]);
    }

    public function start(Request $request): RedirectResponse
    {
        abort_unless(config('crm.two_factor'), 404);
        abort_if(Auth::guard('student')->user()->two_factor_confirmed_at !== null, 409);
        $this->checkPassword($request);
        $request->session()->put('2fa_student.new', Totp::secret());

        return redirect()->route('student.security');
    }

    public function confirm(Request $request): RedirectResponse
    {
        abort_unless(config('crm.two_factor'), 404);
        $account = Auth::guard('student')->user();
        $secret = $request->session()->get('2fa_student.new');
        if (! $secret || $account->two_factor_confirmed_at !== null) {
            return redirect()->route('student.security');
        }
        $step = Totp::verify($secret, Totp::digits($request->input('code')));
        if ($step === null) {
            throw ValidationException::withMessages(['code' => 'code'])->redirectTo(route('student.security'));
        }
        $codes = $account->enableTwoFactor($secret, $step);
        $request->session()->forget('2fa_student.new');
        ActivityLog::event('two_factor_on');

        return redirect()->route('student.security')->with('recovery', $codes);
    }

    public function disable(Request $request): RedirectResponse
    {
        $this->checkPassword($request);
        $account = Auth::guard('student')->user();
        $account->disableTwoFactor();
        ActivityLog::event('two_factor_off');
        LoginGuard::alert($account, 'two_factor_off', $request);

        return redirect()->route('student.security')->with('off', true);
    }

    private function checkPassword(Request $request): void
    {
        try {
            $request->validate(['current_password' => ['required', 'string', 'current_password:student']]);
        } catch (ValidationException $e) {
            throw $e->redirectTo(route('student.security'));
        }
    }
}
