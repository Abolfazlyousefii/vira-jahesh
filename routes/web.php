<?php

use App\Http\Controllers\OwnProfileController;
use App\Http\Controllers\WorkspaceSelectorController;
use Illuminate\Support\Facades\Route;
use Modules\WebsiteAdmin\Http\Controllers\OriginalShopController;

Route::get('/internal/original-shop-session', [OriginalShopController::class, 'verify']);

// Both management environments share Fortify authentication and the web session.
Route::middleware('auth')->get('/admin', WorkspaceSelectorController::class)->name('admin');

Route::middleware('auth')
    ->get('/workspace', WorkspaceSelectorController::class)
    ->name('workspace.select');

Route::middleware(['auth', 'throttle:20,1'])->group(function () {
    Route::get('/account', [OwnProfileController::class, 'show'])->name('account.profile');
    Route::put('/account/name', [OwnProfileController::class, 'name'])->name('account.name');
    Route::put('/account/password', [OwnProfileController::class, 'password'])->name('account.password');
});
