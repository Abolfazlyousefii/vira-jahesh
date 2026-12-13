<?php

use Illuminate\Support\Facades\Route;
use Modules\Inventory\Actions\WarehouseDocumentDirectory;
use Modules\Inventory\Http\Controllers\PrintStocktake;
use Modules\Inventory\Http\Controllers\WarehouseDocumentController;
use Modules\Inventory\Livewire\StocktakePage;
use Modules\Inventory\Livewire\WarehouseDocumentEditor;
use Modules\Inventory\Livewire\WarehouseReservationsPage;
use Modules\Inventory\Livewire\WarehouseSettingsPage;
use Modules\Inventory\Livewire\WarehouseWorkspacePage;

Route::middleware(['web', 'auth', 'can:panel.access', 'module.active:Inventory'])->prefix('/panel/inventory/stocktakes')->name('panel.inventory.stocktakes')->group(function (): void {
    Route::get('/', StocktakePage::class);
    Route::get('/create', StocktakePage::class)->defaults('editor', true)->name('.create');
    Route::get('/{stocktake}/print', PrintStocktake::class)->whereNumber('stocktake')->name('.print');
    Route::get('/{stocktake}', StocktakePage::class)->whereNumber('stocktake')->name('.show');
});

Route::middleware(['web', 'auth', 'can:panel.access', 'module.active:Inventory', 'can:inventory.view'])->group(function (): void {
    Route::get('/panel/inventory', WarehouseWorkspacePage::class)->name('panel.inventory');
    Route::get('/panel/inventory/reservations', WarehouseReservationsPage::class)->name('panel.inventory.reservations');
    Route::get('/panel/inventory/types', [WarehouseDocumentController::class, 'archive'])->name('panel.inventory.types');
    Route::prefix('/panel/inventory/types/{documentKind}')->where(['documentKind' => implode('|', array_keys(WarehouseDocumentDirectory::ARCHIVE_TYPES))])->group(function (): void {
        Route::get('/', WarehouseWorkspacePage::class)->name('panel.inventory.types.show');
        Route::get('/print-list', [WarehouseDocumentController::class, 'printList'])->name('panel.inventory.types.print-list');
        Route::get('/csv', [WarehouseDocumentController::class, 'csv'])->name('panel.inventory.types.csv');
    });
    Route::get('/panel/inventory/purchases', WarehouseWorkspacePage::class)->defaults('purchases', true)->name('panel.inventory.purchases');
    Route::get('/panel/inventory/documents', WarehouseWorkspacePage::class)->name('panel.inventory.documents');
    Route::get('/panel/inventory/documents/create', WarehouseDocumentEditor::class)->middleware('can:inventory.manage')->name('panel.inventory.documents.create');
    Route::get('/panel/inventory/documents/print-list', [WarehouseDocumentController::class, 'printList'])->name('panel.inventory.documents.print-list');
    Route::get('/panel/inventory/documents/csv', [WarehouseDocumentController::class, 'csv'])->name('panel.inventory.documents.csv');
    Route::get('/panel/inventory/documents/{documentId}/edit', WarehouseDocumentEditor::class)->whereNumber('documentId')->middleware('can:inventory.manage')->name('panel.inventory.documents.edit');
    Route::get('/panel/inventory/documents/{source}/{documentId}/print', WarehouseDocumentController::class)->whereNumber('documentId')->name('panel.inventory.documents.print');
    Route::get('/panel/inventory/documents/{source}/{documentId}', WarehouseDocumentController::class)->whereNumber('documentId')->name('panel.inventory.documents.show');
    Route::middleware(['can:settings.manage', 'can:inventory.manage'])->prefix('/panel/settings/warehouses')->group(function (): void {
        Route::get('/', WarehouseSettingsPage::class)->name('panel.warehouse-settings');
        Route::get('/create', WarehouseSettingsPage::class)->defaults('editor', true)->name('panel.warehouse-settings.create');
        Route::get('/{warehouseId}/edit', WarehouseSettingsPage::class)->whereNumber('warehouseId')->defaults('editor', true)->name('panel.warehouse-settings.edit');
    });
});
