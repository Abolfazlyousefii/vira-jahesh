<?php

namespace Modules\Accounting\Actions;

use App\Support\ModuleAccess;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Accounting\Support\AccountingAccess;
use Modules\Accounting\Support\ValuationAccess;
use Modules\Inventory\Actions\ValuationSources;
use stdClass;

final class ValuationPosting
{
    public const MAX_ISSUES = 500;

    public function __construct(
        private readonly Ledger $ledger,
        private readonly PostingRules $rules,
        private readonly StockValuation $valuation,
    ) {}

    private static function ensure(bool $condition, string $message): void
    {
        if (! $condition) {
            throw ValidationException::withMessages(['valuation' => $message]);
        }
    }

    private function openYear(int $id): object
    {
        $year = DB::table('accounting_years')->where('book_id', 1)->find($id);
        abort_unless($year, 404);
        self::ensure(! $year->closed_at, 'ثبت بها در سال مالی بسته مجاز نیست.');
        self::ensure($year->starts_on <= now('Asia/Tehran')->toDateString(), 'سال مالی انتخابی هنوز شروع نشده است.');

        return $year;
    }

    /** Value an existing, non-purchase inflow. Any opening GL balance is reconciled independently. */
    public function basis(int $year, int $movementId, int $unitToman, string $note): void
    {
        ValuationAccess::check(true);
        $note = trim($note);
        self::ensure($note !== '' && mb_strlen($note) <= 500, 'مستند یا دلیل تعیین بهای مبنا را در حداکثر ۵۰۰ حرف بنویسید.');
        self::ensure($unitToman > 0 && $unitToman <= Ledger::MAX_AMOUNT, 'بهای هر واحد باید مبلغ مثبت و معتبر به تومان باشد.');
        DB::transaction(function () use ($year, $movementId, $unitToman, $note) {
            DB::table('accounting_books')->where('id', 1)->lockForUpdate()->sole();
            $this->openYear($year);
            $sources = $this->valuation->report($year, true);
            $row = collect($sources['missing'])->firstWhere('id', $movementId);
            self::ensure($row && $row['editable'] && $row['qty'] > 0, 'ورودی انتخابی برای تعیین بها معتبر نیست یا قبلاً قیمت‌گذاری شده است.');
            self::ensure($unitToman <= intdiv(Ledger::MAX_AMOUNT, $row['qty']), 'ارزش کل گردش از سقف مجاز سند بیشتر است.');
            self::ensure(! DB::table('accounting_valuation_bases')->where('movement_id', $movementId)->exists(), 'بهای این گردش قبلاً ثبت شده است.');
            DB::table('accounting_valuation_bases')->insert([
                'year_id' => $year, 'movement_id' => $movementId, 'warehouse_id' => $row['wh'],
                'product_id' => $row['item'], 'quantity' => $row['qty'], 'unit_toman' => $unitToman,
                'note' => $note, 'created_by' => auth()->id(), 'created_at' => now(),
            ]);
        }, 5);
    }

    private function selection(array $ids): array
    {
        self::ensure(count($ids) > 0 && count($ids) <= self::MAX_ISSUES, 'از یک تا ۵۰۰ ردیف خروج را انتخاب کنید.');
        foreach ($ids as $id) {
            self::ensure((is_int($id) || is_string($id)) && (string) (int) $id === (string) $id && (int) $id > 0, 'شناسهٔ ردیف انتخابی معتبر نیست.');
        }
        $ids = array_map('intval', $ids);
        self::ensure(count($ids) === count(array_unique($ids)), 'هر ردیف خروج را فقط یک بار انتخاب کنید.');
        sort($ids);

        return $ids;
    }

    public function preview(int $year, array $movementIds, string $date): array
    {
        ValuationAccess::check(true);
        $plan = $this->plan($year, $this->selection($movementIds), Ledger::parseDate($date, 'date'), false);

        return Arr::only($plan, ['digest', 'lines', 'amount', 'reversed', 'net', 'date', 'label', 'ids']);
    }

