<?php

namespace Modules\Sales\Actions;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Catalog\Actions\ReportProductMetadata;
use Modules\Core\Models\OrganizationUnit;
use Modules\Core\Support\SalesReportAccess;
use Modules\Inventory\Actions\ReportWarehouses;
use Modules\Sales\Models\Sale;
use Morilog\Jalali\Jalalian;

final class SalesDashboardReport
{
    const COLORS = ['#168b85', '#416cc4', '#8653bc', '#b38326', '#408fb4', '#c97b4e', '#b25d88', '#469775'];

    public function options(): array
    {
        $employees = app(SalesReportAccess::class)->employees();
        $units = OrganizationUnit::whereIn('id', $employees->pluck('organization_unit_id')->filter())->orderBy('name')->get(['id', 'name']);

        return ['employees' => $employees, 'teams' => $units, 'warehouses' => app(ReportWarehouses::class)->handle(app(SalesReportAccess::class)->employeeIds() === null ? null : app(SalesReportAccess::class)->scope(Sale::query())->select('warehouse_id')->toBase())];
    }

    public function filters(array $input): array
    {
        $today = Jalalian::fromCarbon(now('Asia/Tehran'))->format('Y/m/d');
        $f = app(SalesReport::class)->filters($input + ['from' => $today, 'to' => $today]);
        $options = $this->options();
        if ($f['warehouse'] !== '') {
            abort_unless($options['warehouses']->contains('id', (int) $f['warehouse']), 403);
        }
        foreach (['seller', 'team'] as $key) {
            $id = $input[$key] ?? '';
            abort_unless(is_scalar($id), 422);
            $id = (string) $id;
            abort_unless($id === '' || ctype_digit($id), 422);
            if ($id !== '') {
                abort_unless(($key === 'seller' ? $options['employees'] : $options['teams'])->contains('id', (int) $id), 403);
            }
            $f[$key] = $id;
        }
        if ($f['seller'] !== '' && $f['team'] !== '') {
            abort_unless($options['employees']->firstWhere('id', (int) $f['seller'])?->organization_unit_id === (int) $f['team'], 403);
        }

        return $f;
    }

    public function bounds(array $f): array
    {
        $start = Jalalian::fromFormat('Y/m/d', $f['from'])->toCarbon()->setTimezone('Asia/Tehran')->startOfDay();
        $end = Jalalian::fromFormat('Y/m/d', $f['to'])->toCarbon()->setTimezone('Asia/Tehran')->startOfDay()->addDay();

        return [$start->utc(), $end->utc()];
    }

    public function query(array $f)
    {
        return app(SalesReportAccess::class)->scope(Sale::query())->when($f['channel'] !== 'all', fn ($q) => $q->where('channel', $f['channel']))
            ->when($f['warehouse'] !== '', fn ($q) => $q->where('warehouse_id', (int) $f['warehouse']))
            ->when($f['seller'] !== '', fn ($q) => $q->where('assigned_employee_id', (int) $f['seller']))
            ->when($f['team'] !== '', fn ($q) => $q->whereHas('assignedEmployee', fn ($e) => $e->where('organization_unit_id', (int) $f['team'])));
    }

    private function add(int $a, int $b): int
    {
        if (($b > 0 && $a > PHP_INT_MAX - $b) || ($b < 0 && $a < PHP_INT_MIN - $b)) {
            throw ValidationException::withMessages(['from' => 'مبلغ گزارش بزرگ است؛ بازه را کوتاه‌تر کنید.']);
        }

        return $a + $b;
    }

    private function amount(int $q, int $price): int
    {
        if ($q < 0 || $price < 0 || ($q && $price > intdiv(PHP_INT_MAX, $q))) {
            throw ValidationException::withMessages(['from' => 'مبلغ گزارش از سقف محاسبه بیشتر است.']);
        }

        return $q * $price;
    }

