<?php

namespace Modules\Accounting\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Core\Support\WorkspaceAccess;

/** Plans supplement dated commercial cheques. They never create bank operations or journals. */
final class LiquidityPlan
{
    private const TABLE = 'accounting_liquidity_plans';

    private const WINDOW = [7, 30, 90];

    public function __construct(private Treasury $treasury, private PartyLedgerReport $calendar, private Ledger $ledger, private ChequeBook $cheques) {}

    private static function ensure(bool $condition, string $key, string $message): void
    {
        if (! $condition) {
            throw ValidationException::withMessages([$key => $message]);
        }
    }

    private static function current(?object $period, string $today): bool
    {
        return $period && ! $period->closed_at && $period->starts_on <= $today && $period->ends_on >= $today;
    }

    public function directory(int $year, int $days = 30): array
    {
        Treasury::access();
        self::ensure(in_array($days, self::WINDOW, true), 'days', 'بازهٔ ۷، ۳۰ یا ۹۰ روزه را انتخاب کنید.');

        return DB::transaction(function () use ($year, $days) {
            $period = $this->calendar->period($year);
            $start = CarbonImmutable::now('Asia/Tehran');
            $today = $start->toDateString();
            $until = $start->addDays($days - 1)->toDateString();
            $available = self::current($period, $today);
            $header = [
                'year' => $period?->id, 'years' => $this->calendar->years()->pluck('name', 'id')->all(),
                'days' => $days, 'today' => Ledger::jalali($today), 'until' => Ledger::jalali($until),
                'maxDate' => Ledger::jalali($start->addDays(max(self::WINDOW) - 1)->toDateString()),
                'available' => $available, 'canWrite' => $available && auth()->user()->can(['accounting.manage', 'accounting-treasury.manage']),
                'canCheques' => auth()->user()->can('accounting-cheques.view'),
            ];
            if (! $available) {
                $message = ! $period ? 'ابتدا سال مالی جاری را در دفتر حسابداری تعریف کنید.'
                    : 'برای مشاهدهٔ برنامهٔ نقدینگی، سال مالی باز مربوط به امروز را انتخاب کنید.';

                return $header + ['message' => $message, 'daily' => [], 'rows' => [], 'history' => []]
                    + array_fill_keys(['cash', 'bank', 'terminal', 'opening', 'incoming', 'outgoing', 'closing', 'shortage', 'overdueIn', 'overdueOut'], null);
            }

            $funds = ['cash' => 0, 'bank' => 0, 'terminal' => 0];
            $message = '';
            foreach ($this->treasury->balances($period->id, $header['today']) as $row) {
                $funds[$row->method] = self::add($funds[$row->method], (int) $row->balance);
                if ($row->method !== 'cash' && ! $row->detail_id && (int) $row->balance !== 0) {
                    $message = 'ماندهٔ دفتر شامل گردش بانکی یا کارت‌خوان بدون تفصیلی است. پیش از تطبیق، تفصیلی سند را بررسی کنید.';
                }
            }
            if (! DB::table('accounting_rollovers')->where('target_id', $period->id)->exists()
                && LedgerMovements::posted()->where('y.ends_on', '<', $period->starts_on)->exists()) {
                $message = trim($message.' افتتاحیهٔ خودکار برای این سال ثبت نشده است. مانده فقط از اسناد قطعی همین سال محاسبه شده است.');
            }
            $opening = self::add($funds['cash'], $funds['bank']);
            $rows = $this->upcoming($today, $until, $header['canCheques']);
            $history = DB::table(self::TABLE)->where('book_id', 1)->whereNotNull('finished_at')
                ->orderByDesc('finished_at')->orderByDesc('id')->get()->map(fn ($plan) => $this->planRow($plan, $today))->all();

            return $header + $funds + compact('opening', 'rows', 'history', 'message') + $this->project($rows, $opening);
        });
    }

