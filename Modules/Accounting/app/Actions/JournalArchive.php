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

    public const SOURCES = ['all' => 'همهٔ منشأها', 'manual' => 'ثبت دستی', 'reversal' => 'سند معکوس'];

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
            ->when($source === 'manual', fn ($q) => $q->whereNull('reverses_id'))
            ->when($source === 'reversal', fn ($q) => $q->whereNotNull('reverses_id'))
            ->when($from, fn ($q) => $q->where('document_date', '>=', $from))
            ->when($to, fn ($q) => $q->where('document_date', '<=', $to))
            ->latest('document_date')->latest('id');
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

        $parties = $lines->leftJoin('parties as party', 'party.id', '=', 'line.party_id')
            ->whereNotNull('line.party_id')->where(fn (Builder $names) => $names
            ->where('line.party_name', 'like', '%'.$term.'%')->orWhere('party.name', 'like', '%'.$term.'%'));

        $query->where(function (Builder $nested) use ($term, $normalized, $parties): void {
            $nested->where('description', 'like', '%'.$term.'%')
                ->orWhere('reference', 'like', '%'.$normalized.'%')
                ->orWhereExists($parties);
            if ($term !== $normalized) {
                $nested->orWhere('description', 'like', '%'.$normalized.'%');
            }
            if (ctype_digit($normalized) && strlen($normalized) <= 16) {
                $nested->orWhere('number', (int) $normalized);
            }
        });
    }
}
