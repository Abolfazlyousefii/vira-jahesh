<?php

namespace Modules\Accounting\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Accounting\Support\ChartRules;
use Modules\Accounting\Support\CollectionAccess;
use Modules\Sales\Actions\CollectionSales;

final class CollectionDirectory
{
    public function __construct(private PartyLedgerReport $calendar, private CollectionSales $sales) {}

    /** Current settlement position grouped by the year of the sale, even for receipts in a later year. */
    public function data(?int $year = null): array
    {
        CollectionAccess::check();
        $period = $this->calendar->period($year);
        $years = $this->calendar->years()->pluck('name', 'id')->all();
        $today = Ledger::jalali(now('Asia/Tehran')->toDateString());
        $access = $this->permissions();
        if (! $period) {
            return compact('years', 'today', 'access');
        }

        $details = $access['treasury'] || $access['cheques'] ? ChartRules::dimensions()->where('type', 'detail') : collect();
        $banks = $details->filter(fn ($row) => in_array('bank', $row['groups'], true))->pluck('name', 'id')->all();
        $terminals = $access['treasury'] ? $details->filter(fn ($row) => in_array('terminal', $row['groups'], true))->pluck('name', 'id')->all() : [];
        $invoices = array_values($this->rows(year: $period->id, access: $access));

        return compact('years', 'today', 'access', 'banks', 'terminals', 'invoices') + [
            'year' => $period->id, 'closed' => (bool) $period->closed_at,
            'start' => Ledger::jalali($period->starts_on), 'end' => Ledger::jalali($period->ends_on),
        ];
    }

    private function permissions(): array
    {
        $user = auth()->user();
        $write = CollectionAccess::canWrite();
        $viewTreasury = $user->can('accounting-treasury.view');
        $viewCheques = $user->can('accounting-cheques.view');
        $treasury = $write && $viewTreasury && $user->can('accounting-treasury.manage');
        $cheques = $write && $viewCheques && $user->can('accounting-cheques.manage');
        $existing = CollectionAccess::canAllocateExisting();

        return compact('write', 'treasury', 'cheques', 'viewTreasury', 'viewCheques', 'existing');
    }

    /** Minimal optional projection. Absence of a posted sale is not a zero balance. */
    public function summaries(array $saleIds): array
    {
        if (! $saleIds || ! CollectionAccess::visible()) {
            return [];
        }

        return array_map(fn ($row) => Arr::only($row, ['year', 'received', 'cheques', 'cleared', 'open', 'status', 'initial', 'total', 'gross', 'returned']),
            $this->rows(ids: $saleIds));
    }

    /** Include settled terms rows with zero open amount so a retry can recheck scope and party. */
    public function eligible(array $saleIds, bool $lock = false): array
    {
        CollectionAccess::check(true);

        return $this->rows(ids: $saleIds, lock: $lock, forWrite: true);
    }

    public function hasOpenInvoices(int $party): bool
    {
        CollectionAccess::check(true);

        return collect($this->rows(party: $party, forWrite: true))->contains(fn ($row) => $row['open'] > 0);
    }

