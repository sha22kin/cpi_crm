<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\ActivityLog;
use App\Services\LoginGuard;
use App\Support\Totp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Two-step sign-in (authenticator app) and, for Super Admins, the activity log. */
class SecurityController extends Controller
{
    public function show(Request $request): View
    {
        abort_unless(config('crm.two_factor'), 404);
        $user = $request->user();
        $secret = $user->two_factor_confirmed_at === null ? $request->session()->get('2fa.new') : null;

        return view('staff.security', [
            'user' => $user,
            'secret' => $secret,
            'qr' => $secret ? Totp::qr($secret, $user->email) : null,
            'others' => $user->isSuper()
                ? User::whereNotNull('two_factor_confirmed_at')->whereKeyNot($user->id)->orderBy('name')->get(['id', 'cpi_user_id', 'name', 'email'])
                : collect(),
        ]);
    }

    /** Step 1: show a new key. Nothing changes until a code from the app is confirmed. */
    public function start(Request $request): RedirectResponse
    {
        abort_unless(config('crm.two_factor'), 404);
        abort_if($request->user()->two_factor_confirmed_at !== null, 409);
        $this->checkPassword($request);
        $request->session()->put('2fa.new', Totp::secret());

        return redirect()->route('security');
    }

    public function confirm(Request $request): RedirectResponse
    {
        abort_unless(config('crm.two_factor'), 404);
        $user = $request->user();
        $secret = $request->session()->get('2fa.new');
        if (! $secret || $user->two_factor_confirmed_at !== null) {
            return redirect()->route('security');
        }
        $step = Totp::verify($secret, Totp::digits($request->input('code')));
        if ($step === null) {
            throw ValidationException::withMessages(['code' => 'code'])->redirectTo(route('security'));
        }
        $codes = $user->enableTwoFactor($secret, $step);
        $request->session()->forget('2fa.new');
        ActivityLog::event('two_factor_on', $user);

        return redirect()->route('security')->with('recovery', $codes);
    }

    public function disable(Request $request): RedirectResponse
    {
        $this->checkPassword($request);
        $request->user()->disableTwoFactor();
        ActivityLog::event('two_factor_off', $request->user());
        LoginGuard::alert($request->user(), 'two_factor_off', $request);

        return redirect()->route('security')->with('off', true);
    }

    /** A Super Admin helps someone who lost their phone. */
    public function disableFor(Request $request, string $cpiUserId): RedirectResponse
    {
        abort_unless($request->user()->isSuper(), 403);
        $this->checkPassword($request);
        $user = User::where('cpi_user_id', $cpiUserId)->firstOrFail();
        $user->disableTwoFactor();
        ActivityLog::event('two_factor_off', $request->user(), $user->name, $cpiUserId);
        LoginGuard::alert($user, 'two_factor_off', $request);

        return redirect()->route('security')->with('off', true);
    }

    public function log(Request $request): View
    {
        abort_unless($request->user()->isSuper(), 403);
        $f = $request->validate([
            'user' => ['nullable', 'string', 'max:191'],
            'data' => ['nullable', 'string', 'max:191'],
            'action' => ['nullable', 'string', 'max:40'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);
        $q = DB::table('activity_log')->orderByDesc('id');
        foreach (['user' => 'user_id', 'data' => 'data_key', 'action' => 'action'] as $name => $column) {
            if (filled($f[$name] ?? null)) {
                $q->where($column, $f[$name]);
            }
        }
        if (filled($f['from'] ?? null)) {
            $q->where('created_at', '>=', $f['from'].' 00:00:00');
        }
        if (filled($f['to'] ?? null)) {
            $q->where('created_at', '<=', $f['to'].' 23:59:59');
        }
        if (filled($f['q'] ?? null)) {
            $like = '%'.addcslashes($f['q'], '%_\\').'%';
            $q->where(fn ($w) => $w->where('label', 'like', $like)->orWhere('record_key', 'like', $like)->orWhere('user_name', 'like', $like));
        }

        return view('staff.activity', [
            'rows' => $q->simplePaginate(50)->withQueryString(),
            'f' => $f,
            'users' => User::whereNotNull('cpi_user_id')->orderBy('name')->get(['cpi_user_id', 'name']),
        ]);
    }

    private function checkPassword(Request $request): void
    {
        try {
            $request->validate(['current_password' => ['required', 'string', 'current_password:web']]);
        } catch (ValidationException $e) {
            throw $e->redirectTo(route('security'));
        }
    }
}