    private function plan(int $year, array $ids, string $iso, bool $lock): array
    {
        $period = $this->openYear($year);
        self::ensure($iso >= $period->starts_on && $iso <= $period->ends_on && $iso <= now('Asia/Tehran')->toDateString(),
            'تاریخ سند باید در سال مالی انتخابی و حداکثر امروز باشد.');
        $source = $this->valuation->report($year, $lock);
        $pending = collect($source['pending'])->keyBy('id');
        $issues = [];
        $amount = $reversed = 0;
        foreach ($ids as $id) {
            $issue = $pending->get($id);
            self::ensure($issue && ! $issue['journal'] && $issue['cost'] > 0 && $issue['sale_id'] && $issue['revenue'] !== null,
                'یک یا چند ردیف آماده نیست یا قبلاً ثبت شده است. فهرست را دوباره بررسی کنید.');
            self::ensure($issue['date'] <= $iso && $issue['date'] >= $period->starts_on, 'تاریخ سند باید در همان سال و در تاریخ خروج یا بعد از آن باشد.');
            self::ensure($issue['cost'] <= Ledger::MAX_AMOUNT - $amount, 'جمع بها از سقف مجاز سند بیشتر است. ردیف‌ها را در چند سند ثبت کنید.');
            $amount += $issue['cost'];
            foreach ($issue['returns'] as $return) {
                self::ensure($return['date'] <= $iso, 'تاریخ سند بها نباید پیش از سند برگشت فروش باشد.');
                $reversed += $return['cost'];
            }
            $issues[] = Arr::only($issue, ['id', 'date', 'wh', 'warehouse', 'item', 'qty', 'sku', 'name', 'ref', 'sale_id', 'invoice', 'cost', 'revenue', 'returns']);
        }
        $net = $amount - $reversed;
        self::ensure($net >= 0, 'بهای برگشت بیش از بهای خروج است.');
        $saleIds = array_unique(array_column($issues, 'sale_id'));
        $recognized = $this->ledger->journals($year)->where('status', 'posted')->where('treasury_kind', 'sale')
            ->whereIn('sale_id', $saleIds)->where('document_date', '<=', $iso)->count();
        self::ensure($recognized === count($saleIds), 'ابتدا سند فروش‌های مرتبط را در همین سال و تا تاریخ انتخابی ثبت کنید.');
        $rule = $this->rules->resolve('cost');
        $purchase = $this->rules->resolve('purchase');
        $stock = $rule->codes['stock'];
        $cost = $rule->codes['cost'];
        self::ensure($stock === $purchase->codes['stock'] && $this->rules->validStock($stock), 'معین موجودی در قواعد خرید و بهای فروش باید یکسان و فعال باشد.');
        self::ensure($this->rules->validCost($cost), 'معین بهای تمام‌شده را در قواعد صدور سند بررسی کنید.');
        $accounts = DB::table('accounting_accounts')->where('book_id', 1)->where('level', 3)->where('active', true)
            ->whereIn('code', [$stock, $cost])->get()->keyBy('code');
        $label = $rule->prefix.'بهای تمام‌شده فروش · '.count($ids).' ردیف خروج';
        $date = Ledger::jalali($iso);
        $rows = $lines = [];
        foreach ([$cost, $stock] as $code) {
            $account = $accounts->get($code);
            self::ensure((bool) $account, 'معین سند فعال نیست. کدینگ دفتر را بررسی کنید.');
            $side = ['debit' => $code === $cost ? $amount : 0, 'credit' => $code === $stock ? $amount : 0];
            $rows[] = ['account_id' => $account->id] + $side;
            $lines[] = ['code' => $code, 'name' => $account->name] + $side;
        }
        if ($reversed) {
            $label .= ' · با برگشت فروش';
            foreach ([$stock, $cost] as $code) {
                $account = $accounts->get($code);
                $side = ['debit' => $code === $stock ? $reversed : 0, 'credit' => $code === $cost ? $reversed : 0];
                $rows[] = ['account_id' => $account->id] + $side;
                $lines[] = ['code' => $code, 'name' => $account->name] + $side;
            }
        }
        $this->ledger->review($date, $label, $rows, null);
        $chart = DB::table('accounting_books')->where('id', 1)->value('chart_version');
        $digest = hash('sha256', json_encode([auth()->id(), $year, $iso, $issues, $chart, $rule->id, $purchase->id, $rows, $lines, $label], JSON_THROW_ON_ERROR));

        return compact('ids', 'digest', 'issues', 'rule', 'rows', 'lines', 'date', 'amount', 'reversed', 'net', 'label');
    }