    public function handle(array $input, ?Carbon $cutoff = null): array
    {
        $f = $this->filters($input);
        [$start,$end] = $this->bounds($f);
        $asOf = now()->utc();
        $end = $end->min(($cutoff ?? $asOf)->copy()->addSecond());

        return DB::transaction(function () use ($f, $start, $end, $asOf) {
            $sales = $this->query($f)->where(fn ($q) => $q->where(fn ($q) => $q->where('created_at', '>=', $start)->where('created_at', '<', $end))
                ->orWhereHas('returns', fn ($r) => $r->where('sale_returns.created_at', '>=', $start)->where('sale_returns.created_at', '<', $end)))
                ->with(['items.returns', 'assignedEmployee', 'issuer:id,name'])->orderBy('id')->limit(10001)->get();
            if ($sales->count() > 10000 || $sales->sum(fn ($s) => $s->items->count()) > 20000 || $sales->sum(fn ($s) => $s->items->sum(fn ($i) => $i->returns->count())) > 20000) {
                throw ValidationException::withMessages(['from' => 'گزارش بزرگ است؛ بازه یا دامنه را محدود کنید.']);
            }
            $meta = app(ReportProductMetadata::class)->handle($sales->flatMap(fn ($s) => $s->items->pluck('product_id'))->unique()->all());
            $totals = ['sales' => 0, 'gross' => 0, 'received' => 0, 'outstanding' => 0, 'refunds' => 0, 'returnAmount' => 0, 'invoiceCount' => 0, 'customerCount' => 0, 'units' => []];
            $sellers = [];
            $products = [];
            $events = [];
            $customers = [];
            $timeline = [];
            $methods = ['cash' => ['id' => 'cash', 'name' => 'نقدی', 'color' => '#469775', 'value' => 0], 'card' => ['id' => 'card', 'name' => 'کارت‌خوان', 'color' => '#168b85', 'value' => 0]];
            $daily = $start->copy()->timezone('Asia/Tehran')->diffInDays($end->copy()->timezone('Asia/Tehran')) >= 1;
            for ($time = $start->copy(); $time->lt($end); $daily ? $time->addDay() : $time->addHour()) {
                $key = $time->copy()->timezone('Asia/Tehran')->format($daily ? 'Y-m-d' : 'Y-m-d H:00');
                $timeline[$key] = ['id' => $key, 'name' => Jalalian::fromCarbon($time->copy()->timezone('Asia/Tehran'))->format($daily ? 'm/d' : 'H:00'), 'value' => 0, 'count' => 0, 'units' => []];
            }
            foreach ($sales as $s) {
                $key = $s->assigned_employee_id ? 'e'.$s->assigned_employee_id : 'u'.$s->user_id;
                $sellers[$key] ??= ['id' => $key, 'employee_id' => $s->assigned_employee_id, 'name' => $s->assignedEmployee?->name ?? 'فاقد انتساب فروشنده', 'issuer' => $s->issuer?->name ?? 'ثبت‌کننده حذف‌شده', 'team_id' => $s->assignedEmployee?->organization_unit_id, 'manager_id' => $s->assignedEmployee?->manager_id, 'sales' => 0, 'invoiceCount' => 0, 'received' => 0, 'outstanding' => 0, 'units' => [], 'customerIds' => [], 'color' => self::COLORS[count($sellers) % 8]];
                $sold = $s->created_at->gte($start) && $s->created_at->lt($end);
                if ($sold) {
                    $totals['gross'] = $this->add($totals['gross'], $s->total_toman);
                    $totals['sales'] = $this->add($totals['sales'], $s->total_toman);
                    $totals['invoiceCount']++;
                    if ($s->customer_id) {
                        $customers[$s->customer_id] = true;
                        $sellers[$key]['customerIds'][$s->customer_id] = true;
                    }
                    $received = $s->received_toman;
                    $balance = $s->balance_toman;
                    $totals['received'] = $this->add($totals['received'], $received);
                    $totals['outstanding'] = $this->add($totals['outstanding'], $balance);
                    if (isset($methods[$s->payment_method])) {
                        $methods[$s->payment_method]['value'] = $this->add($methods[$s->payment_method]['value'], $received);
                    }
                    $sellers[$key]['sales'] = $this->add($sellers[$key]['sales'], $s->total_toman);
                    $sellers[$key]['invoiceCount']++;
                    $sellers[$key]['received'] = $this->add($sellers[$key]['received'], $received);
                    $sellers[$key]['outstanding'] = $this->add($sellers[$key]['outstanding'], $balance);
                    $bucket = $s->created_at->copy()->timezone('Asia/Tehran')->format($daily ? 'Y-m-d' : 'Y-m-d H:00');
                    if (isset($timeline[$bucket])) {
                        $timeline[$bucket]['value'] = $this->add($timeline[$bucket]['value'], $s->total_toman);
                        $timeline[$bucket]['count']++;
                    }
                    $events[] = $this->event($s, 'sale', $s->id, $s->created_at, $s->total_toman, $received, $s->payment_method, $key);
                }
                foreach ($s->items as $line) {
                    $m = $meta->get($line->product_id);
                    $unit = $m?->unit ?: ($m ? 'عدد' : 'واحد ثبت‌نشده');
                    $pid = $line->product_id;
                    $products[$pid] ??= ['id' => (string) $pid, 'name' => $line->name, 'sku' => $line->sku, 'unit' => $unit, 'category' => $m?->category ?: 'بدون گروه', 'product_id' => $m?->group_id ? 'g'.$m->group_id : 'p'.$pid, 'product_name' => $m?->group?->name ?? $line->name, 'attributes' => collect([$m?->color, $m?->size, ...array_map(fn ($k, $v) => $k.': '.$v, array_keys($m?->options ?? []), array_values($m?->options ?? []))])->filter()->join(' · '), 'sales' => 0, 'quantity' => 0, 'returned' => 0, 'color' => self::COLORS[count($products) % 8]];
                    $qty = $sold ? $line->quantity : 0;
                    $amount = $sold ? $this->amount($line->quantity, $line->unit_price_toman) : 0;
                    foreach ($line->returns as $r) {
                        if ($r->created_at->lt($start) || ! $r->created_at->lt($end)) {
                            continue;
                        }
                        $qty -= $r->quantity;
                        $amount = $this->add($amount, -$r->refund_toman);
                        $products[$pid]['returned'] += $r->quantity;
                        $totals['returnAmount'] = $this->add($totals['returnAmount'], $r->refund_toman);
                        $refund = $r->refund_method === 'debt' ? 0 : $r->refund_toman;
                        $totals['refunds'] = $this->add($totals['refunds'], $refund);
                        $totals['sales'] = $this->add($totals['sales'], -$r->refund_toman);
                        $sellers[$key]['sales'] = $this->add($sellers[$key]['sales'], -$r->refund_toman);
                        $bucket = $r->created_at->copy()->timezone('Asia/Tehran')->format($daily ? 'Y-m-d' : 'Y-m-d H:00');
                        if (isset($timeline[$bucket])) {
                            $timeline[$bucket]['value'] = $this->add($timeline[$bucket]['value'], -$r->refund_toman);
                        }
                        $events[] = $this->event($s, 'return', $r->id, $r->created_at, -$r->refund_toman, $refund, $r->refund_method, $key);
                    }
                    $products[$pid]['quantity'] += $qty;
                    $products[$pid]['sales'] = $this->add($products[$pid]['sales'], $amount);
                    $totals['units'][$unit] = ($totals['units'][$unit] ?? 0) + $qty;
                    $sellers[$key]['units'][$unit] = ($sellers[$key]['units'][$unit] ?? 0) + $qty;
                    if ($sold) {
                        $bucket = $s->created_at->copy()->timezone('Asia/Tehran')->format($daily ? 'Y-m-d' : 'Y-m-d H:00');
                        if (isset($timeline[$bucket])) {
                            $timeline[$bucket]['units'][$unit] = ($timeline[$bucket]['units'][$unit] ?? 0) + $line->quantity;
                        }
                    }
                    foreach ($line->returns as $r) {
                        if ($r->created_at->gte($start) && $r->created_at->lt($end)) {
                            $bucket = $r->created_at->copy()->timezone('Asia/Tehran')->format($daily ? 'Y-m-d' : 'Y-m-d H:00');
                            if (isset($timeline[$bucket])) {
                                $timeline[$bucket]['units'][$unit] = ($timeline[$bucket]['units'][$unit] ?? 0) - $r->quantity;
                            }
                        }
                    }
                }
            }
            $totals['customerCount'] = count($customers);
            foreach ($sellers as &$row) {
                $row['customerCount'] = count($row['customerIds']);
            }unset($row);

            return ['filters' => $f, 'totals' => $totals, 'sellers' => collect($sellers)->sortByDesc('sales')->values()->all(), 'products' => collect($products)->sortByDesc('sales')->values()->all(), 'methods' => array_values($methods), 'timeline' => array_values($timeline), 'events' => collect($events)->sortByDesc('sort')->values()->all(), 'asOf' => $asOf->timezone('Asia/Tehran')->format('H:i:s'), 'capabilities' => ['cheques' => false, 'receiptLedger' => false, 'historicalTeam' => false]];
        });
    }

