<?php

namespace Modules\Inventory\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Modules\Catalog\Actions\WarehouseProductDirectory;
use Modules\Core\Support\WorkspaceAccess;
use Modules\Inventory\Models\ProductStockOperation;
use Modules\Inventory\Models\StockDocument;
use Modules\Inventory\Models\Warehouse;
use Modules\Inventory\Models\WarehouseDocument;
use Modules\Inventory\Support\PurchaseAmounts;
use Modules\Sales\Actions\SaleReturnDirectory;

final class WarehouseDocumentDirectory
{
    public const TYPES = WarehouseDocument::TYPES;

    public const ARCHIVE_TYPES = [...self::TYPES, 'sale-return' => 'برگشت از فروش', 'stock-count' => 'اصلاح موجودی'];

    private const PREFIXES = ['new' => 'WH', 'legacy' => 'SD', 'sale-return' => 'SR', 'stock-count' => 'SC'];

    public function query(array $filters)
    {
        WorkspaceAccess::check('Inventory', 'inventory.view');
        $rules = ['kind' => ['nullable', Rule::in(array_keys(self::ARCHIVE_TYPES))], 'warehouse' => 'nullable|integer|exists:warehouses,id', 'supplier' => 'nullable|integer|exists:suppliers,id', 'status' => 'nullable|in:draft,final', 'actor' => 'nullable|integer|min:1', 'from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d', 'search' => 'nullable|string|max:160', 'sort' => 'nullable|in:new,old'];
        if (! empty($filters['from']) && ! empty($filters['to'])) {
            $rules['to'] .= '|after_or_equal:from';
        }
        Validator::make($filters, $rules, [], ['supplier' => 'تأمین‌کننده', 'actor' => 'ثبت‌کننده', 'to' => 'تا تاریخ', 'from' => 'از تاریخ'])->validate();
        $source = match ($filters['kind'] ?? '') {
            'sale-return' => $this->returns(),
            'stock-count' => $this->counts(),
            default => $this->warehouseDocuments(),
        };
        $q = DB::query()->fromSub($source, 'documents');
        foreach (['kind', 'status'] as $key) {
            if (! empty($filters[$key])) {
                $q->where($key, $filters[$key]);
            }
        }
        if (! empty($filters['warehouse'])) {
            $q->where(fn ($q) => $q->where('warehouse_id', $filters['warehouse'])->orWhere('target_warehouse_id', $filters['warehouse']));
        }
        if (! empty($filters['supplier'])) {
            $q->where('supplier_id', $filters['supplier']);
        }
        if (! empty($filters['actor'])) {
            $q->where('user_id', $filters['actor']);
        }
        foreach (['from' => '>=', 'to' => '<='] as $key => $op) {
            if (! empty($filters[$key])) {
                $date = CarbonImmutable::parse($filters[$key], 'Asia/Tehran');
                $q->where('created_at', $op, ($key === 'from' ? $date->startOfDay() : $date->endOfDay())->utc());
            }
        }
        $letters = ['ي' => 'ی', 'ك' => 'ک'];
        $search = strtr(WorkspaceAccess::digits($filters['search'] ?? ''), $letters);
        if ($search !== '') {
            if (preg_match('/^(WH|SD|SR|SC)-0*(\d{1,15})$/i', $search, $match)) {
                return $q->where('source', array_search(strtoupper($match[1]), self::PREFIXES, true))->where('id', (int) $match[2]);
            }
            $number = ctype_digit($search) && strlen($search) <= 15 ? (int) $search : null;
            $term = str_replace(['%', '_'], '', $search);
            if ($term === '') {
                return $q->whereRaw('1 = 0');
            }
            $q->where(function ($q) use ($term, $number): void {
                foreach (['warehouse_name', 'target_warehouse_name', 'supplier_name', 'actor', 'reason', 'search_lines', 'legacy_sku', 'reference'] as $column) {
                    $q->orWhereRaw("REPLACE(REPLACE({$column}, ?, ?), ?, ?) LIKE ?", ['ي', 'ی', 'ك', 'ک', '%'.$term.'%']);
                }
                if ($number !== null) {
                    $q->orWhere('id', $number);
                }
            });
        }

        return $q;
    }

