<?php

use Illuminate\Support\Facades\Route;
use Modules\Catalog\Http\Controllers\CatalogOutputController;
use Modules\Catalog\Livewire\ProductOperationPage;
use Modules\Catalog\Livewire\ProductsPage;

Route::middleware(['web', 'auth', 'can:panel.access', 'module.active:Catalog', 'can:catalog.view'])
    ->group(function (): void {
        Route::get('/panel/catalog/{product}/{operation}', ProductOperationPage::class)->whereNumber('product')->where('operation', 'ledger|count|transfer|block|sale|archive')->name('panel.catalog.operation');
        Route::get('/panel/catalog/output', CatalogOutputController::class)->middleware('can:catalog.manage')->name('panel.catalog.output');
        Route::get('/panel/catalog/{product}/edit', ProductsPage::class)->whereNumber('product')->middleware('can:catalog.manage')->name('panel.catalog.edit');
        Route::get('/panel/catalog/{product}/copy', ProductsPage::class)->whereNumber('product')->middleware('can:catalog.manage')->name('panel.catalog.copy');
        Route::get('/panel/catalog/create', ProductsPage::class)
            ->name('panel.catalog.create');

        Route::get('/panel/catalog', ProductsPage::class)
            ->name('panel.catalog');
    });
