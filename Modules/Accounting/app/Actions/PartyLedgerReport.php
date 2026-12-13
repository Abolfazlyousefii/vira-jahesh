<?php

namespace Modules\Accounting\Actions;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Accounting\Support\AccountingAccess;
use Modules\Core\Actions\PartyDirectory;
use Modules\Core\Models\Party;
use Modules\Core\Support\PartyFields;
use stdClass;

final class PartyLedgerReport
{
    private const BOOK = 1;

    public const ROLES = ['customer' => ['1201', 'مشتری'], 'supplier' => ['2101', 'تأمین‌کننده']];

    public const FILTER_ROLES = ['all' => 'همهٔ اشخاص', 'customer' => 'مشتریان', 'supplier' => 'تأمین‌کنندگان', 'dual' => 'هر دو نقش'];

    public const BALANCES = ['all' => 'همهٔ مانده‌ها', 'debit' => 'بدهکار', 'credit' => 'بستانکار', 'zero' => 'تسویه'];

    public const SOURCES = ['all' => 'همهٔ اسناد', 'manual' => 'ثبت دستی', 'reversal' => 'سند معکوس'];

    public const SORTS = ['name' => 'p.name', 'opening' => 'x.opening', 'debit' => 'x.debit', 'credit' => 'x.credit', 'closing' => 'x.closing'];

    public function years(): Collection
    {
        AccountingAccess::check();

        return DB::table('accounting_years')->where('book_id', self::BOOK)->orderByDesc('starts_on')->get();
    }

    public function period(?int $yearId, string $from = '', string $to = '', array $keys = ['from', 'to']): ?stdClass
    {
        $years = $this->years();
        $today = now('Asia/Tehran')->toDateString();
        $year = $yearId ? $years->firstWhere('id', $yearId)
            : ($years->first(fn ($year) => $year->starts_on <= $today && $year->ends_on >= $today) ?? $years->first());
        abort_if($yearId && ! $year, 404);
        if (! $year) {
            return null;
        }

        $year->from = $from === '' ? $year->starts_on : Ledger::parseDate($from, $keys[0]);
        $year->to = $to === '' ? $year->ends_on : Ledger::parseDate($to, $keys[1]);
        foreach (['from' => $keys[0], 'to' => $keys[1]] as $bound => $key) {
            if ($year->{$bound} < $year->starts_on || $year->{$bound} > $year->ends_on) {
                throw ValidationException::withMessages([$key => 'تاریخ باید در سال مالی انتخاب‌شده باشد.']);
            }
        }
        if ($year->from > $year->to) {
            throw ValidationException::withMessages([$keys[1] => 'تاریخ پایان باید برابر یا پس از تاریخ شروع باشد.']);
        }

        return $year;
    }

    public function accounts(stdClass $period, string $role = 'all', string $balance = 'all', string $search = ''): Builder
    {
        $aggregate = $this->lines($period)->groupBy('l.party_id', 'a.code')
            ->select('l.party_id', 'a.code')
            ->selectRaw('SUM(CASE WHEN j.document_date < ? THEN CAST(l.debit AS SIGNED) - CAST(l.credit AS SIGNED) ELSE 0 END) AS opening', [$period->from])
            ->selectRaw('SUM(CASE WHEN j.document_date >= ? THEN l.debit ELSE 0 END) AS debit', [$period->from])
            ->selectRaw('SUM(CASE WHEN j.document_date >= ? THEN l.credit ELSE 0 END) AS credit', [$period->from])
            ->selectRaw('SUM(CAST(l.debit AS SIGNED) - CAST(l.credit AS SIGNED)) AS closing');

        $query = DB::query()->fromSub($aggregate, 'x')->join('parties as p', 'p.id', '=', 'x.party_id')
            ->select('x.*', 'p.name', 'p.kind');
        if (isset(self::ROLES[$role])) {
            $query->where('x.code', self::ROLES[$role][0]);
        } elseif ($role === 'dual') {
            $query->whereIn('x.party_id', DB::query()->fromSub(clone $aggregate, 'duals')->select('duals.party_id')->groupBy('duals.party_id')->havingRaw('COUNT(*) = 2'));
        }
        match ($balance) {
            'debit' => $query->where('x.closing', '>', 0),
            'credit' => $query->where('x.closing', '<', 0),
            'zero' => $query->where('x.closing', 0),
            default => null,
        };

        return $this->search($query, $search);
    }

    public function ordered(Builder $accounts, string $sort, string $direction): Builder
    {
        if (isset(self::SORTS[$sort])) {
            $accounts->orderBy(self::SORTS[$sort], $direction === 'desc' ? 'desc' : 'asc');
        }

        return $accounts->orderBy('x.party_id')->orderBy('x.code');
    }

    public function totals(Builder $accounts): stdClass
    {
        return DB::query()->fromSub($accounts, 'account')
            ->selectRaw('COUNT(*) AS accounts, COUNT(DISTINCT party_id) AS people, COALESCE(SUM(debit), 0) AS debit, COALESCE(SUM(credit), 0) AS credit')
            ->selectRaw('COALESCE(SUM(CASE WHEN closing > 0 THEN closing ELSE 0 END), 0) AS debit_balance, COALESCE(SUM(CASE WHEN closing < 0 THEN -closing ELSE 0 END), 0) AS credit_balance')
            ->first();
    }

