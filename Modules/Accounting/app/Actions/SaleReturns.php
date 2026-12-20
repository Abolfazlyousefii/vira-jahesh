<?php

namespace Modules\Accounting\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Accounting\Support\ChartRules;
use Modules\Accounting\Support\ReturnAccess;
use Modules\Core\Support\WorkspaceAccess;
use Modules\Sales\Actions\SaleReturnSource;

final class SaleReturns
{
    public function __construct(private Ledger $ledger, private PartyLedgerReport $calendar, private SaleReturnSource $source, private CollectionDirectory $collections) {}

    private static function ensure(bool $condition, string $message): void
    {
        if (! $condition) {
            throw ValidationException::withMessages(['saleReturn' => $message]);
        }
    }

    private static function baseline(): int
    {
        return (int) DB::table('accounting_sale_return_baselines')->sole()->last_legacy_id;
    }

    public static function hasPending(int $year): bool
    {
        $period = DB::table('accounting_years')->where('book_id', 1)->find($year);
        if (! $period || ! Schema::hasTable('sale_returns')) {
            return false;
        }

        // A book-wide closing guard, independent of seller visibility and module switches.
        return DB::table('sale_returns as r')->join('sale_items as i', 'i.id', '=', 'r.sale_item_id')
            ->join('accounting_journals as j', 'j.sale_id', '=', 'i.sale_id')
            ->where('j.status', 'posted')->where('j.treasury_kind', 'sale')
            ->leftJoin('accounting_sale_returns as f', 'f.return_id', '=', 'r.id')
            ->whereNull('f.id')->where('r.id', '>', self::baseline())
            ->where('r.created_at', '>=', CarbonImmutable::parse($period->starts_on, 'Asia/Tehran')->utc())
            ->where('r.created_at', '<', CarbonImmutable::parse($period->ends_on, 'Asia/Tehran')->addDay()->utc())->exists();
    }

    public static function reductions(array $ids): Collection
    {
        return DB::table('accounting_sale_returns as f')->join('accounting_journals as j', 'j.id', '=', 'f.journal_id')
            ->where('j.status', 'posted')->where('j.treasury_kind', 'sale_return')->whereIntegerInRaw('f.sale_id', $ids)
            ->select('f.sale_id')->selectRaw('SUM(f.amount) as total')->groupBy('f.sale_id')->pluck('total', 'f.sale_id');
    }

    private static function banks(): array
    {
        return ChartRules::dimensions()->where('type', 'detail')->filter(fn ($row) => in_array('bank', $row['groups'], true))->pluck('name', 'id')->all();
    }

    private function journals()
    {
        return DB::table('accounting_journals as j')->join('accounting_years as y', 'y.id', '=', 'j.year_id')
            ->where('y.book_id', 1)->where('j.status', 'posted')->where('j.treasury_kind', 'sale')->whereNotNull('j.sale_id')
            ->select(['j.sale_id', 'j.id', 'j.document_date', 'j.year_id']);
    }

