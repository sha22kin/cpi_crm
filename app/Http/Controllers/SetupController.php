<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/**
 * One-time setup for hosting without a terminal (cPanel): creates the first
 * Super Admin. Available only while CRM_SETUP_TOKEN is set in .env and no
 * account has a password yet — afterwards it answers 404.
 */
class SetupController extends Controller
{
    public static function available(): bool
    {
        return filled(config('crm.setup_token'))
            && ! User::whereNotNull('password_set_at')->exists();
    }

    public function show(): View
    {
        abort_unless(self::available(), 404);

        return view('auth.setup');
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(self::available(), 404);

        $data = $request->validate([
            'token' => ['required', 'string'],
            'name' => ['required', 'string', 'max:90'],
            'email' => ['required', 'email', 'max:191'],
            'password' => ['required', 'string', 'confirmed', Password::min(8)],
        ]);

        if (! hash_equals((string) config('crm.setup_token'), $data['token'])) {
            return back()->withErrors(['token' => 'token'])->withInput($request->except('password', 'password_confirmation', 'token'));
        }

        $user = User::create([
            'cpi_user_id' => 'USR-ADMIN-'.now()->format('YmdHis'),
            'name' => trim($data['name']),
            'email' => strtolower(trim($data['email'])),
            'role' => 'super',
            'active' => true,
            'password' => $data['password'],
        ]);
        $user->forceFill(['password_set_at' => now()])->save();

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('portal');
    }
}
