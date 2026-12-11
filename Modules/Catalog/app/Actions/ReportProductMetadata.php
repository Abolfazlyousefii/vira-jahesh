<?php

namespace Modules\Catalog\Actions;

use Modules\Catalog\Models\Product;
use Modules\Core\Support\WorkspaceAccess;

final class ReportProductMetadata
{
    public function handle(array $ids)
    {
        WorkspaceAccess::check('Sales', 'sales.view');

        return Product::whereIn('id', $ids)->with('group:id,name,sku')->get(['id', 'group_id', 'category', 'unit', 'color', 'size', 'options'])->keyBy('id');
    }
}