    private function warehouseDocuments()
    {
        $new = DB::table('warehouse_documents as d')->leftJoin('users as u', 'u.id', '=', 'd.user_id')
            ->selectRaw("'new' as source, d.id, d.kind, d.status, d.warehouse_id, d.target_warehouse_id, d.warehouse_name, d.target_warehouse_name, d.supplier_id, d.supplier_name, d.reason, d.created_at, d.user_id, u.name as actor, d.lines as search_lines, d.reference, d.total_toman, d.discount_toman, d.shipping_toman, d.tax_toman, null as legacy_quantity, null as legacy_sku");
        $old = DB::table('stock_documents as d')->leftJoin('warehouses as w', 'w.id', '=', 'd.warehouse_id')->leftJoin('warehouses as t', 't.id', '=', 'd.target_warehouse_id')->leftJoin('users as u', 'u.id', '=', 'd.user_id')
            ->whereNull('d.warehouse_document_id')->selectRaw("'legacy' as source, d.id, d.kind, 'final' as status, d.warehouse_id, d.target_warehouse_id, w.name as warehouse_name, t.name as target_warehouse_name, d.supplier_id, d.supplier_name, d.reason, d.created_at, d.user_id, u.name as actor, d.product_name as search_lines, null as reference, d.total_toman, 0 as discount_toman, 0 as shipping_toman, 0 as tax_toman, d.quantity as legacy_quantity, d.sku as legacy_sku");

        return $new->unionAll($old);
    }

    private function returns()
    {
        return DB::query()->fromSub(app(SaleReturnDirectory::class)->forWarehouseArchive(), 'r')
            ->leftJoin('warehouses as w', 'w.id', '=', 'r.warehouse_id')
            ->selectRaw("'sale-return' as source, r.id, 'sale-return' as kind, 'final' as status, r.warehouse_id, null as target_warehouse_id, w.name as warehouse_name, null as target_warehouse_name, null as supplier_id, r.customer_name as supplier_name, r.reason, r.created_at, r.user_id, r.actor, r.product_name as search_lines, r.invoice_number as reference, r.quantity as legacy_quantity, r.sku as legacy_sku, r.sale_id");
    }

    private function counts()
    {
        WorkspaceAccess::check('Catalog', 'catalog.view');

        return DB::table('product_stock_operations as o')->where('o.kind', 'count')
            ->leftJoin('warehouses as w', 'w.id', '=', 'o.warehouse_id')->leftJoin('users as u', 'u.id', '=', 'o.user_id')
            ->selectRaw("'stock-count' as source, o.id, 'stock-count' as kind, 'final' as status, o.warehouse_id, null as target_warehouse_id, w.name as warehouse_name, null as target_warehouse_name, null as supplier_id, null as supplier_name, o.reason, o.created_at, o.user_id, u.name as actor, o.lines as search_lines, null as reference, null as legacy_sku");
    }

    public static function number(string $source, int $id): string
    {
        return self::PREFIXES[$source].'-'.str_pad((string) $id, 6, '0', STR_PAD_LEFT);
    }

    public static function archiveUrl(string $kind = '', array $filters = []): string
    {
        if ($kind === 'purchase') {
            return route('panel.inventory.purchases', $filters);
        }

        return isset(self::ARCHIVE_TYPES[$kind])
            ? route('panel.inventory.types.show', [...$filters, 'documentKind' => $kind])
            : route('panel.inventory', $filters);
    }

    public static function archiveQuantityLabel(object $document): string
    {
        if ($document->source === 'stock-count') {
            return count(json_decode($document->search_lines, true) ?: []).' ردیف شمارش';
        }
        if (in_array($document->source, ['legacy', 'sale-return'], true)) {
            return number_format($document->legacy_quantity).' — واحد ثبت نشده';
        }

        return collect(json_decode($document->search_lines, true) ?? [])->groupBy(fn (array $line) => $line['unit'] ?? 'واحد ثبت نشده')
            ->map(fn ($lines, $unit) => number_format($lines->sum('quantity')).' '.$unit)->implode(' · ');
    }

    public static function returnFilters(mixed $filters): array
    {
        if (! is_array($filters)) {
            return [];
        }

        return array_intersect_key(array_filter($filters, fn ($value) => is_string($value) && strlen($value) <= 640), array_flip(['kind', 'warehouse', 'supplier', 'status', 'actor', 'from', 'to', 'search', 'sort', 'loaded']));
    }