    public function directory(?int $year = null): array
    {
        ReturnAccess::check('sale');
        $period = $this->calendar->period($year);
        $year = $period?->id;
        $years = $this->calendar->years()->pluck('name', 'id')->all();
        $now = now('Asia/Tehran')->toDateString();
        $today = Ledger::jalali($now);
        $canRefund = ReturnAccess::canWrite('sale') && auth()->user()->can(['accounting-treasury.view', 'accounting-treasury.manage']);
        $canDebt = ReturnAccess::canWrite('sale') && auth()->user()->can('sales.manage');
        $banks = $canRefund && $year ? self::banks() : [];
        $rows = [];
        $header = compact('year', 'years', 'today', 'canRefund', 'canDebt', 'banks');
        if (! $year) {
            return $header + compact('rows');
        }
        $baseline = self::baseline();
        $journals = $this->journals()->where('j.document_date', '<=', $period->ends_on)->orderByDesc('j.id')->get()->keyBy('sale_id');
        $sales = $this->source->invoices($journals->keys()->all(), $baseline, $now >= $period->starts_on && $now <= $period->ends_on);
        $settlements = $this->collections->summaries($sales->where('payment_method', 'terms')->keys()->all());
        $links = DB::table('accounting_sale_returns as f')->join('accounting_journals as j', 'j.id', '=', 'f.journal_id')
            ->whereIntegerInRaw('f.sale_id', $sales->keys()->all())->get(['f.return_id', 'f.journal_id', 'j.number', 'j.year_id', 'f.document_date'])->keyBy('return_id');
        foreach ($sales as $sale) {
            $journal = $journals[$sale->id];
            $open = $settlements[$sale->id]['open'] ?? 0;
            foreach ($sale->items as $item) {
                $base = ['item' => $item->id, 'sale' => $sale->id, 'invoice' => $sale->invoice_number, 'saleJournal' => $journal->id,
                    'customer' => $sale->customer_name ?: 'مشتری گذری', 'product' => $item->name, 'sku' => $item->sku, 'price' => $item->unit_price_toman, 'open' => $open];
                foreach ($item->returns as $event) {
                    $link = $links->get($event->id);
                    $date = $link?->document_date ?? $event->created_at->copy()->timezone('Asia/Tehran')->toDateString();
                    if ($event->id <= $baseline || $date < $period->starts_on || $date > $period->ends_on) {
                        continue;
                    }
                    $rows[] = $base + ['id' => $event->id, 'quantity' => $event->quantity, 'amount' => $event->refund_toman, 'method' => $event->refund_method,
                        'date' => Ledger::jalali($date), 'reason' => $event->reason, 'status' => $link ? 'posted' : 'pending', 'journal' => $link?->journal_id, 'number' => $link?->number];
                }
                if ($open > 0 && $item->unit_price_toman > 0 && SaleReturnSource::shipped($sale) && $now >= $period->starts_on && $now <= $period->ends_on) {
                    $quantity = min($item->quantity - $item->returned_quantity, intdiv($open, $item->unit_price_toman));
                    if ($quantity > 0) {
                        $rows[] = $base + ['id' => null, 'quantity' => $quantity, 'amount' => $quantity * $item->unit_price_toman, 'method' => 'debt',
                            'date' => $today, 'reason' => '', 'status' => 'debt', 'journal' => null, 'number' => null];
                    }
                }
            }
        }

        return $header + ['rows' => collect($rows)->sortByDesc('date')->values()->all()];
    }

    private function input(array $input): array
    {
        ReturnAccess::check('sale', true);
        foreach (['item_id', 'return_id', 'bank', 'quantity', 'reference'] as $key) {
            if (is_string($input[$key] ?? null)) {
                $input[$key] = WorkspaceAccess::digits(trim($input[$key]));
            }
        }
        $debt = filled($input['item_id'] ?? null);
        $data = Validator::make($input, [
            'date' => 'required|string', 'item_id' => $debt ? 'required|integer|min:1' : 'nullable',
            'return_id' => $debt ? 'prohibited' : 'required|integer|min:1',
            'quantity' => $debt ? 'required|integer|between:1,1000000' : 'prohibited',
            'reason' => $debt ? 'required|string|max:255' : 'prohibited',
            'bank' => $debt ? 'prohibited' : 'nullable|integer|min:1', 'reference' => $debt ? 'prohibited' : 'nullable|string|max:100',
        ], [], ['item_id' => 'ردیف فاکتور', 'return_id' => 'مرجوعی', 'quantity' => 'تعداد', 'reason' => 'علت برگشت', 'bank' => 'حساب بانکی', 'date' => 'تاریخ سند', 'reference' => 'کد پیگیری'])->validate();
        if ($debt) {
            WorkspaceAccess::check('Sales', 'sales.manage');
        } else {
            Treasury::access(true);
        }

        return ['date' => Ledger::parseDate($data['date'], 'date'), 'item' => $debt ? (int) $data['item_id'] : null, 'event' => $debt ? null : (int) $data['return_id'],
            'quantity' => $debt ? (int) $data['quantity'] : null, 'reason' => $debt ? trim($data['reason']) : null,
            'bank' => filled($data['bank'] ?? null) ? (int) $data['bank'] : null, 'reference' => $debt ? '' : mb_strtolower($data['reference'] ?? '')];
    }

