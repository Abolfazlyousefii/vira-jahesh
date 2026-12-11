<?php

namespace Modules\Catalog\Actions;

use Modules\Core\Support\WorkspaceAccess;

final class CatalogOutput
{
    public function query(array $filters, array $selected = [], bool $all = false, array $excluded = [])
    {
        WorkspaceAccess::check('Catalog', 'catalog.manage');
        $action = app(CatalogProductQuery::class);
        $q = $action->skus($filters)->reorder()->orderBy('products.id');
        if (! $all && $selected) {
            abort_if(count($selected) > 1000, 422);
            $allowed = $action->rows($filters)->whereIn('products.id', $selected)->get(['products.id', 'group_id']);
            if (($filters['mode'] ?? 'products') === 'variants') {
                return $q->whereIn('products.id', $allowed->pluck('id'));
            }
            $q->where(fn ($w) => $w->whereIn('products.id', $allowed->whereNull('group_id')->pluck('id'))->orWhereIn('group_id', $allowed->pluck('group_id')->filter()));
        }

        if ($all && $excluded) {
            abort_if(count($excluded) > 1000, 422);
            $allowed = $action->rows($filters)->whereIn('products.id', $excluded)->get();
            if (($filters['mode'] ?? 'products') === 'variants') {
                $q->whereNotIn('products.id', $allowed->pluck('id'));
            } else {
                $q->whereNotIn('products.id', $allowed->whereNull('group_id')->pluck('id'))->where(fn ($w) => $w->whereNull('group_id')->orWhereNotIn('group_id', $allowed->pluck('group_id')->filter()));
            }
        }

        return $q;
    }

    public function csv(array $filters, array $selected = [], bool $all = false, array $excluded = [])
    {
        $q = $this->query($filters, $selected, $all, $excluded);

        return response()->streamDownload(function () use ($q): void {
            $s = fopen('php://output', 'wb');
            fwrite($s, "\xEF\xBB\xBF");
            fputcsv($s, ['نام کالا', 'SKU', 'MPN', 'بارکد داخلی', 'GTIN', 'ویژگی‌ها', 'قیمت (تومان)', 'واحد', 'موجودی فیزیکی', 'آزاد', 'وضعیت ثبت'], ';', '"', '');
            $q->chunk(200, function ($rows) use ($s): void {
                foreach ($rows as $p) {
                    $values = [$p->name, $p->sku, $p->mpn, $p->barcode, $p->gtin, json_encode($p->options, JSON_UNESCAPED_UNICODE), $p->price_toman, $p->unit, $p->physical, $p->free, $p->lifecycle];
                    fputcsv($s, array_map(fn ($v) => preg_match('/^[\x00-\x20]*[=+@-]/u', (string) $v) ? "'".$v : (string) $v, $values), ';', '"', '');
                }
            });
            fclose($s);
        }, 'vira-products-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }

    public function barcode(string $value): ?string
    {
        if (! preg_match('/^[0-9]{13}$/', $value)) {
            return null;
        }
        $sum = 0;
        foreach (str_split(substr($value, 0, 12)) as $i => $d) {
            $sum += (int) $d * ($i % 2 ? 3 : 1);
        }
        if ((10 - $sum % 10) % 10 !== (int) $value[12]) {
            return null;
        }
        $left = ['0001101', '0011001', '0010011', '0111101', '0100011', '0110001', '0101111', '0111011', '0110111', '0001011'];
        $even = ['0100111', '0110011', '0011011', '0100001', '0011101', '0111001', '0000101', '0010001', '0001001', '0010111'];
        $right = ['1110010', '1100110', '1101100', '1000010', '1011100', '1001110', '1010000', '1000100', '1001000', '1110100'];
        $parity = ['LLLLLL', 'LLGLGG', 'LLGGLG', 'LLGGGL', 'LGLLGG', 'LGGLLG', 'LGGGLL', 'LGLGLG', 'LGLGGL', 'LGGLGL'];
        $bits = '101';
        for ($i = 1; $i <= 6; $i++) {
            $bits .= ($parity[(int) $value[0]][$i - 1] === 'L' ? $left : $even)[(int) $value[$i]];
        }
        $bits .= '01010';
        for ($i = 7; $i < 13; $i++) {
            $bits .= $right[(int) $value[$i]];
        }$bits .= '101';
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" role="img" aria-label="EAN-13 '.$value.'" preserveAspectRatio="none" viewBox="0 0 117 62" width="100%" height="62"><rect width="117" height="62" fill="white"/>';
        foreach (str_split($bits) as $i => $bit) {
            if ($bit === '1') {
                $svg .= '<rect x="'.($i + 11).'" y="2" width="1" height="44" fill="black"/>';
            }
        }

        return $svg.'<text x="58.5" y="59" text-anchor="middle" font-size="10" font-family="monospace" fill="black">'.$value.'</text></svg>';
    }
}
