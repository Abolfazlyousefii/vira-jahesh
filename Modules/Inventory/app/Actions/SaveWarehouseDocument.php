<?php

namespace Modules\Inventory\Actions;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Catalog\Actions\WarehouseProductDirectory;
use Modules\Core\Models\Party;
use Modules\Core\Support\WorkspaceAccess;
use Modules\Inventory\Models\Supplier;
use Modules\Inventory\Models\Warehouse;
use Modules\Inventory\Models\WarehouseDocument;
use Modules\Inventory\Support\PurchaseAmounts;

final class SaveWarehouseDocument
{
    public function handle(string $token, array $input, ?int $id = null, int $version = 0, bool $finalize = false): WarehouseDocument
    {
        WorkspaceAccess::check('Inventory', 'inventory.manage');
        [$payload, $amounts] = $this->prepare($token, $input, $finalize);
        $adjustments = array_intersect_key($amounts, PurchaseAmounts::FIELDS);
        // Zero adjustments preserve the request hashes on receipts recorded before this upgrade.
        $hash = hash('sha256', json_encode([...$payload, ...array_filter($adjustments)]));
        try {
            return DB::transaction(function () use ($token, $payload, $hash, $id, $version, $finalize, $amounts): WarehouseDocument {
                $document = $id ? WarehouseDocument::lockForUpdate()->findOrFail($id) : WarehouseDocument::where('request_token', $token)->lockForUpdate()->first();
                if ($document) {
                    abort_unless($document->user_id === auth()->id() || auth()->user()->hasRole('owner'), 403);
                    abort_unless(hash_equals($document->request_token, $token), 403);
                    if ($document->status === 'final' || ! $id) {
                        if (! hash_equals($document->request_hash, $hash)) {
                            $this->invalid('این درخواست با اطلاعات دیگری ثبت شده است؛ سند تازه باز کنید.');
                        }

                        return $document;
                    }
                    if ($version !== $document->version) {
                        $this->invalid('پیش‌نویس در پنجره دیگری تغییر کرده است؛ صفحه را تازه‌سازی کنید.');
                    }
                }
                if ($payload['kind'] === 'purchase') {
                    $this->validateDestination($payload, true);
                }
                // Stable Catalog product locks, shared with stock operations and final sales.
                $ids = array_column($payload['lines'], 'product_id');
                $products = app(WarehouseProductDirectory::class)->records($ids, true);
                $snapshots = collect($payload['lines'])->map(function ($line) use ($products): array {
                    $p = $products->get($line['product_id']);
                    abort_unless($p, 404);

                    return [...$line, 'name' => $p->name, 'sku' => $p->sku, 'barcode' => $p->barcode, 'unit' => $p->unit ?: 'عدد', 'variant' => collect([$p->color, $p->size, ...array_values($p->options ?? [])])->flatten()->filter(fn ($v) => is_scalar($v) && (string) $v !== '')->implode(' · ')];
                })->all();
                $document ??= new WarehouseDocument(['request_token' => $token, 'user_id' => auth()->id(), 'version' => 0, 'status' => 'draft']);
                $document->fill([...$payload, ...$amounts, 'lines' => $snapshots, 'request_hash' => $hash, 'version' => $document->version + 1,
                    'warehouse_name' => Warehouse::findOrFail($payload['warehouse_id'])->name,
                    'target_warehouse_name' => $payload['target_warehouse_id'] ? Warehouse::findOrFail($payload['target_warehouse_id'])->name : null,
                    'supplier_name' => $payload['supplier_id'] ? Supplier::findOrFail($payload['supplier_id'])->name : null]);
                $document->save();
                if ($finalize) {
                    foreach ($snapshots as $line) {
                        if (in_array($payload['kind'], ['receipt', 'issue'], true)) {
                            app(StockLedger::class)->postIndependentDocument($document, $line['product_id'], $line['quantity']);

                            continue;
                        }
                        $child = app(RecordStockDocument::class)->handle((string) Str::uuid(), $payload['kind'] === 'purchase' ? 'purchase' : 'transfer', $payload['warehouse_id'], $line['product_id'], $line['quantity'], $payload['reason'], $payload['target_warehouse_id'], $payload['supplier_id'], $line['unit_cost_toman']);
                        $child->update(['warehouse_document_id' => $document->id]);
                    }
                    $document->update(['status' => 'final', 'posted_at' => now(), 'posted_by' => auth()->id()]);
                }

                return $document;
            }, 5);
        } catch (UniqueConstraintViolationException $e) {
            $existing = WarehouseDocument::where('request_token', $token)->first();
            if (! $existing) {
                throw $e;
            }
            abort_unless($existing->user_id === auth()->id(), 403);
            if (! hash_equals($existing->request_hash, $hash)) {
                $this->invalid('درخواست تکراری با اطلاعات متفاوت پذیرفته نیست.');
            }

            return $existing;
        }
    }

