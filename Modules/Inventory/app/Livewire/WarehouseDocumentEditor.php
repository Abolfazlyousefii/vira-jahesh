<?php

namespace Modules\Inventory\Livewire;

use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Modules\Catalog\Actions\WarehouseProductDirectory;
use Modules\Core\Livewire\WorkspacePage;
use Modules\Core\Support\WorkspaceAccess;
use Modules\Inventory\Actions\SaveWarehouseDocument;
use Modules\Inventory\Actions\StockLedger;
use Modules\Inventory\Actions\WarehouseDocumentDirectory;
use Modules\Inventory\Models\StockBalance;
use Modules\Inventory\Models\Supplier;
use Modules\Inventory\Models\Warehouse;
use Modules\Inventory\Models\WarehouseDocument;

class WarehouseDocumentEditor extends WorkspacePage
{
    protected string $module = 'Inventory';

    protected string $permission = 'inventory.manage';

    #[Locked]
    public string $token;

    #[Locked]
    public ?int $documentId = null;

    #[Locked]
    public int $version = 0;

    public string $kind = 'transfer';

    public string $warehouseId = '';

    public string $targetWarehouseId = '';

    public string $supplierId = '';

    public string $reason = '';

    public string $reference = '';

    public array $lines = [];

    public array $pickQuantities = [];

    public string $pickerSearch = '';

    public bool $stockOnly = true;

    public bool $selectedOnly = false;

    #[Locked]
    public int $pickerLimit = 40;

    public bool $pickerOpen = false;

    public string $supplierName = '';

    public function mount(?int $documentId = null): void
    {
        parent::mount();
        $this->token = (string) Str::uuid();
        $this->warehouseId = (string) Warehouse::orderBy('id')->value('id');
        $this->kind = in_array(request('kind'), ['transfer', 'showroom', 'purchase'], true) ? request('kind') : 'transfer';
        if (request('warehouse') && Warehouse::whereKey(request('warehouse'))->exists()) {
            $this->warehouseId = (string) request('warehouse');
        }
        $copyId = request()->integer('copy');
        if ($documentId || $copyId) {
            $source = $documentId ? 'new' : (string) request('source', 'new');
            $data = app(WarehouseDocumentDirectory::class)->find($source, $documentId ?: $copyId);
            if ($documentId) {
                abort_unless($data['can_edit'], 403);
                $document = WarehouseDocument::findOrFail($documentId);
                $this->documentId = $documentId;
                $this->version = $document->version;
                $this->token = $document->request_token;
            }
            $this->kind = $data['kind'];
            $this->warehouseId = (string) $data['warehouse_id'];
            $this->targetWarehouseId = (string) ($data['target_warehouse_id'] ?? '');
            $this->supplierId = (string) ($data['supplier_id'] ?? '');
            $this->reason = $data['reason'] ?? '';
            $this->reference = $data['reference'] ?? '';
            $this->lines = collect($data['lines'])->map(fn ($l) => ['product_id' => $l['product_id'], 'quantity' => (string) $l['quantity'], 'unit_cost_toman' => isset($l['unit_cost_toman']) ? (string) $l['unit_cost_toman'] : '', 'note' => $l['note'] ?? ''])->all();
        }
        $this->stockOnly = $this->kind !== 'purchase';
    }

    public function updatedKind(): void
    {
        $this->guard();
        $this->stockOnly = $this->kind !== 'purchase';
    }

    public function updatedPickerSearch(): void
    {
        $this->pickerLimit = 40;
    }

    public function moreProducts(): void
    {
        $this->guard();
        $this->pickerLimit += 40;
    }

    public function openPicker(): void
    {
        $this->guard();
        $this->validate(['warehouseId' => 'required|integer|exists:warehouses,id'], [], ['warehouseId' => 'انبار']);
        $this->pickerOpen = true;
        $this->dispatch('warehouse-picker');
    }

    public function addProduct(int $id): void
    {
        $this->guard();
        if (collect($this->lines)->contains(fn ($l) => (int) $l['product_id'] === $id)) {
            return;
        }
        if (count($this->lines) >= 99) {
            throw ValidationException::withMessages(['lines' => 'هر حواله حداکثر ۹۹ ردیف دارد.']);
        }
        abort_unless(app(WarehouseProductDirectory::class)->records([$id])->has($id), 404);
        $qty = WorkspaceAccess::digits((string) ($this->pickQuantities[$id] ?? '1'));
        validator(['quantity' => $qty], ['quantity' => 'required|integer|between:1,1000000'], [], ['quantity' => 'مقدار کالا'])->validate();
        if ($this->kind !== 'purchase' && (int) $qty > (app(StockLedger::class)->quantities((int) $this->warehouseId, [$id])[$id] ?? 0)) {
            throw ValidationException::withMessages(['quantity' => 'موجودی آزاد مبدأ برای این مقدار کافی نیست.']);
        }
        $this->lines[] = ['product_id' => $id, 'quantity' => $qty, 'unit_cost_toman' => '', 'note' => ''];
        $this->resetValidation();
    }

