<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\ActivityLog;
use App\Services\LoginGuard;
use App\Support\SignOut;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Mews\Captcha\Captcha;
use Symfony\Component\HttpFoundation\Response;

class AuthController extends Controller
{
    private const MAX_ATTEMPTS = 5;

    /** Wrong passwords for one account in 15 minutes, whatever the address. */
    private const MAX_PER_ACCOUNT = 20;

    /** Hash of a random value: matches no password. */
    public const NO_USER_HASH = '$2y$12$fWsSU823K/zISADndOMD0uS/b72nON5zNibGiliIXOkOvYyv8nXq.';

    public function showLogin(): View
    {
        return view('auth.login');
    }

    /** Captcha picture for the login form. Each picture works once, for five minutes. */
    public function captcha(Captcha $captcha): Response
    {
        $response = $captcha->create('login');
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }

    public function login(Request $request): RedirectResponse
    {
        try {
            return $this->attempt($request);
        } catch (ValidationException $e) {
            // Not "back": the last page the session saw may be the captcha picture.
            throw $e->redirectTo(route('login'));
        }
    }

    private function attempt(Request $request): RedirectResponse
    {
        if (is_string($request->input('captcha'))) {
            // Accept Bangla digits and stray spaces.
            $request->merge(['captcha' => preg_replace('/\s+/u', '', strtr($request->input('captcha'), [
                '০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4',
                '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9',
            ]))]);
        }
        $data = $request->validate([
            'email' => ['required', 'string', 'email', 'max:191'],
            'password' => ['required', 'string', 'max:200'],
            'captcha' => config('captcha.disable') ? ['nullable'] : ['bail', 'required', 'string', 'max:20', 'captcha'],
        ]);
        $email = strtolower(trim($data['email']));
        $throttleKey = Str::transliterate($email.'|'.$request->ip());

        // Per address + e-mail, and per e-mail from any number of addresses.
        $accountKey = 'staff-account|'.sha1($email);
        foreach ([$throttleKey => self::MAX_ATTEMPTS, $accountKey => self::MAX_PER_ACCOUNT] as $key => $max) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                throw ValidationException::withMessages(['email' => 'throttle:'.RateLimiter::availableIn($key)]);
            }
        }

        $user = User::where('email', $email)->first();
        // An unknown e-mail costs the same time as a wrong password.
        $passwordOk = Hash::check($data['password'], $user?->getAuthPassword() ?? self::NO_USER_HASH);
        if (! $user || ! $passwordOk || ! $user->canSignIn()) {
            RateLimiter::hit($throttleKey, 60);
            ActivityLog::event('login_failed', null, $email, (string) $user?->cpi_user_id);
            if (RateLimiter::hit($accountKey, 900) === self::MAX_PER_ACCOUNT) {
                app(LoginGuard::class)->locked($request, $user, $email);
            }
            throw ValidationException::withMessages(['email' => 'failed']);
        }
        RateLimiter::clear($throttleKey);

        if ($user->two_factor_confirmed_at !== null) {
            $request->session()->regenerate();
            $request->session()->put('2fa.login', ['id' => $user->id, 'pw' => $user->sessionFingerprint(), 'remember' => $request->boolean('remember'), 'at' => time()]);

            return redirect()->route('login.code');
        }

        return $this->signIn($request, $user, $request->boolean('remember'));
    }

    public function showCode(Request $request): View|RedirectResponse
    {
        return $this->pending($request) ? view('auth.code') : redirect()->route('login');
    }

    /** Second step: the code from the authenticator app (or a recovery code). */
    public function checkCode(Request $request): RedirectResponse
    {
        $user = $this->pending($request);
        if (! $user) {
            return redirect()->route('login');
        }
        $key = 'staff-2fa|'.$user->id;
        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            $request->session()->forget('2fa');

            return redirect()->route('login')->withErrors(['email' => 'throttle:'.RateLimiter::availableIn($key)]);
        }
        $code = $request->input('code');
        if (! is_string($code) || strlen($code) > 100 || ! $user->passesTwoFactor($code)) {
            RateLimiter::hit($key, 300);
            ActivityLog::event('login_failed', null, $user->email, (string) $user->cpi_user_id);

            return redirect()->route('login.code')->withErrors(['code' => 'code']);
        }
        RateLimiter::clear($key);
        $remember = (bool) $request->session()->get('2fa.login.remember');
        $request->session()->forget('2fa');

        return $this->signIn($request, $user->refresh(), $remember);
    }

    /** The user who passed the password step in the last five minutes. */
    private function pending(Request $request): ?User
    {
        $p = $request->session()->get('2fa.login');
        if (! is_array($p) || time() - (int) $p['at'] > 300) {
            return null;
        }
        $user = User::find($p['id']);

        return $user && $user->canSignIn() && $user->two_factor_confirmed_at !== null && hash_equals($p['pw'], $user->sessionFingerprint()) ? $user : null;
    }

    private function signIn(Request $request, User $user, bool $remember): RedirectResponse
    {
        Auth::guard('web')->login($user, $remember);
        $request->session()->regenerate();
        $request->session()->put('staff_pw', $user->sessionFingerprint());
        $user->forceFill(['last_login_at' => now()])->save();
        ActivityLog::event('login', $user);
        app(LoginGuard::class)->signedIn($request, $user);

        return redirect()->intended(route('portal'));
    }

    public function logout(Request $request): RedirectResponse
    {
        ActivityLog::event('logout', $request->user());
        SignOut::guard($request, 'web');

        return redirect()->route('login');
    }
}
