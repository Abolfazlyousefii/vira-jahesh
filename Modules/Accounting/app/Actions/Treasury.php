<?php

namespace Modules\Accounting\Actions;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Accounting\Support\AccountingAccess;
use Modules\Accounting\Support\ChartRules;
use Modules\Core\Models\Party;
use Modules\Core\Support\WorkspaceAccess;
use stdClass;

final class Treasury
{
    public const KINDS = ['receipt' => 'رسید دریافت', 'payment' => 'اعلامیه پرداخت'];

    public const METHODS = ['cash' => 'نقدی', 'bank' => 'حواله بانکی', 'terminal' => 'کارت‌خوان'];

    public const STATES = ['draft' => 'پیش‌نویس', 'posted' => 'قطعی', 'reversed' => 'معکوس‌شده', 'cancelled' => 'لغوشده'];

    public const FUNDS = ['cash' => 'صندوق', 'bank' => 'حساب بانکی', 'terminal' => 'کارت‌خوان'];

    public function __construct(private Ledger $ledger, private PartyLedgerReport $report) {}

    public static function access(bool $write = false): void
    {
        AccountingAccess::check('accounting-treasury.view');
        if ($write) {
            AccountingAccess::check('accounting-treasury.manage');
            AccountingAccess::check('accounting.manage');
        }
    }

    public static function number(object $v): string
    {
        return ($v->kind === 'receipt' ? 'RC-' : 'PY-').str_pad((string) $v->id, 5, '0', STR_PAD_LEFT);
    }

    public function people(string $search = '', ?int $id = null): Collection
    {
        self::access(true);
        $term = mb_substr(trim(str_replace(['%', '_'], '', $search)), 0, 80);
        $code = preg_replace('/^P-/i', '', WorkspaceAccess::digits($term));

        return Party::query()->leftJoin('party_profiles as pp', 'pp.party_id', '=', 'parties.id')
            ->whereNull('pp.archived_at')->select('parties.id', 'parties.name')
            ->when($id !== null, fn ($q) => $q->where('parties.id', $id))
            ->when($term !== '', fn ($q) => $q->where(fn ($q) => $q->where('parties.name', 'like', '%'.$term.'%')
                ->when(ctype_digit($code) && strlen($code) <= 16, fn ($q) => $q->orWhere('parties.id', (int) $code))))
            ->orderBy('parties.name')->limit(15)->get();
    }

    public function codes(): array
    {
        self::access();
        $defaults = json_decode(DB::table('accounting_books')->where('id', 1)->value('account_defaults') ?? '{}', true, flags: JSON_THROW_ON_ERROR);

        return ['cash' => $defaults['cash'] ?? '1101', 'bank' => $defaults['bank'] ?? '1102', 'terminal' => '1103'];
    }

    /** Map the book's treasury accounts to their roles, retaining historical balances. */
    public function fundCodes(): array
    {
        $codes = $this->codes();
        $methods = array_flip($codes) + ['1101' => 'cash', '1102' => 'bank', '1103' => 'terminal'];
        $changes = DB::table('accounting_chart_changes')->where('book_id', 1)->where('operation', 'defaults')->orderByDesc('revision')->pluck('changes');
        foreach ($changes as $change) {
            $previous = json_decode($change, true, flags: JSON_THROW_ON_ERROR)['before'];
            $methods += array_flip(array_intersect_key($previous, $codes));
        }

        // A former override still contributes to the balance after reverting to book defaults.
        $used = DB::table('accounting_rule_versions as v')
            ->join('accounting_journals as j', fn ($join) => $join->on('j.rule_version_id', '=', 'v.id')->orOn('j.sale_receipt_rule_id', '=', 'v.id'))
            ->join('accounting_lines as l', 'l.journal_id', '=', 'j.id')
            ->join('accounting_accounts as a', 'a.id', '=', 'l.account_id')
            ->where('v.book_id', 1)->where('j.status', 'posted')
            ->select('v.id', 'a.code')->distinct();
        $bindings = DB::query()->fromSub($used, 'used')->join('accounting_rule_versions as v', 'v.id', '=', 'used.id')->get(['used.code', 'v.accounts']);
        foreach ($bindings as $binding) {
            $mapping = array_intersect_key(json_decode($binding->accounts, true, flags: JSON_THROW_ON_ERROR), $codes);
            $method = array_search($binding->code, $mapping, true);
            if ($method !== false) {
                $methods[$binding->code] = $method;
            }
        }

        return $methods;
    }

