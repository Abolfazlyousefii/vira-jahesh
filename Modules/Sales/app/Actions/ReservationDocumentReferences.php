<?php

namespace Modules\Sales\Actions;

use App\Support\ModuleAccess;
use Modules\Sales\Models\Proforma;
use Modules\Sales\Support\ProformaAccess;

final class ReservationDocumentReferences
{
    public function visibleFor(array $sources): array
    {
        if ($sources === [] || ! auth()->user()?->can('sales.view') || ! app(ModuleAccess::class)->available('Sales')) {
            return [];
        }
        ProformaAccess::checkSales();

        return Proforma::visible()->whereIn('reservation_source', $sources)->get(['id', 'reservation_source'])
            ->mapWithKeys(fn (Proforma $proforma) => [$proforma->reservation_source => [
                'number' => $proforma->number,
                'url' => route('panel.sales.proformas', ['document' => $proforma->id]),
            ]])->all();
    }
}
