<?php

namespace Modules\Accounting\Actions;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Accounting\Support\ChartRules;
use stdClass;

/** Rebuilt per request, and inside the book lock before every write. */
final class BankReconciliationScope
{
    public readonly stdClass $period;

    public readonly string $fund;

    public readonly array $funds;

    public readonly bool $writable;

    private readonly array $codes;

    public function __construct(int $year, string $fund, bool $write = false)
    {
        Treasury::access($write);
        abort_if($year < 1, 404);
        if ($write) {
            DB::table('accounting_books')->where('id', 1)->lockForUpdate()->sole();
        }
        $this->period = app(PartyLedgerReport::class)->period($year);
        $this->codes = array_intersect(app(Treasury::class)->fundCodes(), ['bank', 'terminal']);
        $this->funds = $this->funds();
        $this->fund = $fund === '' && ! $write ? (array_key_first($this->funds) ?? '') : $fund;
        abort_if(($write || $this->fund !== '') && ! isset($this->funds[$this->fund]), 404);
        $this->writable = $this->fund !== '' && ! $this->period->closed_at && $this->period->starts_on <= now('Asia/Tehran')->toDateString()
            && auth()->user()->can(['accounting-treasury.manage', 'accounting.manage']);
        if ($write && ! $this->writable) {
            throw ValidationException::withMessages(['year' => 'مغایرت‌گیری فقط در سال مالی باز و شروع‌شده امکان‌پذیر است.']);
        }
    }

    private function posted(): Builder
    {
        return LedgerMovements::posted($this->period)->where('j.document_date', '<=', now('Asia/Tehran')->toDateString())
            ->whereNotNull('l.detail_id')->whereIn('a.code', array_keys($this->codes));
    }

    private function funds(): array
    {
        $balances = $this->posted()->where(fn ($q) => $q->whereNull('j.fiscal_kind')->orWhere('j.fiscal_kind', '!=', 'closing'))
            ->select('a.code', 'l.detail_id')->selectRaw('SUM(CAST(l.debit AS SIGNED)-CAST(l.credit AS SIGNED)) as balance')
            ->groupBy('a.code', 'l.detail_id')->get();
        $values = [];
        foreach ($balances as $item) {
            $key = $this->codes[$item->code].':'.$item->detail_id;
            $values[$key] = ($values[$key] ?? 0) + (int) $item->balance;
        }
        // Keep historical accounts discoverable even if a chart detail was later regrouped.
        foreach (DB::table('accounting_statement_batches')->where('year_id', $this->period->id)->distinct()->get(['method', 'detail_id']) as $batch) {
            $values[$batch->method.':'.$batch->detail_id] ??= 0;
        }
        $funds = [];
        foreach (ChartRules::dimensions()->where('type', 'detail') as $detail) {
            foreach (['bank', 'terminal'] as $method) {
                $key = $method.':'.$detail['id'];
                if (isset($values[$key]) || in_array($method, $detail['groups'], true)) {
                    $funds[$key] = ['key' => $key, 'method' => $method, 'name' => $detail['name'].' · '.$detail['code'], 'balance' => $values[$key] ?? 0];
                }
            }
        }

        return $funds;
    }

    public function keys(): array
    {
        [$method, $detail] = explode(':', $this->fund);

        return ['year_id' => $this->period->id, 'method' => $method, 'detail_id' => (int) $detail];
    }

    public function batches(): Builder
    {
        return DB::table('accounting_statement_batches')->where($this->keys());
    }

    public function rows(): Builder
    {
        return DB::table('accounting_statement_rows')->whereIn('batch_id', $this->batches()->select('id'));
    }

    public function matches(): Builder
    {
        return DB::table('accounting_bank_matches')->whereIn('row_id', $this->rows()->select('id'));
    }

    public function lines(): Builder
    {
        $keys = $this->keys();
        $codes = array_keys($this->codes, $keys['method'], true);

        return $this->posted()->whereNull('j.fiscal_kind')->whereIn('a.code', $codes)->where('l.detail_id', $keys['detail_id'])
            ->leftJoin('accounting_bank_match_lines as ml', fn ($join) => $join->on('ml.line_id', '=', 'l.id')->where('ml.active', true))
            ->select('l.id', 'j.document_date', 'l.debit', 'l.credit', 'j.description', 'j.number', 'j.reference', 'j.id as journal', 'l.note', 'j.sale_tracking', 'ml.match_id');
    }
}
