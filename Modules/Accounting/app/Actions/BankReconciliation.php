<?php

namespace Modules\Accounting\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Core\Support\WorkspaceAccess;

final class BankReconciliation
{
    private static function ensure(bool $valid, string $message): void
    {
        if (! $valid) {
            throw ValidationException::withMessages(['reconciliation' => $message]);
        }
    }

    private static function date(?string $utc): ?string
    {
        return $utc ? Ledger::jalali(CarbonImmutable::parse($utc, 'UTC')->timezone('Asia/Tehran')->toDateString()) : null;
    }

    public function directory(int $year, string $fund = ''): array
    {
        // A concurrent undo or import must not split history, suggestions and current assignments.
        return DB::transaction(fn () => $this->snapshot(new BankReconciliationScope($year, $fund)));
    }

    private function snapshot(BankReconciliationScope $scope): array
    {
        $header = ['funds' => array_values($scope->funds), 'fund' => $scope->fund, 'writable' => $scope->writable];
        if ($scope->fund === '') {
            return $header + ['rows' => [], 'lines' => [], 'matches' => [], 'batches' => []];
        }

        $batches = $scope->batches()->join('users as u', 'u.id', '=', 'accounting_statement_batches.user_id')
            ->leftJoin('users as undo', 'undo.id', '=', 'accounting_statement_batches.voided_by')
            ->orderByDesc('accounting_statement_batches.id')->get(['accounting_statement_batches.*', 'u.name as actor', 'undo.name as voidedBy'])
            ->map(fn ($b) => ['id' => $b->id, 'date' => self::date($b->created_at), 'opening' => $b->opening, 'closing' => $b->closing,
                'count' => $b->count, 'total' => $b->total, 'actor' => $b->actor, 'voidReason' => $b->void_reason,
                'voidedBy' => $b->voidedBy, 'voidedDate' => self::date($b->voided_at)])->all();
        $records = $scope->rows()->orderByDesc('date')->orderByDesc('id')->get()->keyBy('id');
        $items = DB::table('accounting_bank_match_lines')->whereIn('match_id', $scope->matches()->select('id'))
            ->orderBy('line_id')->get()->groupBy('match_id');
        $matches = [];
        $linked = [];
        $history = $scope->matches()->join('users as u', 'u.id', '=', 'accounting_bank_matches.user_id')
            ->leftJoin('users as undo', 'undo.id', '=', 'accounting_bank_matches.undone_by')
            ->orderByDesc('accounting_bank_matches.id')->get(['accounting_bank_matches.*', 'u.name as actor', 'undo.name as undoneBy']);
        foreach ($history as $match) {
            $r = $records[$match->row_id];
            $matches[] = ['id' => $match->id, 'row' => $r->id, 'lines' => $items[$match->id]->pluck('line_id')->all(),
                'date' => self::date($match->created_at), 'amount' => $r->amount, 'reference' => $r->reference, 'description' => $r->description,
                'rowDate' => Ledger::jalali($r->date), 'actor' => $match->actor, 'reason' => $match->reason, 'undone' => ! $match->active,
                'undoneBy' => $match->undoneBy, 'undoneDate' => self::date($match->undone_at)];
            if ($match->active) {
                $linked[$r->id] = $match->id;
            }
        }

        $lines = $rows = $byDate = $byTrace = $byBoth = $proposals = [];
        foreach ($scope->lines()->orderByDesc('j.document_date')->orderByDesc('l.id')->get() as $l) {
            $amount = $l->debit - $l->credit;
            // Composite vouchers store a distinct trace in each line. The header may refer to another document.
            $reference = WorkspaceAccess::digits($l->sale_tracking ?? (preg_match('/(?:^| · )پیگیری (.+)$/u', $l->note ?? '', $m) ? $m[1] : ($l->reference ?? '')));
            $lines[] = ['id' => $l->id, 'date' => Ledger::jalali($l->document_date), 'amount' => $amount, 'reference' => $reference,
                'description' => $l->description, 'journal' => $l->journal, 'number' => $l->number, 'match' => $l->match_id];
            if (! $l->match_id) {
                $byDate[$amount][$l->document_date][] = $l->id;
                if ($reference !== '') {
                    $byTrace[$amount][mb_strtolower($reference)][] = $l->id;
                    $byBoth[$amount][$l->document_date][mb_strtolower($reference)][] = $l->id;
                }
            }
        }
        foreach ($records as $r) {
            if (! $r->active) {
                continue;
            }
            $match = $linked[$r->id] ?? null;
            $rows[] = ['id' => $r->id, 'batch' => $r->batch_id, 'date' => Ledger::jalali($r->date), 'amount' => $r->amount, 'reference' => $r->reference,
                'description' => $r->description, 'match' => $match, 'suggested' => []];
            if ($match) {
                continue;
            }
            $trace = mb_strtolower($r->reference);
            $exact = $byBoth[$r->amount][$r->date][$trace] ?? [];
            $possible = $trace === '' ? ($byDate[$r->amount][$r->date] ?? []) : ($exact ?: ($byTrace[$r->amount][$trace] ?? []));
            if (count($possible) === 1) {
                $rank = $exact ? 3 : ($trace !== '' ? 2 : 1);
                $proposals[$possible[0]][$rank][] = array_key_last($rows);
            }
        }
        // Never suggest a line twice, or choose arbitrarily between equally good candidates.
        foreach ($proposals as $line => $ranks) {
            $best = $ranks[max(array_keys($ranks))];
            if (count($best) === 1) {
                $rows[$best[0]]['suggested'] = [$line];
            }
        }

        return $header + compact('batches', 'rows', 'lines', 'matches');
    }

