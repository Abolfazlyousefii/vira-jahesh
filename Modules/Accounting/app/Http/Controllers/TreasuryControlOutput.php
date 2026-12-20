<?php

namespace Modules\Accounting\Http\Controllers;

use Modules\Accounting\Actions\ChequeBook;
use Modules\Accounting\Actions\Ledger;
use Modules\Accounting\Actions\Treasury;

final class TreasuryControlOutput
{
    public static function download(string $side, string $format, array $data)
    {
        Treasury::access();
        abort_unless(in_array($format, ['print', 'xlsx'], true) && isset($data['year'], $data['years'][$data['year']]), 404);
        $year = $data['years'][$data['year']];

        if ($side === 'liquidity') {
            abort_unless($data['available'], 404);
            $span = $year.' · '.$data['today'].' تا '.$data['until'];
            $note = 'ماندهٔ امروز '.Ledger::formatAmount($data['opening']).' · ماندهٔ پیش‌بینی‌شده '.Ledger::formatAmount($data['closing'])
                .' · بیشترین کسری '.Ledger::formatAmount($data['shortage'])
                .' · معوقات و وجوه در راه کارت‌خوان در پیش‌بینی منظور نشده‌اند.'
                .($data['canCheques'] ? '' : ' سررسید چک‌ها در دسترس نیست.').' '.$data['message'];

            return LedgerOutput::download($format, 'گزارش کامل نقدینگی و سررسیدها', $span, $note,
                ['سررسید', 'منبع', 'عنوان', 'وضعیت', 'ورود پیش‌بینی', 'خروج پیش‌بینی', 'ورود معوق', 'خروج معوق'],
                [4, 5, 6, 7], self::maturities($data['rows']),
                route('panel.accounting.treasury.liquidity', ['year' => $data['year'], 'days' => $data['days']]),
                'liquidity.xlsx', 'نقدینگی و سررسیدها');
        }

        abort_unless($side === 'reconcile' && $data['fund'] !== '', 404);
        $fund = collect($data['funds'])->firstWhere('key', $data['fund']);
        abort_unless($fund, 404);
        $title = 'گزارش کامل مغایرت‌گیری '.Treasury::FUNDS[$fund['method']].' · '.$fund['name'];
        $note = 'مبلغ مثبت واریز و مبلغ منفی برداشت است. شناسهٔ تطبیق مشترک، ردیف‌های مرتبط را نشان می‌دهد. ستون‌های صورت‌حساب و دفتر را جداگانه جمع کنید.';

        return LedgerOutput::download($format, $title, $year, $note,
            ['تاریخ', 'منبع و ردیف', 'شرح', 'پیگیری', 'مبلغ صورت‌حساب', 'مبلغ دفتر', 'وضعیت', 'شناسهٔ تطبیق'],
            [4, 5], self::transactions($data),
            route('panel.accounting.treasury.reconcile', ['year' => $data['year'], 'fund' => $data['fund']]),
            'reconciliation.xlsx', 'مغایرت‌گیری');
    }

    private static function maturities(array $rows): iterable
    {
        foreach ($rows as $item) {
            $in = $item['kind'] === 'in';
            $late = $item['overdue'];
            $amount = $item['amount'];
            $source = $item['source'] === 'cheque' ? 'چک '.ChequeBook::number($item['id']) : 'برنامه '.$item['id'];
            yield [
                $item['date'], $source, $item['title'],
                $late ? 'سررسیدگذشته' : 'در بازه',
                ! $late && $in ? $amount : '', ! $late && ! $in ? $amount : '',
                $late && $in ? $amount : '', $late && ! $in ? $amount : '',
            ];
        }
    }

    private static function transactions(array $data): iterable
    {
        // A single statement row can settle multiple ledger lines. Emit each source only once.
        foreach (['rows', 'lines'] as $source) {
            $statement = $source === 'rows';
            foreach ($data[$source] as $entry) {
                $origin = $statement ? 'صورت‌حساب ' : 'سند '.$entry['number'].' · ردیف ';
                yield [
                    $entry['date'], $origin.$entry['id'], $entry['description'], $entry['reference'],
                    $statement ? $entry['amount'] : '', $statement ? '' : $entry['amount'],
                    $entry['match'] === null ? 'تطبیق‌نیافته' : 'تطبیق‌شده', (string) $entry['match'],
                ];
            }
        }
    }
}