    public function post(int $year, array $movementIds, string $date, string $digest): stdClass
    {
        ValuationAccess::check(true);
        $ids = $this->selection($movementIds);
        $iso = Ledger::parseDate($date, 'date');
        self::ensure((bool) preg_match('/^[a-f0-9]{64}$/D', $digest), 'ابتدا پیش‌نمایش سند بها را بررسی کنید.');

        return DB::transaction(function () use ($year, $ids, $iso, $digest) {
            DB::table('accounting_books')->where('id', 1)->lockForUpdate()->sole();
            $previous = DB::table('accounting_valuation_issues')->where('year_id', $year)
                ->where('digest', $digest)->orderBy('movement_id')->get(['movement_id', 'journal_id']);
            if ($previous->isNotEmpty()) {
                $journal = $this->ledger->journals($year)->where('posted_by', auth()->id())->where('status', 'posted')
                    ->where('treasury_kind', 'cost')->where('document_date', $iso)->find($previous->first()->journal_id);
                self::ensure($journal && $previous->pluck('movement_id')->all() === $ids, 'درخواست تکراری با سند ثبت‌شده مطابقت ندارد.');

                return $journal;
            }
            $plan = $this->plan($year, $ids, $iso, true);
            self::ensure(hash_equals($plan['digest'], $digest), 'گردش یا تنظیمات دفتر تغییر کرده است. پیش‌نمایش جدید بگیرید.');
            $draft = $this->ledger->save(null, (string) Str::uuid(), 0, $plan['date'], $plan['label'], $plan['rows']);
            DB::table('accounting_journals')->where('id', $draft->id)->update([
                'treasury_kind' => 'cost', 'rule_version_id' => $plan['rule']->id,
            ]);
            $journal = $this->ledger->post($draft->id, $draft->version);
            foreach (array_chunk($plan['issues'], 50) as $chunk) {
                DB::table('accounting_valuation_issues')->insert(array_map(fn ($issue) => [
                    'year_id' => $year, 'journal_id' => $journal->id, 'movement_id' => $issue['id'],
                    'warehouse_id' => $issue['wh'], 'product_id' => $issue['item'], 'sale_id' => $issue['sale_id'],
                    'quantity' => $issue['qty'], 'cost_toman' => $issue['cost'], 'sale_toman' => $issue['revenue'],
                    'digest' => $digest, 'snapshot' => json_encode($issue, JSON_THROW_ON_ERROR), 'created_at' => now(),
                ], $chunk));
            }
            // Link each deferred cost once. The existing financial journal stays immutable.
            $links = DB::table('accounting_valuation_issues')->where('journal_id', $journal->id)->pluck('id', 'movement_id');
            foreach ($plan['issues'] as $issue) {
                foreach ($issue['returns'] as $return) {
                    $changed = DB::table('accounting_sale_returns')->where('return_id', $return['return'])
                        ->where('journal_id', $return['journal'])->whereNull('issue_id')->whereNull('cost')
                        ->update(['issue_id' => $links[$issue['id']], 'cost' => $return['cost']]);
                    self::ensure($changed === 1, 'سابقهٔ برگشت فروش تغییر کرده است. پیش‌نمایش جدید بگیرید.');
                }
            }

            return $journal;
        }, 5);
    }

