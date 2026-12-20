<?php

namespace Modules\Accounting\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Modules\Accounting\Support\ReturnAccess;
use Modules\Inventory\Actions\StockLedger;
use Modules\Inventory\Actions\SupplierDirectory;
use Modules\Inventory\Support\StocktakeFreeze;

final class PurchaseReturns
{
    public function __construct(private PurchaseReturnDirectory $directory, private ReturnValuation $valuation,
        private PostingRules $rules, private Ledger $ledger, private StockLedger $stock) {}

    public function directory(?int $year): array
    {
        return $this->directory->directory($year);
    }

    private function normalize(array $input): array
    {
        $fields = Validator::make($input, [
            'purchase_id' => 'required|numeric|integer|min:1', 'receipt_id' => 'required|numeric|integer|min:1',
            'reason' => 'required|string|max:500', 'reference' => 'nullable|string|max:64',
            'lines' => 'required|array|list|min:1|max:500', 'lines.*' => 'array:product,qty',
            'lines.*.product' => 'required|numeric|integer|min:1|distinct', 'lines.*.qty' => 'required|numeric|integer|min:1|max:1000000000',
        ], [], ['purchase_id' => 'فاکتور خرید', 'receipt_id' => 'رسید انبار', 'reason' => 'دلیل برگشت', 'reference' => 'مرجع برگشت',
            'lines' => 'اقلام برگشت', 'lines.*' => 'ردیف برگشت', 'lines.*.product' => 'کالا', 'lines.*.qty' => 'تعداد برگشت'])->validate();
        $quantities = [];
        foreach ($fields['lines'] as $line) {
            $quantities[(int) $line['product']] = (int) $line['qty'];
        }
        ksort($quantities);

        $reference = trim($fields['reference'] ?? '');

        return ['purchase_id' => (int) $fields['purchase_id'], 'receipt_id' => (int) $fields['receipt_id'],
            'reason' => trim($fields['reason']), 'reference' => $reference === '' ? null : $reference, 'quantities' => $quantities];
    }

    private static function signature(array $data): string
    {
        return hash_hmac('sha256', json_encode([auth()->id(), $data], JSON_THROW_ON_ERROR), config('app.key'));
    }

    public function preview(array $input): array
    {
        ReturnAccess::check('purchase', true);
        $data = $this->normalize($input);

        return DB::transaction(fn () => $this->prepare($data, false)['preview']);
    }

    public function post(array $input, string $token, string $digest): array
    {
        ReturnAccess::check('purchase', true);
        PurchaseBook::ensure(Str::isUuid($token), 'شناسه درخواست معتبر نیست.');
        $data = $this->normalize($input);
        $fingerprint = self::signature([$data, $digest]);

        return DB::transaction(function () use ($data, $token, $digest, $fingerprint) {
            DB::table('accounting_books')->where('id', 1)->lockForUpdate()->sole();
            $existing = DB::table('accounting_purchase_returns')->where('token', $token)->first();
            if ($existing) {
                PurchaseBook::ensure(hash_equals($existing->fingerprint, $fingerprint), 'درخواست قبلاً با اطلاعات دیگری ثبت شده است.');

                return ['id' => $existing->id, 'journal' => $existing->journal_id];
            }
            $plan = $this->prepare($data, true);
            $preview = $plan['preview'];
            PurchaseBook::ensure(hash_equals($preview['digest'], $digest), 'اطلاعات برگشت تغییر کرده است. پیش‌نمایش را دوباره بررسی کنید.');
            $draft = $this->ledger->save(null, (string) Str::uuid(), 0, $preview['date'], $preview['title'], $plan['rows'], $data['reference'] ?? PurchaseBook::number($data['purchase_id']));
            DB::table('accounting_journals')->where('id', $draft->id)->update(['treasury_kind' => 'buy_return', 'rule_version_id' => $plan['rule']]);
            $journal = $this->ledger->post($draft->id, $draft->version)->id;
            $id = DB::table('accounting_purchase_returns')->insertGetId([
                'purchase_id' => $data['purchase_id'], 'receipt_id' => $data['receipt_id'], 'warehouse_id' => $plan['warehouse'],
                'reference' => $data['reference'], 'reason' => $data['reason'], 'token' => $token, 'fingerprint' => $fingerprint,
                'journal_id' => $journal, 'date' => $plan['day'], 'total' => $preview['amount'], 'tax' => $preview['tax'],
                'cost' => $preview['cost'], 'credit' => $preview['credit'], 'variance' => $preview['variance'],
                'lines' => json_encode($plan['items'], JSON_THROW_ON_ERROR), 'user_id' => auth()->id(), 'created_at' => now(),
            ]);
            $this->stock->postPurchaseReturn($id, $plan['warehouse'], $data['quantities']);
            DB::table('accounting_purchases')->where('id', $data['purchase_id'])->update([
                'returned' => $plan['returned'], 'version' => $plan['version'] + 1, 'updated_at' => now(),
            ]);
            PurchaseBook::log($data['purchase_id'], 'برگشت از خرید '.PurchaseReturnDirectory::number($id).' · '.Ledger::formatAmount($preview['amount']).' تومان', (string) Str::uuid());

            return compact('id', 'journal');
        }, 5);
    }