    public function removeProduct(int $id): void
    {
        $this->guard();
        $this->lines = array_values(array_filter($this->lines, fn ($l) => (int) $l['product_id'] !== $id));
    }

    public function saveSupplier(): void
    {
        $this->guard();
        $this->supplierName = trim($this->supplierName);
        $this->validate(['supplierName' => 'required|string|max:120'], [], ['supplierName' => 'نام تأمین‌کننده']);
        $this->supplierId = (string) Supplier::create(['name' => $this->supplierName])->id;
        $this->supplierName = '';
    }

    private function payload(): array
    {
        return ['kind' => $this->kind, 'warehouse_id' => $this->warehouseId, 'target_warehouse_id' => $this->kind === 'purchase' ? null : $this->targetWarehouseId, 'supplier_id' => $this->supplierId ?: null, 'reason' => $this->reason, 'reference' => $this->reference,
            'lines' => collect($this->lines)->map(fn ($l) => ['product_id' => $l['product_id'] ?? null, 'quantity' => WorkspaceAccess::digits((string) ($l['quantity'] ?? '')), 'unit_cost_toman' => ($l['unit_cost_toman'] ?? '') === '' ? null : WorkspaceAccess::digits((string) $l['unit_cost_toman']), 'note' => $l['note'] ?? ''])->all()];
    }

    public function review(): void
    {
        $this->guard();
        $this->validate(['reason' => 'required|string|max:255', 'lines' => 'required|array|min:1|max:99'], [], ['reason' => 'علت حواله', 'lines' => 'اقلام حواله']);
        $this->dispatch('warehouse-review');
    }

    public function save(bool $finalize = false): void
    {
        $this->guard();
        $doc = app(SaveWarehouseDocument::class)->handle($this->token, $this->payload(), $this->documentId, $this->version, $finalize);
        $this->documentId = $doc->id;
        $this->version = $doc->version;
        $this->redirectRoute('panel.inventory.documents.show', ['source' => 'new', 'documentId' => $doc->id]);
    }

    public function render()
    {
        $this->guard();
        abort_unless(in_array($this->kind, ['purchase', 'transfer', 'showroom'], true), 422);
        $ids = array_slice(array_column($this->lines, 'product_id'), 0, 99);
        $products = app(WarehouseProductDirectory::class)->records($ids);
        $q = app(WarehouseProductDirectory::class)->query($this->pickerSearch);
        if ($this->stockOnly && $this->kind !== 'purchase') {
            $q->whereIn('id', StockBalance::where('warehouse_id', $this->warehouseId)->whereRaw('quantity > blocked')->select('product_id'));
        }
        if ($this->selectedOnly) {
            $q->whereIn('id', $ids);
        }
        $optionCount = $this->pickerOpen ? (clone $q)->count() : 0;
        $options = $this->pickerOpen ? $q->limit($this->pickerLimit)->get() : collect();
        foreach ($options as $option) {
            $this->pickQuantities[$option->id] ??= '1';
        }
        $free = app(StockLedger::class)->quantities((int) $this->warehouseId, array_unique([...$ids, ...$options->pluck('id')->all()]));
        $totals = [];
        foreach ($this->lines as $l) {
            $unit = $products->get($l['product_id'])?->unit ?: 'عدد';
            $n = WorkspaceAccess::digits((string) $l['quantity']);
            if (ctype_digit($n) && strlen($n) <= 7 && (int) $n <= 1000000) {
                $totals[$unit] = ($totals[$unit] ?? 0) + (int) $n;
            }
        }

        return view('inventory::livewire.warehouse-editor', ['warehouses' => Warehouse::orderBy('name')->get(), 'suppliers' => Supplier::orderBy('name')->get(), 'products' => $products, 'options' => $options, 'optionCount' => $optionCount, 'free' => $free, 'totals' => $totals, 'types' => WarehouseDocumentDirectory::TYPES])->layoutData(['title' => $this->documentId ? 'ویرایش پیش‌نویس حواله' : 'ثبت حواله جدید']);
    }
}
