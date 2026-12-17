<?php

namespace Modules\Sales\Livewire;

use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Modules\Core\Support\WorkspaceAccess;
use Modules\Sales\Actions\InvoiceAccounting;
use Modules\Sales\Actions\ManageProforma;
use Modules\Sales\Models\Proforma;
use Modules\Sales\Models\Sale;
use Modules\Sales\Support\FulfillmentAccess;
use Modules\Sales\Support\ProformaAccess;

#[Layout('components.layouts.panel')]
final class ProformaDesk extends Component
{
    use ReviewsSaleJournal;
    use WithPagination;

    #[Locked]
    public bool $finance = false;

    #[Locked]
    public ?int $documentId = null;

    #[Locked]
    public int $version = 0;

    public string $search = '';

    public bool $archive = false;

    #[Url]
    public bool $drafts = false;

    public string $note = '';

    public string $reference = '';

    public bool $received = false;

    public string $notice = '';

    public function mount(bool $finance = false): void
    {
        $this->finance = $finance;
        $this->guard();
        if ($id = request()->integer('document')) {
            $document = $this->documents()->findOrFail($id);
            $this->archive = $this->finance && $document->current_status !== 'pending';
            $this->documentId = $document->id;
            $this->version = $document->version;
        }
        if (session()->has('proforma_notice')) {
            $this->notice = session('proforma_notice');
        }
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function showArchive(bool $archive): void
    {
        FulfillmentAccess::check('finance');
        abort_unless($this->finance, 403);
        $this->archive = $archive;
        $this->reset('documentId', 'notice', 'terminal', 'postingPreview');
        $this->resetValidation();
        $this->resetPage();
    }

    public function selectDocument(int $id): void
    {
        $this->guard();
        $document = $this->listQuery()->findOrFail($id);
        $this->documentId = $document->id;
        $this->version = $document->version;
        $this->reset('note', 'reference', 'received', 'notice', 'terminal', 'postingPreview');
        $this->resetValidation();
        $this->dispatch('fulfillment-selected');
    }

    protected function pendingSource(): Proforma
    {
        abort_unless($this->finance && ! $this->archive && $this->documentId, 403);

        return $this->listQuery()->where('version', $this->version)->findOrFail($this->documentId);
    }

    public function review(string $decision): void
    {
        abort_unless($this->finance && ! $this->archive && $this->documentId, 403);
        $digest = $this->postingPreview['digest'] ?? null;
        $this->reset('postingPreview');
        $document = app(ManageProforma::class)->review($this->documentId, $this->version, $decision, $this->note, $this->reference, $this->received, $this->terminalId(), $digest);
        $this->archive = true;
        $this->selectDocument($document->id);
        $this->notice = $decision === 'approve' ? 'فاکتور '.Sale::invoiceNumberFor($document->sale_id).' صادر شد و به جمع‌آوری رفت.'
            : 'پیش‌فاکتور تعیین تکلیف شد و موجودی آزاد شد.';
    }

    public function cancel(): void
    {
        abort_unless(! $this->finance && $this->documentId, 403);
        app(ManageProforma::class)->cancel($this->documentId, $this->version);
        $this->selectDocument($this->documentId);
        $this->notice = 'پیش‌فاکتور لغو شد.';
    }

    private function guard(): void
    {
        if ($this->finance) {
            FulfillmentAccess::check('finance');

            return;
        }
        ProformaAccess::checkSales();
    }

    private function documents(): Builder
    {
        return $this->finance ? Proforma::whereNotNull('reservation_source')->where('status', '!=', 'draft') : Proforma::visible();
    }

    private function listQuery(): Builder
    {
        $query = $this->documents();
        if (! $this->finance) {
            return $query->when($this->drafts, fn (Builder $q) => $q->where(fn (Builder $editable) => $editable
                ->whereIn('status', Proforma::EDITABLE)
                ->orWhere(fn (Builder $expired) => $expired->where('status', 'pending')->where('expires_at', '<=', now()))));
        }

        return $this->archive
            ? $query->where(fn (Builder $q) => $q->where('status', '!=', 'pending')->orWhere('expires_at', '<=', now()))
            : $query->where('status', 'pending')->where('expires_at', '>', now());
    }

    public function render()
    {
        $this->guard();
        $search = mb_substr(trim($this->search), 0, 100);
        $number = preg_replace('/^pf-/i', '', WorkspaceAccess::digits($search));
        $documents = $this->listQuery()->when($search !== '', fn (Builder $q) => ctype_digit($number) && strlen($number) < 19
            ? $q->whereKey((int) $number)
            : $q->where('customer_name', 'like', '%'.$search.'%'))
            ->when(! $this->finance && $this->drafts, fn (Builder $q) => $q->latest('updated_at'))->latest('id')->paginate(15);
        $current = $this->documentId ? $this->documents()->find($this->documentId) : null;
        $title = $this->finance ? 'بررسی مالی پیش‌فاکتورها' : 'پیش‌فاکتورها';

        return view('sales::livewire.proforma-desk', [
            'posting' => $this->postingOptions($this->finance && $current?->current_status === 'pending' ? $current : null),
            'saleJournal' => $this->finance ? InvoiceAccounting::journal($current?->sale_id) : null,
            'title' => $title, 'documents' => $documents, 'current' => $current,
            'canReview' => $this->finance && auth()->user()->can('fulfillment-finance.manage') && $current?->current_status === 'pending',
            'canEdit' => ! $this->finance && auth()->user()->can('sales.manage'),
            'canOpenSale' => $current?->sale_id && auth()->user()->can('sales.view') && Sale::visible()->whereKey($current->sale_id)->exists(),
        ])->layoutData(['title' => $title]);
    }
}
