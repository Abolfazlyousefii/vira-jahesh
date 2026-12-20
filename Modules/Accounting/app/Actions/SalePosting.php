<?php

namespace Modules\Accounting\Actions;

use App\Support\ModuleAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Accounting\Support\AccountingAccess;
use Modules\Accounting\Support\ChartRules;
use Modules\Core\Support\WorkspaceAccess;

final class SalePosting
{
    public function __construct(private Ledger $ledger, private PostingRules $rules) {}

    public static function enabled(): bool
    {
        return app(ModuleAccess::class)->available('Accounting') && DB::table('accounting_years')->where('book_id', 1)->exists();
    }

    public static function canPost(bool $paid): bool
    {
        return auth()->user()?->can('accounting.view') && auth()->user()->can('accounting.manage')
            && auth()->user()->can('accounting-posting.manage') && (! $paid || (auth()->user()->can('accounting-treasury.view') && auth()->user()->can('accounting-treasury.manage')));
    }

    public static function terminals(): array
    {
        Treasury::access(true);

        return ChartRules::dimensions()->filter(fn ($d) => $d['type'] === 'detail' && in_array('terminal', $d['groups'], true))
            ->map(fn ($d) => ['code' => $d['code'], 'id' => $d['id'], 'name' => $d['name']])->values()->all();
    }

    public static function linked(int $sale): ?object
    {
        if (! app(ModuleAccess::class)->available('Accounting') || ! auth()->user()?->can('accounting.view')) {
            return null;
        }
        AccountingAccess::check();

        return DB::table('accounting_journals as j')->join('accounting_years as y', 'y.id', '=', 'j.year_id')
            ->where('y.book_id', 1)->where('j.status', 'posted')->where('j.sale_id', $sale)->first(['j.id', 'j.number', 'j.document_date', 'j.year_id']);
    }

    private static function ensure(bool $condition, string $message): void
    {
        if (! $condition) {
            throw ValidationException::withMessages(['posting' => $message]);
        }
    }

    public static function checkTerminal(string $date, int $terminal, string $tracking, string $errorKey): void
    {
        if (DB::table('accounting_journals')->where('document_date', $date)->where('sale_terminal_id', $terminal)
            ->where('sale_tracking', mb_strtolower($tracking))->exists()) {
            throw ValidationException::withMessages([$errorKey => 'این کد پیگیری برای همین پایانه و تاریخ در سند فروش ثبت شده است.']);
        }
    }

