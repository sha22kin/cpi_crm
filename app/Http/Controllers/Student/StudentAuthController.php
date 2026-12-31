<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\AuthController;
use App\Http\Controllers\Controller;
use App\Support\PasswordRules;
use App\Support\SignOut;
use App\Http\Middleware\EnsureStudentCanSignIn;
use App\Models\StudentAccount;
use App\Services\LoginGuard;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Student sign-in, sign-out and password reset (guard `student`). */
class StudentAuthController extends Controller
{
    private const MAX_ATTEMPTS = 5;

    /** Wrong passwords for one account in 15 minutes, whatever the address. */
    private const MAX_PER_ACCOUNT = 20;

    public function showLogin(): View
    {
        return view('student.login');
    }

    public function login(Request $request): RedirectResponse
    {
        try {
            $this->normaliseCaptcha($request);
            $data = $request->validate([
                'email' => ['required', 'string', 'email', 'max:191'],
                'password' => ['required', 'string', 'max:200'],
                'captcha' => $this->captchaRule(),
            ]);
            $email = strtolower(trim($data['email']));
            $throttleKey = 'student|'.Str::transliterate($email.'|'.$request->ip());
            // Per address + e-mail, and per e-mail from any number of addresses.
            $accountKey = 'student-account|'.sha1($email);
            foreach ([$throttleKey => self::MAX_ATTEMPTS, $accountKey => self::MAX_PER_ACCOUNT] as $key => $max) {
                if (RateLimiter::tooManyAttempts($key, $max)) {
                    throw ValidationException::withMessages(['email' => 'throttle:'.RateLimiter::availableIn($key)]);
                }
            }

            $account = StudentAccount::where('email', $email)->first();
            // (Checked for an unknown e-mail too, so both answers take the same time.)
            $passwordOk = Hash::check($data['password'], $account?->getAuthPassword() ?? AuthController::NO_USER_HASH);
            $ok = $account && $passwordOk && $account->canSignIn();
            if (! $ok) {
                RateLimiter::hit($throttleKey, 60);
                if (RateLimiter::hit($accountKey, 900) === self::MAX_PER_ACCOUNT) {
                    app(LoginGuard::class)->locked($request, $account, $email);
                }
                // Correct password but suspended / blocked: say so, it is not a secret to its owner.
                $status = $account && $account->email !== null && $account->password_set_at !== null
                    && $account->effectiveStatus() !== 'active' && $passwordOk
                    ? $account->effectiveStatus() : 'failed';
                throw ValidationException::withMessages(['email' => $status]);
            }
        } catch (ValidationException $e) {
            throw $e->redirectTo(route('student.login'));
        }

        RateLimiter::clear($throttleKey);
        if ($account->two_factor_confirmed_at !== null) {
            $request->session()->regenerate();
            $request->session()->put('2fa_student.login', ['id' => $account->id, 'pw' => EnsureStudentCanSignIn::fingerprint($account), 'remember' => $request->boolean('remember'), 'at' => time()]);

            return redirect()->route('student.code');
        }

        return $this->signIn($request, $account, $request->boolean('remember'));
    }

    public function showCode(Request $request): View|RedirectResponse
    {
        return $this->pending($request) ? view('auth.code', ['student' => true]) : redirect()->route('student.login');
    }

    /** Second step: the code from the authenticator app (or a recovery code). */
    public function checkCode(Request $request): RedirectResponse
    {
        $account = $this->pending($request);
        if (! $account) {
            return redirect()->route('student.login');
        }
        $key = 'student-2fa|'.$account->id;
        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            $request->session()->forget('2fa_student');

            return redirect()->route('student.login')->withErrors(['email' => 'throttle:'.RateLimiter::availableIn($key)]);
        }
        $code = $request->input('code');
        if (! is_string($code) || strlen($code) > 100 || ! $account->passesTwoFactor($code)) {
            RateLimiter::hit($key, 300);

            return redirect()->route('student.code')->withErrors(['code' => 'code']);
        }
        RateLimiter::clear($key);
        $remember = (bool) $request->session()->get('2fa_student.login.remember');
        $request->session()->forget('2fa_student');

        return $this->signIn($request, $account->refresh(), $remember);
    }

    /** The student who passed the password step in the last five minutes. */
    private function pending(Request $request): ?StudentAccount
    {
        $p = $request->session()->get('2fa_student.login');
        if (! is_array($p) || time() - (int) $p['at'] > 300) {
            return null;
        }
        $account = StudentAccount::find($p['id']);

        return $account && $account->canSignIn() && $account->two_factor_confirmed_at !== null
            && hash_equals($p['pw'], EnsureStudentCanSignIn::fingerprint($account)) ? $account : null;
    }

    private function signIn(Request $request, StudentAccount $account, bool $remember): RedirectResponse
    {
        Auth::guard('student')->login($account, $remember);
        $request->session()->regenerate();
        $request->session()->put('student_pw', EnsureStudentCanSignIn::fingerprint($account));
        $account->forceFill(['last_login_at' => now()])->save();
        app(LoginGuard::class)->signedIn($request, $account);

        return redirect()->intended(route('student.panel'));
    }

    public function logout(Request $request): RedirectResponse
    {
        SignOut::guard($request, 'student');

        return redirect()->route('student.login');
    }

    public function showForgot(): View
    {
        return view('student.forgot');
    }

    /** Always answers the same way, so nobody can test which e-mails are registered. */
    public function sendResetLink(Request $request): RedirectResponse
    {
        try {
            $this->normaliseCaptcha($request);
            $data = $request->validate([
                'email' => ['required', 'string', 'email', 'max:191'],
                'captcha' => $this->captchaRule(),
            ]);
        } catch (ValidationException $e) {
            throw $e->redirectTo(route('student.password.request'));
        }

        $email = strtolower(trim($data['email']));
        $account = StudentAccount::where('email', $email)->first();
        if ($account && $account->canResetPassword()) {
            try {
                Password::broker('students')->sendResetLink(['email' => $email]);
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return redirect()->route('student.password.request')->with('sent', true);
    }

    public function showReset(Request $request, string $token): View
    {
        return view('student.reset', ['token' => $token, 'email' => (string) $request->query('email', '')]);
    }

    public function reset(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'max:200'],
            'email' => ['required', 'string', 'email', 'max:191'],
            'password' => [...PasswordRules::rules(), 'confirmed'],
        ]);
        $data['email'] = strtolower(trim($data['email']));

        $status = Password::broker('students')->reset($data, function (StudentAccount $account, string $password) {
            if (! $account->canResetPassword()) {
                return;
            }
            $account->forceFill([
                'password' => $password,
                'password_set_at' => now(),
                'remember_token' => Str::random(60),
            ])->save();
            event(new PasswordReset($account));
        });

        if ($status !== Password::PASSWORD_RESET) {
            return back()->withInput($request->only('email'))->withErrors(['email' => 'invalid']);
        }

        return redirect()->route('student.login')->with('reset', true);
    }

    private function captchaRule(): array
    {
        return config('captcha.disable') ? ['nullable'] : ['bail', 'required', 'string', 'max:20', 'captcha'];
    }

    private function normaliseCaptcha(Request $request): void
    {
        if (is_string($request->input('captcha'))) {
            $request->merge(['captcha' => preg_replace('/\s+/u', '', strtr($request->input('captcha'), [
                '০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4',
                '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9',
            ]))]);
        }
    }
}
