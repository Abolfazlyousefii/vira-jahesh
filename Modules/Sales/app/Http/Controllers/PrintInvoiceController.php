<?php

namespace Modules\Sales\Http\Controllers;

use Illuminate\Http\Request;
use Modules\Core\Models\BusinessSetting;
use Modules\Sales\Models\Sale;

final class PrintInvoiceController
{
    public function __invoke(Request $request, int $saleId)
    {
        $sale = Sale::visible()->with(['issuer:id,name', 'assignedEmployee:id,name', 'items.returns'])->findOrFail($saleId);
        if ($request->has('layout')) {
            return redirect()->route('panel.sales.print', $saleId);
        }

        return response()->view('sales::print.invoice', ['sale' => $sale, 'business' => BusinessSetting::find(1)])
            ->header('Cache-Control', 'no-store, private');
    }
}