    /** @return array{block: ?string, warning: ?string, stockCheckSkipped?: bool} */
    public static function closingCheck(stdClass $period, bool $lock): array
    {
        AccountingAccess::check();
        $clear = ['block' => null, 'warning' => null];
        if ($period->closed_at) {
            return $clear;
        }
        $year = $period->id;
        $active = DB::table('accounting_rule_versions')->where('book_id', 1)->where('operation', 'cost')
            ->where('created_at', '<', CarbonImmutable::parse($period->ends_on, 'Asia/Tehran')->addDay()->utc())
            ->orderByDesc('revision')->value('cost_approved');
        foreach (['accounting_valuation_bases', 'accounting_valuation_issues'] as $table) {
            if ($active) {
                break;
            }
            $active = DB::table($table.' as v')->join('accounting_years as y', 'y.id', '=', 'v.year_id')
                ->where('y.book_id', 1)->where('y.starts_on', '<=', $period->starts_on)->exists();
        }
        if (! $active) {
            return $clear;
        }
        $pendingReturns = DB::table('accounting_sale_returns as r')
            ->join('accounting_journals as j', 'j.id', '=', 'r.journal_id')
            ->where('j.year_id', $year)->where('j.status', 'posted')->where('j.treasury_kind', 'sale_return')
            ->where(fn ($query) => $query->whereNull('r.issue_id')->orWhereNull('r.cost'))->exists();
        if ($pendingReturns) {
            return ['block' => 'پیش از بستن سال، سند بهای خروج فروش‌های مرجوعی را تکمیل کنید.', 'warning' => null];
        }
        $priced = DB::table('accounting_valuation_issues')->where('year_id', $year)->groupBy('sale_id')
            ->selectRaw('sale_id, SUM(sale_toman) as recognized');

        $sales = DB::table('accounting_journals as j')->join('accounting_lines as l', 'l.journal_id', '=', 'j.id')
            ->join('accounting_accounts as a', 'a.id', '=', 'l.account_id')
            ->leftJoinSub($priced, 'p', 'p.sale_id', '=', 'j.sale_id')
            ->where('j.year_id', $year)->where('j.status', 'posted')->where('j.treasury_kind', 'sale')->where('a.kind', 'revenue')
            ->whereNotNull('j.sale_id')->groupBy('j.sale_id', 'p.recognized')
            ->selectRaw('j.sale_id, SUM(l.credit) - SUM(l.debit) AS total, p.recognized')->get();
        if ($sales->isEmpty()) {
            return $clear;
        }

        // A stock issue in the same year must be posted first. An invoice awaiting dispatch,
        // or dispatched in a different year, cannot be costed in this period.
        $modules = app(ModuleAccess::class);
        $available = $modules->available('Inventory') && $modules->available('Sales');
        $canCheck = auth()->user()->can(['accounting-settings.manage', 'accounting-posting.manage']);
        if ($available && ! $canCheck) {
            // A balanced invoice total alone cannot prove every physical movement has a cost.
            $clear['stockCheckSkipped'] = true;
        }
        if ($available && $canCheck) {
            $posted = DB::table('accounting_valuation_issues')->where('year_id', $year)->pluck('movement_id')->all();
            if (app(ValuationSources::class)->hasUnpricedIssues($sales->pluck('sale_id')->all(), $period->starts_on, $period->ends_on, $posted, $lock)) {
                return ['block' => 'پیش از بستن سال، سند بهای خروج‌های فروش این دوره را ثبت کنید.', 'warning' => null];
            }
        }
        $unmatched = $sales->filter(fn ($sale) => $sale->recognized === null || (int) $sale->total !== (int) $sale->recognized)->count();
        if (! $unmatched) {
            return $clear;
        }

        $warning = 'مغایرت بهای فروش در '.Ledger::formatAmount($unmatched).' فاکتور وجود دارد. ';
        $warning .= $available
            ? 'زمان خروج کالا و اثر آن بر سود این دوره را بررسی کنید.'
            : 'کنترل خروج انبار در دسترس نیست. پیش از بستن سال، بهای فروش و سود دوره را تطبیق دهید.';

        return ['warning' => $warning] + $clear;
    }
}