    private function plan(array $input, bool $lock): array
    {
        [$sale,$item,$event] = $this->source->resolve($input['event'], $input['item'], $lock);
        $journal = $this->journals()->where('j.sale_id', $sale->id)->first();
        self::ensure((bool) $journal, 'ابتدا سند فروش فاکتور را در دفتر قطعی کنید.');
        $today = now('Asia/Tehran')->toDateString();
        $date = $input['date'];
        $bank = $input['bank'];
        $reference = $input['reference'];
        $gross = $sale->total_toman;
        $method = $event?->refund_method ?? 'debt';
        $quantity = $event?->quantity ?? $input['quantity'];
        $amount = $quantity * $item->unit_price_toman;
        self::ensure(is_int($amount) && $amount > 0 && $amount <= $gross && $gross <= Ledger::MAX_AMOUNT, 'مبلغ ردیف مرجوعی با مبلغ فروش سازگار نیست.');
        self::ensure($journal->document_date <= $date && $date <= $today, 'تاریخ سند باید بین تاریخ فروش و امروز باشد.');
        $open = null;
        if ($event) {
            self::ensure(in_array($method, ['cash', 'card'], true) && $sale->payment_method !== 'terms' && $sale->received_toman === $gross
                && $event->id > self::baseline() && $amount === $event->refund_toman && $quantity <= $item->returned_quantity
                && $item->returned_quantity <= $item->quantity, 'مرجوعی با فاکتور پرداخت‌شده مطابقت ندارد یا پیش از راه‌اندازی ثبت شده است.');
            self::ensure(! DB::table('accounting_sale_returns')->where('return_id', $event->id)->exists(), 'برای این مرجوعی قبلاً سند صادر شده است.');
            self::ensure($event->created_at->copy()->timezone('Asia/Tehran')->toDateString() <= $date, 'تاریخ سند نمی‌تواند قبل از تحویل مرجوعی باشد.');
            if ($method === 'card') {
                self::ensure($bank && isset(self::banks()[$bank]) && $reference !== '', 'حساب بانکی و کد پیگیری بازپرداخت را وارد کنید.');
                ExpenseBook::checkBank($date, $bank, $reference);
            } else {
                self::ensure(! $bank && $reference === '', 'برای بازپرداخت نقدی حساب بانکی یا کد پیگیری وارد نکنید.');
            }
        } else {
            self::ensure($sale->payment_method === 'terms' && SaleReturnSource::shipped($sale), 'کاهش بدهی تنها برای فاکتور شرایطی ارسال‌شده مجاز است.');
            self::ensure($date === $today, 'تاریخ دریافت کالای مرجوعی و کاهش بدهی باید امروز باشد.');
            $eligible = $this->collections->eligible([$sale->id], $lock)[$sale->id] ?? null;
            $open = $eligible['open'] ?? 0;
            self::ensure($quantity <= ($item->quantity - $item->returned_quantity) && $amount <= $open,
                'تعداد از باقی‌ماندهٔ ردیف یا مبلغ از ماندهٔ آزاد فاکتور بیشتر است.');
        }
        // Reverse the original income and customer accounts, not today's sales rule.
        $origin = DB::table('accounting_lines')->where('journal_id', $journal->id)->get();
        $income = $origin->whereNull('party_id')->firstWhere('credit', $gross);
        $party = $origin->whereNotNull('party_id')->firstWhere('debit', $gross);
        self::ensure($income && (! $sale->customer_id || $party) && ($event || $party?->party_id === $eligible['party_id']), 'ردیف فروش یا تفصیلی مشتری در سند مبنا معتبر نیست.');
        $rows = [['account_id' => $income->account_id, 'debit' => $amount, 'note' => 'برگشت از فروش']];
        if ($party) {
            $customer = ['account_id' => $party->account_id, 'party_id' => $party->party_id];
            $rows[] = $customer + ['credit' => $amount, 'note' => 'کاهش بدهی مشتری'];
            if ($event) {
                $rows[] = $customer + ['debit' => $amount, 'note' => 'بازپرداخت وجه به مشتری'];
            }
        }
        if ($event) {
            $code = app(Treasury::class)->codes()[$bank ? 'bank' : 'cash'];
            $account = DB::table('accounting_accounts')->where(['book_id' => 1, 'level' => 3, 'active' => true, 'code' => $code])->value('id');
            self::ensure((bool) $account, 'حساب فعال بازپرداخت در تنظیمات خزانه تعریف نشده است.');
            $rows[] = ['account_id' => $account, 'detail_id' => $bank, 'credit' => $amount, 'note' => $bank ? 'بازپرداخت بانکی · '.$reference : 'بازپرداخت نقدی'];
        }
        $cost = app(ReturnValuation::class)->sale($item->id, $quantity, $event?->id, $date);
        $rows = array_merge($rows, $cost['rows']);
        $label = 'برگشت از فروش · فاکتور '.$sale->invoice_number.' · '.($event ? 'مرجوعی '.$event->id : 'کاهش بدهی').' · '.$item->sku;
        $jalali = Ledger::jalali($date);
        $lines = $this->ledger->review($jalali, $label, $rows, $reference !== '' ? $reference : null);
        $chart = DB::table('accounting_accounts')->whereIn('id', array_column($lines, 'account_id'))->get()->keyBy('id');
        $display = array_map(fn ($line) => ['code' => $chart[$line['account_id']]->code, 'name' => $chart[$line['account_id']]->name,
            'detail' => $line['party_name'] ?? $line['detail_name'] ?? null, 'debit' => $line['debit'], 'credit' => $line['credit'], 'note' => $line['note']], $lines);
        $digest = hash('sha256', json_encode([auth()->id(), $input, $journal, $amount, $method, $item->returned_quantity, $event?->request_hash, $open, $cost, $lines, $display], JSON_THROW_ON_ERROR));

        return compact('journal', 'item', 'amount', 'quantity', 'method', 'cost', 'rows', 'label', 'display', 'jalali', 'digest');
    }

