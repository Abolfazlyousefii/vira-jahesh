<?php

use Illuminate\Support\Facades\Route;
use Modules\Sales\Http\Controllers\DownloadTransferAttachmentController;
use Modules\Sales\Http\Controllers\ExportSalesReportController;
use Modules\Sales\Http\Controllers\PrintTransferDocumentController;
use Modules\Sales\Livewire\ReportsPage;
use Modules\Sales\Livewire\SalesPage;
use Modules\Sales\Livewire\TransfersPage;

Route::middleware(['web', 'auth', 'can:panel.access', 'module.active:Sales', 'can:sales.view'])->group(function () {
    Route::get('/panel/reports', ReportsPage::class)->name('panel.reports');
    Route::get('/panel/reports/export', ExportSalesReportController::class)->name('panel.reports.export');
});

Route::middleware(['web', 'auth', 'can:panel.access', 'module.active:Sales', 'can:sales.view'])
    ->get('/panel/sales', SalesPage::class)
    ->name('panel.sales');

Route::middleware(['web', 'auth', 'can:panel.access', 'module.active:Sales', 'can:customers.view'])
    ->get('/panel/customers/transfers/{documentId}/attachments/{attachmentId}', DownloadTransferAttachmentController::class)
    ->whereNumber(['documentId', 'attachmentId'])->name('panel.transfers.attachments.download');

Route::middleware(['web', 'auth', 'can:panel.access', 'module.active:Sales', 'can:customers.view'])->group(function () {
    Route::get('/panel/customers/transfers', TransfersPage::class)->name('panel.customers.transfers');
    Route::get('/panel/customers/transfers/{documentId}/print', PrintTransferDocumentController::class)
        ->whereNumber('documentId')->name('panel.customers.transfers.print');
});
