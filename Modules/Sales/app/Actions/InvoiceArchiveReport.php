<?php

namespace Modules\Sales\Actions;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Modules\Sales\Models\Sale;

final class InvoiceArchiveReport
{
    public function query(Request $request): Builder
    {
        $directory = app(InvoiceArchiveQuery::class);
        $filters = $directory->filters($request->query());
        validator($filters, array_fill_keys(array_keys($filters), 'nullable|string|max:160'), [], array_fill_keys(array_keys($filters), 'فیلتر فاکتورها'))->validate();

        return $directory->order($directory->apply(Sale::visible(), $filters), $filters['invoiceSort'] ?? 'newest')
            ->with(['issuer:id,name', 'assignedEmployee:id,name'])->withSum('returns as refunded_toman', 'refund_toman');
    }
}
