<?php

namespace Modules\Sales\Livewire;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\WithFileUploads;
use Modules\Core\Livewire\WorkspacePage;
use Modules\Core\Models\Employee;
use Modules\Core\Support\SalesResponsibilityAccess;
use Modules\Core\Support\WorkspaceAccess;
use Modules\Customers\Actions\CustomerDirectory;
use Modules\Sales\Actions\RecordTransfer;
use Modules\Sales\Actions\TransferDocumentDirectory;
use Modules\Sales\Models\Sale;

class TransfersPage extends WorkspacePage
{
    use WithFileUploads;

    protected string $module = 'Customers';

    protected string $permission = 'customers.view';

    #[Locked]
    public string $tab = 'documents';

    #[Locked]
    public bool $modalOpen = false;

    #[Locked]
    public array $selected = [];

    #[Locked]
    public ?int $documentId = null;

    public string $sourceId = '';

    public string $targetId = '';

    public string $reason = '';

    public array $files = [];

    public string $documentType = '';

    public string $documentSource = '';

    public string $documentTarget = '';

    #[Locked]
    public int $uploadKey = 0;

    public function mount(): void
    {
        $this->guard();
    }

    protected function guard(?string $permission = null): void
    {
        parent::guard($permission);
        app(TransferDocumentDirectory::class)->check();
    }

    private function canTransfer(): bool
    {
        return app(SalesResponsibilityAccess::class)->canTransfer();
    }

    private function guardTransfer(): void
    {
        $this->guard();
        abort_unless($this->canTransfer(), 403);
        abort_unless(in_array($this->tab, ['customers', 'sales'], true), 422);
        if ($this->tab === 'sales') {
            WorkspaceAccess::check('Sales', 'sales.view');
        }
    }

    public function setTab(string $tab): void
    {
        if ($tab === 'documents') {
            $this->closeTransferModal();

            return;
        }

        $this->openTransferModal($tab);
    }

    public function openTransferModal(string $type = 'customers'): void
    {
        $this->guard();
        abort_unless($this->canTransfer(), 403);
        abort_unless(in_array($type, ['customers', 'sales'], true), 422);

        if ($type === 'sales') {
            WorkspaceAccess::check('Sales', 'sales.view');
        }

        $this->tab = $type;
        $this->modalOpen = true;
        $this->reset('search', 'sourceId', 'targetId', 'reason', 'files', 'selected', 'documentId');
        $this->uploadKey += 1;
        $this->resetValidation();
        $this->resetPage();
    }

    public function closeTransferModal(): void
    {
        $this->guard();
        $this->modalOpen = false;
        $this->tab = 'documents';
        $this->reset('search', 'sourceId', 'targetId', 'reason', 'files', 'selected');
        $this->uploadKey += 1;
        $this->resetValidation();
        $this->resetPage();
    }

    public function setDocumentType(string $type): void
    {
        $this->guard();
        abort_unless(in_array($type, ['', 'customers', 'sales'], true), 422);
        if ($type === 'sales') {
            WorkspaceAccess::check('Sales', 'sales.view');
        }

        $this->documentType = $type;
        $this->resetPage();
    }

    public function clearDocumentFilters(): void
    {
        $this->guard();
        $this->reset('search', 'documentType', 'documentSource', 'documentTarget');
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->guard();
        $this->resetPage();
    }

    public function updatedSourceId(): void
    {
        $this->guardTransfer();
        $this->resetPage();
    }

    public function updatedDocumentType(): void
    {
        $this->guard();
        $this->resetPage();
    }

    public function updatedDocumentSource(): void
    {
        $this->guard();
        $this->resetPage();
    }

    public function updatedDocumentTarget(): void
    {
        $this->guard();
        $this->resetPage();
    }

    private function records(): Builder
    {
        $this->guardTransfer();
        $term = str_replace(['%', '_'], '', mb_substr(WorkspaceAccess::digits($this->search), 0, 120));
        $query = $this->tab === 'customers'
            ? app(CustomerDirectory::class)->search($term)
            : Sale::visible()->when($term !== '', fn ($q) => $q->where(fn ($filter) => $filter
                ->where('customer_name', 'like', '%'.$term.'%')
                ->when(ctype_digit($term) && strlen($term) <= 18, fn ($number) => $number->orWhere('id', (int) $term))))->latest('id');

        if ($this->sourceId === 'unassigned') {
            $query->whereNull('assigned_employee_id');
        } elseif ($this->sourceId !== '') {
            $query->where('assigned_employee_id', (int) $this->sourceId);
        }

        return $query->with('assignedEmployee:id,name');
    }

    public function toggleRecord(int $id): void
    {
        $this->guardTransfer();
        $this->records()->findOrFail($id);
        if (in_array($id, $this->selected, true)) {
            $this->selected = array_values(array_diff($this->selected, [$id]));

            return;
        }
        if (count($this->selected) >= 500) {
            throw ValidationException::withMessages(['ids' => 'حداکثر ۵۰۰ مورد در یک سند مجاز است.']);
        }
        $this->selected[] = $id;
    }