    public function balances(int $year, ?string $asOf = null): Collection
    {
        $methods = $this->fundCodes();
        $period = $this->report->period($year, to: $asOf ?? '');

        return LedgerMovements::posted($period)->whereIn('a.code', array_keys($methods))
            ->select('a.id', 'a.code', 'a.name', 'l.detail_id')
            ->selectRaw('MAX(l.detail_name) as detail_name, SUM(CAST(l.debit AS SIGNED)-CAST(l.credit AS SIGNED)) as balance')
            ->groupBy('a.id', 'a.code', 'a.name', 'l.detail_id')->orderBy('a.code')->get()->each(function ($row) use ($methods) {
                $row->method = $methods[$row->code];
            });
    }

    public function plan(int $year, array $input): stdClass
    {
        self::access(true);
        $data = Validator::make(['form' => $input], [
            'form' => 'required|array:kind,date,party,description,reference,lines',
            'form.kind' => 'required|in:receipt,payment', 'form.date' => 'required|string|max:10',
            'form.party' => 'required|integer|min:1', 'form.description' => 'required|string|max:250',
            'form.reference' => 'nullable|string|max:80', 'form.lines' => 'required|array|list|min:1|max:20',
            'form.lines.*' => 'array:method,detail,amount,tracking', 'form.lines.*.method' => 'required|in:cash,bank,terminal',
            'form.lines.*.detail' => 'nullable|integer|min:1', 'form.lines.*.tracking' => 'nullable|string|max:64',
            'form.lines.*.amount' => 'required',
        ], [], ['form' => 'برگه', 'form.kind' => 'نوع عملیات', 'form.date' => 'تاریخ', 'form.party' => 'طرف‌حساب', 'form.description' => 'شرح',
            'form.reference' => 'مرجع', 'form.lines' => 'روش‌های تسویه', 'form.lines.*' => 'ردیف', 'form.lines.*.method' => 'روش', 'form.lines.*.detail' => 'حساب',
            'form.lines.*.amount' => 'مبلغ', 'form.lines.*.tracking' => 'کد پیگیری'])->validate()['form'];
        $date = Ledger::parseDate($data['date'], 'form.date');
        $period = $this->report->period($year);
        $this->ensure($period && $period->id === $year && ! $period->closed_at && $date >= $period->starts_on && $date <= $period->ends_on, 'form.date', 'تاریخ برگه باید در سال مالی انتخاب‌شده و باز باشد.');
        $party = $this->people('', (int) $data['party'])->first();
        $this->ensure((bool) $party, 'form.party', 'یک طرف‌حساب فعال انتخاب کنید.');
        $kind = $data['kind'];
        $receipt = $kind === 'receipt';
        $description = trim($data['description']);
        $reference = filled($data['reference'] ?? null) ? WorkspaceAccess::digits($data['reference']) : null;
        $role = $receipt ? 'customer' : 'supplier';
        $trade = PartyLedgerReport::ROLES[$role][0];
        $rule = app(PostingRules::class)->resolve($kind);
        $defaults = $rule->codes;
        $this->ensure(($defaults[$role] ?? $trade) === $trade, 'voucher', 'حساب پیش‌فرض طرف‌حساب با معین گردش اشخاص سازگار نیست. تنظیمات کدینگ را بررسی کنید.');
        $codes = array_intersect_key($defaults, self::METHODS);
        $accounts = DB::table('accounting_accounts')->where('book_id', 1)->where('level', 3)->where('active', true)
            ->whereIn('code', [...array_values($codes), $trade])->get()->keyBy('code');
        $this->ensure($accounts->has($trade), 'voucher', 'معین گردش طرف‌حساب فعال نیست.');
        $details = ChartRules::dimensions()->where('type', 'detail')->keyBy('id');
        $items = $rows = $seen = [];
        $total = 0;
        foreach ($data['lines'] as $i => $line) {
            $field = "form.lines.$i.";
            $method = $line['method'];
            $this->ensure($receipt || $method !== 'terminal', $field.'method', 'کارت‌خوان فقط برای دریافت فعال است.');
            $amount = $this->ledger->amount($line['amount'], $field.'amount');
            $digits = WorkspaceAccess::digits((string) $line['amount']);
            $this->ensure($amount > 0 && preg_match('/^(?:[0-9]+|[0-9]{1,3}(?:[,٬][0-9]{3})+)$/uD', $digits), $field.'amount', 'مبلغ صحیح و بیشتر از صفر به تومان وارد کنید.');
            $total += $amount;
            $this->ensure($total <= Ledger::MAX_AMOUNT, $field.'amount', 'جمع برگه از سقف یک تریلیون تومان بیشتر است.');
            $account = $accounts->get($codes[$method]);
            $this->ensure($account && $account->kind === 'asset' && in_array($method, ChartRules::account($account)['groups'], true), $field.'method', 'معین فعال و سازگار برای این روش در کدینگ تعیین کنید.');
            $detail = empty($line['detail']) ? null : $details->get((int) $line['detail']);
            $this->ensure(($method === 'cash' && empty($line['detail'])) || ($detail && in_array($method, $detail['groups'], true)), $field.'detail', 'حساب مرتبط با این روش را انتخاب کنید.');
            $tracking = WorkspaceAccess::digits(trim($line['tracking'] ?? ''));
            $this->ensure($method === 'cash' || $tracking !== '', $field.'tracking', 'کد پیگیری را از روی رسید وارد کنید.');
            if ($method !== 'cash') {
                $key = $method.':'.$detail['id'].':'.mb_strtolower($tracking);
                $this->ensure(! isset($seen[$key]), $field.'tracking', 'این کد پیگیری برای همین حساب تکراری است.');
                $seen[$key] = true;
            }
            $title = $detail ? $detail['name'].' · '.$detail['code'] : $account->name;
            $items[] = ['method' => $method, 'amount' => $amount, 'detail_id' => $detail['id'] ?? null, 'account_id' => $account->id, 'title' => $title, 'tracking' => $tracking !== '' ? $tracking : null];
            $rows[] = ['account_id' => $account->id, 'detail_id' => $detail['id'] ?? null, $receipt ? 'debit' : 'credit' => $amount,
                'note' => self::METHODS[$method].($tracking !== '' ? ' · پیگیری '.$tracking : '')];
        }
        $rows[] = ['account_id' => $accounts[$trade]->id, 'party_id' => $party->id, $receipt ? 'credit' : 'debit' => $total];
        $jalali = Ledger::jalali($date);
        $caption = $rule->prefix.self::KINDS[$kind].' · '.$description;
        $validated = $this->ledger->review($jalali, $caption, $rows, $reference);
        $preview = array_map(fn ($line) => $line + ['code' => $accounts->firstWhere('id', $line['account_id'])->code, 'name' => $accounts->firstWhere('id', $line['account_id'])->name], $validated);
        $header = ['year_id' => $year, 'kind' => $kind, 'date' => $date, 'party_id' => $party->id, 'party_name' => $party->name, 'description' => $description, 'reference' => $reference, 'amount' => $total];
        $before = (int) LedgerMovements::totals(LedgerMovements::posted($period)->where('l.party_id', $party->id)
            ->where('l.account_id', $accounts[$trade]->id), $period)->closing;
        $after = $before + ($receipt ? -$total : $total);
        // A retry identifies the document, while a confirmation also depends on the balance the cashier saw.
        $fingerprint = hash('sha256', json_encode([$header, $items, $preview], JSON_THROW_ON_ERROR));
        $digest = hash('sha256', $fingerprint.'|'.$before.'|'.$rule->id);

        return (object) compact('rule', 'header', 'items', 'rows', 'preview', 'digest', 'fingerprint', 'before', 'after', 'jalali', 'caption', 'total');
    }

