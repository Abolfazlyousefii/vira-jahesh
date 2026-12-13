<?php

namespace Modules\Inventory\Livewire;

use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Modules\Catalog\Actions\WarehouseProductDirectory;
use Modules\Core\Actions\PartyDirectory;
use Modules\Core\Livewire\WorkspacePage;
use Modules\Core\Support\WorkspaceAccess;
use Modules\Inventory\Actions\SaveWarehouseDocument;
use Modules\Inventory\Actions\StockLedger;
use Modules\Inventory\Actions\SupplierDirectory;
use Modules\Inventory\Actions\WarehouseDocumentDirectory;
use Modules\Inventory\Models\StockBalance;
use Modules\Inventory\Models\Warehouse;
use Modules\Inventory\Models\WarehouseDocument;
use Modules\Inventory\Models\WarehouseTransferShortcut;
use Modules\Inventory\Support\PurchaseAmounts;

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

    public string $supplierSearch = '';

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

    public string $discountToman = '';

    public string $shippingToman = '';

    public string $taxToman = '';

    #[Locked]
    public bool $duplicateReference = false;

    public bool $supplierPickerOpen = false;

    public string $pasteRows = '';

    #[Locked]
    public array $returnFilters = [];

    #[Locked]
    public bool $returnPurchases = false;

    #[Locked]
    public string $returnAnchor = '';

    #[Locked]
    public string $returnArchive = '';

    public function mount(?int $documentId = null): void
    {
        parent::mount();
        $this->token = (string) Str::uuid();
        $this->warehouseId = (string) (Warehouse::central()->value('id') ?? Warehouse::orderBy('id')->value('id'));
        $kind = request('kind');
        $this->kind = is_string($kind) && $kind !== 'showroom' && isset(WarehouseDocument::TYPES[$kind]) ? $kind : 'transfer';
        $this->returnFilters = WarehouseDocumentDirectory::returnFilters(request()->input('return_filters'));
        $this->returnPurchases = request()->boolean('return_purchases');
        $this->returnAnchor = WarehouseDocumentDirectory::archiveAnchor(request()->input('return_row'));
        $returnArchive = request()->input('return_archive');
        $this->returnArchive = is_string($returnArchive) && isset(WarehouseDocumentDirectory::ARCHIVE_TYPES[$returnArchive]) ? $returnArchive : '';
        if ($this->kind === 'purchase' && request()->query->has('supplier')) {
            $supplier = request()->query('supplier');
            abort_unless(is_string($supplier) && ctype_digit($supplier), 404);
            $this->supplierId = (string) app(SupplierDirectory::class)->forPurchase()->findOrFail((int) $supplier)->id;
        }
        if ($this->kind !== 'purchase' && request('warehouse') && Warehouse::whereKey(request('warehouse'))->exists()) {
            $this->warehouseId = (string) request('warehouse');
        }
        if ($shortcutId = request()->integer('shortcut')) {
            $shortcut = WarehouseTransferShortcut::findOrFail($shortcutId);
            $this->kind = 'transfer';
            $this->warehouseId = (string) $shortcut->warehouse_id;
            $this->targetWarehouseId = (string) $shortcut->target_warehouse_id;
        }
        $copyId = request()->integer('copy');
        if ($documentId || $copyId) {
            $source = $documentId ? 'new' : (string) request('source', 'new');
            abort_unless(in_array($source, ['new', 'legacy'], true), 404);
            $data = app(WarehouseDocumentDirectory::class)->find($source, $documentId ?: $copyId);
            if ($documentId) {
                abort_unless($data['can_edit'], 403);
                $document = WarehouseDocument::findOrFail($documentId);
                $this->documentId = $documentId;
                $this->version = $document->version;
                $this->token = $document->request_token;
            }
            $this->kind = ! $documentId && $data['kind'] === 'showroom' ? 'transfer' : $data['kind'];
            $this->warehouseId = (string) $data['warehouse_id'];
            $this->targetWarehouseId = (string) ($data['target_warehouse_id'] ?? '');
            $this->supplierId = (string) ($data['supplier_id'] ?? '');
            $this->reason = $data['reason'] ?? '';
            $this->reference = $data['reference'] ?? '';
            $this->discountToman = (string) ($data['discount_toman'] ?? '');
            $this->shippingToman = (string) ($data['shipping_toman'] ?? '');
            $this->taxToman = (string) ($data['tax_toman'] ?? '');
            $this->lines = collect($data['lines'])->map(fn ($l) => ['product_id' => $l['product_id'], 'quantity' => (string) $l['quantity'], 'unit_cost_toman' => isset($l['unit_cost_toman']) ? (string) $l['unit_cost_toman'] : '', 'note' => $l['note'] ?? ''])->all();
        }
        if ($this->kind === 'purchase' && $documentId === null) {
            $this->warehouseId = (string) Warehouse::central()->value('id');
        }
        $this->stockOnly = in_array($this->kind, WarehouseDocument::STOCK_OUT, true);
    }

    public function updatedKind(): void
    {
        $this->guard();
        $this->stockOnly = in_array($this->kind, WarehouseDocument::STOCK_OUT, true);
        if ($this->kind === 'purchase') {
            $this->useCentralWarehouse();
        }
    }

    public function useCentralWarehouse(): void
    {
        $this->guard();
        abort_unless($this->kind === 'purchase', 422);
        $this->warehouseId = (string) Warehouse::central()->value('id');
        $this->resetValidation(['warehouse_id', 'warehouseId']);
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
        if (in_array($this->kind, WarehouseDocument::STOCK_OUT, true) && (int) $qty > (app(StockLedger::class)->quantities((int) $this->warehouseId, [$id])[$id] ?? 0)) {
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

    public function applyPastedRows(): void
    {
        $this->guard();
        $this->validate(['pasteRows' => 'required|string|max:8192', 'warehouseId' => 'required|integer|exists:warehouses,id'], [], ['pasteRows' => 'ردیف‌های اکسل', 'warehouseId' => 'انبار']);
        $rows = [];
        foreach (preg_split('/\R/u', trim($this->pasteRows, " \r\n")) as $index => $line) {
            $cells = array_map(fn ($value) => WorkspaceAccess::digits($value), explode("\t", $line));
            $row = $index + 1;
            if (count($cells) !== 2 || $cells[0] === '' || ! ctype_digit($cells[1]) || (int) $cells[1] < 1 || (int) $cells[1] > 1000000) {
                $this->invalidPaste($row, 'دو ستون SKU و تعداد معتبر لازم است.');
            }
            [$sku, $quantity] = $cells;
            if (isset($rows[$sku])) {
                $this->invalidPaste($row, 'شناسه کالا تکراری است.');
            }
            $rows[$sku] = [$row, (string) (int) $quantity];
        }
        $ids = app(WarehouseProductDirectory::class)->idsBySku(array_keys($rows));
        $tracksFree = in_array($this->kind, WarehouseDocument::STOCK_OUT, true);
        $free = $tracksFree ? app(StockLedger::class)->quantities((int) $this->warehouseId, array_values($ids)) : [];
        $lines = collect($this->lines)->keyBy('product_id')->all();
        foreach ($rows as $sku => [$row, $quantity]) {
            $id = $ids[$sku] ?? null;
            if (! $id) {
                $this->invalidPaste($row, 'کالایی با این شناسه پیدا نشد.');
            }
            if ($tracksFree && (int) $quantity > ($free[$id] ?? 0)) {
                $this->invalidPaste($row, 'مقدار واردشده از موجودی آزاد بیشتر است.');
            }
            $lines[$id] = [...($lines[$id] ?? ['product_id' => $id, 'unit_cost_toman' => '', 'note' => '']), 'quantity' => $quantity];
            if (count($lines) > 99) {
                $this->invalidPaste($row, 'هر حواله حداکثر ۹۹ ردیف دارد.');
            }
        }
        $this->lines = array_values($lines);
        $this->reset('pasteRows');
        $this->resetValidation();
        $this->dispatch('warehouse-paste-close');
    }

    private function invalidPaste(int $row, string $message): never
    {
        throw ValidationException::withMessages(['pasteRows' => 'ردیف '.$row.' — '.$message]);
    }

    public function selectSupplier(int $id): void
    {
        $this->guard();
        abort_unless($this->kind === 'purchase', 422);
        $this->supplierId = (string) app(SupplierDirectory::class)->forPurchase()->findOrFail($id)->id;
        $this->supplierPickerOpen = false;
        $this->supplierSearch = '';
        $this->resetValidation(['supplierId', 'supplier_id']);
        $this->dispatch('warehouse-supplier-selected');
    }

    private function money(string $value): ?string
    {
        $value = str_replace([',', '٬'], '', WorkspaceAccess::digits($value));

        return $value !== '' ? $value : null;
    }

    private function payload(): array
    {
        return ['kind' => $this->kind, 'warehouse_id' => $this->warehouseId, 'target_warehouse_id' => in_array($this->kind, WarehouseDocument::TRANSFERS, true) ? $this->targetWarehouseId : null, 'supplier_id' => $this->supplierId ?: null, 'reason' => $this->reason, 'reference' => $this->reference,
            'discount_toman' => $this->money($this->discountToman), 'shipping_toman' => $this->money($this->shippingToman), 'tax_toman' => $this->money($this->taxToman),
            'lines' => collect($this->lines)->map(fn ($l) => ['product_id' => $l['product_id'] ?? null, 'quantity' => WorkspaceAccess::digits((string) ($l['quantity'] ?? '')), 'unit_cost_toman' => $this->money((string) ($l['unit_cost_toman'] ?? '')), 'note' => $l['note'] ?? ''])->all()];
    }

    public function review(): void
    {
        $this->guard();
        $this->duplicateReference = app(SaveWarehouseDocument::class)->review($this->token, $this->payload(), $this->documentId);
        $this->dispatch('warehouse-review');
    }

    public function save(bool $finalize = false): void
    {
        $this->guard();
        $doc = app(SaveWarehouseDocument::class)->handle($this->token, $this->payload(), $this->documentId, $this->version, $finalize);
        $this->documentId = $doc->id;
        $this->version = $doc->version;
        $this->redirectRoute('panel.inventory.documents.show', ['source' => 'new', 'documentId' => $doc->id, 'return_filters' => $this->returnFilters ?: null, 'return_purchases' => $this->returnFilters ? (int) $this->returnPurchases : null, 'return_row' => ltrim($this->returnAnchor, '#') ?: null, 'return_archive' => $this->returnArchive ?: null]);
    }

    public function render()
    {
        $this->guard();
        abort_unless(isset(WarehouseDocument::TYPES[$this->kind]), 422);
        $ids = array_slice(array_column($this->lines, 'product_id'), 0, 99);
        $products = app(WarehouseProductDirectory::class)->records($ids);
        $q = app(WarehouseProductDirectory::class)->query($this->pickerSearch);
        $tracksFree = in_array($this->kind, WarehouseDocument::STOCK_OUT, true);
        if ($this->stockOnly && $tracksFree) {
            $q->whereIn('id', StockBalance::where('warehouse_id', $this->warehouseId)->whereFreeAtLeast(1)->select('product_id'));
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

        $warehouses = Warehouse::orderBy('name')->get();
        $purchase = $this->kind === 'purchase';
        $supplierDirectory = app(SupplierDirectory::class);
        $selectedSupplier = $purchase && $this->supplierId !== '' ? $supplierDirectory->forPurchase()->find($this->supplierId) : null;
        $suppliers = $purchase && $this->supplierPickerOpen ? $supplierDirectory->purchaseOptions($this->supplierSearch, $this->supplierId) : collect();
        $payload = $purchase ? $this->payload() : null;

        return view('inventory::livewire.warehouse-editor', [
            'warehouses' => $warehouses, 'central' => $warehouses->firstWhere('purpose', 'central'),
            'suppliers' => $suppliers, 'selectedSupplier' => $selectedSupplier,
            'products' => $products, 'options' => $options, 'optionCount' => $optionCount, 'free' => $free,
            'totals' => $totals, 'types' => WarehouseDocumentDirectory::TYPES,
            'purchaseTotals' => $purchase ? PurchaseAmounts::breakdown($payload['lines'], $payload) : null,
            'purchaseLines' => $payload['lines'] ?? [],
            'canAddParty' => $purchase && app(PartyDirectory::class)->canManage('supplier'),
        ])->layoutData(['title' => $this->documentId ? 'ویرایش پیش‌نویس حواله' : ($purchase ? 'ثبت خرید کالا' : 'ثبت حواله جدید')]);
    }
}
