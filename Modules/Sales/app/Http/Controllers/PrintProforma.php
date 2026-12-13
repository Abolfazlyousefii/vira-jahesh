<?php

namespace Modules\Sales\Http\Controllers;

use Illuminate\View\View;
use Modules\Sales\Support\ProformaAccess;

final class PrintProforma
{
    public function __invoke(int $id, bool $finance = false): View
    {
        return view('sales::print.proforma', [
            'document' => ProformaAccess::forPrint($id, $finance),
            'backUrl' => route($finance ? 'panel.fulfillment.finance' : 'panel.sales.proformas', ['document' => $id]),
        ]);
    }
}
