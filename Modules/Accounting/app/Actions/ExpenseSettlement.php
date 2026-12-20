<?php

namespace Modules\Accounting\Actions;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

// An allocation points to an existing commercial debit. It never issues another payment.
final class ExpenseSettlement
{
    public function __construct(private ExpenseBook $book) {}

    public function options(object $expense, string $kind, ?int $id = null): Collection
    {
        ExpenseSetup::access(true, true);
        ExpenseSetup::check($expense->method === 'due' && $expense->status === 'posted' && $expense->remaining > 0, 'این برگه ماندهٔ پرداختنی ندارد.');
        ExpenseSetup::check(in_array($kind, ['voucher', 'cheque'], true), 'نوع پرداخت را انتخاب کنید.');
        $voucher = $kind === 'voucher';
        if ($voucher) {
            Treasury::access(true);
        } else {
            ChequeBook::access(true);
        }
        $q = $voucher ? DB::table('accounting_vouchers as s')
            ->join('accounting_journals as j', 'j.id', '=', 's.journal_id')->leftJoin('accounting_journals as r', 'r.reverses_id', '=', 'j.id')
            ->whereNull('r.id')->where('j.status', 'posted')->where('s.kind', 'payment')->where('s.date', '>=', $expense->date)
            ->select(['s.id', 's.date', 's.description as title', 's.amount'])
            : DB::table('accounting_cheques as s')->where('s.book_id', 1)->where('s.purpose', 'trade')->where('s.kind', 'out')
                ->whereIn('s.state', ['issued', 'cleared'])->whereExists(function ($q) use ($expense) {
                    $q->from('accounting_cheque_events as event')->join('accounting_journals as j', 'j.id', '=', 'event.journal_id')
                        ->leftJoin('accounting_journals as r', 'r.reverses_id', '=', 'j.id')->whereNull('r.id')->whereColumn('event.cheque_id', 's.id')
                        ->whereIn('event.operation', ['approve', 'retry'])->where('j.document_date', '>=', $expense->date);
                })->select(['s.id', 's.due as date', 's.serial as title', 's.amount']);

        return $q->where('s.party_id', $expense->party_id)->where('s.amount', '<=', $expense->remaining)
            ->whereNotExists(fn ($q) => $q->from('accounting_purchase_payments as p')->whereColumn('p.'.$kind.'_id', 's.id'))
            ->when($id !== null, fn ($q) => $q->where('s.id', $id))->whereNotExists(fn ($q) => $q->from('accounting_expense_links as x')
            ->whereNull('x.released_at')->whereColumn('x.'.$kind.'_id', 's.id'))->orderByDesc('s.id')->get();
    }

    public function attach(int $expenseId, string $kind, int $id): void
    {
        ExpenseSetup::access(true, true);
        DB::transaction(function () use ($expenseId, $kind, $id) {
            DB::table('accounting_books')->where('id', 1)->lockForUpdate()->sole();
            $e = $this->book->find($expenseId);
            $payment = $this->options($e, $kind, $id)->first();
            ExpenseSetup::check((bool) $payment, 'پرداخت آزاد و متناسب با شخص، تاریخ و مانده انتخاب کنید.');
            DB::table('accounting_expense_links')->insert(['expense_id' => $e->id, $kind.'_id' => $id, 'amount' => $payment->amount, 'user_id' => auth()->id(), 'created_at' => now()]);
            ExpenseBook::log($e->id, 'linked', ($kind === 'cheque' ? 'چک ' : 'پرداخت ').$id.' · '.Ledger::formatAmount($payment->amount).' تومان');
        }, 5);
    }

    public function detach(int $expense, int $link): void
    {
        ExpenseSetup::access(true, true);
        DB::transaction(function () use ($expense, $link) {
            DB::table('accounting_books')->where('id', 1)->lockForUpdate()->sole();
            $this->book->find($expense);
            $item = DB::table('accounting_expense_links')->where('expense_id', $expense)->whereNull('released_at')->find($link);
            abort_unless($item, 404);
            if ($item->cheque_id) {
                ChequeBook::access(true);
            } else {
                Treasury::access(true);
            }
            self::release($item, 'اصلاح ارتباط پرداخت');
        }, 5);
    }

    public static function onReversal(int $journal): void
    {
        $link = DB::table('accounting_expense_links as l')->join('accounting_vouchers as v', 'v.id', '=', 'l.voucher_id')->where('v.journal_id', $journal)->whereNull('l.released_at')->select('l.*')->first();
        if ($link) {
            self::release($link, 'اصلاح پرداخت در خزانه');
        }
    }

    public static function onCheque(object $cheque): void
    {
        if ($cheque->kind !== 'out' || in_array($cheque->state, ['issued', 'cleared'], true)) {
            return;
        }
        $link = DB::table('accounting_expense_links')->where('cheque_id', $cheque->id)->whereNull('released_at')->first();
        if ($link) {
            self::release($link, 'تغییر وضعیت چک به '.ChequeBook::STATES[$cheque->state]);
        }
    }

    private static function release(object $link, string $reason): void
    {
        abort_unless(DB::transactionLevel() > 0, 403);
        DB::table('accounting_expense_links')->where('id', $link->id)->update(['released_at' => now()]);
        ExpenseBook::log($link->expense_id, 'released', $reason.' · کد ارتباط '.$link->id);
    }
}
