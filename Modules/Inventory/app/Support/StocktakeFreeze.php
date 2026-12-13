<?php

namespace Modules\Inventory\Support;

use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Modules\Inventory\Models\StocktakeLine;
use Modules\Inventory\Models\StocktakeSession;
use Modules\Inventory\Models\Warehouse;

final class StocktakeFreeze
{
    public function check(int $warehouse, int $product, string $field, ?int $postingSession = null): void
    {
        // Keep existing sessions enforced even when their user interface is turned off.
        if (! Schema::hasTable('stocktake_sessions')) {
            return;
        }

        Warehouse::lockForUpdate()->findOrFail($warehouse);
        $active = StocktakeSession::active()->where('warehouse_id', $warehouse)
            ->when($postingSession !== null, fn ($query) => $query->whereKeyNot($postingSession))
            ->lockForUpdate()->get(['id', 'scope']);

        $session = $active->firstWhere('scope', 'warehouse');
        if (! $session && $active->isNotEmpty()) {
            $line = StocktakeLine::whereIn('stocktake_session_id', $active->modelKeys())
                ->where('product_id', $product)->lockForUpdate()->first(['stocktake_session_id']);
            $session = $line ? $active->find($line->stocktake_session_id) : null;
        }
        if ($session) {
            throw ValidationException::withMessages([$field => 'گردش این کالا تا پایان انبارگردانی '.$session->number.' متوقف است.']);
        }
    }
}
