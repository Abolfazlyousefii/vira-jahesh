<?php

use Illuminate\Support\Facades\Route;
use Modules\Sales\Http\Controllers\DownloadTransferAttachmentController;
use Modules\Sales\Http\Controllers\ExportInvoiceArchiveController;
use Modules\Sales\Http\Controllers\ExportSalesReportController;
use Modules\Sales\Http\Controllers\PrintInvoiceArchiveController;
use Modules\Sales\Http\Controllers\PrintInvoiceController;
use Modules\Sales\Http\Controllers\PrintPickingSheet;
use Modules\Sales\Http\Controllers\PrintProforma;
use Modules\Sales\Http\Controllers\PrintTransferDocumentController;
use Modules\Sales\Http\Controllers\SalesDashboardOutputController;
use Modules\Sales\Livewire\FulfillmentDesk;
use Modules\Sales\Livewire\InvoiceDetail;
use Modules\Sales\Livewire\InvoiceWorkspace;
use Modules\Sales\Livewire\MyInvoices;
use Modules\Sales\Livewire\ProformaDesk;
use Modules\Sales\Livewire\SalesDashboardPage;
use Modules\Sales\Livewire\SalesPage;
use Modules\Sales\Livewire\TransfersPage;
use Modules\Sales\Support\FulfillmentAccess;

Route::middleware(['web', 'auth', 'can:panel.access', 'module.active:Sales'])->group(function (): void {
    Route::get('/panel/sales/fulfillment/finance', ProformaDesk::class)->defaults('finance', true)->name('panel.fulfillment.finance');
    Route::get('/panel/sales/fulfillment/finance/previous', FulfillmentDesk::class)->defaults('desk', 'finance')->name('panel.fulfillment.finance.previous');
    Route::get('/panel/sales/fulfillment/finance/{id}/print', PrintProforma::class)->defaults('finance', true)->whereNumber('id')->name('panel.fulfillment.finance.print');
    Route::get('/panel/inventory/fulfillment/picking', FulfillmentDesk::class)->defaults('desk', 'picking')->name('panel.fulfillment.picking');
    Route::get('/panel/inventory/fulfillment/dispatch', FulfillmentDesk::class)->defaults('desk', 'dispatch')->name('panel.fulfillment.dispatch');
    foreach (['packing', 'shipping'] as $stage) {
        Route::get('/panel/inventory/fulfillment/'.$stage, function () use ($stage) {
            FulfillmentAccess::check($stage);

            return redirect()->route('panel.fulfillment.dispatch', ['stage' => $stage]);
        })->name('panel.fulfillment.'.$stage);
    }
    Route::get('/panel/inventory/fulfillment/picking/{orderId}/print', PrintPickingSheet::class)
        ->whereNumber('orderId')->name('panel.fulfillment.print');
});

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
    Route::get('/panel/sales/mine', MyInvoices::class)->name('panel.sales.mine');
    Route::get('/panel/sales/proformas', ProformaDesk::class)->name('panel.sales.proformas');
    Route::get('/panel/sales/proformas/{id}/print', PrintProforma::class)->whereNumber('id')->name('panel.sales.proformas.print');
    Route::get('/panel/sales/in-progress', MyInvoices::class)->defaults('inProgress', true)->name('panel.sales.in-progress');
    Route::get('/panel/sales/{saleId}', InvoiceDetail::class)->whereNumber('saleId')->name('panel.sales.show');
    Route::get('/panel/sales/{saleId}/print', PrintInvoiceController::class)->whereNumber('saleId')->name('panel.sales.print');
});
