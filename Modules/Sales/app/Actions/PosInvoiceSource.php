<?php

namespace Modules\Sales\Actions;

use Illuminate\Support\Collection;
use Modules\Core\Support\WorkspaceAccess;
use Modules\Customers\Models\Customer;
use Modules\Sales\Models\Sale;

final class PosInvoiceSource
{
    public static function pending(array $ids): Collection
    {
        WorkspaceAccess::check('Sales', 'sales.view');

        return Sale::visible()->where('channel', 'pos')->whereIntegerInRaw('sales.id', $ids)
            ->with('issuer:id,name')->withSum('returns as returned', 'refund_toman')->orderBy('sales.id')
            ->get()->map(fn (Sale $sale) => [
                'id' => $sale->id, 'invoice' => $sale->invoice_number, 'customer' => $sale->customer_name,
                'cashier' => $sale->issuer?->name, 'method' => $sale->payment_method, 'amount' => $sale->total_toman,
                'returned' => (int) $sale->returned,
            ]);
    }

    /** Preview and approval both resolve the invoice through the current seller scope. */
    public static function snapshot(int $id, bool $lock): array
    {
        WorkspaceAccess::check('Sales', 'sales.view');
        $sale = Sale::visible()->where('channel', 'pos')->when($lock, fn ($q) => $q->lockForUpdate())->find($id);
        abort_unless($sale, 404);
        $party = $sale->customer_id ? Customer::whereKey($sale->customer_id)
            ->when($lock, fn ($q) => $q->lockForUpdate())->value('party_id') : null;
        // A refund updates the item under lock. Never let it silently change an approved gross preview.
        if ($lock) {
            $sale->items()->orderBy('id')->lockForUpdate()->get(['id']);
        }
        $returned = $sale->returns()->when($lock, fn ($q) => $q->lockForUpdate())->get(['refund_toman'])->sum('refund_toman');

        return [
            'source' => 'pos', 'id' => $sale->id, 'invoice' => $sale->invoice_number,
            'customer' => $sale->customer_id, 'party' => $party, 'amount' => $sale->total_toman,
            'method' => $sale->payment_method, 'received' => $sale->received_toman,
            'returned' => (int) $returned, 'date' => $sale->created_at->setTimezone('Asia/Tehran')->toDateString(),
        ];
    }
}
