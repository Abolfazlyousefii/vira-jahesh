<?php

namespace Modules\Sales\Http\Controllers;

use Illuminate\Http\Request;
use Modules\Sales\Actions\SalesDashboardReport;
use Modules\Sales\Actions\SalesDashboardTable;

final class SalesDashboardOutputController
{
    public function __invoke(Request $request)
    {
        $report = app(SalesDashboardReport::class)->handle($request->query());
        $table = app(SalesDashboardTable::class)->export($report, $request->query());
        if ($request->routeIs('panel.reports.dashboard.print')) {
            return response()->view('sales::print.dashboard', ['report' => $report, 'table' => $table, 'view' => app(SalesDashboardTable::class)->state($request->query())['view']])->header('Cache-Control', 'private, no-store');
        }

        return response()->streamDownload(function () use ($table, $report) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['گزارش فروش ـ تومان ـ تهران', $report['filters']['from'], $report['filters']['to'], 'محدودهٔ مجاز فعلی'], ',', '"', '');
            fputcsv($out, ['تیم', $report['filters']['team'] ?: 'همه مجاز', 'فروشنده', $report['filters']['seller'] ?: 'همه مجاز', 'منبع دریافت', 'ثبت اولیه نقد/کارت؛ چک و وصول بعدی موجود نیست'], ',', '"', '');
            fputcsv($out, $table['headers'], ',', '"', '');
            foreach ($table['rows'] as $row) {
                $safe = array_map(function ($v) {
                    if (is_string($v) && preg_match('/^(?:[\s\p{Z}]*[=+\-@]|[\t\r\n])/u', $v)) {
                        return "'".$v;
                    }

                    return $v;
                }, $row);
                fputcsv($out, $safe, ',', '"', '');
            }fclose($out);
        }, 'vira-sales-dashboard.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }
}
