<?php

namespace Modules\Accounting\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Accounting\Support\AccountingAccess;
use stdClass;

/** Review identifies one observed set of figures. It cannot close the year or edit the book. */
final class StatementReview
{
    private const TABLE = 'accounting_statement_reviews';

    public function inspect(stdClass $period, array $position, array $cash): array
    {
        Treasury::access();

        return $this->snapshot($period, $position, $cash, false);
    }

    private function snapshot(stdClass $period, array $position, array $cash, bool $lock): array
    {
        abort_unless($period->book_id === 1 && $period->from === $period->starts_on && $period->to === $period->ends_on, 404);
        $year = $period->id;
        $blocks = $this->issues($period, $position, $cash);
        $warnings = [];
        if (! $period->closed_at) {
            $warnings[] = 'سال مالی باز است. ثبت بررسی، سال را نمی‌بندد و پس از تغییر ارقام یا طبقه‌بندی باید دوباره بررسی شود.';
        }
        if ($position['missingOpening']) {
            $warnings[] = 'برای این دوره انتقال خودکار از سال پیش ثبت نشده است. مانده‌های ابتدای سال را کنترل کنید.';
        }
        $cost = ValuationPosting::closingCheck($period, $lock);
        $stockCheckSkipped = $cost['stockCheckSkipped'] ?? false;
        if ($stockCheckSkipped) {
            $blocks[] = 'برای کنترل بهای خروج‌های فروش این دوره، ثبت بررسی به مجوز مدیریت سال مالی و ثبت قطعی سند نیاز دارد.';
        }
        if ($cost['block']) {
            $blocks[] = $cost['block'];
        }
        if ($cost['warning']) {
            $warnings[] = $cost['warning'];
        } elseif ($position['revenue'] !== 0 && ! $position['groups']['cost']) {
            $warnings[] = 'در این سال درآمد ثبت شده اما حساب بهای تمام‌شده گردش ندارد. کامل بودن ثبت بهای فروش را بررسی کنید.';
        }

        // Include noncash and closing journals as well as manual classifications that changed and changed back.
        $posted = DB::table('accounting_journals')->where('year_id', $year)->where('status', 'posted');
        $lastChange = DB::table('accounting_cash_classification_log')->whereIn('journal_id', (clone $posted)->select('id'))->max('id');
        $revision = $posted->selectRaw('COUNT(*) AS total, MAX(id) AS last_id, MAX(number) AS last_number')->first();
        $digest = hash('sha256', json_encode([$year, $period->from, $period->to, $revision, $lastChange,
            $position, $cash, (bool) $blocks], JSON_THROW_ON_ERROR));

        $records = DB::table(self::TABLE.' as r')->join('users as u', 'u.id', '=', 'r.user_id')
            ->where('r.book_id', 1)->where('r.year_id', $year)->orderByDesc('r.id')->select('r.*', 'u.name as actor');
        $current = self::summary((clone $records)->where('r.digest', $digest)->first());
        $previous = self::summary($records->where('r.digest', '<>', $digest)->first());
        $canReview = ! $stockCheckSkipped && auth()->user()->can('accounting-posting.manage');

        return compact('digest', 'blocks', 'warnings', 'current', 'previous', 'canReview');
    }

    private static function summary(?stdClass $row): ?array
    {
        return $row ? [
            'actor' => $row->actor, 'note' => $row->note,
            'date' => Ledger::jalali(CarbonImmutable::parse($row->created_at, 'UTC')->timezone('Asia/Tehran')->toDateString()),
        ] : null;
    }