    private function rows(?array $ids = null, ?int $year = null, ?int $party = null, bool $lock = false, bool $forWrite = false, ?array $access = null): array
    {
        $journals = DB::table('accounting_journals as j')
            ->join('accounting_years as y', 'y.id', '=', 'j.year_id')
            ->leftJoin('accounting_lines as l', fn ($join) => $join->on('l.journal_id', '=', 'j.id')->where('l.debit', '>', 0)->whereNotNull('l.party_id'))
            ->leftJoin('accounting_accounts as a', 'a.id', '=', 'l.account_id')
            ->leftJoin('party_profiles as p', 'p.party_id', '=', 'l.party_id')
            ->where('y.book_id', 1)->where('j.status', 'posted')->where('j.treasury_kind', 'sale')->whereNotNull('j.sale_id')
            ->when($ids !== null, fn ($q) => $q->whereIntegerInRaw('j.sale_id', $ids))
            ->when($year !== null, fn ($q) => $q->where('j.year_id', $year))
            ->when($party !== null, fn ($q) => $q->where('l.party_id', $party))
            ->orderByDesc('j.document_date')->orderByDesc('j.id')
            ->get(['j.id', 'j.number', 'j.year_id', 'j.sale_id', 'j.document_date', 'l.party_id', 'l.debit', 'a.code', 'p.archived_at'])
            ->keyBy('sale_id');
        if ($journals->isEmpty()) {
            return [];
        }
        $sales = $this->sales->get($journals->keys()->all(), $lock);
        if ($sales->isEmpty()) {
            return [];
        }
        $payments = $this->payments($sales->keys()->all(), $lock, $access);
        $reductions = SaleReturns::reductions($sales->keys()->all());
        $today = CarbonImmutable::today('Asia/Tehran');
        $rows = [];
        foreach ($journals as $id => $j) {
            $s = $sales->get($id);
            if (! $s) {
                continue;
            }
            $gross = $s->total_toman;
            $posted = (int) $reductions->get($id, 0);
            $total = $gross - $posted;
            $initial = $s->received_toman;
            $returned = (int) $s->returned;
            $terms = $s->payment_method === 'terms';
            $history = $payments->get($id, collect());
            $active = $history->where('released', false);
            $cheques = $active->where('method', 'cheque')->where('state', '!=', 'cleared')->sum('amount');
            $cleared = $active->where('method', 'cheque')->where('state', 'cleared')->sum('amount');
            $received = $initial + $active->sum('amount') - $cheques - ($terms ? 0 : $posted);
            $open = $total - $received - $cheques;
            $reason = match (true) {
                $returned !== $posted => 'این فروش مرجوعی دارد. تطبیق سند اصلاحی با دفتر لازم است.',
                $gross < 1 || $total < 0 || $open < 0 || $initial !== ($terms ? 0 : $gross) => 'مبلغ فاکتور و دریافت‌های ثبت‌شده نیاز به بررسی دارند.',
                $terms && (! $j->party_id || $j->party_id !== $s->party_id || $j->debit !== $gross || $j->code !== PartyLedgerReport::ROLES['customer'][0]) => 'تفصیلی مشتری یا مبلغ سند با فاکتور هم‌خوانی ندارد.',
                $terms && $j->archived_at && $open > 0 => 'طرف‌حساب فاکتور بایگانی شده است.',
                default => null,
            };
            if ($forWrite) {
                if ($terms && ! $reason) {
                    $rows[$id] = ['total' => $gross, 'open' => $open, 'sale_id' => $id, 'party_id' => $j->party_id,
                        'date' => $j->document_date, 'number' => $s->invoice_number, 'journal_id' => $j->id];
                }

                continue;
            }

            $status = match (true) {
                $reason !== null => 'review',
                $open === 0 => $cheques > 0 ? 'cheque' : 'paid',
                $open === $total => 'open',
                default => 'partial',
            };
            $eligible = $terms && ! $reason && $open > 0;
            $open = $reason === null ? $open : 0;
            $rows[$id] = compact('id', 'total', 'gross', 'initial', 'returned', 'received', 'cheques', 'cleared', 'open', 'status', 'eligible', 'reason') + [
                'invoice' => $s->invoice_number, 'date' => Ledger::jalali($j->document_date),
                'age' => (int) max(0, CarbonImmutable::parse($j->document_date, 'Asia/Tehran')->diffInDays($today, false)),
                'customerId' => $s->customer_id, 'customer' => $s->customer_name ?? 'مشتری گذری',
                'seller' => $s->seller ?? 'بدون مسئول فروش', 'method' => $s->payment_method, 'channel' => $s->channel,
                'terms' => $s->payment_terms_note ?? '', 'party' => $j->party_id,
                'journal' => $j->id, 'number' => $j->number, 'year' => $j->year_id, 'history' => $history->values()->all(),
            ];
        }

        return $rows;
    }

