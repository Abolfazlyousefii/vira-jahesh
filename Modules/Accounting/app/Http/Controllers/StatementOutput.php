<?php

namespace Modules\Accounting\Http\Controllers;

use Modules\Accounting\Actions\Ledger;
use Modules\Accounting\Actions\StatementDesk;
use Modules\Accounting\Actions\Treasury;
use Modules\Accounting\Support\AccountingAccess;
use stdClass;

final class StatementOutput
{
    private const TITLES = ['income' => 'صورت سود و زیان', 'balance' => 'ترازنامه', 'cash' => 'صورت جریان وجوه نقد'];

    private const SECTIONS = [
        'income' => ['revenue' => 'درآمد خالص', 'cost' => 'بهای تمام‌شده', 'gross' => 'سود یا زیان ناخالص',
            'expense' => 'هزینه‌ها', 'profit' => 'سود یا زیان خالص'],
        'balance' => ['asset' => 'دارایی‌ها', 'liability' => 'بدهی‌ها', 'equity' => 'حقوق مالکانه پیش از نتیجهٔ سال',
            'earnings' => 'سود یا زیان از ابتدای سال', 'totalEquity' => 'حقوق مالکانه با نتیجهٔ سال',
            'sources' => 'بدهی و حقوق مالکانه', 'difference' => 'اختلاف ترازنامه'],
    ];

    public static function download(string $format, array $data)
    {
        AccountingAccess::check();
        $type = $data['report'];
        abort_unless(isset(self::TITLES[$type], $data['period']) && in_array($format, ['print', 'xlsx'], true), 404);
        $cash = $type === 'cash';
        if ($cash) {
            Treasury::access();
        }
        $periods = ['دورهٔ گزارش' => [$data['period'], $data['position'], $data['cash'] ?? null]];
        if (isset($data['priorPeriod'])) {
            $periods['سال پیشین'] = [$data['priorPeriod'], $data['prior'], $data['priorCash'] ?? null];
        }
        $spans = [];
        $notes = ['گزارش مدیریتی بر پایهٔ اسناد قطعی، پیش از بستن حساب‌ها.'];
        if ($cash) {
            $notes[] = 'مبنا صندوق و بانک است. وجوه در راه کارت‌خوان و انتقال داخلی در جمع ورود و خروج محسوب نمی‌شوند.';
        }
        foreach ($periods as $label => [$period, $position, $flow]) {
            $spans[] = $label.' · '.self::span($period, $type);
            if ($position['missingOpening']) {
                $notes[] = $label.' فاقد افتتاحیهٔ خودکار است.';
            }
            if ($type === 'income' && $position['revenue'] !== 0 && ! $position['groups']['cost']) {
                $notes[] = 'بهای تمام‌شده در '.$label.' گردش ندارد. پیش از اتکا به سود، ثبت بهای فروش را بررسی کنید.';
            }
            if (! $position['documents']) {
                $notes[] = 'در '.$label.' تا تاریخ گزارش سند قطعی ثبت نشده است.';
            }
            if ($position['difference'] !== 0) {
                $notes[] = 'اختلاف ترازنامه در '.$label.' برابر '.Ledger::formatAmount($position['difference']).' تومان است.';
            }
            if ($cash && $flow['groups']['unclassified']['rows']) {
                $notes[] = 'در '.$label.' گردش نقدی نیازمند طبقه‌بندی وجود دارد.';
            }
        }
        if ($cash) {
            $headings = ['دوره', 'گروه', 'شماره سند و تاریخ', 'شرح و مبنای طبقه‌بندی', 'ورود', 'خروج', 'خالص یا مانده'];
            $rows = self::cashRows($periods);
            $numeric = [4, 5, 6];
        } else {
            $headings = ['سرفصل', 'کد معین', 'شرح حساب', ...array_keys($periods)];
            $rows = self::accountRows($type, $periods);
            $numeric = range(3, count($headings) - 1);
        }

        return LedgerOutput::download($format, self::TITLES[$type], implode(' | ', $spans), implode(' ', $notes),
            $headings, $numeric, $rows, route('panel.accounting.statements', $data['params']), $type.'.xlsx', self::TITLES[$type]);
    }

    private static function span(stdClass $period, string $report): string
    {
        $dates = $report === 'balance' ? 'در تاریخ ' : Ledger::jalali($period->from).' تا ';

        return $period->name.' · '.$dates.Ledger::jalali($period->to);
    }

    private static function accountRows(string $type, array $periods): iterable
    {
        foreach (self::SECTIONS[$type] as $group => $title) {
            $accounts = $byPeriod = $totals = [];
            foreach ($periods as [, $position]) {
                $totals[] = match ($group) {
                    'totalEquity' => $position['equity'] + $position['earnings'],
                    'sources' => $position['liability'] + $position['equity'] + $position['earnings'],
                    default => $position[$group],
                };
                $byId = array_column($position['groups'][$group] ?? [], null, 'id');
                $accounts += $byId;
                $byPeriod[] = $byId;
            }
            uasort($accounts, fn ($left, $right) => strcmp($left['code'], $right['code']));
            foreach ($accounts as $id => $account) {
                $amounts = array_map(fn ($items) => $items[$id]['amount'] ?? 0, $byPeriod);
                yield [$title, (string) $account['code'], $account['name'], ...$amounts];
            }
            yield ['جمع', '', $title, ...$totals];
        }
    }

    private static function cashRows(array $periods): iterable
    {
        foreach ($periods as $label => [, , $flow]) {
            yield [$label, 'مانده', '', 'ابتدای دوره', '', '', $flow['opening']];
            foreach ($flow['groups'] as $key => $group) {
                if ($key !== 'transfer') {
                    yield [$label, 'جمع', '', StatementDesk::FLOWS[$key], $group['in'], $group['out'], $group['net']];
                }
            }
            yield [$label, 'جمع', '', 'تغییر خالص وجه نقد', array_sum(array_column($flow['groups'], 'in')),
                array_sum(array_column($flow['groups'], 'out')), array_sum(array_column($flow['groups'], 'net'))];
            yield [$label, 'مانده', '', 'پایان دوره', '', '', $flow['closing']];
            yield [$label, 'کنترل', '', 'اختلاف با دفتر', '', '', $flow['difference']];

            foreach (StatementDesk::FLOWS as $key => $title) {
                $entries = $key === 'opening' ? $flow['openingRows'] : $flow['groups'][$key]['rows'];
                foreach ($entries as $row) {
                    yield [$label, $title, 'سند '.$row['number'].' · '.Ledger::jalali($row['date']),
                        $row['description'].' · '.$row['basis'], $row['incoming'], $row['outgoing'], $row['amount']];
                }
            }
        }
    }
}
