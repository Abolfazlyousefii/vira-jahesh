<?php

namespace Modules\Core\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Core\Models\Party;
use Modules\Core\Support\WorkspaceAccess;
use Modules\Inventory\Actions\SaveSupplier;
use Modules\Inventory\Models\Supplier;

final class AttachPartySupplier
{
    public function handle(int $partyId): Supplier
    {
        WorkspaceAccess::check('Customers', 'customers.view');
        WorkspaceAccess::check('Customers', 'customers.manage');
        WorkspaceAccess::check('Inventory', 'inventory.view');
        WorkspaceAccess::check('Inventory', 'inventory.manage');

        return DB::transaction(fn () => app(SaveSupplier::class)->attach(Party::lockForUpdate()->findOrFail($partyId)), 3);
    }
}