    public function preview(int $year, string $fund, array $data): array
    {
        $scope = new BankReconciliationScope($year, $fund, true);
        $plan = BankStatement::plan($scope->period, $fund, $scope->funds[$fund]['name'], $data);
        BankStatement::checkOverlap($plan['records']);

        return $plan['preview'];
    }

    public function import(int $year, string $fund, array $data, string $token, string $digest): array
    {
        return DB::transaction(function () use ($year, $fund, $data, $token, $digest) {
            $scope = new BankReconciliationScope($year, $fund, true);
            self::ensure(Str::isUuid($token), 'شناسهٔ ثبت صورتحساب معتبر نیست.');
            ['preview' => $preview, 'records' => $records] = BankStatement::plan($scope->period, $fund, $scope->funds[$fund]['name'], $data);
            self::ensure(hash_equals($preview['digest'], $digest), 'اطلاعات صورتحساب تغییر کرده است. دوباره پیش‌نمایش بگیرید.');
            if ($prior = DB::table('accounting_statement_batches')->where('token', $token)->first()) {
                self::ensure($prior->user_id === auth()->id() && $prior->digest === $digest && ! $prior->voided_at, 'این درخواست قبلاً ثبت یا باطل شده است.');

                return ['id' => $prior->id];
            }
            BankStatement::checkOverlap($records);
            $id = DB::table('accounting_statement_batches')->insertGetId($scope->keys() + ['token' => $token, 'digest' => $digest,
                'opening' => $preview['opening'], 'closing' => $preview['closing'], 'count' => $preview['count'], 'total' => $preview['total'],
                'user_id' => auth()->id(), 'created_at' => now()]);
            foreach (array_chunk($records, 100) as $chunk) {
                DB::table('accounting_statement_rows')->insert(array_map(fn ($row) => $row + ['batch_id' => $id], $chunk));
            }

            return compact('id');
        }, 5);
    }