    public function save(int $year, array $input, string $token, int $version, ?string $digest = null): stdClass
    {
        self::access(true);
        $this->ensure(Str::isUuid($token), 'voucher', 'شناسهٔ برگه معتبر نیست.');
        if ($digest !== null) {
            AccountingAccess::check('accounting-posting.manage');
        }

        return DB::transaction(function () use ($year, $input, $token, $version, $digest) {
            DB::table('accounting_books')->where('id', 1)->lockForUpdate()->sole();
            $existing = DB::table('accounting_vouchers')->where('token', $token)->first();
            $plan = $this->plan($year, $input);
            $posting = $digest !== null;
            if ($existing) {
                $this->ensure($existing->year_id === $year && $existing->cancel_reason === null, 'voucher', 'برگه در دسترس نیست یا لغو شده است.');
                $same = $existing->payload_hash === $plan->fingerprint;
                if ($same && $existing->editor_id === auth()->id() && $posting === ($existing->journal_id !== null)) {
                    return $this->find($existing->id);
                }
                $this->ensure(! $existing->journal_id && $existing->version === $version && $existing->kind === $plan->header['kind'], 'voucher', 'برگه تغییر کرده یا قطعی شده است. آخرین نسخه را باز کنید.');
                abort_unless($existing->author_id === auth()->id() || auth()->user()->hasRole('owner') || ($posting && $same), 403);
            } else {
                $this->ensure($version === 0, 'voucher', 'برگه پیدا نشد.');
            }
            $this->ensure(! $posting || hash_equals($plan->digest, $digest), 'voucher', 'اطلاعات برگه یا ماندهٔ شخص تغییر کرده است. به فرم برگردید و دوباره بررسی کنید.');
            $data = $plan->header + ['payload_hash' => $plan->fingerprint, 'version' => $version + 1, 'editor_id' => auth()->id(), 'updated_at' => now()];
            if ($posting) {
                $this->checkTracking($plan);
            }
            if ($existing) {
                $id = $existing->id;
                DB::table('accounting_vouchers')->where('id', $id)->update($data);
                DB::table('accounting_voucher_lines')->where('voucher_id', $id)->delete();
            } else {
                $id = DB::table('accounting_vouchers')->insertGetId($data + ['author_id' => auth()->id(), 'token' => $token, 'created_at' => now()]);
            }
            DB::table('accounting_voucher_lines')->insert(array_map(fn ($item) => $item + ['voucher_id' => $id], $plan->items));
            if ($posting) {
                $number = self::number((object) ['id' => $id, 'kind' => $data['kind']]);
                $journal = $this->ledger->save(null, (string) Str::uuid(), 0, $plan->jalali, $plan->caption, $plan->rows, $number.($data['reference'] !== null ? ' · '.$data['reference'] : ''));
                DB::table('accounting_journals')->where('id', $journal->id)->update(['treasury_kind' => $data['kind'], 'rule_version_id' => $plan->rule->id]);
                $this->ledger->post($journal->id, $journal->version);
                DB::table('accounting_vouchers')->where('id', $id)->update(['journal_id' => $journal->id]);
            }

            return $this->find($id);
        }, 5);
    }

