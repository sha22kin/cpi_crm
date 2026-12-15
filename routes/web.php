<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\PortalController;
use App\Http\Controllers\SetupController;
use App\Http\Middleware\EnsureActiveAccount;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:20,1')->name('login.attempt');

    // One-time first Super Admin (cPanel without terminal); 404 once an account exists.
    Route::get('/setup', [SetupController::class, 'show'])->name('setup');
    Route::post('/setup', [SetupController::class, 'store'])->middleware('throttle:10,1')->name('setup.store');
});

Route::middleware(['auth', EnsureActiveAccount::class])->group(function () {
    Route::get('/', [PortalController::class, 'index'])->name('portal');
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    Route::get('/api/state', [PortalController::class, 'state'])->name('state');
    Route::post('/api/sync', [PortalController::class, 'sync'])->middleware('throttle:120,1')->name('sync');
    Route::get('/api/changes', [PortalController::class, 'changes'])->middleware('throttle:60,1')->name('changes');

    Route::post('/api/password', [AccountController::class, 'changePassword'])->middleware('throttle:10,1')->name('password.change');
    Route::post('/api/users/{cpiUserId}/password', [AccountController::class, 'setUserPassword'])->middleware('throttle:30,1')->name('users.password');
});