    public function match(int $year, string $fund, int $row, array $lineIds, string $token): array
    {
        return DB::transaction(function () use ($year, $fund, $row, $lineIds, $token) {
            $scope = new BankReconciliationScope($year, $fund, true);
            self::ensure(Str::isUuid($token), 'شناسهٔ تطبیق معتبر نیست.');
            self::ensure(array_is_list($lineIds) && count($lineIds) > 0 && count($lineIds) <= 100
                && collect($lineIds)->every(fn ($id) => is_int($id) && $id > 0) && count(array_unique($lineIds)) === count($lineIds),
                'یک تا صد ردیف متفاوت دفتر را انتخاب کنید.');
            sort($lineIds);
            $record = $scope->rows()->where('active', true)->find($row);
            self::ensure((bool) $record, 'گردش انتخاب‌شده در این حساب موجود نیست.');
            if ($prior = DB::table('accounting_bank_matches')->where('token', $token)->first()) {
                self::ensure($prior->user_id === auth()->id() && $prior->row_id === $row && $prior->active
                    && DB::table('accounting_bank_match_lines')->where('match_id', $prior->id)->orderBy('line_id')->pluck('line_id')->all() === $lineIds,
                    'این درخواست قبلاً ثبت یا لغو شده است.');

                return ['id' => $prior->id];
            }
            self::ensure(! $scope->matches()->where('active', true)->where('row_id', $row)->exists(), 'این ردیف صورتحساب قبلاً تطبیق داده شده است.');
            $lines = $scope->lines()->whereIn('l.id', $lineIds)->whereNull('ml.match_id')->get();
            self::ensure($lines->count() === count($lineIds), 'ردیف دفتر قبلاً تطبیق داده شده یا در این حساب در دسترس نیست.');
            $total = 0;
            foreach ($lines as $line) {
                $amount = $line->debit - $line->credit;
                self::ensure(($record->amount > 0) === ($amount > 0), 'جهت گردش همهٔ ردیف‌ها باید با صورتحساب یکسان باشد.');
                $total += $amount;
            }
            self::ensure($total === $record->amount, 'جمع ردیف‌های دفتر با مبلغ صورتحساب برابر نیست.');
            $id = DB::table('accounting_bank_matches')->insertGetId(['row_id' => $row, 'token' => $token, 'user_id' => auth()->id(), 'created_at' => now()]);
            DB::table('accounting_bank_match_lines')->insert(array_map(fn ($line) => ['match_id' => $id, 'line_id' => $line], $lineIds));

            return compact('id');
        }, 5);
    }

    public function unmatch(int $year, string $fund, int $match, string $reason): array
    {
        return DB::transaction(function () use ($year, $fund, $match, $reason) {
            $scope = new BankReconciliationScope($year, $fund, true);
            $reason = trim($reason);
            self::ensure($reason !== '' && mb_strlen($reason) <= 255, 'دلیل لغو تطبیق را حداکثر در ۲۵۵ نویسه بنویسید.');
            $updated = $scope->matches()->where('id', $match)->where('active', true)->update([
                'active' => null, 'undone_at' => now(), 'undone_by' => auth()->id(), 'reason' => $reason,
            ]);
            self::ensure($updated === 1, 'تطبیق فعال برای این حساب پیدا نشد.');
            DB::table('accounting_bank_match_lines')->where('match_id', $match)->update(['active' => null]);

            return ['id' => $match];
        }, 5);
    }

    public function voidBatch(int $year, string $fund, int $batch, string $reason): array
    {
        return DB::transaction(function () use ($year, $fund, $batch, $reason) {
            $scope = new BankReconciliationScope($year, $fund, true);
            $reason = trim($reason);
            self::ensure($reason !== '' && mb_strlen($reason) <= 255, 'دلیل ابطال صورتحساب را حداکثر در ۲۵۵ نویسه بنویسید.');
            $rows = $scope->rows()->where('batch_id', $batch);
            self::ensure(! DB::table('accounting_bank_matches')->where('active', true)->whereIn('row_id', (clone $rows)->select('id'))->exists(),
                'پیش از ابطال، تطبیق‌های این صورتحساب را لغو کنید.');
            $updated = $scope->batches()->where('id', $batch)->whereNull('voided_at')->update([
                'voided_at' => now(), 'voided_by' => auth()->id(), 'void_reason' => $reason,
            ]);
            self::ensure($updated === 1, 'صورتحساب فعال در این حساب پیدا نشد.');
            $rows->update(['active' => null]);

            return ['id' => $batch];
        }, 5);
    }
}
