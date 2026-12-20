<?php

namespace Modules\Accounting\Actions;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Core\Support\WorkspaceAccess;

final class JournalArchive
{
    public const STATUSES = ['all' => 'همهٔ اسناد', 'posted' => 'قطعی', 'draft' => 'پیش‌نویس'];

    public const SOURCES = ['all' => 'همهٔ منشأها', 'manual' => 'ثبت دستی', 'sales' => 'فاکتور فروش', 'purchases' => 'فاکتور خرید', 'returns' => 'برگشت از خرید و فروش', 'valuation' => 'بهای تمام‌شده فروش', 'treasury' => 'خزانه‌داری', 'cheques' => 'چک‌ها', 'expenses' => 'هزینه‌ها و تنخواه', 'reversal' => 'سند معکوس', 'fiscal' => 'عملیات سال مالی'];

    public const CONTROLS = ['all' => 'همهٔ اسناد', 'unequal' => 'پیش‌نویس نامتوازن', 'attached' => 'دارای پیوست', 'missing' => 'بدون پیوست', 'reversed' => 'دارای سند معکوس'];

    public const ORDERS = ['recent' => 'جدیدترین', 'oldest' => 'قدیمی‌ترین', 'debit' => 'بیشترین بدهکار', 'credit' => 'بیشترین بستانکار'];

    public function __construct(private readonly Ledger $ledger) {}

    public function query(int $year, array $filters = []): Builder
    {
        $term = mb_substr(trim($filters['q'] ?? ''), 0, 100);
        $status = $filters['status'] ?? 'all';
        $source = $filters['source'] ?? 'all';
        [$from, $to] = self::dates($filters['from'] ?? '', $filters['to'] ?? '');
        $query = $this->ledger->journals($year)->select('accounting_journals.*')
            ->selectSub($this->amounts('debit'), 'total_debit')
            ->selectSub($this->amounts('credit'), 'total_credit')
            ->when(in_array($status, ['draft', 'posted'], true), fn ($q) => $q->where('status', $status))
            ->when($source === 'manual', fn ($q) => $q->whereNull('reverses_id')->whereNull('fiscal_kind')->whereNull('treasury_kind'))
            ->when($source === 'treasury', fn ($q) => $q->whereIn('treasury_kind', ['receipt', 'payment']))
            ->when($source === 'returns', fn ($q) => $q->whereIn('treasury_kind', ['sale_return', 'buy_return']))
            ->when($source === 'purchases', fn ($q) => $q->where('treasury_kind', 'purchase'))
            ->when($source === 'valuation', fn ($q) => $q->where('treasury_kind', 'cost'))
            ->when($source === 'sales', fn ($q) => $q->where('treasury_kind', 'sale'))
            ->when($source === 'cheques', fn ($q) => $q->where('treasury_kind', 'cheque'))
            ->when($source === 'expenses', fn ($q) => $q->whereIn('treasury_kind', ['expense', 'petty']))
            ->when($source === 'fiscal', fn ($q) => $q->whereNotNull('fiscal_kind'))
            ->when($source === 'reversal', fn ($q) => $q->whereNotNull('reverses_id'))
            ->when($from, fn ($q) => $q->where('document_date', '>=', $from))
            ->when($to, fn ($q) => $q->where('document_date', '<=', $to))
            ->when(($filters['control'] ?? '') === 'attached', fn ($q) => $q->whereNotNull('evidence_path'))
            ->when(($filters['control'] ?? '') === 'missing', fn ($q) => $q->whereNull('evidence_path'))
            ->when(($filters['control'] ?? '') === 'reversed', fn ($q) => $q->whereExists(
                DB::table('accounting_journals as reversal')->whereColumn('reversal.reverses_id', 'accounting_journals.id')->where('reversal.status', 'posted')
            ))
            ->when(($filters['control'] ?? '') === 'unequal', fn ($q) => $q->where('status', 'draft')->whereExists(
                DB::table('accounting_lines')->select('journal_id')->whereColumn('journal_id', 'accounting_journals.id')
                    ->groupBy('journal_id')->havingRaw('SUM(debit) <> SUM(credit)')
            ));
        $order = $filters['order'] ?? 'recent';
        if (in_array($order, ['debit', 'credit'], true)) {
            $query->orderByDesc('total_'.$order);
        }
        $direction = $order === 'oldest' ? 'asc' : 'desc';
        $query->orderBy('document_date', $direction)->orderBy('id', $direction);
        if ($term !== '') {
            $this->search($query, $term, WorkspaceAccess::digits($term));
        }

        return $query;
    }

