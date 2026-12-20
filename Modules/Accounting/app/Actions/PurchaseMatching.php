<?php

namespace Modules\Accounting\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Modules\Catalog\Actions\WarehouseProductDirectory;
use Modules\Core\Support\WorkspaceAccess;
use Modules\Inventory\Actions\PurchaseReceipts;
use Modules\Inventory\Actions\SupplierDirectory;

/** Validate a whole-receipt match by SKU; quantities of unrelated items never compensate each other. */
final class PurchaseMatching
{
    public function prepare(object $period, array $form, bool $final, ?object $old): array
    {
        $labels = ['vendor' => 'تأمین‌کننده', 'ref' => 'شماره فاکتور', 'date' => 'تاریخ فاکتور', 'due' => 'سررسید', 'links' => 'رسیدها', 'links.*' => 'رسید', 'lines' => 'اقلام', 'lines.*' => 'ردیف کالا', 'lines.*.sku' => 'کد کالا', 'lines.*.qty' => 'تعداد', 'lines.*.price' => 'بهای واحد', 'discount' => 'تخفیف', 'freight' => 'حمل', 'tax' => 'مالیات', 'note' => 'توضیحات'];
        $f = Validator::make($form, [
            'vendor' => 'required|integer|min:1', 'ref' => 'required|string|max:64', 'date' => 'required|string|max:10', 'due' => 'required|string|max:10',
            'links' => 'present|array|list|max:100', 'links.*' => 'integer|min:1|distinct',
            'lines' => 'required|array|list|max:500', 'lines.*' => 'array:sku,qty,price', 'lines.*.sku' => 'required|string|distinct:strict|max:100',
            'lines.*.qty' => 'required|integer:strict|between:1,100000000', 'lines.*.price' => 'required|integer:strict|between:1,1000000000000',
            'discount' => 'required|integer:strict|between:0,1000000000000', 'freight' => 'required|integer:strict|between:0,1000000000000', 'tax' => 'required|integer:strict|between:0,1000000000000',
            'note' => 'nullable|string|max:500',
        ], [], $labels)->validate();
        $vendor = app(SupplierDirectory::class)->forPurchase()->lockForUpdate()->find($f['vendor']);
        PurchaseBook::ensure((bool) $vendor?->party_id, 'تأمین‌کنندهٔ فعال و متصل به اشخاص را انتخاب کنید.');
        PurchaseBook::ensure(! $old || ($old->supplier_id === $vendor->id && $old->party_id === $vendor->party_id), 'تأمین‌کنندهٔ پیش‌نویس قابل تغییر نیست. یک فاکتور جدید بسازید.');
        $ref = WorkspaceAccess::digits(trim($f['ref']));
        $key = preg_replace('/[\s\x{200c},٬-]+/u', '', mb_strtolower(strtr($ref, ['ي' => 'ی', 'ك' => 'ک', 'ى' => 'ی'])));
        PurchaseBook::ensure($key !== '' && ! DB::table('accounting_purchases')->where('year_id', $period->id)->where('supplier_id', $vendor->id)->where('reference_key', $key)->where('id', '!=', $old?->id ?? 0)->exists(), 'شماره فاکتور برای این تأمین‌کننده در این سال مالی تکراری است.');
        $date = Ledger::parseDate($f['date'], 'date');
        $due = Ledger::parseDate($f['due'], 'due');
        PurchaseBook::ensure(! $period->closed_at && $date >= $period->starts_on && $date <= $period->ends_on && $date <= now('Asia/Tehran')->toDateString(), 'تاریخ خرید باید در سال مالی باز و حداکثر امروز باشد.');
        PurchaseBook::ensure($due >= $date, 'سررسید نمی‌تواند پیش از تاریخ فاکتور باشد.');
        $links = array_map('intval', $f['links']);
        $receipts = app(PurchaseReceipts::class)->get($links, true);
        PurchaseBook::ensure(count($links) === $receipts->count() && $receipts->every(fn ($r) => $r['vendor'] === $vendor->id), 'فقط رسید قطعی همین تأمین‌کننده قابل انتخاب است.');
        PurchaseBook::ensure(! DB::table('accounting_purchase_receipts')->whereIn('receipt_id', $links)->where('purchase_id', '!=', $old?->id ?? 0)->exists(), 'یکی از رسیدها قبلاً به فاکتور دیگری وصل شده است.');
        $received = [];
        foreach ($receipts as $receipt) {
            foreach ($receipt['lines'] as $line) {
                $sku = $line['sku'];
                $received[$sku] ??= ['qty' => 0, 'value' => 0, 'product' => $line['product'], 'name' => $line['name']];
                PurchaseBook::ensure($received[$sku]['product'] === $line['product'], 'کد کالای یکسان به دو کالای متفاوت مربوط است.');
                $received[$sku]['qty'] += $line['qty'];
                $received[$sku]['value'] += $line['price'] * $line['qty'];
            }
        }
        $items = app(WarehouseProductDirectory::class)->purchaseItems(array_column($f['lines'], 'sku'));
        $lines = [];
        $priceDiff = false;
        $subtotal = 0;
        foreach ($f['lines'] as $row) {
            $sku = $row['sku'];
            $item = $items[$sku] ?? null;
            $match = $received[$sku] ?? null;
            PurchaseBook::ensure($item && (! $match || $item['product'] === $match['product']), 'کد کالا را از فهرست معتبر انتخاب کنید.');
            $qty = (int) $row['qty'];
            $price = (int) $row['price'];
            PurchaseBook::ensure($qty <= intdiv(Ledger::MAX_AMOUNT - $subtotal, $price), 'جمع اقلام از سقف یک تریلیون تومان بیشتر است.');
            $subtotal += $qty * $price;
            if ($final) {
                PurchaseBook::ensure($match && $match['qty'] === $qty, 'تعداد هر کالا باید دقیقاً با رسیدهای انتخابی یکسان باشد.');
                $priceDiff = $priceDiff || $match['value'] !== $price * $qty;
            }
            $lines[] = compact('sku', 'qty', 'price') + ['product' => $item['product'], 'name' => $match['name'] ?? $item['name']];
            unset($received[$sku]);
        }
        PurchaseBook::ensure(! $final || ! $received, 'همهٔ اقلام رسیدها باید در فاکتور باشند.');
        $discount = (int) $f['discount'];
        $freight = (int) $f['freight'];
        $tax = (int) $f['tax'];
        $note = trim($f['note'] ?? '');
        $total = $subtotal - $discount + $freight + $tax;
        PurchaseBook::ensure($discount < $subtotal && $total <= Ledger::MAX_AMOUNT, 'تخفیف باید کمتر از بهای کالا و کل فاکتور حداکثر یک تریلیون تومان باشد.');
        PurchaseBook::ensure(! $priceDiff || $note !== '', 'دلیل تفاوت بهای خرید با رسید انبار را بنویسید.');

        return compact('date', 'due', 'discount', 'freight', 'tax', 'note', 'total') + [
            'lines' => json_encode($lines, JSON_THROW_ON_ERROR), 'year_id' => $period->id, 'party_id' => $vendor->party_id,
            'supplier_id' => $vendor->id, 'supplier_name' => $vendor->name, 'reference' => $ref, 'reference_key' => $key,
        ];
    }
}