    private function issues(stdClass $period, array $position, array $cash): array
    {
        $year = $period->id;
        $blocks = [];
        if (! $position['documents']) {
            $blocks[] = 'در این سال سند قطعی برای بررسی وجود ندارد.';
        }
        if ($position['difference'] !== 0 || $position['earnings'] !== $position['profit']) {
            $blocks[] = 'معادلهٔ ترازنامه یا تطبیق سود سال با حقوق مالکانه اختلاف دارد.';
        }
        $funds = app(Treasury::class)->fundCodes();
        $balance = 0;
        foreach ($position['groups']['asset'] as $row) {
            if (in_array($funds[$row['code']] ?? null, ['bank', 'cash'], true)) {
                $balance += $row['amount'];
            }
        }
        if ($cash['difference'] !== 0 || $cash['closing'] !== $balance) {
            $blocks[] = 'ماندهٔ صندوق و بانک در ترازنامه با صورت جریان وجوه نقد تطبیق ندارد.';
        }
        if ($cash['groups']['unclassified']['rows']) {
            $blocks[] = 'طبقه‌بندی گردش‌های نامشخص را در صورت جریان وجوه نقد بررسی کنید.';
        }

        $journals = DB::table('accounting_journals as j')->where('j.year_id', $year);
        if ((clone $journals)->where('j.status', 'draft')->exists()) {
            $blocks[] = 'تکلیف پیش‌نویس سندهای حسابداری را مشخص کنید.';
        }
        if ((clone $journals)->where('j.status', 'posted')->where(fn ($query) => $query
            ->whereNotBetween('j.document_date', [$period->starts_on, $period->ends_on])
            ->orWhereNull('j.number')->orWhereNotIn('j.fiscal_kind', array_keys(FiscalClosing::LABELS)))->exists()) {
            $blocks[] = 'تاریخ، شماره یا نوع سند قطعی با سال مالی سازگار نیست.';
        }
        // Opposite errors on two individual journals can cancel in the balance sheet.
        $invalid = $journals->where('j.status', 'posted')
            ->leftJoin('accounting_lines as l', 'l.journal_id', '=', 'j.id')
            ->leftJoin('accounting_accounts as a', fn ($join) => $join->on('a.id', '=', 'l.account_id')->where('a.book_id', 1)->where('a.level', 3))
            ->groupBy('j.id')->select('j.id')
            ->havingRaw('COUNT(l.id) < 2 OR COUNT(a.id) <> COUNT(l.id) OR SUM(l.debit) <> SUM(l.credit)
                OR SUM(CASE WHEN (l.debit > 0 AND l.credit = 0) OR (l.credit > 0 AND l.debit = 0) THEN 0 ELSE 1 END) > 0')->exists();
        if ($invalid) {
            $blocks[] = 'دفتر دارای سند نامتوازن یا ردیف نامعتبر است.';
        }
        if (DB::table('accounting_vouchers')->where('year_id', $year)->whereNull('journal_id')->whereNull('cancel_reason')->exists()) {
            $blocks[] = 'برگه‌های باز خزانه را بررسی کنید.';
        }
        if (PurchaseBook::hasDrafts($year)) {
            $blocks[] = 'فاکتورهای خرید پیش‌نویس را تعیین تکلیف کنید.';
        }
        if (SaleReturns::hasPending($year) || PosPosting::hasPending($year)) {
            $blocks[] = 'ثبت حسابداری فروش‌های صندوق یا مرجوعی‌ها ناتمام است.';
        }
        if (ExpenseBook::hasOpenExpenses($year)) {
            $blocks[] = 'تکلیف هزینه‌های باز را مشخص کنید.';
        }

        return $blocks;
    }

    public function confirm(int $year, string $digest, string $note): void
    {
        Treasury::access();
        AccountingAccess::check('accounting-posting.manage');
        abort_unless($year > 0, 404);
        $note = preg_replace('/^[\s\p{Cf}]+|[\s\p{Cf}]+$/u', '', $note) ?? '';
        if ($note === '' || mb_strlen($note) > 255) {
            throw ValidationException::withMessages(['note' => 'نتیجهٔ بررسی را در یک تا ۲۵۵ نویسه بنویسید.']);
        }

        DB::transaction(function () use ($year, $digest, $note) {
            DB::table('accounting_books')->where('id', 1)->lockForUpdate()->sole();
            $period = app(PartyLedgerReport::class)->period($year);
            $state = $this->snapshot($period, app(FinancialPosition::class)->report($period),
                app(CashFlowStatement::class)->report($period), true);
            abort_unless($state['canReview'], 403);
            if ($state['blocks']) {
                throw ValidationException::withMessages(['review' => $state['blocks']]);
            }
            if (! hash_equals($state['digest'], $digest)) {
                throw ValidationException::withMessages(['review' => 'گزارش تغییر کرده است. صورت‌های مالی را دوباره بررسی کنید.']);
            }
            $key = ['book_id' => 1, 'year_id' => $year, 'digest' => $digest];
            $previous = DB::table(self::TABLE)->where($key)->first();
            if ($previous) {
                if ($previous->user_id !== auth()->id() || $previous->note !== $note) {
                    throw ValidationException::withMessages(['review' => 'بررسی این نسخه قبلاً ثبت شده است.']);
                }

                return;
            }
            DB::table(self::TABLE)->insert($key + ['user_id' => auth()->id(), 'note' => $note, 'created_at' => now()->utc()]);
        }, 5);
    }
}
