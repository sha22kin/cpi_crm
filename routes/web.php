<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\PortalController;
use App\Http\Controllers\SecurityController;
use App\Http\Controllers\SetupController;
use App\Http\Controllers\Student\StudentAuthController;
use App\Http\Controllers\Student\StudentPanelController;
use App\Http\Controllers\Student\StudentSecurityController;
use App\Http\Controllers\StudentAccountController;
use App\Http\Controllers\StudentFileController;
use App\Http\Middleware\EnsureActiveAccount;
use App\Http\Middleware\EnsureStudentCanSignIn;
use Illuminate\Support\Facades\Route;

// Replaces the mews/captcha routes: one style only (its easier ones cannot be requested) and rate-limited.
// Used by the staff and the student sign-in pages.
Route::get('/captcha/{config?}', [AuthController::class, 'captcha'])->middleware('throttle:40,1')->name('captcha');
Route::get('/captcha/api/{config?}', fn () => abort(404));

// Student photos / documents: staff, or the student the file belongs to (checked in the controller).
Route::get('/media/student-files/{student}/{hash}', [StudentFileController::class, 'show'])
    ->middleware('throttle:600,1')->where('student', '[^/]+')->name('student.file');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:20,1')->name('login.attempt');

    Route::get('/login/code', [AuthController::class, 'showCode'])->name('login.code');
    Route::post('/login/code', [AuthController::class, 'checkCode'])->middleware('throttle:20,1')->name('login.code.check');

    // One-time first Super Admin (cPanel without terminal); 404 once an account exists.
    Route::get('/setup', [SetupController::class, 'show'])->name('setup');
    Route::post('/setup', [SetupController::class, 'store'])->middleware('throttle:10,1')->name('setup.store');
});

// Staff portal: the `web` guard by name, so a student session can never count as staff.
Route::middleware(['auth:web', EnsureActiveAccount::class])->group(function () {
    Route::get('/', [PortalController::class, 'index'])->name('portal');
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    Route::get('/api/state', [PortalController::class, 'state'])->name('state');
    Route::post('/api/sync', [PortalController::class, 'sync'])->middleware('throttle:120,1')->name('sync');
    Route::get('/api/changes', [PortalController::class, 'changes'])->middleware('throttle:60,1')->name('changes');

    Route::post('/api/password', [AccountController::class, 'changePassword'])->middleware('throttle:10,1')->name('password.change');
    Route::post('/api/users/{cpiUserId}/password', [AccountController::class, 'setUserPassword'])->middleware('throttle:30,1')->name('users.password');

    // Two-step sign-in; the activity log is for Super Admins (checked in the controller).
    Route::get('/security', [SecurityController::class, 'show'])->name('security');
    Route::post('/security/start', [SecurityController::class, 'start'])->middleware('throttle:10,1')->name('security.start');
    Route::post('/security/confirm', [SecurityController::class, 'confirm'])->middleware('throttle:10,1')->name('security.confirm');
    Route::post('/security/off', [SecurityController::class, 'disable'])->middleware('throttle:10,1')->name('security.off');
    Route::post('/security/off/{cpiUserId}', [SecurityController::class, 'disableFor'])->middleware('throttle:10,1')->name('security.off.user');
    Route::get('/activity', [SecurityController::class, 'log'])->name('activity');

    // Student logins, managed by staff.
    Route::get('/api/student-accounts', [StudentAccountController::class, 'index'])->middleware('throttle:60,1')->name('student-accounts');
    Route::post('/api/student-accounts/{studentKey}/password', [StudentAccountController::class, 'setPassword'])->middleware('throttle:30,1')->name('student-accounts.password');
    Route::post('/api/student-accounts/{studentKey}/status', [StudentAccountController::class, 'setStatus'])->middleware('throttle:60,1')->name('student-accounts.status');
});

// ------------------------------------------------------------------ student panel
Route::prefix('student-panel')->name('student.')->group(function () {
    Route::middleware('guest:student')->group(function () {
        Route::get('/login', [StudentAuthController::class, 'showLogin'])->name('login');
        Route::post('/login', [StudentAuthController::class, 'login'])->middleware('throttle:20,1')->name('login.attempt');
        Route::get('/login/code', [StudentAuthController::class, 'showCode'])->name('code');
        Route::post('/login/code', [StudentAuthController::class, 'checkCode'])->middleware('throttle:20,1')->name('code.check');
        Route::get('/forgot-password', [StudentAuthController::class, 'showForgot'])->name('password.request');
        Route::post('/forgot-password', [StudentAuthController::class, 'sendResetLink'])->middleware('throttle:6,1')->name('password.email');
        Route::get('/reset-password/{token}', [StudentAuthController::class, 'showReset'])->name('password.reset');
        Route::post('/reset-password', [StudentAuthController::class, 'reset'])->middleware('throttle:10,1')->name('password.update');
    });

    Route::middleware(['auth:student', EnsureStudentCanSignIn::class])->group(function () {
        Route::get('/', [StudentPanelController::class, 'show'])->name('panel');
        Route::post('/password', [StudentPanelController::class, 'changePassword'])->middleware('throttle:10,1')->name('password.change');
        Route::post('/photo', [StudentPanelController::class, 'uploadPhoto'])->middleware('throttle:10,1')->name('photo');
        Route::get('/security', [StudentSecurityController::class, 'show'])->name('security');
        Route::post('/security/start', [StudentSecurityController::class, 'start'])->middleware('throttle:10,1')->name('security.start');
        Route::post('/security/confirm', [StudentSecurityController::class, 'confirm'])->middleware('throttle:10,1')->name('security.confirm');
        Route::post('/security/off', [StudentSecurityController::class, 'disable'])->middleware('throttle:10,1')->name('security.off');
        Route::post('/logout', [StudentAuthController::class, 'logout'])->name('logout');
    });
});