    public static function checkVoucherTrace(string $date, int $detail, string $method, string $tracking, string $errorKey): void
    {
        $duplicate = DB::table('accounting_voucher_lines as l')->join('accounting_vouchers as v', 'v.id', '=', 'l.voucher_id')
            ->leftJoin('accounting_journals as r', 'r.reverses_id', '=', 'v.journal_id')
            ->whereNotNull('v.journal_id')->whereNull('r.id')->where('v.date', $date)
            ->where('l.detail_id', $detail)->where('l.method', $method)
            ->whereRaw('LOWER(l.tracking) = ?', [mb_strtolower($tracking)])->exists();
        if ($duplicate) {
            throw ValidationException::withMessages([$errorKey => 'این کد پیگیری در همین تاریخ و حساب قبلاً قطعی شده است.']);
        }
    }

    public function checkTracking(stdClass $plan): void
    {
        foreach ($plan->items as $i => $item) {
            if ($item['method'] === 'cash') {
                continue;
            }
            self::checkVoucherTrace($plan->header['date'], $item['detail_id'], $item['method'], $item['tracking'], "form.lines.$i.tracking");
            if ($item['method'] === 'terminal') {
                SalePosting::checkTerminal($plan->header['date'], $item['detail_id'], $item['tracking'], "form.lines.$i.tracking");
            }
            if ($item['method'] === 'bank' && $item['detail_id']) {
                ExpenseBook::checkBank($plan->header['date'], $item['detail_id'], $item['tracking']);
            }
        }
    }

