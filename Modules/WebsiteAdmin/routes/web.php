<?php

use App\Support\ModuleAccess;
use Illuminate\Support\Facades\Route;
use Modules\Storefront\Livewire\StorefrontEditor;
use Modules\WebsiteAdmin\Http\Controllers\SiteSettingsController;

Route::middleware(['web', 'auth', 'module.active:WebsiteAdmin', 'website.access'])
    ->prefix('site-admin')
    ->name('website.')
    ->group(function (): void {
        Route::get('/', function () {
            $canManage = auth()->user()->can('website.manage') || auth()->user()->can('storefront.manage');

            return $canManage && app(ModuleAccess::class)->available('Storefront')
                ? redirect()->route('website.settings')
                : view('websiteadmin::dashboard');
        })->name('dashboard');

        Route::middleware('module.active:Storefront')->group(function (): void {
            Route::get('/settings', [SiteSettingsController::class, 'edit'])->name('settings');
            Route::put('/settings', [SiteSettingsController::class, 'update'])->name('settings.update');
        });

        Route::get('/homepage', StorefrontEditor::class)
            ->middleware('module.active:Storefront')
            ->name('homepage');
    });
