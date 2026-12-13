<?php

namespace Modules\Inventory\Actions;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Core\Support\WorkspaceAccess;

final class ReservationDirectory
{
    public const FILTERS = [
        'active' => 'رزروهای فعال',
        'pending' => 'در انتظار مالی',
        'committed' => 'تأییدشده برای تحویل',
        'history' => 'سوابق',
    ];

    public const OUTCOMES = [
        'returned' => 'برگشت برای اصلاح',
        'rejected' => 'ردشده',
        'canceled' => 'لغوشده',
        'expired' => 'مهلت تمام شده',
        'consumed' => 'خروج ثبت شد',
    ];

    public function view(string $search, string $warehouse, string $status): array
    {
        WorkspaceAccess::check('Inventory', 'inventory.view');
        abort_unless(config('vira.reservation_overview.enabled'), 404);
        $term = str_replace(['%', '_'], '', WorkspaceAccess::digits(mb_substr($search, 0, 100)));
        $pattern = '%'.$term.'%';
        $reservations = DB::table('inventory_reservations as reservation')
            ->join('warehouses as warehouse', 'reservation.warehouse_id', '=', 'warehouse.id')
            ->join('products as product', 'reservation.product_id', '=', 'product.id')
            ->leftJoin('product_groups as family', 'product.group_id', '=', 'family.id')
            ->when($warehouse !== '', fn (Builder $query) => $query->where('reservation.warehouse_id', (int) $warehouse))
            ->when($term !== '', fn (Builder $query) => $query->where(fn (Builder $match) => $match
                ->where('product.name', 'like', $pattern)->orWhere('family.name', 'like', $pattern)
                ->orWhere('product.sku', 'like', $pattern)->orWhere('product.barcode', $term)))
            ->select('reservation.id', 'reservation.source', 'reservation.quantity', 'reservation.expires_at',
                'reservation.closed_at', 'reservation.outcome', 'product.name', 'product.sku', 'product.unit',
                'product.color', 'product.size', 'warehouse.name as warehouse_name', 'family.name as family_name')
            ->selectRaw("CASE WHEN reservation.closed_at IS NOT NULL OR reservation.expires_at <= ? THEN 'history'
                WHEN reservation.expires_at IS NULL THEN 'committed' ELSE 'pending' END AS state", [now()]);

        $query = DB::query()->fromSub($reservations, 'reservation_rows');
        $recordCounts = (clone $query)->selectRaw('state, COUNT(*) AS line_count')->groupBy('state')->pluck('line_count', 'state');
        $counts = [];
        foreach (['pending', 'committed', 'history'] as $state) {
            $counts[$state] = (int) ($recordCounts[$state] ?? 0);
        }

        $rows = $status === 'active' ? $query->whereIn('state', ['pending', 'committed']) : $query->where('state', $status);
        if ($status === 'history') {
            $rows->orderByRaw("CASE WHEN outcome = 'expired' THEN expires_at ELSE COALESCE(closed_at, expires_at) END DESC");
        } else {
            $rows->orderByRaw('CASE WHEN expires_at IS NULL THEN 1 ELSE 0 END')->orderBy('expires_at');
        }

        return ['rows' => $rows->orderByDesc('id')->paginate(24), 'counts' => $counts];
    }
}
