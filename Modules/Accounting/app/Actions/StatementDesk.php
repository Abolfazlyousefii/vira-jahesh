<?php

namespace Modules\Accounting\Actions;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Accounting\Support\AccountingAccess;
use stdClass;

final class StatementDesk
{
    public const REPORTS = ['income' => 'صورت سود و زیان', 'balance' => 'ترازنامه', 'cash' => 'جریان وجوه نقد', 'review' => 'کنترل دوره'];

    public const ACTIVITIES = ['operating' => 'فعالیت‌های عملیاتی', 'investing' => 'فعالیت‌های سرمایه‌گذاری', 'financing' => 'فعالیت‌های تأمین مالی'];

    public const FLOWS = ['opening' => 'مانده ابتدای دوره'] + self::ACTIVITIES + ['unclassified' => 'نیازمند طبقه‌بندی', 'transfer' => 'انتقال داخلی'];

    public function __construct(private PartyLedgerReport $calendar, private FinancialPosition $position, private CashFlowStatement $flows) {}

    public function read(array $filters): array
    {
        AccountingAccess::check();
        $report = $filters['report'] ?? 'income';
        abort_unless(isset(self::REPORTS[$report]), 404);
        $withCash = in_array($report, ['cash', 'review'], true);
        if ($withCash) {
            Treasury::access();
        }

        return DB::transaction(function () use ($filters, $report, $withCash) {
            $period = $this->period($filters);
            $years = $this->calendar->years();
            $canCash = auth()->user()->can('accounting-treasury.view');
            $canClassify = $canCash && auth()->user()->can(['accounting.manage', 'accounting-treasury.manage', 'accounting-posting.manage']);
            $tabs = $canCash ? self::REPORTS : array_slice(self::REPORTS, 0, 2, true);
            $header = compact('report', 'period', 'years', 'tabs', 'canClassify');
            if (! $period) {
                return $header;
            }
            $full = $period->from === $period->starts_on && $period->to === $period->ends_on;
            $previous = $years->first(fn ($item) => $item->ends_on < $period->starts_on);
            $compare = ! empty($filters['compare']);
            if ($compare && (! $previous || ! $full || $report === 'review')) {
                throw ValidationException::withMessages(['compare' => 'مقایسه فقط برای دو سال مالی کامل و در صفحهٔ صورت مالی در دسترس است.']);
            }
            if ($report === 'review' && ! $full) {
                throw ValidationException::withMessages(['from' => 'برای کنترل دوره، کل سال مالی را انتخاب کنید.']);
            }
            $params = ['report' => $report, 'year' => $period->id];
            if (! $full) {
                $params += ['from' => Ledger::jalali($period->from), 'to' => Ledger::jalali($period->to)];
            }
            if ($compare) {
                $params['compare'] = 1;
            }
            $position = $this->position->report($period);
            $priorPeriod = $compare ? $this->calendar->period($previous->id) : null;
            $prior = $compare ? $this->position->report($priorPeriod) : null;
            $data = $header + compact('params', 'position', 'full', 'previous', 'priorPeriod', 'prior');
            if ($withCash) {
                $cash = $this->flows->report($period);
                $data['cash'] = $cash;
                $data['priorCash'] = $compare ? $this->flows->report($priorPeriod) : null;
                if ($report === 'review') {
                    $data['review'] = app(StatementReview::class)->inspect($period, $position, $cash);
                }
            }

            return $data;
        });
    }

    private function period(array $filters): ?stdClass
    {
        return $this->calendar->period(isset($filters['year']) ? (int) $filters['year'] : null, $filters['from'] ?? '', $filters['to'] ?? '');
    }

    public function trace(array $filters): array
    {
        AccountingAccess::check();
        $period = $this->period($filters);
        abort_unless($period, 404);
        $group = $filters['group'];
        if (! isset(self::FLOWS[$group])) {
            $rows = $this->position->trace($period, $group, (int) ($filters['account'] ?? 0));
            $title = DB::table('accounting_accounts')->where('book_id', 1)->where('id', $filters['account'])->value('name');

            return compact('rows', 'title');
        }
        Treasury::access();
        $cash = $this->flows->report($period);
        $rows = $group === 'opening' ? $cash['openingRows'] : $cash['groups'][$group]['rows'];
        $history = DB::table('accounting_cash_classification_log as h')
            ->join('users as u', 'u.id', '=', 'h.user_id')->whereIn('h.journal_id', array_column($rows, 'journal'))
            ->orderByDesc('h.id')->get(['h.journal_id', 'h.reason', 'h.category', 'u.name', 'h.created_at'])->groupBy('journal_id');
        foreach ($rows as &$row) {
            $row['history'] = $history->get($row['journal'], collect())->map(fn ($event) => [
                'date' => Ledger::jalali(Carbon::parse($event->created_at, 'UTC')->timezone('Asia/Tehran')->toDateString()),
                'name' => $event->name, 'reason' => $event->reason, 'category' => self::ACTIVITIES[$event->category] ?? 'بازگشت به تشخیص خودکار',
            ])->all();
        }

        return ['rows' => $rows, 'title' => self::FLOWS[$group]];
    }

    public static function authorizeClassification(): void
    {
        Treasury::access(true);
        AccountingAccess::check('accounting-posting.manage');
    }

    public function classify(array $input): void
    {
        self::authorizeClassification();
        DB::transaction(function () use ($input) {
            DB::table('accounting_books')->where('id', 1)->lockForUpdate()->sole();
            $period = $this->calendar->period((int) $input['year']);
            $cash = $this->flows->report($period);
            $id = (int) $input['journal'];
            $row = collect($cash['groups'])->except('transfer')->pluck('rows')->flatten(1)->firstWhere('journal', $id);
            $category = $input['group'];
            $reason = preg_replace('/^[\s\p{Cf}]+|[\s\p{Cf}]+$/u', '', $input['reason']) ?? '';
            if (! $row || (! isset(self::ACTIVITIES[$category]) && $category !== 'auto') || $reason === '' || mb_strlen($reason) > 255) {
                throw ValidationException::withMessages(['journal' => 'سند، نوع جریان یا توضیح طبقه‌بندی معتبر نیست.']);
            }
            $table = DB::table('accounting_cash_classifications')->where('journal_id', $id);
            $existing = $table->first();
            if ($existing && $existing->category === $category && $existing->reason === $reason && $existing->user_id === auth()->id()) {
                return;
            }
            if (CashFlowStatement::revision($existing) !== ($input['revision'] ?? null) || (! $existing && $category === 'auto')) {
                throw ValidationException::withMessages(['journal' => 'طبقه‌بندی تغییر کرده است. گزارش را تازه کنید و دوباره بررسی کنید.']);
            }
            $data = ['journal_id' => $id, 'category' => $category, 'user_id' => auth()->id(), 'reason' => $reason, 'updated_at' => now()];
            if ($category === 'auto') {
                $table->delete();
            } elseif ($existing) {
                $table->update($data);
            } else {
                $table->insert($data + ['created_at' => now()]);
            }
            DB::table('accounting_cash_classification_log')->insert($data + ['created_at' => now()]);
        }, 3);
    }
}