    public static function dates(string $start, string $end, string $fromKey = 'from', string $toKey = 'to'): array
    {
        $from = filled($start) ? Ledger::parseDate(trim($start), $fromKey) : null;
        $to = filled($end) ? Ledger::parseDate(trim($end), $toKey) : null;
        if ($from && $to && $from > $to) {
            throw ValidationException::withMessages([$toKey => 'تاریخ پایان باید برابر یا پس از تاریخ شروع باشد.']);
        }

        return [$from, $to];
    }

    public function preview(int $year, int $id, Collection $page): array
    {
        $index = $page->search($id, true);
        abort_if($index === false, 404);
        $document = $this->ledger->journals($year)->find($id);
        abort_unless($document, 404);
        $lines = $this->ledger->lines($id);
        $linked = $document->reverses_id
            ? $this->ledger->journal($document->reverses_id)
            : DB::table('accounting_journals as j')->join('accounting_years as y', 'y.id', '=', 'j.year_id')
                ->where('y.book_id', 1)->where('j.reverses_id', $id)->where('j.status', 'posted')->first(['j.id', 'j.number']);
        $people = DB::table('users')->whereIn('id', [$document->author_id, $document->posted_by])->pluck('name', 'id');

        return [
            'document' => $document, 'lines' => $lines, 'linked' => $linked, 'people' => $people,
            'debit' => $lines->sum('debit'), 'credit' => $lines->sum('credit'),
            'previous' => $page->get($index - 1), 'next' => $page->get($index + 1),
            'position' => $index + 1, 'count' => $page->count(),
        ];
    }

    public function parties(Collection $ids): Collection
    {
        return DB::table('accounting_lines')->whereIn('journal_id', $ids)
            ->whereNotNull('party_id')->select('journal_id', 'party_id', 'party_name')
            ->distinct()->orderBy('party_name')->orderBy('party_id')->get()->groupBy('journal_id');
    }

    private function amounts(string $field): Builder
    {
        return DB::table('accounting_lines')->whereColumn('journal_id', 'accounting_journals.id')
            ->selectRaw("COALESCE(SUM($field), 0)");
    }

    private function search(Builder $query, string $term, string $normalized): void
    {
        $lines = DB::table('accounting_lines as line')->whereColumn('line.journal_id', 'accounting_journals.id');
        if (preg_match('/^P-0*([1-9][0-9]{0,14})$/iD', $normalized, $match)) {
            $query->whereExists($lines->where('line.party_id', (int) $match[1]));

            return;
        }

        $matchingLines = $lines->join('accounting_accounts as account', 'account.id', '=', 'line.account_id')->leftJoin('parties as party', 'party.id', '=', 'line.party_id')
            ->where(fn (Builder $names) => $names
                ->where('line.note', 'like', '%'.$term.'%')
                ->orWhere('line.detail_name', 'like', '%'.$term.'%')->orWhere('line.center_name', 'like', '%'.$term.'%')->orWhere('account.name', 'like', '%'.$term.'%')
                ->orWhere('account.code', 'like', $normalized.'%')
                ->orWhere('line.party_name', 'like', '%'.$term.'%')->orWhere('party.name', 'like', '%'.$term.'%'));

        $query->where(function (Builder $nested) use ($term, $normalized, $matchingLines): void {
            $nested->where('description', 'like', '%'.$term.'%')
                ->orWhere('reference', 'like', '%'.$normalized.'%')
                ->orWhereExists($matchingLines);
            if ($term !== $normalized) {
                $nested->orWhere('description', 'like', '%'.$normalized.'%');
            }
            if (ctype_digit($normalized) && strlen($normalized) <= 16) {
                $nested->orWhere('number', (int) $normalized);
            }
        });
    }
}
