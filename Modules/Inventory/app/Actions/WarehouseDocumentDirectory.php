<?php

namespace Modules\Inventory\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Modules\Core\Support\WorkspaceAccess;
use Modules\Inventory\Models\StockDocument;
use Modules\Inventory\Models\WarehouseDocument;

final class WarehouseDocumentDirectory
{
    public const TYPES = ['transfer' => 'انتقال بین‌انباری', 'showroom' => 'حواله شوروم', 'purchase' => 'رسید خرید'];

    public function query(array $filters)
    {
        WorkspaceAccess::check('Inventory', 'inventory.view');
        Validator::make($filters, ['kind' => 'nullable|in:purchase,transfer,showroom', 'warehouse' => 'nullable|integer|exists:warehouses,id', 'status' => 'nullable|in:draft,final', 'from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d|after_or_equal:from', 'search' => 'nullable|string|max:160'])->validate();
        $new = DB::table('warehouse_documents as d')->leftJoin('users as u', 'u.id', '=', 'd.user_id')
            ->selectRaw("'new' as source, d.id, d.kind, d.status, d.warehouse_id, d.target_warehouse_id, d.warehouse_name, d.target_warehouse_name, d.supplier_name, d.reason, d.created_at, d.user_id, u.name as actor, d.lines as search_lines");
        $old = DB::table('stock_documents as d')->leftJoin('warehouses as w', 'w.id', '=', 'd.warehouse_id')->leftJoin('warehouses as t', 't.id', '=', 'd.target_warehouse_id')->leftJoin('users as u', 'u.id', '=', 'd.user_id')
            ->whereNull('d.warehouse_document_id')->selectRaw("'legacy' as source, d.id, d.kind, 'final' as status, d.warehouse_id, d.target_warehouse_id, w.name as warehouse_name, t.name as target_warehouse_name, d.supplier_name, d.reason, d.created_at, d.user_id, u.name as actor, d.product_name as search_lines");
        $q = DB::query()->fromSub($new->unionAll($old), 'documents');
        foreach (['kind', 'status'] as $key) {
            if (! empty($filters[$key])) {
                $q->where($key, $filters[$key]);
            }
        }
        if (! empty($filters['warehouse'])) {
            $q->where(fn ($q) => $q->where('warehouse_id', $filters['warehouse'])->orWhere('target_warehouse_id', $filters['warehouse']));
        }
        foreach (['from' => '>=', 'to' => '<='] as $key => $op) {
            if (! empty($filters[$key])) {
                $date = CarbonImmutable::parse($filters[$key], 'Asia/Tehran');
                $q->where('created_at', $op, ($key === 'from' ? $date->startOfDay() : $date->endOfDay())->utc());
            }
        }
        $search = trim(WorkspaceAccess::digits($filters['search'] ?? ''));
        if ($search !== '') {
            $number = preg_match('/^(WH|SD)-0*(\d+)$/i', $search, $m) ? (int) $m[2] : (ctype_digit($search) ? (int) $search : null);
            $q->where(function ($q) use ($search, $number): void {
                foreach (['warehouse_name', 'target_warehouse_name', 'supplier_name', 'actor', 'reason', 'search_lines'] as $column) {
                    $q->orWhere($column, 'like', '%'.str_replace(['%', '_'], '', $search).'%');
                }
                if ($number !== null) {
                    $q->orWhere('id', $number);
                }
            });
        }

        return $q;
    }

    public function find(string $source, int $id): array
    {
        WorkspaceAccess::check('Inventory', 'inventory.view');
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
            'can_edit' => $source === 'new' && $d->status === 'draft' && auth()->user()->can('inventory.manage') && ($d->user_id === auth()->id() || auth()->user()->hasRole('owner'))];
    }
}
