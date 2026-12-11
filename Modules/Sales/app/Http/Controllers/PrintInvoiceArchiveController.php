<?php

namespace Modules\Sales\Http\Controllers;

use Illuminate\Http\Request;
use Modules\Sales\Actions\InvoiceArchiveReport;

final class PrintInvoiceArchiveController
{
    public function __invoke(Request $request, InvoiceArchiveReport $report)
    {
        $query = $report->query($request);

        return response()->view('sales::print.archive', [
            'sales' => $query->lazy(200),
            'count' => (clone $query)->count(),
            'filtered' => collect($request->only(['invoiceSearch', 'invoiceChannel', 'invoicePayment', 'invoiceReturns', 'invoicePeriod', 'invoiceFrom', 'invoiceTo', 'invoiceCustomerId', 'invoiceSellerId']))->filter()->isNotEmpty(),
        ])->header('Cache-Control', 'no-store, private');
    }
}
