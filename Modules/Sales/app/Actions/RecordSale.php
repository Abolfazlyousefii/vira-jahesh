<?php

namespace Modules\Sales\Actions;

use App\Support\ModuleAccess;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Accounting\Actions\PosPosting;
use Modules\Catalog\Actions\ProductDirectory;
use Modules\Core\Support\WorkspaceAccess;
use Modules\Customers\Actions\CustomerDirectory;
use Modules\Customers\Support\IranProvinces;
use Modules\Inventory\Actions\StockLedger;
use Modules\Sales\Models\Sale;
use Modules\Sales\Support\FulfillmentAccess;

final class RecordSale
{
    public function handle(string $token, int $warehouseId, ?int $customerId, array $items, string $channel, string $paymentMethod = 'cash', ?array $expectedPrices = null, array $details = [], ?int $sellerEmployeeId = null): Sale
    {
        abort_unless(in_array($channel, ['direct', 'pos'], true), 422);
        WorkspaceAccess::check($channel === 'pos' ? 'Pos' : 'Sales', $channel === 'pos' ? 'pos.manage' : 'sales.manage');
        [$normalized, $details] = $this->validateInput($token, $warehouseId, $customerId, $items, $channel, $paymentMethod, $details);
        $payload = [$warehouseId, $customerId, $normalized, $channel, $paymentMethod];
        if ($details !== []) {
            $payload[] = $details;
        }
        if ($sellerEmployeeId !== null) {
            $payload[] = ['seller_employee_id' => $sellerEmployeeId];
        }
        $hash = hash('sha256', json_encode($payload));
        if ($existing = Sale::where('request_token', $token)->first()) {
            return $this->repeated($existing, $hash);
        }
        try {
            return DB::transaction(function () use ($token, $warehouseId, $customerId, $normalized, $channel, $paymentMethod, $hash, $expectedPrices, $details, $sellerEmployeeId): Sale {
                $attribution = app(InvoiceSellerDirectory::class)->resolve($sellerEmployeeId, $channel);
                $sale = new Sale([
                    'request_token' => $token, 'request_hash' => $hash, 'warehouse_id' => $warehouseId, 'customer_id' => $customerId,
                    'customer_name' => $customerId ? app(CustomerDirectory::class)->find($customerId)->name : 'مشتری گذری',
                    'invoice_note' => $details['note'] ?? null, 'visit_location' => $details['visit'] ?? null,
                    'payment_terms_note' => $paymentMethod === 'terms' ? trim($details['terms_note']) : null,
                    'user_id' => auth()->id(), 'channel' => $channel, 'payment_method' => $paymentMethod, 'total_toman' => 0,
                ]);
                $sale->assigned_employee_id = $attribution['employee_id'];
                $sale->issuance_attribution = $attribution['snapshot'];
                $sale->save();
                $total = 0;
                $fulfillmentLines = [];
                $queueForFulfillment = $channel === 'direct' && FulfillmentAccess::available();
                foreach ($normalized as $item) {
                    $product = app(ProductDirectory::class)->forSale($item['product_id']);
                    if ($expectedPrices !== null && ($expectedPrices[$product->id] ?? null) !== $product->price_toman) {
                        throw ValidationException::withMessages(['items' => 'قیمت کالا تغییر کرده است. قیمت‌ها را به‌روز و مبلغ دریافتی را دوباره بررسی کنید.']);
                    }
                    $total += $product->price_toman * $item['quantity'];
                    if ($total > 9000000000000000) {
                        throw ValidationException::withMessages(['items' => 'جمع فاکتور از سقف مجاز بیشتر است.']);
                    }
                    app(StockLedger::class)->sell($sale, $product->id, $item['quantity']);
                    $line = $sale->items()->create(['product_id' => $product->id, 'name' => $product->name, 'sku' => $product->sku, 'unit_price_toman' => $product->price_toman, 'quantity' => $item['quantity']]);
                    if ($queueForFulfillment) {
                        $variant = $product->options ?: [$product->color, $product->size];
                        $fulfillmentLines[] = ['sale_item_id' => $line->id, 'barcode' => $product->barcode,
                            'unit' => $product->unit, 'variant' => implode(' · ', array_filter($variant)) ?: null];
                    }
                }
                $sale->update(['total_toman' => $total, 'received_toman' => $paymentMethod === 'terms' ? 0 : $total]);
                if ($channel === 'pos' && app(ModuleAccess::class)->available('Accounting')) {
                    PosPosting::enqueue($sale);
                }
                if ($queueForFulfillment) {
                    app(FulfillInvoice::class)->register($sale, $fulfillmentLines);
                }

                return $sale;
            }, 3);
        } catch (UniqueConstraintViolationException $exception) {
            $existing = Sale::where('request_token', $token)->first();
            if (! $existing) {
                throw $exception;
            }

            return $this->repeated($existing, $hash);
        }
    }

