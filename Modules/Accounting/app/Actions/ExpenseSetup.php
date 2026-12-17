<?php

namespace Modules\Accounting\Actions;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Modules\Accounting\Support\AccountingAccess;
use Modules\Accounting\Support\ChartRules;
use Modules\Core\Models\Party;
use Modules\Core\Support\WorkspaceAccess;

final class ExpenseSetup
{
    public static function access(bool $write = false, bool $post = false): void
    {
        AccountingAccess::check('accounting-expenses.view');
        if ($write || $post) {
            AccountingAccess::check('accounting-expenses.manage');
            AccountingAccess::check('accounting.manage');
        }
        if ($post) {
            AccountingAccess::check('accounting-posting.manage');
        }
    }

    private function configure(): void
    {
        self::access(true);
        AccountingAccess::check('accounting-settings.manage');
    }

    public static function check(bool $valid, string $message, string $key = 'expense'): void
    {
        if (! $valid) {
            throw ValidationException::withMessages([$key => $message]);
        }
    }

    public static function initialCategories(): void
    {
        AccountingAccess::check('accounting-settings.manage');
        foreach (DB::table('accounting_accounts')->where('book_id', 1)->where('kind', 'expense')->where('level', 3)->get() as $a) {
            DB::table('accounting_expense_categories')->insertOrIgnore(['account_id' => $a->id, 'name' => $a->name]);
        }
    }

    public function people(string $search = '', ?int $id = null): Collection
    {
        self::access(true);
        $term = mb_substr(trim(str_replace(['%', '_'], '', $search)), 0, 80);
        $digits = preg_replace('/^P-/i', '', WorkspaceAccess::digits($term));

        return Party::query()->leftJoin('party_profiles as pp', 'pp.party_id', '=', 'parties.id')
            ->whereNull('pp.archived_at')->select('parties.id', 'parties.name')
            ->when($id !== null, fn ($q) => $q->where('parties.id', $id))
            ->when($term !== '', fn ($q) => $q->where(fn ($q) => $q->where('parties.name', 'like', "%$term%")->when(ctype_digit($digits) && strlen($digits) <= 16, fn ($q) => $q->orWhere('parties.id', (int) $digits))))
            ->orderBy('parties.name')->limit(15)->get();
    }

    public function categories(): Collection
    {
        self::access();

        return DB::table('accounting_expense_categories as c')->join('accounting_accounts as a', 'a.id', '=', 'c.account_id')
            ->leftJoin('accounting_expense_categories as p', 'p.id', '=', 'c.parent_id')
            ->where('a.book_id', 1)->where('a.kind', 'expense')->where('a.level', 3)
            ->orderByRaw('COALESCE(c.parent_id, c.id), c.id')->get(['c.*', 'a.code', 'a.name as account', 'a.active as enabled', 'p.name as parent', 'p.active as parent_active'])
            ->each(function ($c) {
                $c->label = ($c->parent ? $c->parent.' / ' : '').$c->name;
                $c->usable = $c->enabled && $c->active && (! $c->parent_id || $c->parent_active);
            })->keyBy('id');
    }

    public function category(array $input): int
    {
        $this->configure();
        $data = Validator::make($input, ['name' => 'required|string|max:100', 'account_id' => 'required|integer|min:1', 'parent_id' => 'nullable|integer|min:1'], [], ['name' => 'عنوان دسته', 'account_id' => 'معین هزینه', 'parent_id' => 'دستهٔ اصلی'])->validate();

        return DB::transaction(function () use ($data) {
            DB::table('accounting_books')->where('id', 1)->lockForUpdate()->sole();
            $name = trim($data['name']);
            $parent = ($data['parent_id'] ?? null) ?: null;
            $cats = $this->categories();
            self::check(! $parent || ($cats->get($parent)?->usable && ! $cats[$parent]->parent_id), 'دستهٔ اصلی فعال انتخاب کنید.');
            self::check(! $cats->contains(fn ($c) => $c->name === $name && (int) $c->parent_id === (int) $parent), 'این دسته قبلاً تعریف شده است.');
            self::check(DB::table('accounting_accounts')->where(['book_id' => 1, 'kind' => 'expense', 'level' => 3, 'active' => true, 'id' => $data['account_id']])->exists(), 'معین هزینهٔ فعال انتخاب کنید.');

            return DB::table('accounting_expense_categories')->insertGetId(['name' => $name, 'account_id' => $data['account_id'], 'parent_id' => $parent]);
        }, 5);
    }

    public function toggle(int $id): void
    {
        $this->configure();
        DB::transaction(function () use ($id) {
            DB::table('accounting_books')->where('id', 1)->lockForUpdate()->sole();
            $cat = $this->categories()->get($id);
            abort_unless($cat, 404);
            DB::table('accounting_expense_categories')->where('id', $id)->update(['active' => ! $cat->active]);
        }, 5);
    }