    /** The source snapshot comes from the locked Sales document, never from form rows. */
    private function plan(array $source, ?string $reference, ?int $terminal): object
    {
        AccountingAccess::check('accounting.manage');
        AccountingAccess::check('accounting-posting.manage');
        $paid = $source['method'] !== 'terms';
        if ($paid) {
            Treasury::access(true);
        }
        $card = $source['method'] === 'card';
        $pos = $source['source'] === 'pos';
        $date = $pos ? $source['date'] : now('Asia/Tehran')->toDateString();
        $jalali = Ledger::jalali($date);
        $amount = $source['amount'];
        $party = $source['party'];
        self::ensure(in_array($source['method'], ['cash', 'card', 'terms'], true) && $amount > 0 && $amount <= Ledger::MAX_AMOUNT, 'روش پرداخت یا مبلغ فاکتور برای ثبت در دفتر معتبر نیست.');
        self::ensure($source['received'] === ($paid ? $amount : 0), 'مبلغ دریافتی با روش پرداخت این فاکتور سازگار نیست.');
        self::ensure((! $source['customer'] && $paid) || ($party && ! DB::table('party_profiles')->where('party_id', $party)->whereNotNull('archived_at')->exists()), 'برای این مشتری یک طرف‌حساب فعال و مرتبط در بخش اشخاص لازم است.');
        $tracking = WorkspaceAccess::digits(trim($reference ?? ''));
        self::ensure(mb_strlen($tracking) <= 100, 'مرجع مالی بیش از حد طولانی است.');
        if ($card) {
            self::ensure($terminal && in_array($terminal, array_column(self::terminals(), 'id'), true), 'پایانهٔ کارت‌خوان را از فهرست انتخاب کنید.');
            self::ensure($tracking !== '' && mb_strlen($tracking) <= 64, 'کد پیگیری کارت‌خوان را حداکثر در ۶۴ کاراکتر وارد کنید.');
            self::checkTerminal($date, $terminal, $tracking, 'posting');
            Treasury::checkVoucherTrace($date, $terminal, 'terminal', $tracking, 'posting');
        } else {
            self::ensure($terminal === null, 'انتخاب پایانه فقط برای کارت‌خوان مجاز است.');
        }
        $rule = $this->rules->resolve('sale');
        $receipt = $paid ? $this->rules->resolve('receipt') : null;
        $cashKey = $card ? 'terminal' : 'cash';
        $codes = ['sale' => $rule->codes['sale'], 'customer' => $rule->codes['customer']];
        if ($paid) {
            $codes[$cashKey] = $receipt->codes[$cashKey];
        }
        $accounts = DB::table('accounting_accounts')->where('book_id', 1)->where('active', true)->where('level', 3)->whereIn('code', $codes)->get()->keyBy('code');
        self::ensure($accounts->has($codes['sale']) && $this->rules->validSalesAccount('sale', $codes['sale']), 'معین درآمد فروش را در قواعد صدور سند بررسی کنید.');
        if ($party) {
            self::ensure($codes['customer'] === PartyLedgerReport::ROLES['customer'][0] && $accounts->has($codes['customer']), 'معین دریافتنی مشتریان با گردش اشخاص سازگار نیست.');
        }
        if ($paid) {
            self::ensure($accounts->has($codes[$cashKey]) && $this->rules->validSalesAccount($cashKey, $codes[$cashKey]), 'معین دریافت وجه با روش پرداخت سازگار نیست.');
        }
        $label = $rule->prefix.($pos ? 'فروش صندوق ' : 'فروش ').match ($source['method']) {
            'terms' => 'شرایطی','cash' => 'نقدی','card' => 'کارت‌خوان'
        };
        $rows = [];
        $add = function (string $role, string $side, string $note) use (&$rows, $codes, $accounts, $amount, $party, $terminal) {
            $rows[] = ['account_id' => $accounts[$codes[$role]]->id, $side => $amount, 'note' => $note, 'party_id' => $role === 'customer' ? $party : null, 'detail_id' => $role === 'terminal' ? $terminal : null];
        };
        $receiptLabel = $paid ? $receipt->prefix.($card ? 'دریافت کارت‌خوان' : 'دریافت نقدی').($tracking !== '' ? ' · پیگیری '.$tracking : '') : '';
        if ($party) {
            $add('customer', 'debit', 'فروش به مشتری');
        } else {
            $add($cashKey, 'debit', $receiptLabel);
        }
        $add('sale', 'credit', 'درآمد فروش');
        if ($paid && $party) {
            $add($cashKey, 'debit', $receiptLabel);
            $add('customer', 'credit', 'تسویه هم‌زمان فاکتور');
        }
        $lines = $this->ledger->review($jalali, $label, $rows, null);
        $byId = $accounts->keyBy('id');
        $display = array_map(fn ($line) => ['code' => $byId[$line['account_id']]->code, 'name' => $byId[$line['account_id']]->name,
            'detail' => $line['party_name'] ?? $line['detail_name'] ?? null, 'debit' => $line['debit'], 'credit' => $line['credit'], 'note' => $line['note']], $lines);
        $chart = DB::table('accounting_books')->where('id', 1)->value('chart_version');
        $digest = hash('sha256', json_encode([$source, $date, $chart, $rule->id, $receipt?->id, $tracking, $terminal, $lines, $display, auth()->id()], JSON_THROW_ON_ERROR));

        return (object) compact('rule', 'receipt', 'rows', 'label', 'display', 'jalali', 'tracking', 'terminal', 'digest', 'amount', 'paid');
    }

    public function preview(array $source, ?string $reference, ?int $terminal): array
    {
        $p = $this->plan($source, $reference, $terminal);

        return ['digest' => $p->digest, 'lines' => $p->display, 'date' => $p->jalali, 'label' => $p->label, 'amount' => $p->amount,
            'total' => array_sum(array_column($p->display, 'debit')), 'due' => $p->paid ? 0 : $p->amount];
    }

    public function post(int $saleId, string $number, array $source, ?string $reference, ?int $terminal, ?string $digest): void
    {
        abort_unless(DB::transactionLevel() > 0, 422);
        AccountingAccess::check('accounting-posting.manage');
        DB::table('accounting_books')->where('id', 1)->lockForUpdate()->sole();
        self::ensure(filled($digest), 'ابتدا پیش‌نمایش سند فروش را بررسی کنید.');
        $p = $this->plan($source, $reference, $terminal);
        self::ensure(hash_equals($p->digest, $digest), 'اطلاعات فاکتور یا تنظیمات دفتر تغییر کرده است. دوباره پیش‌نمایش بگیرید.');
        self::ensure(! DB::table('accounting_journals')->where('sale_id', $saleId)->exists(), 'برای این فاکتور قبلاً سند فروش صادر شده است.');
        $draft = $this->ledger->save(null, (string) Str::uuid(), 0, $p->jalali, $p->label.' · فاکتور '.$number, $p->rows, $number);
        DB::table('accounting_journals')->where('id', $draft->id)->update([
            'sale_id' => $saleId, 'treasury_kind' => 'sale', 'rule_version_id' => $p->rule->id, 'sale_receipt_rule_id' => $p->receipt?->id,
            'sale_terminal_id' => $terminal, 'sale_tracking' => $terminal ? mb_strtolower($p->tracking) : null,
        ]);
        $this->ledger->post($draft->id, $draft->version);
    }
}
