<?php

namespace Modules\Sales\Livewire;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Modules\Core\Livewire\WorkspacePage;
use Modules\Core\Support\SalesResponsibilityAccess;
use Modules\Core\Support\WorkspaceAccess;
use Modules\Crm\Actions\TransferCustomerFollowUps;
use Modules\Customers\Actions\CustomerDirectory;
use Modules\Sales\Actions\RecordTransfer;
use Modules\Sales\Actions\TransferDocumentDirectory;
use Modules\Sales\Models\Sale;

class TransfersPage extends WorkspacePage
{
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

    public string $followUpPolicy = '';

    #[Locked]
    public string $requestToken = '';

    public string $recordSearch = '';

    public string $documentType = '';

    public string $documentSource = '';

    public string $documentTarget = '';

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
        abort_unless(app(SalesResponsibilityAccess::class)->canTransfer($this->tab), 403);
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
        abort_unless(app(SalesResponsibilityAccess::class)->canTransfer($type), 403);

        if ($type === 'sales') {
            WorkspaceAccess::check('Sales', 'sales.view');
        }

        $this->tab = $type;
        $this->modalOpen = true;
        $this->requestToken = (string) Str::uuid();
        $this->followUpPolicy = '';
        $this->reset('recordSearch', 'sourceId', 'targetId', 'reason', 'selected', 'documentId');
        $this->resetValidation();
    }

    public function closeTransferModal(): void
    {
        $this->guard();
        $this->modalOpen = false;
        $this->tab = 'documents';
        $this->reset('recordSearch', 'sourceId', 'targetId', 'reason', 'selected');
        $this->resetValidation();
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
        $this->resetPage('documentsPage');
    }

    public function updatedSearch(): void
    {
        $this->guard();
        $this->resetPage('documentsPage');
    }

    public function updatedSourceId(): void
    {
        $this->guardTransfer();
        $this->selected = [];
        $this->recordSearch = '';
        $this->resetValidation();
    }

    public function updatedRecordSearch(): void
    {
        $this->guardTransfer();
    }

    public function updatedDocumentType(): void
    {
        $this->guard();
        $this->resetPage('documentsPage');
    }

    public function updatedDocumentSource(): void
    {
        $this->guard();
        $this->resetPage('documentsPage');
    }

    public function updatedDocumentTarget(): void
    {
        $this->guard();
        $this->resetPage('documentsPage');
    }

    private function records(): Collection
    {
        $this->guardTransfer();

        if ($this->sourceId === '') {
            return collect();
        }

        $term = str_replace(['%', '_'], '', mb_substr(WorkspaceAccess::digits($this->recordSearch), 0, 120));
        if ($term === '') {
            return collect();
        }

        if ($this->sourceId !== 'unassigned') {
            $source = app(SalesResponsibilityAccess::class)->employees()->with('manager')->find((int) $this->sourceId);
            if (! $source) {
                return collect();
            }
        }

        if ($this->tab === 'customers') {
            $query = app(CustomerDirectory::class)->search($term);
        } else {
            $number = ltrim(trim($term), '#');
            if (! ctype_digit($number) || strlen($number) > 18) {
                return collect();
            }

            $query = Sale::visible()->whereKey(Sale::idForInvoiceNumber($number));
        }

        if ($this->sourceId === 'unassigned') {
            $query->whereNull('assigned_employee_id');
        } else {
            $query->where('assigned_employee_id', (int) $this->sourceId);
        }

        return $query->with('assignedEmployee:id,name')->limit(30)->get();
    }

    public function toggleRecord(int $id): void
    {
        $this->guardTransfer();
        if (in_array($id, $this->selected, true)) {
            $this->selected = array_values(array_diff($this->selected, [$id]));

            return;
        }

        abort_unless($this->records()->contains('id', $id), 404);
        if (count($this->selected) >= 500) {
            throw ValidationException::withMessages(['ids' => 'حداکثر ۵۰۰ مورد در یک سند مجاز است.']);
        }

        $this->selected[] = $id;
    }

    public function selectSearchResults(): void
    {
        $this->guardTransfer();
        $ids = $this->records()->pluck('id')->all();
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

    public function submitTransfer(): void
    {
        $this->guardTransfer();
        $this->validate([
            'sourceId' => 'required|string',
            'targetId' => 'required|integer|min:1',
            'reason' => 'required|string|max:2000',
            'selected' => 'required|array|min:1|max:500',
        ], [], [
            'sourceId' => 'مسئول مبدأ',
            'targetId' => 'مسئول مقصد',
            'reason' => 'علت انتقال',
            'selected' => 'موارد انتقال',
        ]);

        if ($this->sourceId !== 'unassigned' && (! ctype_digit($this->sourceId) || (int) $this->sourceId < 1)) {
            throw ValidationException::withMessages(['sourceId' => 'مسئول مبدأ معتبر نیست.']);
        }

        $sourceId = $this->sourceId === 'unassigned' ? 0 : (int) $this->sourceId;
        $document = app(RecordTransfer::class)->handle(
            $this->tab,
            $this->selected,
            (int) $this->targetId,
            $this->reason,
            [],
            $sourceId,
            $this->followUpPolicy !== '' ? $this->followUpPolicy : null,
            $this->requestToken,
        );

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
        $records = collect();
        $sourceEmployees = collect();
        $sellers = collect();
        $selectedRecords = collect();

        if ($this->modalOpen) {
            $this->guardTransfer();
            $records = $this->records();
            $employees = app(SalesResponsibilityAccess::class)->employees()->with(['manager', 'user'])->orderBy('name')->get();
            $access = app(SalesResponsibilityAccess::class);
            $sourceEmployees = $employees;
            $sellers = $employees->filter(fn ($employee) => $access->isSeller($employee) && $employee->is_active
                && (! $employee->user || $employee->user->is_active));
            $selectedRecords = $this->selectedRecords();
        }

        $documents = $this->documents()->paginate(20, ['*'], 'documentsPage');
        $documentQuery = app(TransferDocumentDirectory::class)->query();

        return view('sales::livewire.transfers', [
            'canTransfer' => $canTransfer,
            'canTransferCustomers' => app(SalesResponsibilityAccess::class)->canTransfer('customers'),
            'canTransferSales' => app(SalesResponsibilityAccess::class)->canTransfer('sales'),
            'canUseUnassigned' => app(SalesResponsibilityAccess::class)->employeeIds() === null,
            'canSales' => $canSales,
            'records' => $records,
            'documents' => $documents,
            'sourceEmployees' => $sourceEmployees,
            'sellers' => $sellers,
            'selectedRecords' => $selectedRecords,
            'followUpPreview' => $this->modalOpen && $this->tab === 'customers'
                ? app(TransferCustomerFollowUps::class)->preview($this->selected)
                : ['count' => 0, 'blocked' => null],
            'detail' => $this->documentId ? app(TransferDocumentDirectory::class)->find($this->documentId) : null,
            'documentCount' => (clone $documentQuery)->count(),
            'customerDocumentCount' => (clone $documentQuery)->where('type', 'customers')->count(),
            'saleDocumentCount' => (clone $documentQuery)->where('type', 'sales')->count(),
        ])->layoutData(['title' => 'مدیریت انتقالات']);
    }
}