    private function planRow(object $entry, string $today): array
    {
        $row = ['id' => $entry->id, 'source' => 'plan', 'kind' => $entry->kind, 'date' => Ledger::jalali($entry->due),
            'title' => $entry->title, 'amount' => (int) $entry->amount, 'reason' => $entry->reason, 'status' => $entry->status,
            'overdue' => $entry->status === 'open' && $entry->due < $today];
        if ($entry->finished_at) {
            $finished = CarbonImmutable::parse($entry->finished_at, 'UTC')->timezone('Asia/Tehran')->toDateString();
            $row += ['finished' => Ledger::jalali($finished), 'finishReason' => $entry->finish_reason];
        }

        return $row;
    }

    private function upcoming(string $today, string $until, bool $canCheques): array
    {
        // A plan can run into the next fiscal year. Do not lose it or recreate it on rollover.
        $rows = DB::table(self::TABLE)->where('book_id', 1)->where('status', 'open')->where('due', '<=', $until)
            ->get()->map(fn ($plan) => $this->planRow($plan, $today));
        if ($canCheques) {
            $pending = $this->cheques->query()->where('c.purpose', 'trade')->where('c.due', '<=', $until)
                ->where(fn ($q) => $q->where(fn ($in) => $in->where('c.kind', 'in')->whereIn('c.state', ['held', 'collecting']))
                    ->orWhere(fn ($out) => $out->where('c.kind', 'out')->where('c.state', 'issued')))
                ->select('c.id', 'c.kind', 'c.state', 'c.amount', 'c.party_name', 'c.due')->get();
            foreach ($pending as $cheque) {
                $rows->push(['id' => $cheque->id, 'source' => 'cheque', 'kind' => $cheque->kind, 'date' => Ledger::jalali($cheque->due),
                    'title' => $cheque->party_name, 'amount' => (int) $cheque->amount,
                    'reason' => ChequeBook::number($cheque->id).' · '.ChequeBook::STATES[$cheque->state],
                    'status' => 'open', 'overdue' => $cheque->due < $today]);
            }
        }

        return $rows->sortBy([['date', 'asc'], ['source', 'asc'], ['id', 'asc']])->values()->all();
    }

    /** Keep every value exact when the browser parses the report JSON. */
    private static function add(int $value, int $change): int
    {
        $total = $value + $change;
        self::ensure(is_int($total) && abs($total) <= 9_007_199_254_740_991, 'amount', 'مجموع مبالغ از محدودهٔ نمایش دقیق بیشتر است.');

        return $total;
    }

    private function project(array $rows, int $opening): array
    {
        $daily = [];
        $incoming = $outgoing = $overdueIn = $overdueOut = 0;
        foreach ($rows as $row) {
            $amount = $row['amount'];
            $in = $row['kind'] === 'in';
            if ($row['overdue']) {
                if ($in) {
                    $overdueIn = self::add($overdueIn, $amount);
                } else {
                    $overdueOut = self::add($overdueOut, $amount);
                }

                continue;
            }
            $date = $row['date'];
            $daily[$date] ??= ['date' => $date, 'incoming' => 0, 'outgoing' => 0];
            $field = $in ? 'incoming' : 'outgoing';
            $daily[$date][$field] = self::add($daily[$date][$field], $amount);
        }
        $closing = $opening;
        $shortage = max(0, -$opening);
        foreach ($daily as $date => $day) {
            $incoming = self::add($incoming, $day['incoming']);
            $outgoing = self::add($outgoing, $day['outgoing']);
            $closing = self::add($closing, $day['incoming'] - $day['outgoing']);
            $daily[$date]['balance'] = $closing;
            $shortage = max($shortage, -$closing);
        }

        return compact('incoming', 'outgoing', 'closing', 'shortage', 'overdueIn', 'overdueOut') + ['daily' => array_values($daily)];
    }

    private function lockYear(int $year): CarbonImmutable
    {
        DB::table('accounting_books')->where('id', 1)->lockForUpdate()->sole();
        $today = CarbonImmutable::now('Asia/Tehran');
        self::ensure($year > 0 && self::current($this->calendar->period($year), $today->toDateString()), 'year', 'سال مالی باز مربوط به امروز را انتخاب کنید.');

        return $today;
    }