    public function review(string $token, array $input, ?int $id): bool
    {
        WorkspaceAccess::check('Inventory', 'inventory.manage');
        [$payload] = $this->prepare($token, $input, true);
        if ($payload['kind'] !== 'purchase') {
            return false;
        }
        $this->validateDestination($payload);

        return $payload['reference'] !== '' && WarehouseDocument::where([
            'kind' => 'purchase', 'status' => 'final', 'supplier_id' => $payload['supplier_id'],
            'reference' => $payload['reference'],
        ])->when($id !== null, fn ($q) => $q->whereKeyNot($id))->exists();
    }

    private function validateDestination(array $payload, bool $lock = false): void
    {
        $central = Warehouse::central()->when($lock, fn ($q) => $q->lockForUpdate())->first();
        if (! $central || $payload['warehouse_id'] !== $central->id) {
            throw ValidationException::withMessages([
                'warehouseId' => $central ? 'انبار دریافت خرید تغییر کرده است؛ انبار مرکزی فعلی را در فرم اعمال کنید.' : 'ابتدا انبار مرکزی را از تنظیمات انبار مشخص کنید.',
            ]);
        }
        if ($payload['supplier_id'] === null) {
            return;
        }
        $suppliers = app(SupplierDirectory::class);
        if ($lock && Party::supportsProfile('suppliers')) {
            $partyId = $suppliers->visible()->whereKey($payload['supplier_id'])->value('party_id');
            if ($partyId) {
                Party::lockForUpdate()->findOrFail($partyId);
            }
        }
        if (! $suppliers->forPurchase()->whereKey($payload['supplier_id'])->exists()) {
            throw ValidationException::withMessages(['supplierId' => 'تأمین‌کننده فعال را از اشخاص و طرف‌حساب‌ها انتخاب کنید.']);
        }
    }

    private function prepare(string $token, array $input, bool $finalize): array
    {
        $rules = array_fill_keys(array_keys(PurchaseAmounts::FIELDS), 'nullable|integer|between:0,'.PurchaseAmounts::MAX_TOTAL);
        $data = Validator::make([...$input, 'token' => $token], [
            'token' => 'required|uuid', 'kind' => ['required', Rule::in(array_keys(WarehouseDocument::TYPES))],
            'warehouse_id' => 'required|integer|exists:warehouses,id',
            'target_warehouse_id' => 'nullable|required_if:kind,transfer,showroom|integer|different:warehouse_id|exists:warehouses,id',
            'supplier_id' => ($finalize ? 'required_if:kind,purchase|' : '').'nullable|integer|exists:suppliers,id',
            'reason' => ($finalize ? 'required' : 'nullable').'|string|max:255', 'reference' => 'nullable|string|max:100',
            'lines' => 'present|array|max:99'.($finalize ? '|min:1' : ''),
            'lines.*.product_id' => 'required|integer|distinct|exists:products,id',
            'lines.*.quantity' => 'required|integer|between:1,1000000', 'lines.*.note' => 'nullable|string|max:255',
            'lines.*.unit_cost_toman' => 'nullable|integer|between:0,1000000000000',
            ...$rules,
        ], [], ['warehouse_id' => 'انبار', 'target_warehouse_id' => 'انبار مقصد', 'supplier_id' => 'تأمین‌کننده', 'lines' => 'اقلام حواله', 'lines.*.product_id' => 'کالا', 'lines.*.quantity' => 'مقدار کالا', 'lines.*.note' => 'توضیح ردیف', 'lines.*.unit_cost_toman' => 'بهای واحد خرید', 'reason' => 'علت حواله', 'reference' => 'شماره مرجع', ...PurchaseAmounts::FIELDS])->validate();
        $purchase = $data['kind'] === 'purchase';
        $payload = ['kind' => $data['kind'], 'warehouse_id' => (int) $data['warehouse_id'], 'target_warehouse_id' => in_array($data['kind'], WarehouseDocument::TRANSFERS, true) ? (int) $data['target_warehouse_id'] : null,
            'supplier_id' => $purchase && ! empty($data['supplier_id']) ? (int) $data['supplier_id'] : null, 'reason' => trim($data['reason'] ?? ''), 'reference' => trim($data['reference'] ?? ''),
            'lines' => collect($data['lines'])->map(fn ($l) => ['product_id' => (int) $l['product_id'], 'quantity' => (int) $l['quantity'], 'note' => trim($l['note'] ?? ''), 'unit_cost_toman' => $purchase && isset($l['unit_cost_toman']) ? (int) $l['unit_cost_toman'] : null])->sortBy('product_id')->values()->all()];
        if ($finalize && $purchase && collect($payload['lines'])->contains(fn ($l) => $l['unit_cost_toman'] === null)) {
            $this->invalid('بهای واحد هر قلم خرید را به تومان وارد کنید.');
        }
        $amounts = PurchaseAmounts::breakdown($purchase ? $payload['lines'] : [], $purchase ? $data : []);
        if ($purchase && $finalize && $amounts['total_toman'] === null) {
            if ($amounts['subtotal_toman'] !== null && $amounts['discount_toman'] > $amounts['subtotal_toman']) {
                throw ValidationException::withMessages(['discountToman' => 'تخفیف کل نمی‌تواند بیشتر از جمع اقلام باشد.']);
            }
            $this->invalid('مبلغ خرید از سقف قابل ثبت بیشتر است.');
        }

        return [$payload, $amounts];
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['lines' => $message]);
    }
}
