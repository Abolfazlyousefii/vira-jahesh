<?php

namespace Modules\Sales\Support;

use Modules\Core\Support\WorkspaceAccess;
use Modules\Sales\Models\Proforma;

final class ProformaAccess
{
    public static function startsNew(): bool
    {
        return (bool) config('vira.proformas.enabled') && FulfillmentAccess::available();
    }

    public static function checkSales(bool $write = false): void
    {
        WorkspaceAccess::check('Sales', $write ? 'sales.manage' : 'sales.view');
    }

    public static function forPrint(int $id, bool $finance): Proforma
    {
        if ($finance) {
            FulfillmentAccess::check('finance');

            return Proforma::where('status', '!=', 'draft')->whereNotNull('reservation_source')->findOrFail($id);
        }
        self::checkSales();

        return Proforma::visible()->findOrFail($id);
    }
}