    public function selectPage(): void
    {
        $this->guardTransfer();
        $ids = $this->records()->paginate(20)->pluck('id')->all();
        $selection = array_values(array_unique(array_merge($this->selected, $ids)));
        if (count($selection) > 500) {
            throw ValidationException::withMessages(['ids' => 'حداکثر ۵۰۰ مورد در یک سند مجاز است.']);
        }
        $this->selected = $selection;
    }

    public function clearSelection(): void
    {
        $this->guardTransfer();
        $this->selected = [];
    }

    public function removeFile(int $index): void
    {
        $this->guardTransfer();
        unset($this->files[$index]);
        $this->files = array_values($this->files);
    }

    public function submitTransfer(): void
    {
        $this->guardTransfer();
        $this->validate([
            'targetId' => 'required|integer|min:1',
            'reason' => 'required|string|max:2000',
            'selected' => 'required|array|min:1|max:500',
            'files' => 'array|max:5',
            'files.*' => 'required|file|max:5120',
        ], [], ['targetId' => 'فروشنده مقصد', 'reason' => 'علت انتقال', 'selected' => 'موارد انتقال', 'files' => 'پیوست‌ها', 'files.*' => 'فایل پیوست']);

        $document = app(RecordTransfer::class)->handle($this->tab, $this->selected, (int) $this->targetId, $this->reason, $this->files);
        $this->closeTransferModal();
        $this->documentId = $document->id;
        $this->notice = 'سند انتقال ثبت شد: '.$document->document_number;
    }

    public function openDocument(int $id): void
    {
        $this->guard();
        app(TransferDocumentDirectory::class)->find($id);
        $this->documentId = $id;
    }

    public function closeDocument(): void
    {
        $this->guard();
        $this->documentId = null;
    }

    private function documents(): Builder
    {
        $query = app(TransferDocumentDirectory::class)->query();
        $term = fn (string $value) => str_replace(['%', '_'], '', mb_substr(WorkspaceAccess::digits($value), 0, 120));
        $search = $term($this->search);
        $source = $term($this->documentSource);
        $target = $term($this->documentTarget);

        return $query->when($search !== '', fn ($q) => $q->where('document_number', 'like', '%'.$search.'%'))
            ->when($this->documentType !== '', fn ($q) => $q->where('type', $this->documentType))
            ->when($target !== '', fn ($q) => $q->where('to_employee_name', 'like', '%'.$target.'%'))
            ->when($source !== '', fn ($q) => $q->where(fn ($match) => $match
                ->whereHas('customers', fn ($items) => $items->where('from_employee_name', 'like', '%'.$source.'%'))
                ->orWhereHas('sales', fn ($items) => $items->where('from_employee_name', 'like', '%'.$source.'%'))))
            ->with(['creator:id,name', 'customers:id,transfer_document_id,from_employee_name', 'sales:id,transfer_document_id,from_employee_name'])->withCount(['customers', 'sales', 'attachments'])->latest('id');
    }

    private function selectedRecords()
    {
        if (! $this->modalOpen || $this->selected === []) {
            return collect();
        }

        $query = $this->tab === 'customers'
            ? app(CustomerDirectory::class)->visible()
            : Sale::visible();

        return $query->whereKey(array_slice($this->selected, 0, 6))
            ->with('assignedEmployee:id,name')
            ->get();
    }

    public function render()
    {
        $this->guard();
        $canTransfer = $this->canTransfer();
        $canSales = auth()->user()->can('sales.view');
        $records = null;
        $employees = collect();
        $sellers = collect();
        $selectedRecords = collect();

        if ($this->modalOpen) {
            $this->guardTransfer();
            $records = $this->records()->paginate(20);
            $employees = Employee::with(['manager', 'user'])->orderBy('name')->get();
            $sellers = $employees->filter(fn ($employee) => $employee->is_active
                && app(SalesResponsibilityAccess::class)->isSeller($employee)
                && (! $employee->user || $employee->user->is_active));
            $selectedRecords = $this->selectedRecords();
        }

        $documents = $this->documents()->paginate(20);
        $documentQuery = app(TransferDocumentDirectory::class)->query();

        return view('sales::livewire.transfers', [
            'canTransfer' => $canTransfer,
            'canSales' => $canSales,
            'records' => $records,
            'documents' => $documents,
            'employees' => $employees,
            'sellers' => $sellers,
            'selectedRecords' => $selectedRecords,
            'detail' => $this->documentId ? app(TransferDocumentDirectory::class)->find($this->documentId) : null,
            'documentCount' => (clone $documentQuery)->count(),
            'customerDocumentCount' => (clone $documentQuery)->where('type', 'customers')->count(),
            'saleDocumentCount' => (clone $documentQuery)->where('type', 'sales')->count(),
        ])->layoutData(['title' => 'مدیریت انتقالات']);
    }
}