    public function create(int $year, array $data, string $token): array
    {
        Treasury::access(true);
        self::ensure(Str::isUuid($token), 'token', 'شناسهٔ درخواست معتبر نیست. صفحه را بازخوانی کنید.');
        $values = Validator::make($data, [
            'kind' => 'required|in:in,out', 'date' => 'required|string|max:10', 'amount' => 'required',
            'title' => 'required|string|max:120', 'reason' => 'required|string|max:500',
        ], [], ['kind' => 'جهت برنامه', 'date' => 'سررسید', 'amount' => 'مبلغ', 'title' => 'عنوان', 'reason' => 'شرح برنامه'])->validate();
        $amount = $this->ledger->amount($values['amount'], 'amount');
        self::ensure($amount > 0 && preg_match('/^(?:[0-9]+|[0-9]{1,3}(?:[,٬][0-9]{3})+)$/uD', WorkspaceAccess::digits((string) $values['amount'])),
            'amount', 'مبلغ صحیح و بیشتر از صفر به تومان وارد کنید.');
        $entry = ['kind' => $values['kind'], 'due' => Ledger::parseDate($values['date'], 'date'), 'amount' => $amount,
            'title' => trim($values['title']), 'reason' => trim($values['reason'])];
        $fingerprint = hash('sha256', json_encode($entry, JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($year, $entry, $fingerprint, $token) {
            $start = $this->lockYear($year);
            $plans = DB::table(self::TABLE)->where('book_id', 1);
            if ($prior = (clone $plans)->where('token', $token)->first()) {
                abort_unless($prior->user_id === auth()->id(), 403);
                self::ensure($prior->year_id === $year && hash_equals($prior->fingerprint, $fingerprint), 'token', 'این درخواست قبلاً با اطلاعات دیگری ثبت شده است.');

                return ['id' => $prior->id, 'status' => $prior->status];
            }
            self::ensure($entry['due'] >= $start->toDateString() && $entry['due'] <= $start->addDays(max(self::WINDOW) - 1)->toDateString(),
                'date', 'سررسید باید در بازهٔ ۹۰ روزه از امروز باشد.');
            self::ensure(! $plans->where('status', 'open')->where('fingerprint', $fingerprint)->exists(), 'title', 'برنامه‌ای با همین مشخصات باز است. برای برنامهٔ جداگانه توضیح متمایز بنویسید.');
            $id = DB::table(self::TABLE)->insertGetId($entry + ['book_id' => 1, 'year_id' => $year, 'user_id' => auth()->id(),
                'token' => $token, 'fingerprint' => $fingerprint, 'created_at' => now()]);

            return ['id' => $id, 'status' => 'open'];
        }, 5);
    }

    public function finish(int $year, int $id, string $status, string $reason): array
    {
        Treasury::access(true);
        $reason = trim($reason);
        self::ensure(in_array($status, ['done', 'cancelled'], true), 'status', 'وضعیت برنامه را انتخاب کنید.');
        self::ensure($reason !== '' && mb_strlen($reason) <= 500, 'reason', 'علت تعیین تکلیف را حداکثر در ۵۰۰ نویسه بنویسید.');

        return DB::transaction(function () use ($year, $id, $status, $reason) {
            $this->lockYear($year);
            $plans = DB::table(self::TABLE)->where('book_id', 1)->where('id', $id);
            $plan = (clone $plans)->lockForUpdate()->first();
            abort_unless($plan, 404);
            if ($plan->status === 'open') {
                $plans->update(['status' => $status, 'finish_reason' => $reason, 'finished_by' => auth()->id(), 'finished_at' => now()]);
            } else {
                self::ensure($status === $plan->status && $reason === $plan->finish_reason && auth()->id() === $plan->finished_by,
                    'status', 'این برنامه قبلاً تعیین تکلیف شده است. فهرست را به‌روز کنید.');
            }

            return compact('id', 'status');
        }, 5);
    }
}
