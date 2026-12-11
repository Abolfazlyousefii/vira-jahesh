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

        return app(TransferDocumentAccess::class)->scope($query);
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
