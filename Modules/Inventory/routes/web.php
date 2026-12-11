<?php

use Illuminate\Support\Facades\Route;
use Modules\Inventory\Http\Controllers\WarehouseDocumentController;
use Modules\Inventory\Livewire\WarehouseDocumentEditor;
use Modules\Inventory\Livewire\WarehouseWorkspacePage;

Route::middleware(['web', 'auth', 'can:panel.access', 'module.active:Inventory', 'can:inventory.view'])->group(function (): void {
    Route::get('/panel/inventory', WarehouseWorkspacePage::class)->name('panel.inventory');
    Route::get('/panel/inventory/documents', WarehouseWorkspacePage::class)->defaults('archive', true)->name('panel.inventory.documents');
    Route::get('/panel/inventory/documents/create', WarehouseDocumentEditor::class)->middleware('can:inventory.manage')->name('panel.inventory.documents.create');
    Route::get('/panel/inventory/documents/print-list', [WarehouseDocumentController::class, 'printList'])->name('panel.inventory.documents.print-list');
    Route::get('/panel/inventory/documents/{documentId}/edit', WarehouseDocumentEditor::class)->whereNumber('documentId')->middleware('can:inventory.manage')->name('panel.inventory.documents.edit');
    Route::get('/panel/inventory/documents/{source}/{documentId}/print', WarehouseDocumentController::class)->whereNumber('documentId')->name('panel.inventory.documents.print');
    Route::get('/panel/inventory/documents/{source}/{documentId}', WarehouseDocumentController::class)->whereNumber('documentId')->name('panel.inventory.documents.show');
});
