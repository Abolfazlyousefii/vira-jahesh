<?php

namespace Modules\Sales\Actions;

use App\Support\ModuleAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Accounting\Actions\CollectionDirectory;
use Modules\Accounting\Actions\SalePosting;
use Modules\Customers\Models\Customer;
use Modules\Sales\Models\Proforma;
use Modules\Sales\Models\Sale;
use Modules\Sales\Support\FulfillmentAccess;

// Both finance queues use the same contract. No seller-supplied prices or party IDs.
final class InvoiceAccounting
{
    public static function enabled(): bool
    {
        return app(ModuleAccess::class)->available('Accounting') && SalePosting::enabled();
    }

    public static function visibleSale(int $id): bool
    {
        return app(ModuleAccess::class)->available('Sales') && auth()->user()?->can('sales.view') && Sale::visible()->whereKey($id)->exists();
    }

    public static function journal(?int $id): ?object
    {
        return $id && app(ModuleAccess::class)->available('Accounting') ? SalePosting::linked($id) : null;
    }

    /** Optional live position; disabling new postings must not hide previously posted invoices. */
    public static function settlements(array $saleIds): array
    {
        if (! $saleIds || ! app(ModuleAccess::class)->available('Accounting')) {
            return [];
        }

        $rows = app(CollectionDirectory::class)->summaries($saleIds);
        foreach ($rows as $id => $row) {
            [$label, $tone] = match ($row['status']) {
                'open' => ['در انتظار دریافت', 'warning'],
                'partial' => ['تسویهٔ جزئی', 'info'],
                'cheque' => ['در انتظار وصول چک', 'info'],
                'paid' => ['تسویه‌شده', 'success'],
                default => ['نیازمند بررسی', 'warning'],
            };
            $rows[$id] += compact('label', 'tone') + [
                'url' => route('panel.accounting.collections', ['year' => $row['year'], 'sale' => $id]),
            ];
        }

        return $rows;
    }

    public static function options(Proforma|Sale|null $source): ?array
    {
        if (! $source || ! self::enabled()) {
            return null;
        }
        FulfillmentAccess::check('finance');
        $can = auth()->user()->can('fulfillment-finance.manage') && SalePosting::canPost($source->payment_method !== 'terms');

        return ['can' => $can, 'card' => $source->payment_method === 'card',
            'terminals' => $can && $source->payment_method === 'card' ? SalePosting::terminals() : []];
    }

    private static function snapshot(Proforma|Sale $source): array
    {
        $proforma = $source instanceof Proforma;
        $amount = (int) $source->total_toman;
        $customer = $source->customer_id;
        $party = $customer ? Customer::whereKey($customer)->when(DB::transactionLevel() > 0, fn ($q) => $q->lockForUpdate())->value('party_id') : null;
        $received = $proforma ? ($source->payment_method === 'terms' ? 0 : $amount) : (int) ($source->received_toman ?? $amount);

        return ['source' => $proforma ? 'proforma' : 'invoice', 'id' => $source->id, 'version' => $proforma ? $source->version : null,
            'customer' => $customer, 'party' => $party, 'amount' => $amount, 'received' => $received, 'method' => $source->payment_method];
    }

    public static function preview(Proforma|Sale $source, ?string $reference, ?int $terminal): array
    {
        FulfillmentAccess::check('finance', write: true);
        abort_unless(self::enabled(), 404);
        try {
            return app(SalePosting::class)->preview(self::snapshot($source), $reference, $terminal);
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(['posting' => $e->validator->errors()->first()]);
        }
    }

    public static function approve(Sale $sale, ?Proforma $proforma, ?string $reference, ?int $terminal, ?string $digest): void
    {
        FulfillmentAccess::check('finance', write: true);
        if (! self::enabled()) {
            if ($digest !== null) {
                throw ValidationException::withMessages(['posting' => 'اتصال حسابداری تغییر کرده است. صفحه را دوباره بارگذاری کنید.']);
            }

            return;
        }
        try {
            app(SalePosting::class)->post($sale->id, $sale->invoice_number, self::snapshot($proforma ?? $sale), $reference, $terminal, $digest);
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(['posting' => $e->validator->errors()->first()]);
        }
    }
}
