<?php

namespace Modules\Sales\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Accounting\Actions\FiscalClosing;
use Modules\Core\Support\SalesReportAccess;
use Modules\Core\Support\WorkspaceAccess;
use Modules\Sales\Models\Sale;
use Modules\Sales\Models\SaleItem;

/** Inventory valuation is a company-wide report. A filtered set of movements would distort the average. */
final class ValuationSales
{
    /** Returns of one SKU serialize on SaleItem. IDs therefore follow its physical restock order. */
    public function returnSource(int $itemId, int $quantity, ?int $returnId): array
    {
        WorkspaceAccess::check('Sales', 'sales.view');
        $line = SaleItem::findOrFail($itemId);
        $sale = Sale::visible()->findOrFail($line->sale_id);
        $refunds = DB::table('sale_returns')->where('sale_item_id', $itemId)
            ->orderBy('id')->pluck('quantity', 'id');
        if ($quantity < 1 || ($returnId === null
            ? $quantity > $line->quantity - $refunds->sum()
            : $refunds->get($returnId) !== $quantity)) {
            throw ValidationException::withMessages(['quantity' => 'تعداد برگشت با ردیف فروش هم‌خوانی ندارد.']);
        }

        return [
            'sale' => $sale->id, 'wh' => $sale->warehouse_id, 'item' => $line->product_id,
            'qty' => $line->quantity, 'refunds' => $refunds->all(),
        ];
    }

    /** Internal fiscal close check, restricted to an existence result for the book's linked sales. */
    public function hasDispatch(array $saleIds, array $dispatchIds): bool
    {
        WorkspaceAccess::check('Sales', 'accounting.view');
        WorkspaceAccess::check('Inventory', 'accounting.view');
        FiscalClosing::authorize();

        return DB::table('fulfillment_orders as f')->join('sales_proformas as p', 'p.sale_id', '=', 'f.sale_id')
            ->whereIntegerInRaw('f.sale_id', $saleIds)
            ->whereIntegerInRaw('f.dispatch_document_id', $dispatchIds)->exists();
    }

    /** @param array<int, true> $issued Warehouse issue IDs actually present at the stock cutoff. */
    public function get(CarbonImmutable $until, array $issued): array
    {
        $scope = app(SalesReportAccess::class);
        abort_unless($scope->employeeIds() === null, 403);

        $lines = $scope->scope(Sale::query())
            ->join('sale_items as l', 'l.sale_id', '=', 'sales.id')
            ->leftJoin('employees as e', 'e.id', '=', 'sales.assigned_employee_id')
            ->leftJoin('sales_proformas as p', 'p.sale_id', '=', 'sales.id')
            ->leftJoin('fulfillment_orders as f', 'f.sale_id', '=', 'sales.id')
            ->where('sales.created_at', '<', $until)
            ->orderBy('l.id')->toBase()
            ->select(['sales.id', 'sales.created_at', 'sales.warehouse_id', 'sales.channel', 'sales.customer_name',
                'sales.customer_id', 'sales.assigned_employee_id', 'e.name as seller', 'p.id as proforma',
                'f.dispatch_document_id as dispatch', 'l.id as line', 'l.product_id', 'l.name', 'l.sku', 'l.quantity', 'l.unit_price_toman'])
            ->cursor();

        $refunds = DB::table('sale_returns')->where('created_at', '<', $until)
            ->get(['id', 'sale_item_id', 'quantity', 'refund_toman'])->groupBy('sale_item_id');
        $rows = $waiting = [];
        foreach ($lines as $l) {
            $quantity = (int) $l->quantity;
            $unit = (int) $l->unit_price_toman;
            if ($quantity < 1 || $unit < 0 || $unit > intdiv(PHP_INT_MAX, $quantity)) {
                throw ValidationException::withMessages(['valuation' => 'مبلغ یا تعداد یک ردیف فروش خارج از محدودهٔ محاسبه است.']);
            }
            $invoice = Sale::invoiceNumberFor($l->id);
            $base = [
                'sale' => $l->id, 'line' => $l->line, 'invoice' => $invoice, 'channel' => $l->channel,
                'customer' => $l->customer_name, 'customer_id' => $l->customer_id,
                'seller' => $l->seller ?? 'بدون مسئول فروش', 'seller_id' => $l->assigned_employee_id,
                'name' => $l->name, 'sku' => $l->sku, 'wh' => $l->warehouse_id, 'item' => $l->product_id,
                'sale_day' => CarbonImmutable::parse($l->created_at, 'UTC')->setTimezone('Asia/Tehran')->toDateString(),
            ];
            $sale = $base + ['qty' => $quantity, 'revenue' => $quantity * $unit];

            // Legacy direct sales and POS use their own sale movement even if there is a fulfillment task.
            // A committed proforma is only a reservation until the actual issue appears in the movement feed.
            if ($l->proforma !== null && ! isset($issued[$l->dispatch])) {
                $waiting[] = $sale + ['id' => $l->id, 'ref' => $invoice, 'day' => $base['sale_day']];

                continue;
            }

            $key = $l->proforma === null ? 'sale:'.$l->id : 'warehouse-document:'.$l->dispatch;
            $rows[$key][$l->product_id] = $sale + ['kind' => 'sale'];
            foreach ($refunds->get($l->line, []) as $return) {
                $rows['sale-return:'.$return->id][$l->product_id] = $base + [
                    'kind' => 'return', 'return' => $return->id, 'qty' => (int) $return->quantity,
                    'revenue' => -(int) $return->refund_toman,
                ];
            }
        }

        return compact('rows', 'waiting');
    }
}
