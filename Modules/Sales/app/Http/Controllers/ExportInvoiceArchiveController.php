<?php

namespace Modules\Sales\Http\Controllers;

use Illuminate\Http\Request;
use Modules\Sales\Actions\InvoiceArchiveReport;
use Modules\Sales\Actions\InvoiceArchiveWorkbook;

final class ExportInvoiceArchiveController
{
    public function __invoke(Request $request, InvoiceArchiveReport $report, InvoiceArchiveWorkbook $workbook)
    {
        $path = $workbook->create($report->query($request));

        return response()->streamDownload(function () use ($path): void {
            try {
                readfile($path);
            } finally {
                unlink($path);
            }
        }, 'vira-invoices-'.gmdate('Ymd-His').'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