    private function event($s, string $type, int $id, $date, int $amount, int $received, string $method, string $seller): array
    {
        $d = $date->copy()->timezone('Asia/Tehran');

        return ['type' => $type, 'id' => $id, 'sale_id' => $s->id, 'number' => $s->invoice_number, 'date' => Jalalian::fromCarbon($d)->format('Y/m/d').' '.$d->format('H:i'), 'bucketHour' => $d->format('Y-m-d H:00'), 'bucketDay' => $d->format('Y-m-d'), 'sort' => $date->format('Y-m-d H:i:s'), 'customer' => $s->customer_name ?: 'مشتری گذری', 'seller' => $seller, 'seller_name' => $s->assignedEmployee?->name ?? 'فاقد انتساب فروشنده', 'amount' => $amount, 'received' => $received, 'balance' => $s->balance_toman, 'method' => $method];
    }

    public function invoice(int $id, array $input): array
    {
        $f = $this->filters($input);
        $sale = $this->query($f)->with(['items.returns', 'assignedEmployee', 'issuer:id,name'])->findOrFail($id);
        // Only invoices represented by a report event may be opened from this report.
        [$start,$end] = $this->bounds($f);
        abort_unless(($sale->created_at->gte($start) && $sale->created_at->lt($end)) || $sale->returns()->where('sale_returns.created_at', '>=', $start)->where('sale_returns.created_at', '<', $end)->exists(), 404);

        return ['id' => $sale->id, 'number' => $sale->invoice_number, 'customer' => $sale->customer_name ?: 'مشتری گذری', 'seller' => $sale->assignedEmployee?->name ?? 'فاقد انتساب فروشنده', 'issuer' => $sale->issuer?->name, 'issuance_seller' => $sale->issuance_seller_name, 'issuance_team' => $sale->issuance_attribution['organization_unit_name'] ?? 'ثبت نشده', 'date' => Jalalian::fromCarbon($sale->created_at->timezone('Asia/Tehran'))->format('Y/m/d H:i'), 'total' => $sale->total_toman, 'received' => $sale->received_toman, 'balance' => $sale->balance_toman, 'method' => $sale->payment_label, 'items' => $sale->items->map(fn ($i) => ['name' => $i->name, 'sku' => $i->sku, 'quantity' => $i->quantity, 'price' => $i->unit_price_toman, 'amount' => $this->amount($i->quantity, $i->unit_price_toman), 'returned' => $i->returned_quantity])->all(), 'returns' => $sale->returns()->get()->map(fn ($r) => ['id' => $r->id, 'quantity' => $r->quantity, 'amount' => $r->refund_toman, 'method' => $r->refund_method, 'date' => Jalalian::fromCarbon($r->created_at->timezone('Asia/Tehran'))->format('Y/m/d H:i')])->all()];
    }
}