    private function payments(array $saleIds, bool $lock, ?array $access): Collection
    {
        $links = DB::table('accounting_collection_allocations as l')
            ->join('accounting_collections as r', 'r.id', '=', 'l.collection_id')
            ->join('accounting_journals as j', 'j.id', '=', 'l.journal_id')
            ->join('accounting_years as y', 'y.id', '=', 'j.year_id')
            ->leftJoin('accounting_cheques as c', 'c.id', '=', 'l.cheque_id')
            ->whereIntegerInRaw('l.sale_id', $saleIds)->where('y.book_id', 1)->where('j.status', 'posted')
            ->orderByDesc('l.id')->when($lock, fn ($q) => $q->lockForUpdate())
            ->get(['l.sale_id', 'l.collection_id', 'l.amount', 'l.voucher_id', 'l.cheque_id', 'l.journal_id', 'l.released_at', 'r.date', 'j.number', 'c.state', 'c.due']);
        $methods = collect();
        $approvals = collect();
        // A corrected cheque keeps its allocation. Point to the live approval without rewriting the original link.
        if ($access && ($ids = $links->whereNull('released_at')->pluck('cheque_id')->filter()->unique()->all())) {
            $approvals = DB::table('accounting_cheque_events as e')
                ->join('accounting_journals as j', 'j.id', '=', 'e.journal_id')
                ->join('accounting_years as y', 'y.id', '=', 'j.year_id')
                ->leftJoin('accounting_journals as r', 'r.reverses_id', '=', 'j.id')
                ->whereIntegerInRaw('e.cheque_id', $ids)->where('e.operation', 'approve')
                ->where('j.status', 'posted')->where('y.book_id', 1)->whereNull('r.id')
                ->get(['e.cheque_id', 'j.id', 'j.number'])->keyBy('cheque_id');
        }
        if ($access && $access['viewTreasury']) {
            $vouchers = $links->pluck('voucher_id')->filter()->unique()->all();
            $methods = DB::table('accounting_voucher_lines')->whereIntegerInRaw('voucher_id', $vouchers)
                ->get(['voucher_id', 'method'])->groupBy('voucher_id')->map(function ($lines) {
                    $list = $lines->pluck('method')->unique();

                    return $list->count() === 1 ? $list->first() : 'mixed';
                });
        }

        return $links->groupBy('sale_id')->map(fn ($rows) => $rows->map(function ($r) use ($methods, $access, $approvals) {
            $released = $r->released_at !== null;
            $state = $r->cheque_id ? $r->state : ($released ? 'reversed' : 'posted');
            $method = $r->cheque_id ? 'cheque' : $methods->get($r->voucher_id, 'voucher');
            $entry = ['method' => $method, 'state' => $state, 'released' => $released, 'amount' => $r->amount];
            if (! $access) {
                return $entry;
            }
            $showCheque = $r->cheque_id && $access['viewCheques'];
            $approval = $r->cheque_id && ! $released ? $approvals->get($r->cheque_id) : null;
            if ($r->cheque_id && ! $showCheque && $state !== 'cleared') {
                $entry['state'] = $released ? 'released' : 'open';
            }

            return $entry + [
                'collection' => $r->collection_id, 'date' => Ledger::jalali($r->date),
                'journal' => $approval->id ?? $r->journal_id, 'number' => $approval->number ?? $r->number,
                'voucher' => $access['viewTreasury'] ? $r->voucher_id : null,
                'cheque' => $showCheque ? $r->cheque_id : null, 'due' => $showCheque ? Ledger::jalali($r->due) : null,
                'stateLabel' => ChequeBook::STATES[$entry['state']] ?? Treasury::STATES[$entry['state']] ?? ($released ? 'آزادشده' : 'در انتظار وصول'),
            ];
        }));
    }
}
