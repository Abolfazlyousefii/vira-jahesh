<?php

namespace Modules\Inventory\Actions;

use Illuminate\Database\Query\Builder;
use Modules\Core\Support\WorkspaceAccess;
use Modules\Inventory\Models\Warehouse;

final class ReportWarehouses
{
    public function handle(?Builder $allowedIds = null)
    {
        WorkspaceAccess::check('Sales', 'sales.view');

        return Warehouse::query()->when($allowedIds !== null, fn ($q) => $q->whereIn('id', $allowedIds))->orderBy('name')->get(['id', 'name']);
    }
}
