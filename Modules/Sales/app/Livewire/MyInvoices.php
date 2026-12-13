<?php

namespace Modules\Sales\Livewire;

use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Locked;
use Modules\Core\Livewire\WorkspacePage;
use Modules\Sales\Actions\FulfillInvoice;
use Modules\Sales\Actions\InvoiceArchiveQuery;
use Modules\Sales\Actions\InvoiceFulfillmentHistory;
use Modules\Sales\Actions\MyInvoiceDirectory;
use Modules\Sales\Models\Sale;
use Modules\Sales\Support\FulfillmentAccess;

final class MyInvoices extends WorkspacePage
{
    protected string $module = 'Sales';

    protected string $permission = 'sales.view';

    #[Locked]
    public bool $inProgress = false;

    #[Locked]
    public ?int $invoiceId = null;

    public string $stage = '';

    public function mount(bool $inProgress = false): void
    {
        $this->inProgress = $inProgress;
        parent::mount();
    }

    public function selectInvoice(int $id): void
    {
        $this->invoiceId = (int) $this->invoices()->findOrFail($id)->id;
        $this->dispatch('my-invoice-selected');
    }

    public function updatedSearch(): void
    {
        parent::updatedSearch();
        $this->reset('invoiceId');
    }

    public function updatedStage(): void
    {
        $this->resetPage();
        $this->reset('invoiceId');
    }

    public function render()
    {
        $query = $this->invoices();
        $tracking = FulfillmentAccess::available();
        $archive = app(InvoiceArchiveQuery::class);
        $rows = $archive->apply(clone $query, ['invoiceSearch' => $this->search])
            ->when($this->inProgress && $this->stage !== '', fn (Builder $rows) => $rows
                ->whereHas('fulfillmentOrder', fn (Builder $flow) => $flow->where('status', $this->stage)));
        $selected = $this->invoiceId ? $query->with(['issuer:id,name', 'warehouse:id,name'])->withCount('items')
            ->when($tracking, fn (Builder $query) => $query->with('fulfillmentOrder:id,sale_id,status,history'))
            ->find($this->invoiceId) : null;
        $title = $this->inProgress ? 'فاکتورهای در جریان من' : 'فاکتورهای من';
        $canOpenInvoice = $selected && Sale::visible()->whereKey($selected->id)->exists();
        if ($selected && ! $canOpenInvoice) {
            $selected->load('items');
        }

        return view('sales::livewire.my-invoices', [
            'title' => $title,
            'rows' => $archive->order($rows, 'newest')->paginate(15),
            'selected' => $selected,
            'history' => $selected ? app(InvoiceFulfillmentHistory::class)->entries($selected, $tracking) : [],
            'showTracking' => $tracking,
            'labels' => FulfillInvoice::LABELS,
            'openStates' => FulfillInvoice::OPEN_STATES,
            'canOpenInvoice' => $canOpenInvoice,
        ])->layoutData(['title' => $title]);
    }

    private function invoices(): Builder
    {
        return app(MyInvoiceDirectory::class)->query($this->inProgress);
    }
}