    public function preview(array $input): array
    {
        $p = $this->plan($this->input($input), false);

        return ['digest' => $p['digest'], 'label' => $p['label'], 'lines' => $p['display'], 'date' => $p['jalali'], 'amount' => $p['amount'], 'cost' => $p['cost']['cost']];
    }

    public function post(array $input, string $token, string $digest): array
    {
        $data = $this->input($input);
        self::ensure(Str::isUuid($token) && preg_match('/^[0-9a-f]{64}$/D', $digest) === 1, 'شناسه یا پیش‌نمایش مرجوعی معتبر نیست.');
        $hash = hash('sha256', json_encode([$data, $digest], JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($data, $token, $digest, $hash) {
            DB::table('accounting_books')->where('id', 1)->lockForUpdate()->sole();
            if ($previous = DB::table('accounting_sale_returns')->where('request_token', $token)->first()) {
                abort_unless($previous->user_id === auth()->id(), 403);
                self::ensure(hash_equals($previous->request_hash, $hash), 'این درخواست با مشخصات دیگری ثبت شده است.');
                [$sale] = $this->source->resolve($previous->return_id, null, true);
                abort_unless($previous->sale_id === $sale->id, 403);

                return ['id' => $previous->id, 'journal' => $previous->journal_id, 'return_id' => $previous->return_id,
                    'year' => DB::table('accounting_journals')->where('id', $previous->journal_id)->value('year_id')];
            }
            $p = $this->plan($data, true);
            self::ensure(hash_equals($p['digest'], $digest), 'مانده، کالا یا اطلاعات سند تغییر کرده است. دوباره پیش‌نمایش بگیرید.');
            $tracking = $data['reference'] !== '' ? $data['reference'] : null;
            $draft = $this->ledger->save(null, (string) Str::uuid(), 0, $p['jalali'], $p['label'], $p['rows'], $tracking);
            DB::table('accounting_journals')->where('id', $draft->id)->update(['treasury_kind' => 'sale_return']);
            $this->ledger->post($draft->id, $draft->version);
            $return = $data['event'] ?? $this->source->recordDebt($data['item'], $data['quantity'], $data['reason'], $draft->id);
            $id = DB::table('accounting_sale_returns')->insertGetId([
                'request_token' => $token, 'request_hash' => $hash, 'user_id' => auth()->id(), 'sale_id' => $p['journal']->sale_id, 'return_id' => $return,
                'sale_journal_id' => $p['journal']->id, 'journal_id' => $draft->id, 'document_date' => $data['date'], 'method' => $p['method'],
                'amount' => $p['amount'], 'quantity' => $p['quantity'], 'bank_id' => $data['bank'], 'tracking' => $tracking,
                'cost' => $p['cost']['cost'], 'issue_id' => $p['cost']['issue_id'], 'created_at' => now(),
            ]);

            return ['id' => $id, 'journal' => $draft->id, 'return_id' => $return, 'year' => $draft->year_id];
        }, 5);
    }
}