    public function statement(int $partyId, string $side, stdClass $period): array
    {
        $roles = $this->lines()->where('l.party_id', $partyId)->distinct()->pluck('a.code')->all();
        abort_unless(isset(self::ROLES[$side]) && in_array(self::ROLES[$side][0], $roles, true), 404);
        $code = self::ROLES[$side][0];
        $party = Party::query()->findOrFail($partyId);
        $summary = $this->lines($period)->where('l.party_id', $partyId)->where('a.code', $code)
            ->selectRaw('COUNT(*) AS entries, COALESCE(SUM(CASE WHEN j.document_date < ? THEN CAST(l.debit AS SIGNED) - CAST(l.credit AS SIGNED) ELSE 0 END), 0) AS opening', [$period->from])
            ->selectRaw('COALESCE(SUM(CASE WHEN j.document_date >= ? THEN l.debit ELSE 0 END), 0) AS debit', [$period->from])
            ->selectRaw('COALESCE(SUM(CASE WHEN j.document_date >= ? THEN l.credit ELSE 0 END), 0) AS credit', [$period->from])
            ->selectRaw('COALESCE(SUM(CAST(l.debit AS SIGNED) - CAST(l.credit AS SIGNED)), 0) AS closing')->first();

        return [
            'party' => $party, 'account' => DB::table('accounting_accounts')->where('book_id', self::BOOK)->where('code', $code)->first(),
            'summary' => $summary, 'otherSides' => array_keys(array_filter(self::ROLES, fn ($role) => $role[0] !== $code && in_array($role[0], $roles, true))),
        ];
    }

    public function movements(int $partyId, string $side, stdClass $period, string $source = 'all'): Builder
    {
        abort_unless(isset(self::ROLES[$side]), 404);
        $running = $this->lines($period)->where('l.party_id', $partyId)->where('a.code', self::ROLES[$side][0])
            ->select('l.id', 'l.debit', 'l.credit', 'l.note', 'j.id as journal_id', 'j.number', 'j.document_date', 'j.description', 'j.reverses_id', 'origin.number as reference_number')
            ->leftJoin('accounting_journals as origin', 'origin.id', '=', 'j.reverses_id')
            ->selectRaw('SUM(CAST(l.debit AS SIGNED) - CAST(l.credit AS SIGNED)) OVER (ORDER BY j.document_date, j.number, l.id ROWS UNBOUNDED PRECEDING) AS running');

        $query = DB::query()->fromSub($running, 'movement')->where('document_date', '>=', $period->from)
            ->orderBy('document_date')->orderBy('number')->orderBy('id');
        match ($source) {
            'manual' => $query->whereNull('reverses_id'),
            'reversal' => $query->whereNotNull('reverses_id'),
            default => null,
        };

        return $query;
    }

    public function preview(int $journalId, int $partyId, string $side, stdClass $period, string $source): array
    {
        abort_unless($this->movements($partyId, $side, $period, $source)->where('journal_id', $journalId)->exists(), 404);
        $document = app(Ledger::class)->journal($journalId);
        $lines = DB::table('accounting_lines as l')->join('accounting_accounts as a', 'a.id', '=', 'l.account_id')
            ->where('l.journal_id', $journalId)->orderBy('l.id')->get(['l.*', 'a.code', 'a.name']);

        return ['document' => $document, 'lines' => $lines, 'reference' => $document->reverses_id ? app(Ledger::class)->journal($document->reverses_id) : null];
    }

    public static function roleForCode(string $code): string
    {
        return $code === self::ROLES['customer'][0] ? 'customer' : 'supplier';
    }

    public static function balanceLabel(int $amount): string
    {
        return $amount > 0 ? 'بدهکار' : ($amount < 0 ? 'بستانکار' : 'تسویه');
    }

    public static function partyCode(int $id): string
    {
        return 'P-'.str_pad((string) $id, 6, '0', STR_PAD_LEFT);
    }

    public static function number(int $number): string
    {
        return str_pad((string) $number, 5, '0', STR_PAD_LEFT);
    }

    private function lines(?stdClass $period = null): Builder
    {
        AccountingAccess::check();
        $query = DB::table('accounting_lines as l')->join('accounting_journals as j', 'j.id', '=', 'l.journal_id')
            ->join('accounting_years as y', 'y.id', '=', 'j.year_id')->join('accounting_accounts as a', 'a.id', '=', 'l.account_id')
            ->where('y.book_id', self::BOOK)->where('a.book_id', self::BOOK)->where('a.level', 3)
            ->where('j.status', 'posted')->whereNotNull('l.party_id')->whereIn('a.code', array_column(self::ROLES, 0));
        if ($period) {
            $query->where('j.year_id', $period->id)->where('j.document_date', '<=', $period->to);
        }

        return $query;
    }

    private function search(Builder $query, string $search): Builder
    {
        $term = str_replace(['%', '_'], '', mb_substr(PartyFields::normalize($search), 0, 100));
        if ($term === '') {
            return $query;
        }
        $directory = app(PartyDirectory::class);

        return $query->where(function (Builder $searchQuery) use ($term, $directory): void {
            $searchQuery->whereRaw("LOWER(REPLACE(REPLACE(REPLACE(REPLACE(p.name, 'ي', 'ی'), 'ى', 'ی'), 'ك', 'ک'), '‌', ' ')) LIKE ?", ['%'.$term.'%']);
            if (preg_match('/^(?:p-)?([0-9]{1,18})$/i', $term, $code)) {
                $searchQuery->orWhere('p.id', (int) $code[1]);
            }
            if (preg_match('/^\+?[0-9][0-9\s-]{2,18}$/', $term) && ($directory->canView('customer') || $directory->canView('supplier'))) {
                $searchQuery->orWhereIn('p.id', $directory->query($term)->select('parties.id')->getQuery());
            }
        });
    }
}
