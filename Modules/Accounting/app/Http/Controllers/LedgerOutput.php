<?php

namespace Modules\Accounting\Http\Controllers;

use App\Support\TabularWorkbook;

final class LedgerOutput
{
    public static function download(string $format, string $title, string $span, string $note, array $headings, array $numeric, iterable $rows, string $backUrl, string $filename, string $sheet = 'گردش حساب')
    {
        if ($format === 'print') {
            return response()->view('accounting::party-ledger-print', compact('title', 'span', 'note', 'headings', 'numeric', 'rows', 'backUrl'))
                ->header('Cache-Control', 'private, no-store');
        }

        $path = app(TabularWorkbook::class)->create($sheet, $headings, $rows, 'تعداد ردیف‌ها برای یک فایل اکسل زیاد است؛ بازه یا فیلتر را محدود کنید.',
            [[1, 1, 18], [2, 3, 32], [4, count($headings), 24]], [$title, $span.' · تومان · '.$note]);

        return response()->streamDownload(function () use ($path): void {
            try {
                readfile($path);
            } finally {
                unlink($path);
            }
        }, $filename, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'Cache-Control' => 'private, no-store']);
    }
}
