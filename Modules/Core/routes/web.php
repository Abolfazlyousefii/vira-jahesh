<?php

use App\Livewire\FoundationDashboard;
use App\Support\ModuleAccess;
use Illuminate\Support\Facades\Route;
use Modules\Core\Http\Controllers\AccountSecurityController;
use Modules\Core\Http\Controllers\PartyOutputController;
use Modules\Core\Livewire\BusinessSettingsPage;
use Modules\Core\Livewire\PartiesPage;
use Modules\Core\Livewire\PartyEditor;
use Modules\Core\Livewire\PartyProfilePage;
use Modules\Core\Livewire\SmsSettingsPage;
use Modules\Core\Livewire\StaffPage;

Route::middleware(['web', 'auth', 'module.active:Core', 'throttle:10,1'])->group(function (): void {
    Route::get('/account/security', [AccountSecurityController::class, 'show'])->name('account.security');
    Route::post('/account/security/{operation}', [AccountSecurityController::class, 'update'])
        ->whereIn('operation', ['enable', 'confirm', 'disable', 'recovery'])->name('account.security.update');
});

Route::middleware(['web', 'auth', 'module.active:Core', 'can:panel.access'])
    ->prefix('panel')->name('panel.')->group(function (): void {
        Route::get('/', FoundationDashboard::class)->name('dashboard');
        Route::get('/parties', PartiesPage::class)->name('parties');
        Route::get('/parties/create', PartyEditor::class)->name('parties.create');
        Route::get('/parties/export', [PartyOutputController::class, 'output'])->defaults('format', 'export')->name('parties.export');
        Route::get('/parties/print', [PartyOutputController::class, 'output'])->defaults('format', 'print')->name('parties.print');
        Route::get('/parties/{partyId}/edit', PartyEditor::class)->whereNumber('partyId')->defaults('editing', true)->name('parties.edit');
        Route::get('/parties/{partyId}/avatar', [PartyOutputController::class, 'avatar'])->whereNumber('partyId')->name('parties.avatar');
        Route::get('/parties/{partyId}/files/{fileId}', [PartyOutputController::class, 'download'])->whereNumber(['partyId', 'fileId'])->name('parties.files.download');
        Route::get('/parties/{partyId}/add-customer', PartyEditor::class)->whereNumber('partyId')->name('parties.add-customer');
        Route::get('/parties/{partyId}', PartyProfilePage::class)->whereNumber('partyId')->name('parties.show');
        Route::get('/settings', BusinessSettingsPage::class)->middleware('can:settings.manage')->name('settings');
        Route::get('/settings/sms', SmsSettingsPage::class)->middleware('can:settings.manage')->name('settings.sms');
        Route::get('/staff', StaffPage::class)->middleware('can:users.manage')->name('staff');
        Route::get('/modules', fn (ModuleAccess $modules) => view('core::modules', [
            'modules' => $modules->definitions(),
        ]))->middleware('can:modules.manage')->name('modules');
    });
