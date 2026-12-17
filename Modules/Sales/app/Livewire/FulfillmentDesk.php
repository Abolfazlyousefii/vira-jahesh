<?php

namespace Modules\Sales\Livewire;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;
use Modules\Core\Support\WorkspaceAccess;
use Modules\Sales\Actions\FulfillInvoice;
use Modules\Sales\Actions\InvoiceAccounting;
use Modules\Sales\Models\FulfillmentOrder;
use Modules\Sales\Models\Sale;
use Modules\Sales\Support\FulfillmentAccess;

#[Layout('components.layouts.panel')]
final class FulfillmentDesk extends Component
{
    use ReviewsSaleJournal;
    use WithPagination;

    #[Locked]
    public string $desk;

    #[Locked]
    public ?int $orderId = null;

    #[Locked]
    public int $version = 0;

    public string $search = '';

    public bool $archived = false;

    public string $scanCode = '';

    public array $quantities = [];

    public string $review = '';

    public string $reference = '';

    public string $packages = '1';

    public string $note = '';

    public string $method = 'courier';

    public string $tracking = '';

    public string $notice = '';

    public function mount(string $desk): void
    {
        if ($desk === 'dispatch') {
            abort_unless(FulfillmentAccess::available(), 404);
            $stages = FulfillmentAccess::dispatchStages();
            $stage = request()->query('stage') ?? array_key_first($stages);
            abort_unless(is_string($stage) && isset($stages[$stage]), 403);
            $desk = $stage;
        }
        FulfillmentAccess::check($desk);
        $this->desk = $desk;
        if ($desk === 'picking' && ($selection = request()->integer('order')) > 0) {
            $this->archived = ! $this->orders()->whereKey($selection)->exists();
            $this->selectOrder($selection);
        }
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function showArchive(bool $archived): void
    {
        FulfillmentAccess::check($this->desk);
        $this->archived = $archived;
        $this->reset('orderId', 'notice', 'postingPreview', 'terminal');
        $this->resetValidation();
        $this->resetPage();
    }

    public function selectOrder(int $id): void
    {
        FulfillmentAccess::check($this->desk);
        $order = $this->orders()->with('lines')->findOrFail($id);
        $this->reset('scanCode', 'review', 'reference', 'packages', 'note', 'method', 'tracking', 'notice', 'postingPreview', 'terminal');
        $this->resetValidation();
        $this->syncSelection($order);
        $this->dispatch('fulfillment-selected');
    }

    protected function pendingSource(): Sale
    {
        abort_unless($this->desk === 'finance' && ! $this->archived && $this->orderId, 403);

        return $this->orders()->where('version', $this->version)->findOrFail($this->orderId)->sale;
    }

    public function save(string $action): void
    {
        $input = match ($action) {
            'approve' => ['review' => trim($this->review), 'reference' => filled($this->reference) ? trim($this->reference) : null,
                'terminal' => $this->terminalId(), 'postingDigest' => $this->postingPreview['digest'] ?? null],
            'pack' => ['packages' => WorkspaceAccess::digits($this->packages), 'note' => trim($this->note) ?: null],
            'ship' => ['method' => $this->method, 'tracking' => trim($this->tracking) ?: null],
            default => [],
        };
        $this->reset('postingPreview');
        $this->apply($action, $input);
    }

    public function scan(): void
    {
        $this->apply('scan', ['barcode' => $this->scanCode]);
        $this->reset('scanCode');
    }

    public function saveQuantity(int $line): void
    {
        $value = $this->quantities[$line] ?? '';
        $this->apply('quantity', ['line' => $line, 'quantity' => is_scalar($value) ? WorkspaceAccess::digits((string) $value) : '']);
    }

    public function togglePicked(int $lineId, bool $complete): void
    {
        FulfillmentAccess::check($this->desk, write: true);
        abort_unless($this->desk === 'picking' && ! $this->archived, 403);
        $line = $this->orders()->findOrFail($this->orderId)->lines()->with('item')->findOrFail($lineId);
        $this->apply('quantity', ['line' => $line->id, 'quantity' => $complete ? $line->item->quantity : 0]);
    }

    private function apply(string $action, array $input): void
    {
        FulfillmentAccess::check($this->desk, write: true);
        abort_unless(! $this->archived && (FulfillInvoice::ACTIONS[$action][0] ?? null) === $this->desk, 403);
        $current = $this->orders()->with('sale')->find($this->orderId);
        if (! $current) {
            $this->reset('orderId', 'notice');
            $this->resetPage();
            throw ValidationException::withMessages(['fulfillment' => 'این فاکتور دیگر در صف فعلی نیست. فهرست را بررسی کنید.']);
        }
        $this->resetValidation();
        $this->notice = '';
        try {
            $order = app(FulfillInvoice::class)->change($current->id, $this->version, $action, $input);
        } catch (ValidationException $error) {
            $fresh = $this->orders()->with('lines')->find($current->id);
            if ($fresh && $fresh->version !== $this->version) {
                $this->syncSelection($fresh);
            }

            throw $error;
        }
        $this->notice = match ($action) {
            'scan' => 'یک واحد به تعداد جمع‌شده اضافه شد.',
            'quantity' => 'تعداد جمع‌شده به‌روزرسانی شد.',
            'finish' => 'جمع‌آوری فاکتور '.$current->sale->invoice_number.' کامل شد و به صف بسته‌بندی رفت.',
            'pack' => 'بسته‌بندی فاکتور '.$current->sale->invoice_number.' ثبت شد و به صف ارسال رفت.',
            'ship' => 'ارسال فاکتور '.$current->sale->invoice_number.' ثبت شد. فاکتور در سوابق قابل مشاهده است.',
            default => 'وضعیت فاکتور '.$current->sale->invoice_number.' به «'.FulfillInvoice::LABELS[$order->status].'» تغییر کرد.',
        };
        if ($this->orders()->whereKey($order->id)->exists()) {
            $this->syncSelection($order->load('lines'));
        } else {
            $this->reset('orderId', 'version', 'quantities');
            $this->resetPage();
            $this->dispatch('fulfillment-queue-advanced');
        }
    }

    private function syncSelection(FulfillmentOrder $order): void
    {
        $this->orderId = $order->id;
        $this->version = $order->version;
        $this->quantities = $order->lines->mapWithKeys(fn ($line) => [$line->id => (string) $line->picked])->all();
    }

    private function orders(): Builder
    {
        $statuses = match ($this->desk) {
            'finance' => $this->archived ? ['ready', 'collecting', 'packing', 'shipping', 'shipped', 'stopped'] : ['finance'],
            'picking' => $this->archived ? ['packing', 'shipping', 'shipped'] : ['ready', 'collecting'],
            'packing' => $this->archived ? ['shipping', 'shipped'] : ['packing'],
            'shipping' => $this->archived ? ['shipped'] : ['shipping'],
        };

        return FulfillmentOrder::whereIn('status', $statuses);
    }

    public function render()
    {
        FulfillmentAccess::check($this->desk);
        $dispatchQueue = in_array($this->desk, ['packing', 'shipping'], true);
        $page = $dispatchQueue ? FulfillmentAccess::DISPATCH : FulfillmentAccess::DESKS[$this->desk];
        $search = mb_substr(trim($this->search), 0, 100);
        $invoiceId = Sale::idForInvoiceNumber($search);
        $orders = $this->orders()->with(['sale.warehouse:id,name'])->withCount('lines')
            ->when($search !== '', fn (Builder $query) => $query->whereHas('sale', fn (Builder $sale) => $invoiceId
                ? $sale->whereKey($invoiceId)
                : $sale->where('customer_name', 'like', '%'.$search.'%')))
            ->latest('id')
            ->paginate(15);
        $current = $this->orderId ? $this->orders()->with(['sale.warehouse:id,name', 'lines.item'])->find($this->orderId) : null;

        return view('sales::livewire.fulfillment-desk', [
            'posting' => $this->postingOptions($this->desk === 'finance' && ! $this->archived ? $current?->sale : null),
            'saleJournal' => $this->desk === 'finance' ? InvoiceAccounting::journal($current?->sale_id) : null,
            'orders' => $orders,
            'current' => $current,
            'desks' => $this->desk === 'finance' ? [] : FulfillmentAccess::warehouseNavigation(),
            'activeDesk' => $dispatchQueue ? 'dispatch' : $this->desk,
            'stages' => $dispatchQueue ? FulfillmentAccess::dispatchStages() : [],
            'queueTitle' => $this->desk === 'finance' ? 'صف فاکتورها' : 'صف '.FulfillmentAccess::DESKS[$this->desk]['label'],
            'page' => $page,
            'statuses' => FulfillInvoice::LABELS,
            'methods' => FulfillInvoice::METHODS,
            'canManage' => auth()->user()->can('fulfillment-'.$this->desk.'.manage') && ! $this->archived,
            'canPrintInvoice' => $current && auth()->user()->can('sales.view') && Sale::visible()->whereKey($current->sale_id)->exists(),
        ])->layoutData(['title' => $page['title']]);
    }
}