    private function prepare(array $data, bool $lock): array
    {
        [$source, $invoice] = $this->directory->find($data['purchase_id'], $lock);
        $day = now('Asia/Tehran')->toDateString();
        $year = DB::table('accounting_years')->where('book_id', 1)->whereNull('closed_at')->where('starts_on', '<=', $day)->where('ends_on', '>=', $day)->value('id');
        PurchaseBook::ensure($year && $day >= $source->date, 'برای برگشت از خرید، تاریخ امروز باید در سال مالی باز و پس از خرید باشد.');
        $supplier = app(SupplierDirectory::class)->forPurchase()->when($lock, fn ($q) => $q->lockForUpdate())->find($source->supplier_id);
        PurchaseBook::ensure($supplier && $supplier->party_id === $source->party_id, 'تأمین‌کننده یا طرف حساب فاکتور معتبر نیست.');
        $receipt = collect($invoice['receipts'])->firstWhere('id', $data['receipt_id']);
        PurchaseBook::ensure((bool) $receipt, 'رسید انتخابی به این فاکتور متصل نیست.');
        $warehouse = $receipt['warehouse_id'];
        $available = array_column($receipt['lines'], null, 'product');
        foreach ($data['quantities'] as $product => $qty) {
            $line = $available[$product] ?? null;
            PurchaseBook::ensure($line && $qty <= $line['remaining'], 'کالا یا تعداد برگشت با ماندهٔ رسید هم‌خوانی ندارد.');
            PurchaseBook::ensure($qty <= $line['free'], 'موجودی آزاد انبار برای برگشت کافی نیست.');
            app(StocktakeFreeze::class)->check($warehouse, $product, 'lines');
        }
        $costs = $this->valuation->purchase($year, $warehouse, $data['quantities'], $lock);
        $items = $this->allocate($source, $available, $data['quantities'], $costs);
        $amount = array_sum(array_column($items, 'total'));
        $tax = array_sum(array_column($items, 'tax'));
        $cost = array_sum(array_column($items, 'cost'));
        $returned = $source->returned + $amount;
        PurchaseBook::ensure($amount > 0 && $returned <= $source->total, 'مبلغ برگشت باید مثبت و در حد ماندهٔ قابل برگشت فاکتور باشد.');
        $open = max(0, $source->total - $returned - $source->paid);
        $credit = max(0, $returned + $source->paid - $source->total);
        $variance = $cost - ($amount - $tax);
        $stock = DB::table('accounting_lines as l')->join('accounting_accounts as a', 'a.id', '=', 'l.account_id')
            ->where('l.journal_id', $source->journal_id)->where('a.book_id', 1)->where('a.code', '!=', '1206')
            ->where('l.debit', $source->total - $source->tax)->value('a.code');
        PurchaseBook::ensure($stock && $this->rules->validStock($stock), 'معین موجودی سند خرید را بررسی کنید.');
        $amounts = ['2101' => $amount, $stock => -$cost, '1206' => -$tax];
        $varianceCode = $rule = null;
        if ($variance) {
            $mapping = $this->rules->resolve('cost');
            $varianceCode = $mapping->codes['cost'];
            $rule = $mapping->id;
            PurchaseBook::ensure($this->rules->validCost($varianceCode), 'معین بهای تمام‌شده برای اختلاف قیمت برگشت معتبر نیست.');
            $amounts[$varianceCode] = $variance;
        }
        $date = Ledger::jalali($day);
        $title = 'برگشت از خرید '.$invoice['invoice'].' · رسید '.$receipt['number'];
        ['lines' => $lines, 'rows' => $rows] = PurchaseBook::journalPreview($title, $date, $source->party_id, array_filter($amounts), $varianceCode);
        $preview = compact('date', 'title', 'amount', 'cost', 'tax', 'variance', 'open', 'credit', 'lines');
        $version = $source->version;
        $preview['digest'] = self::signature([$data, $year, $warehouse, $version, $rule, $items, $preview]);

        return compact('day', 'warehouse', 'items', 'preview', 'rows', 'returned', 'version', 'rule');
    }

    /** Allocate net cost and VAT separately, using the same cumulative weights as StockValuation.
     * Each partial return uses the difference between two cumulative amounts across all receipts.
     */
    private function allocate(object $source, array $available, array $quantities, array $costs): array
    {
        $net = $source->total - $source->tax;
        $subtotal = $net + $source->discount - $source->freight;
        $weight = $priorNet = $priorTax = 0;
        $items = [];
        foreach (json_decode($source->lines, true, flags: JSON_THROW_ON_ERROR) as $line) {
            $weight += ValuationMath::amount($line['qty'], $line['price']);
            $cumulative = ValuationMath::share($net, $subtotal, $weight);
            $vat = ValuationMath::share($source->tax, $subtotal, $weight);
            $product = $line['product'];
            if (isset($quantities[$product])) {
                $qty = $quantities[$product];
                $before = $available[$product]['invoiceReturned'];
                $share = fn (int $value) => ValuationMath::share($value, $line['qty'], $before + $qty) - ValuationMath::share($value, $line['qty'], $before);
                $tax = $share($vat - $priorTax);
                $total = $share($cumulative - $priorNet) + $tax;
                $cost = $costs[$product];
                $items[] = compact('product', 'qty', 'tax', 'total', 'cost') + ['name' => $line['name'], 'sku' => $line['sku'], 'price' => $line['price']];
            }
            $priorNet = $cumulative;
            $priorTax = $vat;
        }
        PurchaseBook::ensure($weight === $subtotal && count($items) === count($quantities), 'جمع اقلام برگشت با فاکتور خرید تطبیق ندارد.');

        return $items;
    }
}
