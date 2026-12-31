<?php

namespace App\Http\Controllers;

use App\Models\StudentAccount;
use App\Services\CrmPermissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use App\Services\ActivityLog;
use App\Support\PasswordRules;

/** Staff side of student logins: list, set a password, suspend / block. */
class StudentAccountController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        abort_unless($this->allowed($request, 'view'), 403);

        $out = [];
        foreach (StudentAccount::query()->get(['student_key', 'email', 'status', 'suspended_until', 'password_set_at', 'last_login_at', 'created_at']) as $a) {
            $out[$a->student_key] = [
                'email' => $a->email,
                'status' => $a->effectiveStatus(),
                'until' => $a->status === 'suspended' ? $a->suspended_until?->toDateString() : null,
                'passwordSet' => $a->password_set_at !== null,
                'lastLogin' => $a->last_login_at?->toIso8601String(),
                'createdAt' => $a->created_at?->toIso8601String(),
            ];
        }

        return response()->json(['accounts' => (object) $out]);
    }

    public function setPassword(Request $request, string $studentKey): JsonResponse
    {
        abort_unless($this->allowed($request, 'edit'), 403);
        $request->validate(['password' => PasswordRules::rules()]);

        $account = StudentAccount::where('student_key', $studentKey)->whereNotNull('email')->first();
        abort_if($account === null, 404);
        $account->forceFill([
            'password' => $request->input('password'),
            'password_set_at' => now(),
            'remember_token' => Str::random(60),
        ])->save();
        // Set by the office, so also the way back in for a student who lost their phone.
        $account->disableTwoFactor();
        ActivityLog::event('student_password_set', $request->user(), (string) $account->name, $studentKey);

        return response()->json(['ok' => true]);
    }

    /** Suspend / block / re-activate: the module's Delete/Void permission (only Super Admin by default). */
    public function setStatus(Request $request, string $studentKey): JsonResponse
    {
        abort_unless((new CrmPermissions($request->user()))->can('studentAccounts', 'delete'), 403);
        $data = $request->validate([
            'status' => ['required', 'string', 'in:'.implode(',', StudentAccount::STATUSES)],
            'until' => ['nullable', 'required_if:status,suspended', 'date_format:Y-m-d', 'after_or_equal:today'],
        ]);

        $account = StudentAccount::where('student_key', $studentKey)->first();
        abort_if($account === null, 404);
        $account->forceFill([
            'status' => $data['status'],
            'suspended_until' => $data['status'] === 'suspended' ? Carbon::parse($data['until'])->endOfDay() : null,
            'remember_token' => $data['status'] === 'active' ? $account->remember_token : Str::random(60),
        ])->save();
        ActivityLog::event('student_'.$data['status'], $request->user(), (string) $account->name, $studentKey);

        return response()->json(['ok' => true, 'status' => $account->effectiveStatus()]);
    }

    /** Student logins follow the Student Users module, or the Student Database for users without it. */
    private function allowed(Request $request, string $op): bool
    {
        $p = new CrmPermissions($request->user());

        return $p->can('studentAccounts', $op) || $p->can('students', $op);
    }
}
