<?php

use Illuminate\Support\Facades\Route;
use Modules\Sales\Http\Controllers\DownloadTransferAttachmentController;
use Modules\Sales\Http\Controllers\ExportInvoiceArchiveController;
use Modules\Sales\Http\Controllers\ExportSalesReportController;
use Modules\Sales\Http\Controllers\PrintInvoiceArchiveController;
use Modules\Sales\Http\Controllers\PrintInvoiceController;
use Modules\Sales\Http\Controllers\PrintTransferDocumentController;
use Modules\Sales\Http\Controllers\SalesDashboardOutputController;
use Modules\Sales\Livewire\InvoiceDetail;
use Modules\Sales\Livewire\InvoiceWorkspace;
use Modules\Sales\Livewire\SalesDashboardPage;
use Modules\Sales\Livewire\SalesPage;
use Modules\Sales\Livewire\TransfersPage;

Route::middleware(['web', 'auth', 'can:panel.access', 'module.active:Sales', 'can:sales.view'])->group(function () {
    Route::get('/panel/reports', SalesDashboardPage::class)->name('panel.reports');
    Route::get('/panel/reports/export', ExportSalesReportController::class)->name('panel.reports.export');
    Route::get('/panel/reports/dashboard/export', SalesDashboardOutputController::class)->name('panel.reports.dashboard.export');
    Route::get('/panel/reports/dashboard/print', SalesDashboardOutputController::class)->name('panel.reports.dashboard.print');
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

Route::middleware(['web', 'auth', 'can:panel.access', 'module.active:Sales', 'can:sales.manage'])
    ->get('/panel/sales/create', InvoiceWorkspace::class)->name('panel.sales.create');

Route::middleware(['web', 'auth', 'can:panel.access', 'module.active:Sales', 'can:sales.manage'])
    ->get('/panel/sales/export', ExportInvoiceArchiveController::class)->name('panel.sales.export');

Route::middleware(['web', 'auth', 'can:panel.access', 'module.active:Sales', 'can:sales.manage'])
    ->get('/panel/sales/print-list', PrintInvoiceArchiveController::class)->name('panel.sales.print-list');

Route::middleware(['web', 'auth', 'can:panel.access', 'module.active:Sales', 'can:sales.view'])->group(function (): void {
    Route::get('/panel/sales/{saleId}', InvoiceDetail::class)->whereNumber('saleId')->name('panel.sales.show');
    Route::get('/panel/sales/{saleId}/print', PrintInvoiceController::class)->whereNumber('saleId')->name('panel.sales.print');
});
