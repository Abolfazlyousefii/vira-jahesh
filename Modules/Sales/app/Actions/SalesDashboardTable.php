<?php

namespace Modules\Sales\Actions;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Modules\Core\Support\WorkspaceAccess;

final class SalesDashboardTable
{
    public function state(array $input): array
    {
        $s = array_intersect_key($input, array_flip(['view', 'query', 'sort', 'direction', 'category', 'product', 'paymentTab', 'method', 'unit']));
        $s = array_replace(['view' => 'overview', 'query' => '', 'sort' => 'sales', 'direction' => 'desc', 'category' => '', 'product' => '', 'paymentTab' => 'receipts', 'method' => 'all', 'unit' => ''], array_filter($s, fn ($value) => $value !== null));
        Validator::make($s, ['view' => 'in:overview,teams,products,payments', 'query' => 'string|max:120', 'sort' => 'in:sales,name,invoiceCount,received,outstanding', 'direction' => 'in:asc,desc', 'category' => 'nullable|string|max:160', 'product' => 'nullable|string|max:80', 'paymentTab' => 'in:receipts,refunds,cheques', 'method' => 'in:all,cash,card', 'unit' => 'nullable|string|max:60'], [], ['view' => 'بخش گزارش', 'query' => 'جست‌وجو', 'sort' => 'مرتب‌سازی', 'direction' => 'جهت مرتب‌سازی', 'category' => 'گروه کالا', 'product' => 'کالا', 'paymentTab' => 'نوع رویداد', 'method' => 'روش دریافت', 'unit' => 'واحد اندازه‌گیری'])->validate();

        return $s;
    }

    public static function units(array $units): string
    {
        return collect($units)->map(fn ($q, $u) => number_format($q).' '.$u)->join(' · ') ?: '۰';
    }

    private function add(int $a, int $b): int
    {
        if (($b > 0 && $a > PHP_INT_MAX - $b) || ($b < 0 && $a < PHP_INT_MIN - $b)) {
            throw ValidationException::withMessages(['from' => 'گزارش بزرگ است؛ بازه را محدود کنید.']);
        }

        return $a + $b;
    }

    public function totalMoney(array $rows, string $key = 'sales'): int
    {
        $sum = 0;
        foreach ($rows as $row) {
            $sum = $this->add($sum, $row[$key]);
        }

        return $sum;
    }

    public function nodes(array $r, array $s): array
    {
        $nodes = [];
        foreach ($r['products'] as $p) {
            if ($s['category'] !== '' && $p['category'] !== $s['category']) {
                continue;
            }
            if ($s['product'] !== '' && $p['product_id'] !== $s['product']) {
                continue;
            }
            $level = $s['product'] !== '' ? 'variant' : ($s['category'] !== '' ? 'product' : 'category');
            $id = match ($level) {
                'variant' => $p['id'],'product' => $p['product_id'],default => $p['category']
            };
            $nodes[$id] ??= ['id' => (string) $id, 'name' => match ($level) {
                'variant' => $p['name'],'product' => $p['product_name'],default => $p['category']
            }, 'kind' => $level, 'sku' => $level === 'variant' ? $p['sku'] : '', 'attributes' => $level === 'variant' ? $p['attributes'] : '', 'search' => '', 'category' => $p['category'], 'sales' => 0, 'returned' => 0, 'units' => [], 'color' => SalesDashboardReport::COLORS[count($nodes) % 8]];
            $nodes[$id]['search'] .= ' '.$p['name'].' '.$p['sku'].' '.$p['attributes'];
            $nodes[$id]['sales'] = $this->add($nodes[$id]['sales'], $p['sales']);
            $nodes[$id]['returned'] += $p['returned'];
            $nodes[$id]['units'][$p['unit']] = ($nodes[$id]['units'][$p['unit']] ?? 0) + $p['quantity'];
        }

        return array_values($nodes);
    }

    public function rows(array $r, array $input): array
    {
        $s = $this->state($input);
        $rows = match ($s['view']) {
            'teams' => $r['sellers'],'products' => $this->nodes($r, $s),default => $r['events']
        };
        if ($s['view'] === 'payments') {
            $rows = array_values(array_filter($rows, fn ($e) => $s['paymentTab'] === 'cheques' ? false : ($s['paymentTab'] === 'refunds' ? $e['type'] === 'return' && $e['method'] !== 'debt' : $e['type'] === 'sale' && $e['received'] > 0) && ($s['method'] === 'all' || $e['method'] === $s['method'])));
        }
        $q = mb_strtolower(WorkspaceAccess::digits($s['query']));
        $rows = array_filter($rows, fn ($row) => $q === '' || str_contains(mb_strtolower(WorkspaceAccess::digits(implode(' ', array_filter([$row['name'] ?? '', $row['search'] ?? '', $row['sku'] ?? '', $row['customer'] ?? '', $row['number'] ?? '', $row['seller_name'] ?? ''])))), $q));

        return collect($rows)->sortBy(fn ($row) => $row[$s['sort']] ?? $row['sort'] ?? 0, SORT_REGULAR, $s['direction'] === 'desc')->values()->all();
    }

    public function export(array $r, array $input): array
    {
        $s = $this->state($input);
        $rows = $this->rows($r, $s);
        $headers = match ($s['view']) {
            'teams' => ['فروشنده', 'فروش خالص ـ تومان', 'فاکتور', 'مقدار خالص', 'وصول اولیه مرتبط ـ تومان', 'ماندهٔ اولیه ـ تومان'],'products' => ['نام', 'کد', 'گروه', 'ویژگی‌ها', 'مقدار خالص', 'مقدار مرجوعی', 'فروش خالص ـ تومان'],default => ['نوع رویداد', 'فاکتور', 'تاریخ رویداد ـ تهران', 'مشتری', 'فروشنده', 'اثر فروش ـ تومان', 'دریافت یا بازپرداخت ـ تومان', 'روش']
        };

        return ['headers' => $headers, 'rows' => array_map(fn ($e) => match ($s['view']) {
            'teams' => [$e['name'], $e['sales'], $e['invoiceCount'], self::units($e['units']), $e['received'], $e['outstanding']],'products' => [$e['name'], $e['sku'], $e['category'], $e['attributes'], self::units($e['units']), $e['returned'], $e['sales']],default => [$e['type'] === 'sale' ? 'صدور و دریافت اولیه' : ($e['method'] === 'debt' ? 'مرجوعی و کاهش بدهی' : 'مرجوعی و بازپرداخت'), $e['number'], $e['date'], $e['customer'], $e['seller_name'], $e['amount'], $e['received'], ['cash' => 'نقدی', 'card' => 'کارت', 'terms' => 'شرایطی', 'debt' => 'کاهش بدهی'][$e['method']] ?? $e['method']]
        }, $rows)];
    }
}