    public static function money(mixed $value, string $key): int
    {
        $amount = app(Ledger::class)->amount($value, $key);
        self::check($amount > 0 && preg_match('/^(?:[0-9]+|[0-9]{1,3}(?:[,٬][0-9]{3})+)$/uD', WorkspaceAccess::digits((string) $value)) === 1, 'مبلغ را به تومان و به صورت عدد صحیح مثبت وارد کنید.', $key);

        return $amount;
    }

    public function fund(array $input): int
    {
        $this->configure();
        $data = Validator::make($input, ['name' => 'required|string|max:90', 'code' => 'required|string|max:16', 'person' => 'required|integer|min:1', 'limit' => 'required'], [], ['name' => 'نام تنخواه', 'code' => 'کد تفصیلی', 'person' => 'مسئول تنخواه', 'limit' => 'سقف تنخواه'])->validate();
        $limit = self::money($data['limit'], 'limit');

        return DB::transaction(function () use ($data, $limit) {
            $rev = DB::table('accounting_books')->where('id', 1)->lockForUpdate()->sole()->chart_version;
            $person = $this->people('', (int) $data['person'])->first();
            self::check((bool) $person, 'مسئول تنخواه را از بین اشخاص فعال انتخاب کنید.');
            $chart = app(ChartWorkspace::class);
            $account = DB::table('accounting_accounts')->where('book_id', 1)->where('code', '1104')->first();
            if (! $account) {
                $chart->change('leaf', $rev++, ['parent' => '11', 'name' => 'تنخواه‌گردان', 'code' => '1104', 'nature' => 'debit', 'groups' => ['petty'], 'detail' => 'required']);
            } else {
                $spec = ChartRules::account($account);
                self::check($account->active && $account->level === 3 && $account->kind === 'asset' && $spec['groups'] === ['petty'] && $spec['detail'] === 'required', 'معین ۱۱۰۴ با تنخواه سازگار نیست. کدینگ را بررسی کنید.');
            }
            $code = WorkspaceAccess::digits(trim($data['code']));
            $chart->change('detail', $rev, ['code' => $code, 'name' => trim($data['name']), 'groups' => ['petty']]);
            $detail = DB::table('accounting_dimensions')->where(['book_id' => 1, 'type' => 'detail', 'code' => $code])->sole();

            return DB::table('accounting_funds')->insertGetId(['detail_id' => $detail->id, 'party_id' => $person->id, 'party_name' => $person->name, 'ceiling' => $limit, 'author_id' => auth()->id(), 'created_at' => now()]);
        }, 5);
    }

    // Operational movements span years. Fiscal opening and closing entries must not double the float.
    public function funds(?int $ignorePending = null): Collection
    {
        self::access();
        $sums = DB::table('accounting_expenses')->whereNotNull('fund_id')->whereIn('status', ['posted', 'pending'])
            ->when($ignorePending, fn ($q) => $q->where(fn ($q) => $q->where('id', '!=', $ignorePending)->orWhere('status', 'posted')))
            ->groupBy('fund_id')->selectRaw("fund_id,SUM(CASE WHEN status='pending' THEN amount ELSE 0 END) AS reserved,
                SUM(CASE WHEN status='posted' AND kind='load' THEN amount WHEN status='posted' THEN -CAST(amount AS SIGNED) ELSE 0 END) AS balance")
            ->get()->keyBy('fund_id');

        return DB::table('accounting_funds as f')->join('accounting_dimensions as d', 'd.id', '=', 'f.detail_id')->where('d.book_id', 1)
            ->orderBy('f.closed_at')->orderBy('d.name')->get(['f.*', 'd.code', 'd.name'])->each(function ($f) use ($sums) {
                $f->balance = (int) ($sums[$f->id]->balance ?? 0);
                $f->pending = (int) ($sums[$f->id]->reserved ?? 0);
                $f->available = $f->balance - $f->pending;
            })->keyBy('id');
    }

    public function close(int $id): void
    {
        $this->configure();
        DB::transaction(function () use ($id) {
            DB::table('accounting_books')->where('id', 1)->lockForUpdate()->sole();
            $fund = $this->funds()->get($id);
            self::check($fund && ! $fund->closed_at && ! $fund->balance && ! DB::table('accounting_expenses')->where('fund_id', $id)->whereIn('status', ['draft', 'pending', 'returned'])->exists(), 'برای بستن تنخواه، مانده را تسویه و برگه‌های باز را تعیین تکلیف کنید.');
            DB::table('accounting_funds')->where('id', $id)->update(['closed_by' => auth()->id(), 'closed_at' => now()]);
        }, 5);
    }
}
