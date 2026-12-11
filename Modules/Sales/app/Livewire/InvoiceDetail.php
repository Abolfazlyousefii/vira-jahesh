<?php

namespace Modules\Sales\Livewire;

use App\Support\ModuleAccess;
use Modules\Core\Support\WorkspaceAccess;
use Modules\Customers\Actions\CustomerDirectory;

class InvoiceDetail extends SalesPage
{
    public function mount(?int $saleId = null): void
    {
        parent::mount();
        $this->selectSale((int) $saleId);
    }

    public function beginReturn(int $itemId): void
    {
        parent::beginReturn($itemId);
        $this->dispatch('invoice-return-open');
    }

    public function cancelReturn(): void
    {
        $this->guard('sales.manage');
        $this->reset('returnItemId', 'returnQuantity', 'returnReason', 'refundMethod', 'refundConfirmed');
        $this->resetValidation();
    }

    public function saveReturn(): void
    {
        parent::saveReturn();
        if ($this->returnCompleted) {
            $this->dispatch('invoice-return-close');
        }
    }

    public function render()
    {
        $this->guard();
        $sale = $this->saleQuery()->with(['issuer:id,name', 'assignedEmployee:id,name', 'items.returns.user'])->findOrFail($this->selectedSaleId);
        $returnLine = $sale->items->firstWhere('id', $this->returnItemId);
        $quantity = WorkspaceAccess::digits($this->returnQuantity);
        $validQuantity = $returnLine && ctype_digit($quantity) && strlen($quantity) <= 7 && (int) $quantity >= 1
            && (int) $quantity <= $returnLine->quantity - $returnLine->returned_quantity
            && $returnLine->unit_price_toman <= intdiv(PHP_INT_MAX, (int) $quantity);
        $returns = $sale->items->flatMap(fn ($line) => $line->returns->map(fn ($return) => ['line' => $line, 'return' => $return]))
            ->sortByDesc(fn ($entry) => $entry['return']->id)->values();

        return view('sales::livewire.invoice-detail', [
            'selectedSale' => $sale,
            'returnLine' => $returnLine,
            'returnPreviewToman' => $validQuantity ? (int) $quantity * $returnLine->unit_price_toman : null,
            'returnHistory' => $returns,
            'refundTotal' => $returns->sum(fn ($entry) => $entry['return']->refund_toman),
            'canOpenCustomerProfile' => $sale->customer_id && auth()->user()->can('customers.view')
                && app(ModuleAccess::class)->available('Customers')
                && app(CustomerDirectory::class)->visible()->whereKey($sale->customer_id)->exists(),
        ])->layoutData(['title' => 'جزئیات فاکتور']);
    }
}