    public function cancel(int $id, int $version, string $reason): void
    {
        self::access(true);
        DB::transaction(function () use ($id, $version, $reason) {
            DB::table('accounting_books')->where('id', 1)->lockForUpdate()->sole();
            $v = $this->find($id);
            abort_unless($v->author_id === auth()->id() || auth()->user()->hasRole('owner'), 403);
            $this->ensure($v->state === 'draft' && $version === $v->version, 'voucher', 'فقط آخرین نسخهٔ پیش‌نویس قابل لغو است.');
            $this->ensure(trim($reason) !== '' && mb_strlen($reason) <= 250, 'reason', 'علت لغو را حداکثر در ۲۵۰ حرف وارد کنید.');
            DB::table('accounting_vouchers')->where('id', $id)->update(['cancel_reason' => trim($reason), 'editor_id' => auth()->id(), 'version' => $version + 1, 'updated_at' => now()]);
        }, 5);
    }

    private function base(): Builder
    {
        self::access();

        return DB::table('accounting_vouchers as v')->join('accounting_years as y', 'y.id', '=', 'v.year_id')->where('y.book_id', 1)
            ->leftJoin('accounting_journals as j', 'j.id', '=', 'v.journal_id')->leftJoin('accounting_journals as r', 'r.reverses_id', '=', 'j.id')
            ->select('v.*', 'j.number', 'j.posted_at', 'r.id as reversal_id', 'r.number as reversal_number')
            ->selectRaw("CASE WHEN v.cancel_reason IS NOT NULL THEN 'cancelled' WHEN r.id IS NOT NULL THEN 'reversed' WHEN v.journal_id IS NOT NULL THEN 'posted' ELSE 'draft' END AS state");
    }

    public function find(int $id): stdClass
    {
        $v = $this->base()->where('v.id', $id)->first();
        abort_unless($v, 404);
        $v->items = DB::table('accounting_voucher_lines')->where('voucher_id', $id)->orderBy('id')->get();

        return $v;
    }

    public function query(int $year, array $filters = []): Builder
    {
        $period = $this->report->period($year, $filters['from'] ?? '', $filters['to'] ?? '');
        abort_unless($period && $period->id === $year, 404);
        $q = DB::query()->fromSub($this->base()->where('v.year_id', $year)->whereBetween('v.date', [$period->from, $period->to]), 't');
        foreach (['state' => self::STATES, 'kind' => self::KINDS] as $field => $allowed) {
            if (isset($allowed[$filters[$field] ?? ''])) {
                $q->where($field, $filters[$field]);
            }
        }
        if (isset(self::METHODS[$filters['method'] ?? ''])) {
            $q->whereIn('id', DB::table('accounting_voucher_lines')->where('method', $filters['method'])->select('voucher_id'));
        }
        $term = mb_substr(WorkspaceAccess::digits(trim(str_replace(['%', '_'], '', $filters['q'] ?? ''))), 0, 100);
        if ($term !== '') {
            if (preg_match('/^(RC|PY)-([0-9]{1,16})$/iD', $term, $number)) {
                return $q->where('kind', strtoupper($number[1]) === 'RC' ? 'receipt' : 'payment')->where('id', (int) $number[2]);
            }
            $q->where(function ($q) use ($term) {
                foreach (['party_name', 'description', 'reference'] as $field) {
                    $q->orWhere($field, 'like', "%$term%");
                }
                if (ctype_digit($term) && strlen($term) <= 16) {
                    $q->orWhere('id', (int) $term)->orWhere('number', (int) $term);
                }
                $q->orWhereIn('id', DB::table('accounting_voucher_lines')->where('tracking', 'like', "%$term%")->orWhere('title', 'like', "%$term%")->select('voucher_id'));
            });
        }

        return $q->orderByDesc('date')->orderByDesc('id');
    }

    private function ensure(bool $condition, string $key, string $message): void
    {
        if (! $condition) {
            throw ValidationException::withMessages([$key => $message]);
        }
    }
}
