<?php

namespace Modules\Accounting\Actions;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Accounting\Support\AccountingAccess;
use Modules\Accounting\Support\ChartRules;
use stdClass;

final class FiscalClosing
{
    public const LABELS = ['result' => 'بستن حساب‌های موقت', 'closing' => 'سند اختتامیه', 'opening' => 'سند افتتاحیه'];

    public static function label(object $document): string
    {
        if (in_array($document->treasury_kind ?? null, ['sale_return', 'buy_return'], true)) {
            return $document->treasury_kind === 'sale_return' ? 'برگشت از فروش' : 'برگشت از خرید';
        }
        if (($document->treasury_kind ?? null) === 'cost') {
            return 'بهای تمام‌شده فروش';
        }
        if (($document->treasury_kind ?? null) === 'purchase') {
            return 'فاکتور خرید';
        }
        if (($document->treasury_kind ?? null) === 'sale') {
            return 'فاکتور فروش';
        }
        if (in_array($document->treasury_kind ?? null, ['expense', 'petty'], true)) {
            return $document->treasury_kind === 'expense' ? 'ثبت هزینه' : 'انتقال تنخواه';
        }
        if (($document->treasury_kind ?? null) === 'cheque') {
            return 'عملیات چک';
        }

        return Treasury::KINDS[$document->treasury_kind ?? ''] ?? self::LABELS[$document->fiscal_kind ?? ''] ?? ($document->reverses_id ? 'سند معکوس' : 'ثبت دستی');
    }

    public static function authorize(): void
    {
        AccountingAccess::check('accounting-settings.manage');
        AccountingAccess::check('accounting-posting.manage');
    }

