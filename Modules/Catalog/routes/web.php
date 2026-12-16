<?php

use Illuminate\Support\Facades\Route;
use Modules\Catalog\Http\Controllers\CatalogOutputController;
use Modules\Catalog\Livewire\CatalogSettingsPage;
use Modules\Catalog\Livewire\ProductOperationPage;
use Modules\Catalog\Livewire\ProductsPage;

Route::middleware(['web', 'auth', 'can:panel.access', 'module.active:Catalog', 'can:catalog.view'])
    ->group(function (): void {
        if (app()->environment('local', 'testing')) {
            Route::get('/panel/catalog/preview', function () {
                abort_unless(app()->environment('local', 'testing'), 404);

                return view('catalog::preview.index');
            })->middleware('can:catalog.manage')->name('panel.catalog.preview');
        }

        Route::get('/panel/settings/catalog', CatalogSettingsPage::class)->middleware(['can:settings.manage', 'can:catalog.manage'])->name('panel.goods-settings');
        Route::get('/panel/catalog/{product}/{operation}', ProductOperationPage::class)->whereNumber('product')->where('operation', 'ledger|count|transfer|block|sale|archive')->name('panel.catalog.operation');
        Route::get('/panel/catalog/output', CatalogOutputController::class)->middleware('can:catalog.manage')->name('panel.catalog.output');
        Route::get('/panel/catalog/{product}/edit', ProductsPage::class)->whereNumber('product')->middleware('can:catalog.manage')->name('panel.catalog.edit');
        Route::get('/panel/catalog/{product}/copy', ProductsPage::class)->whereNumber('product')->middleware('can:catalog.manage')->name('panel.catalog.copy');
        Route::get('/panel/catalog/create', ProductsPage::class)
            ->name('panel.catalog.create');

        Route::get('/panel/catalog', ProductsPage::class)
            ->name('panel.catalog');
    });
