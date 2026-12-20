<?php

namespace Modules\Sales\Livewire;

use App\Support\ModuleAccess;
use Livewire\Attributes\Locked;
use Modules\Core\Support\WorkspaceAccess;
use Modules\Customers\Actions\CustomerDirectory;
use Modules\Sales\Actions\FulfillInvoice;
use Modules\Sales\Actions\InvoiceAccounting;
use Modules\Sales\Actions\InvoiceFulfillmentHistory;
use Modules\Sales\Models\Proforma;
use Modules\Sales\Support\FulfillmentAccess;

class InvoiceDetail extends SalesPage
{
    #[Locked]
    public string $backRoute = 'panel.sales';

    public function mount(?int $saleId = null): void
    {
        parent::mount();
        $this->backRoute = match (request()->query('from')) {
            'mine' => 'panel.sales.mine',
            'in-progress' => FulfillmentAccess::available() ? 'panel.sales.in-progress' : 'panel.sales.mine',
            'proforma' => 'panel.sales.proformas',
            default => 'panel.sales',
        };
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
        $tracking = FulfillmentAccess::available();
        $sale = $this->saleQuery()->with(['issuer:id,name', 'assignedEmployee:id,name', 'items.returns.user', 'fulfillmentOrder:id,sale_id,status,history,dispatch_document_id', 'proforma:id,sale_id'])
            ->findOrFail($this->selectedSaleId);
        $returnLine = $sale->items->firstWhere('id', $this->returnItemId);
        $quantity = WorkspaceAccess::digits($this->returnQuantity);
        $validQuantity = $returnLine && ctype_digit($quantity) && strlen($quantity) <= 7 && (int) $quantity >= 1
            && (int) $quantity <= $returnLine->quantity - $returnLine->returned_quantity
            && $returnLine->unit_price_toman <= intdiv(PHP_INT_MAX, (int) $quantity);
        $returns = $sale->items->flatMap(fn ($line) => $line->returns->map(fn ($return) => ['line' => $line, 'return' => $return]))
            ->sortByDesc(fn ($entry) => $entry['return']->id)->values();

        return view('sales::livewire.invoice-detail', [
            'saleJournal' => InvoiceAccounting::journal($sale->id),
            'settlement' => InvoiceAccounting::settlements([$sale->id])[$sale->id] ?? null,
            'selectedSale' => $sale,
            'fulfillmentStatus' => $tracking ? (FulfillInvoice::LABELS[$sale->fulfillmentOrder?->status] ?? null) : null,
            'fulfillmentHistory' => app(InvoiceFulfillmentHistory::class)->entries($sale, $tracking),
            'canReturn' => $sale->payment_method !== 'terms' && (! $sale->proforma || $sale->fulfillmentOrder?->status === 'shipped'),
            'canOpenProforma' => $sale->proforma && Proforma::visible()->whereKey($sale->proforma->id)->exists(),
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
