<?php

namespace Modules\Sales\Actions;

use App\Support\ModuleAccess;
use Illuminate\Database\Eloquent\Builder;
use Modules\Core\Support\SalesResponsibilityAccess;
use Modules\Core\Support\WorkspaceAccess;
use Modules\Sales\Models\TransferDocument;

final class TransferDocumentDirectory
{
    public function canBrowse(): bool
    {
        $user = auth()->user();
        if (! $user || ! $user->is_active || ! $user->can('panel.access') || ! $user->can('customers.view')
            || ! app(ModuleAccess::class)->available('Sales')) {
            return false;
        }

        if ($user->hasRole('owner')) {
            return true;
        }

        $access = app(SalesResponsibilityAccess::class);
        $employee = $access->employee();

        return $employee !== null && $employee->is_active
            && ($access->isManagement($employee) || $access->isSeller($employee));
    }

    public function check(): void
    {
        WorkspaceAccess::check('Customers', 'customers.view');
        abort_unless(app(ModuleAccess::class)->available('Sales'), 404);
        abort_unless($this->canBrowse(), 403);
    }

    public function query(): Builder
    {
        $this->check();
        $query = TransferDocument::query()->whereIn('type', [TransferDocument::TYPE_CUSTOMERS, TransferDocument::TYPE_SALES]);
        if (! auth()->user()->can('sales.view')) {
            $query->where('type', TransferDocument::TYPE_CUSTOMERS);
        }

        $access = app(SalesResponsibilityAccess::class);
        $employee = $access->employee();
        if (auth()->user()->hasRole('owner') || ($employee && $access->isManagement($employee))) {
            return $query;
        }

        $id = $employee->id;
        $foreign = fn ($items) => $items->where(fn ($row) => $row->whereNull('from_employee_id')->orWhere('from_employee_id', '!=', $id));

        // The same whole-document privacy boundary as attachment downloads.
        return $query->where(fn ($visible) => $visible->where('to_employee_id', $id)
            ->orWhere(fn ($source) => $source->where('type', TransferDocument::TYPE_CUSTOMERS)
                ->whereHas('customers')->whereDoesntHave('customers', $foreign))
            ->orWhere(fn ($source) => $source->where('type', TransferDocument::TYPE_SALES)
                ->whereHas('sales')->whereDoesntHave('sales', $foreign)));
    }

    public function find(int $id): TransferDocument
    {
        $document = $this->query()->findOrFail($id);
        app(TransferDocumentAccess::class)->checkDownload($document);
        $document->load(['creator:id,name', 'attachments']);

        return $document->load($document->type === TransferDocument::TYPE_CUSTOMERS
            ? ['customers.customer:id,name']
            : ['sales.sale:id,customer_name']);
    }
}
