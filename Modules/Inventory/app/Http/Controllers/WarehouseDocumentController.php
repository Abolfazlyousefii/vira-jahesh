<?php

namespace Modules\Inventory\Http\Controllers;

use Modules\Inventory\Actions\WarehouseDocumentDirectory;

final class WarehouseDocumentController
{
    public function printList()
    {
        $filters = request()->only(['kind', 'warehouse', 'status', 'from', 'to', 'search']);
        $query = app(WarehouseDocumentDirectory::class)->query($filters);
        abort_if((clone $query)->count() > 10000, 422, 'برای چاپ، بازه یا فیلترها را محدود کنید؛ حداکثر ۱۰ هزار حواله در هر خروجی.');
        $documents = $query->orderByDesc('created_at')->orderBy('source')->orderByDesc('id')->get();
        $types = WarehouseDocumentDirectory::TYPES;

        return response()->view('inventory::print.archive', compact('documents', 'filters', 'types'))->header('Cache-Control', 'private, no-store');
    }

    public function __invoke(string $source, int $documentId)
    {
        $detail = app(WarehouseDocumentDirectory::class)->find($source, $documentId);

        return response()->view(request()->routeIs('panel.inventory.documents.print') ? 'inventory::print.document' : 'inventory::document', compact('detail'))->header('Cache-Control', 'private, no-store');
    }
}