    public static function archiveAnchor(mixed $row): string
    {
        return is_string($row) && preg_match('/^doc-(new|legacy|stock-count)-[1-9][0-9]{0,15}$/D', $row) ? '#'.$row : '';
    }

    public static function archiveTotal(object $receipt): ?int
    {
        if ($receipt->kind !== 'purchase') {
            return null;
        }
        if ($receipt->total_toman !== null) {
            return (int) $receipt->total_toman;
        }
        if ($receipt->source === 'new') {
            return PurchaseAmounts::breakdown(json_decode($receipt->search_lines, true) ?? [], (array) $receipt)['total_toman'];
        }

        return null;
    }

    public function find(string $source, int $id): array
    {
        WorkspaceAccess::check('Inventory', 'inventory.view');
        if ($source === 'stock-count') {
            return $this->countDetail($id);
        }
        abort_unless(in_array($source, ['new', 'legacy'], true), 404);
        if ($source === 'new') {
            $d = WarehouseDocument::findOrFail($id);
            $data = $d->toArray();
            $data['number'] = $d->number;
        } else {
            $d = StockDocument::with(['warehouse', 'targetWarehouse'])->whereNull('warehouse_document_id')->findOrFail($id);
            $data = [...$d->toArray(), 'status' => 'final', 'warehouse_name' => $d->warehouse?->name, 'target_warehouse_name' => $d->targetWarehouse?->name, 'number' => 'SD-'.str_pad((string) $d->id, 6, '0', STR_PAD_LEFT),
                'lines' => [['product_id' => $d->product_id, 'name' => $d->product_name, 'sku' => $d->sku, 'unit' => null, 'quantity' => $d->quantity, 'unit_cost_toman' => $d->unit_cost_toman, 'note' => '']]];
        }

        return [...$data, 'source' => $source, 'actor' => DB::table('users')->where('id', $d->user_id)->value('name') ?? 'کاربر حذف‌شده', 'type_label' => self::TYPES[$d->kind],
            'posted_actor' => $source === 'new' && $d->posted_by ? (DB::table('users')->where('id', $d->posted_by)->value('name') ?? 'کاربر حذف‌شده') : null,
            'purchase_amounts' => $d->kind === 'purchase' ? PurchaseAmounts::breakdown($data['lines'], $data) : null,
            'can_edit' => $source === 'new' && $d->status === 'draft' && auth()->user()->can('inventory.manage') && ($d->user_id === auth()->id() || auth()->user()->hasRole('owner'))];
    }

    private function countDetail(int $id): array
    {
        WorkspaceAccess::check('Catalog', 'catalog.view');
        $operation = ProductStockOperation::where('kind', 'count')->findOrFail($id);
        $products = app(WarehouseProductDirectory::class)->records(array_column($operation->lines, 'product_id'));
        $lines = collect($operation->lines)->map(function ($line) use ($products): array {
            $product = $products->get($line['product_id']);
            $before = $line['before']['quantity'];
            $after = $line['after']['quantity'];

            return ['product_id' => $line['product_id'], 'name' => $line['name'] ?? $product?->name ?? 'کالای حذف‌شده', 'sku' => $line['sku'] ?? $product?->sku ?? '—',
                'quantity' => $after - $before, 'unit' => $line['unit'] ?? null, 'variant' => $line['variant'] ?? null,
                'note' => 'موجودی قبل: '.$before.' · موجودی پس از شمارش: '.$after.(! empty($line['note']) ? ' · '.$line['note'] : '')];
        })->all();

        return ['id' => $id, 'source' => 'stock-count', 'kind' => 'stock-count', 'type_label' => self::ARCHIVE_TYPES['stock-count'],
            'number' => self::number('stock-count', $id), 'status' => 'final', 'created_at' => $operation->created_at, 'reason' => $operation->reason,
            'warehouse_name' => Warehouse::find($operation->warehouse_id)?->name, 'target_warehouse_name' => null,
            'actor' => DB::table('users')->where('id', $operation->user_id)->value('name') ?? 'کاربر حذف‌شده',
            'lines' => $lines, 'purchase_amounts' => null, 'can_edit' => false];
    }
}
