<?php

use Illuminate\Support\Facades\Route;
use Modules\Customers\Http\Controllers\CustomerOutputController;
use Modules\Customers\Livewire\CustomerProfilePage;
use Modules\Customers\Livewire\CustomersPage;

Route::middleware(['web', 'auth', 'can:panel.access', 'module.active:Customers', 'can:customers.view'])
    ->get('/panel/customers/{customerId}', CustomerProfilePage::class)->whereNumber('customerId')->name('panel.customers.show');

Route::middleware(['web', 'auth', 'can:panel.access', 'module.active:Customers', 'can:customers.view'])
    ->get('/panel/customers', CustomersPage::class)
    ->name('panel.customers');

Route::middleware(['web', 'auth', 'can:panel.access', 'module.active:Customers', 'can:customers.view'])->group(function (): void {
    Route::get('/panel/customers/export', CustomerOutputController::class)->defaults('format', 'export')->name('panel.customers.export');
    Route::get('/panel/customers/print', CustomerOutputController::class)->defaults('format', 'print')->name('panel.customers.print');
});