    public function validateInput(string $token, int $warehouseId, ?int $customerId, array $items, string $channel, string $paymentMethod, array $details, bool $complete = true): array
    {
        Validator::make(compact('token', 'warehouseId', 'customerId', 'items', 'paymentMethod'), [
            'token' => 'required|uuid', 'warehouseId' => 'required|integer|exists:warehouses,id', 'customerId' => 'nullable|integer|exists:customers,id',
            'items' => ($complete ? 'required|array|min:1' : 'present|array').'|max:100', 'items.*.product_id' => 'required|integer|distinct|exists:products,id',
            'items.*.quantity' => 'required|integer|min:1|max:1000000', 'paymentMethod' => $channel === 'direct' ? 'required|in:cash,card,terms' : 'required|in:cash,card',
        ], ['items.required' => 'ابتدا یک کالا به فاکتور اضافه کنید.', 'items.*.quantity.*' => 'تعداد کالا باید عدد صحیح و بیشتر از صفر باشد.'],
            ['token' => 'شناسه درخواست', 'warehouseId' => 'انبار', 'customerId' => 'مشتری', 'items' => 'اقلام فاکتور', 'items.*.product_id' => 'کالا', 'paymentMethod' => 'روش پرداخت'])->validate();
        $details = Validator::make($details, [
            'terms_note' => $complete && $paymentMethod === 'terms' ? 'required|string|max:2000' : 'nullable|string|max:2000',
            'note' => 'nullable|string|max:2000',
            'visit' => 'nullable|array:name,address,latitude,longitude,province,city',
            'visit.province' => ['nullable', Rule::in(IranProvinces::all())],
            'visit.city' => 'nullable|string|max:100',
            'visit.name' => 'nullable|string|max:100', 'visit.address' => 'nullable|string|max:500',
            'visit.latitude' => ['nullable', 'required_with:visit.longitude', 'regex:/^-?\d{1,2}(?:\.\d{1,6})?$/', 'numeric', 'between:-85,85'],
            'visit.longitude' => ['nullable', 'required_with:visit.latitude', 'regex:/^-?\d{1,3}(?:\.\d{1,6})?$/', 'numeric', 'between:-180,180'],
        ], [], ['terms_note' => 'توضیح شرایط پرداخت', 'note' => 'توضیحات فاکتور', 'visit' => 'محل مراجعه', 'visit.province' => 'استان', 'visit.city' => 'شهر', 'visit.name' => 'نام محل', 'visit.address' => 'نشانی محل', 'visit.latitude' => 'عرض جغرافیایی', 'visit.longitude' => 'طول جغرافیایی'])->validate();
        if ($complete && $paymentMethod === 'terms' && ! $customerId) {
            throw ValidationException::withMessages(['customerId' => 'برای فروش شرایطی، مشتری را انتخاب کنید.']);
        }

        return [collect($items)->map(fn ($item) => ['product_id' => (int) $item['product_id'], 'quantity' => (int) $item['quantity']])->sortBy('product_id')->values()->all(), $details];
    }

    private function repeated(Sale $sale, string $hash): Sale
    {
        abort_unless($sale->user_id === auth()->id() && Sale::visible()->whereKey($sale->id)->exists(), 403);
        if (! hash_equals($sale->request_hash, $hash)) {
            throw ValidationException::withMessages(['items' => 'این درخواست قبلاً با اطلاعات دیگری ثبت شده است. فاکتور تازه باز کنید.']);
        }

        return $sale;
    }
}
