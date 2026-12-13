<?php

namespace Modules\Sales\Http\Controllers;

use Modules\Sales\Models\FulfillmentOrder;
use Modules\Sales\Support\FulfillmentAccess;

final class PrintPickingSheet
{
    public function __invoke(int $orderId)
    {
        FulfillmentAccess::check('picking');
        $order = FulfillmentOrder::with(['sale.warehouse:id,name', 'lines.item'])
            ->whereIn('status', ['ready', 'collecting', 'packing', 'shipping', 'shipped'])->findOrFail($orderId);

        return response()->view('sales::print.picking-sheet', compact('order'))->header('Cache-Control', 'no-store, private');
    }
}
