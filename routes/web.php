<?php

use App\Http\Controllers\Auth\LoginOtpController;
use App\Http\Controllers\OwnProfileController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function (): void {
    Route::post('/login/two-factor/cancel', function (Request $request) {
        $request->session()->forget('login');
        $request->session()->regenerate();

        return redirect()->route('login');
    })->name('login.two-factor.cancel');
    Route::post('/login/otp/request', [LoginOtpController::class, 'requestCode'])
        ->middleware('throttle:otp-request')
        ->name('login.otp.request');
    Route::post('/login/otp/verify', [LoginOtpController::class, 'verify'])
        ->middleware('throttle:otp-verify')
        ->name('login.otp.verify');
    Route::post('/login/otp/cancel', [LoginOtpController::class, 'cancel'])
        ->name('login.otp.cancel');
});

// Keep the former entry URLs for existing sign-in flows and bookmarks.
Route::middleware(['auth', 'module.active:Core', 'can:panel.access'])->group(function (): void {
    Route::get('/', fn () => redirect()->route('panel.dashboard'))->name('home');
    Route::get('/admin', fn () => redirect()->route('panel.dashboard'))->name('admin');
    Route::get('/workspace', fn () => redirect()->route('panel.dashboard'))->name('workspace.select');
});

Route::middleware(['auth', 'throttle:20,1'])->group(function () {
    Route::get('/account', [OwnProfileController::class, 'show'])->name('account.profile');
    Route::put('/account/name', [OwnProfileController::class, 'name'])->name('account.name');
    Route::put('/account/password', [OwnProfileController::class, 'password'])->name('account.password');
});
