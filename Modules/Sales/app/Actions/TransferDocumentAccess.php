<?php

namespace Modules\Sales\Actions;

use App\Support\ModuleAccess;
use Illuminate\Database\Eloquent\Builder;
use Modules\Core\Support\SalesResponsibilityAccess;
use Modules\Core\Support\WorkspaceAccess;
use Modules\Sales\Models\TransferDocument;

final class TransferDocumentAccess
{
    public function checkDownload(TransferDocument $document): void
    {
        WorkspaceAccess::check('Customers', 'customers.view');
        abort_unless(app(ModuleAccess::class)->available('Sales'), 404);
        if ($document->type === TransferDocument::TYPE_SALES) {
            WorkspaceAccess::check('Sales', 'sales.view');
        }
        abort_unless(in_array($document->type, [TransferDocument::TYPE_CUSTOMERS, TransferDocument::TYPE_SALES], true), 404);
        abort_unless(app(TransferDocumentDirectory::class)->canBrowse(), 403);

        abort_unless($this->scope(TransferDocument::query())->whereKey($document->id)->exists(), 403);
    }

    /** A whole document is visible to its destination or to all of its source owners. */
    public function scope(Builder $query): Builder
    {
        $ids = app(SalesResponsibilityAccess::class)->employeeIds();
        if ($ids === null) {
            return $query;
        }
        $foreign = fn ($items) => $items->where(fn ($row) => $row->whereNull('from_employee_id')->orWhereNotIn('from_employee_id', $ids));

        return $query->where(fn ($visible) => $visible->whereIn('to_employee_id', $ids)
            ->orWhere(fn ($source) => $source->where('type', TransferDocument::TYPE_CUSTOMERS)->whereHas('customers')->whereDoesntHave('customers', $foreign))
            ->orWhere(fn ($source) => $source->where('type', TransferDocument::TYPE_SALES)->whereHas('sales')->whereDoesntHave('sales', $foreign)));
    }
}