    public function inspect(int $yearId, ?int $equityId = null, bool $lock = false): stdClass
    {
        AccountingAccess::check();
        $years = DB::table('accounting_years')->where('book_id', 1);
        $year = (clone $years)->find($yearId);
        abort_unless($year, 404);
        $nextDate = Carbon::parse($year->ends_on)->addDay()->toDateString();
        $next = (clone $years)->where('starts_on', $nextDate)->first();
        $previous = DB::table('accounting_rollovers')->where('target_id', $yearId)->first();
        $history = DB::table('accounting_rollovers')->where('source_id', $yearId)->first();
        $accounts = DB::table('accounting_accounts')->where('book_id', 1)->where('level', 3)->orderBy('code')->get()->keyBy('id');
        $choices = $accounts->filter(function ($a) {
            $rule = ChartRules::account($a);

            return $a->kind === 'equity' && $a->active && ! $a->party_required && $rule['detail'] !== 'required' && $rule['center'] !== 'required';
        });
        $equity = $equityId === null ? $choices->firstWhere('code', '3002') : $choices->get($equityId);
        $equityId = $equity?->id;
        $journals = DB::table('accounting_journals')->where('year_id', $yearId);
        $drafts = (clone $journals)->where('status', 'draft')->count();
        $posted = (clone $journals)->where('status', 'posted')->count();
        $blocks = [];
        if ($year->closed_at) {
            $blocks['closed'] = 'سال مالی بسته است.';
        }
        if (! $posted) {
            $blocks['empty'] = 'هنوز سند قطعی برای انتقال وجود ندارد.';
        }
        if (DB::table('accounting_vouchers')->where('year_id', $yearId)->whereNull('journal_id')->whereNull('cancel_reason')->exists()) {
            $blocks['treasury'] = 'پیش‌نویس باز خزانه را قطعی یا لغو کنید.';
        }
        if (PurchaseBook::hasDrafts($yearId)) {
            $blocks['purchases'] = 'پیش‌نویس فاکتورهای خرید را قطعی یا لغو کنید.';
        }
        if (SaleReturns::hasPending($yearId)) {
            $blocks['returns'] = 'مرجوعی‌های فروش این دوره سند اصلاحی ندارند. ابتدا اسناد آن‌ها را ثبت کنید.';
        }
        if (PosPosting::hasPending($yearId)) {
            $blocks['pos'] = 'ابتدا فروش‌های صندوق در انتظار بررسی مالی را در بخش وصول مطالبات ثبت کنید.';
        }
        $valuation = ValuationPosting::closingCheck($year, $lock);
        $valuationWarning = $valuation['warning'];
        if ($valuation['block']) {
            $blocks['valuation'] = $valuation['block'];
        }
        if (ExpenseBook::hasOpenExpenses($yearId)) {
            $blocks['expenses'] = 'هزینه‌های پیش‌نویس، در انتظار تأیید و برگشتی را پیش از بستن سال تعیین تکلیف کنید.';
        }
        if ($drafts) {
            $blocks['drafts'] = 'تکلیف پیش‌نویس‌های سال مبدأ را مشخص کنید.';
        }
        if (! $next) {
            $blocks['next'] = 'سال بعد را از '.Ledger::jalali($nextDate).' تعریف کنید.';
        } elseif ($next->closed_at || $next->next_number !== 1 || DB::table('accounting_journals')->where('year_id', $next->id)->where('status', 'posted')->exists()) {
            $blocks['next'] = 'سال مقصد باید باز و فاقد سند قطعی باشد تا افتتاحیه دوباره ثبت نشود.';
        }
        if (! $equity) {
            $blocks['equity'] = 'یک حساب فعال حقوق مالکانه بدون تفصیلی و مرکز اجباری انتخاب کنید.';
        }
        $invalid = (clone $journals)->where('status', 'posted')->leftJoin('accounting_lines as l', 'l.journal_id', '=', 'accounting_journals.id')
            ->groupBy('accounting_journals.id')->select('accounting_journals.id')
            ->havingRaw('COUNT(l.id) < 2 OR SUM(l.debit) <> SUM(l.credit) OR SUM(CASE WHEN (l.debit > 0 AND l.credit = 0) OR (l.credit > 0 AND l.debit = 0) THEN 0 ELSE 1 END) > 0')->exists();
        if ($invalid) {
            $blocks['balance'] = 'اسناد نامتوازن یا دارای ردیف نامعتبر را بررسی کنید.';
        }
        $balances = $this->balances($yearId);
        $permanent = $temporary = [];
        $result = 0;
        foreach ($balances as $item) {
            $a = $accounts->get($item->account_id);
            if (! $a || ! $a->active || ! in_array($a->kind, ['asset', 'liability', 'equity', 'cost', 'expense', 'revenue'], true)) {
                $blocks['account'] = 'حساب نامعتبر یا غیرفعال دارای مانده است. کدینگ را بررسی کنید.';

                continue;
            }
            $line = $this->line($a, (int) $item->net, $item);
            if (in_array($a->kind, ['revenue', 'cost', 'expense'], true)) {
                $result -= (int) $item->net;
                $temporary[] = $this->flip($line);
            } else {
                $permanent[$this->key($line)] = $line;
            }
        }
        if ($result !== 0 && $equity) {
            $offset = $this->line($equity, -$result);
            $temporary[] = $offset;
            $key = $this->key($offset);
            $existing = $permanent[$key] ?? null;
            $net = ($existing['debit'] ?? 0) - ($existing['credit'] ?? 0) - $result;
            if ($net === 0) {
                unset($permanent[$key]);
            } else {
                $permanent[$key] = $this->line($equity, $net);
            }
        }
        $opening = array_values($permanent);
        $documents = ['result' => $temporary, 'closing' => array_map($this->flip(...), $opening), 'opening' => $opening];
        $totals = [];
        foreach ($documents as $kind => $rows) {
            $debit = array_sum(array_column($rows, 'debit'));
            $credit = array_sum(array_column($rows, 'credit'));
            if (! is_int($debit) || $debit !== $credit) {
                $blocks['balance'] = 'جمع بدهکار و بستانکار پیشنهادها را بررسی کنید.';
            }
            $totals[$kind] = compact('debit', 'credit');
        }
        $digest = hash('sha256', json_encode([$year, $next, $equityId, $drafts, $posted, $documents, $valuation], JSON_THROW_ON_ERROR));

        return (object) compact('year', 'next', 'nextDate', 'previous', 'history', 'choices', 'equityId', 'posted', 'drafts', 'blocks', 'valuationWarning', 'result', 'documents', 'totals', 'digest');
    }

    private function balances(int $year): Collection
    {
        // Keep the entire dimension tuple. Opposite balances of two customers must not cancel.
        $net = DB::table('accounting_journals as j')->join('accounting_lines as l', 'l.journal_id', '=', 'j.id')
            ->where('j.year_id', $year)->where('j.status', 'posted')
            ->groupBy('l.account_id', 'l.party_id', 'l.detail_id', 'l.center_id')
            ->selectRaw('MAX(l.id) AS line_id, SUM(CAST(l.debit AS SIGNED) - CAST(l.credit AS SIGNED)) AS net');

        return DB::query()->fromSub($net, 'b')->join('accounting_lines as s', 's.id', '=', 'b.line_id')
            ->where('b.net', '<>', 0)->orderBy('s.account_id')->orderBy('s.id')->get(['s.*', 'b.net']);
    }

    private function line(stdClass $account, int $net, ?stdClass $item = null): array
    {
        return ['account_id' => $account->id, 'code' => $account->code, 'name' => $account->name,
            'party_id' => $item?->party_id, 'party_name' => $item?->party_name,
            'detail_id' => $item?->detail_id, 'detail_name' => $item?->detail_name,
            'center_id' => $item?->center_id, 'center_name' => $item?->center_name,
            'debit' => max(0, $net), 'credit' => max(0, -$net)];
    }

    private function key(array $line): string
    {
        return implode(':', [$line['account_id'], $line['party_id'], $line['detail_id'], $line['center_id']]);
    }

    private function flip(array $line): array
    {
        [$line['debit'],$line['credit']] = [$line['credit'], $line['debit']];

        return $line;
    }
}
