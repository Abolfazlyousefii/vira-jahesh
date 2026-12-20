<?php

namespace Modules\Accounting\Actions;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Accounting\Support\AccountingAccess;
use Modules\Accounting\Support\ChartRules;
use Modules\Core\Support\WorkspaceAccess;

final class PostingRules
{
    // Debit and credit roles are defined by the originating workflow, never by browser input.
    public const OPERATIONS = [
        'receipt' => ['دریافت از مشتری', 'خزانه‌داری', ['cash' => ['cash', 'customer'], 'bank' => ['bank', 'customer'], 'terminal' => ['terminal', 'customer']]],
        'payment' => ['پرداخت به تأمین‌کننده', 'خزانه‌داری', ['cash' => ['supplier', 'cash'], 'bank' => ['supplier', 'bank']]],
        'clear_in' => ['وصول چک دریافتی', 'چک‌ها', ['direct' => ['bank', 'receivable'], 'collection' => ['bank', 'collecting']]],
        'clear_out' => ['پاس شدن چک پرداختی', 'چک‌ها', ['issued' => ['payable', 'bank']]],
        'expense' => ['ثبت هزینه', 'هزینه و تنخواه', ['cash' => ['category', 'cash'], 'bank' => ['category', 'bank'], 'due' => ['category', 'supplier'], 'fund' => ['category', 'petty']]],
        'load' => ['شارژ تنخواه', 'هزینه و تنخواه', ['cash' => ['petty', 'cash'], 'bank' => ['petty', 'bank']]],
        'refund' => ['برگشت وجه تنخواه', 'هزینه و تنخواه', ['cash' => ['cash', 'petty'], 'bank' => ['bank', 'petty']]],
        'sale' => ['فاکتور فروش', 'بازرگانی', ['invoice' => ['customer', 'sale']]],
        'purchase' => ['خرید اعتباری کالا', 'بازرگانی', ['invoice' => ['stock', 'supplier']]],
        'cost' => ['بهای تمام‌شده فروش', 'انبار', ['cost' => ['cost', 'stock']]],
    ];

    public const METHODS = ['cash' => 'نقدی', 'bank' => 'حواله بانکی', 'terminal' => 'کارت‌خوان', 'direct' => 'وصول مستقیم', 'collection' => 'در جریان وصول', 'issued' => 'چک تحویلی', 'due' => 'پرداخت‌نشده', 'fund' => 'از تنخواه', 'invoice' => 'مبلغ فاکتور', 'cost' => 'بهای خروج'];

    public const PREPARED = [];

    public const TITLES = [
        'customer' => 'دریافتنی مشتری', 'supplier' => 'پرداختنی تأمین‌کننده', 'cash' => 'صندوق', 'bank' => 'بانک',
        'terminal' => 'وجوه در راه کارت‌خوان', 'stock' => 'موجودی کالا', 'sale' => 'درآمد فروش', 'cost' => 'بهای تمام‌شده',
        'receivable' => 'اسناد دریافتنی', 'payable' => 'اسناد پرداختنی', 'collecting' => 'اسناد در جریان وصول',
        'category' => 'از دستهٔ هزینه', 'petty' => 'تنخواه‌گردان',
    ];

    private const DEFAULTS = [
        'customer' => '1201', 'supplier' => '2101', 'cash' => '1101', 'bank' => '1102', 'terminal' => '1103',
        'stock' => '1301', 'sale' => '4001', 'cost' => '5001', 'receivable' => '1202', 'payable' => '2102', 'collecting' => '1204', 'petty' => '1104',
    ];

    private const EDITABLE = ['cash' => '11', 'bank' => '11', 'terminal' => '11', 'stock' => '13', 'sale' => '40', 'cost' => '50'];

    public static function check(): void
    {
        AccountingAccess::check('accounting-settings.manage');
    }

    private static function ensure(bool $valid, string $message, string $key = 'rule'): void
    {
        if (! $valid) {
            throw ValidationException::withMessages([$key => $message]);
        }
    }

    private function latest(?string $operation = null): Collection
    {
        return DB::table('accounting_rule_versions')->where('book_id', 1)
            ->whereIn('id', DB::table('accounting_rule_versions')->where('book_id', 1)
                ->when($operation, fn ($q) => $q->where('operation', $operation))->selectRaw('MAX(id)')->groupBy('operation'))
            ->get()->keyBy('operation');
    }

    private function defaults(object $book): array
    {
        return array_replace(self::DEFAULTS, array_intersect_key(json_decode($book->account_defaults ?? '{}', true, flags: JSON_THROW_ON_ERROR), array_flip(['cash', 'bank', 'stock', 'sale', 'cost', 'customer', 'supplier'])));
    }

    private function options(): Collection
    {
        $all = DB::table('accounting_accounts')->where('book_id', 1)->where('active', true)->orderBy('code')->get()->keyBy('id');

        return $all->where('level', 3)->map(fn ($a) => ChartRules::account($a) + ['parent' => $all->get($a->parent_id)?->code])->keyBy('code');
    }

    private function allowed(string $role, array $row): bool
    {
        if ($row['parent'] !== self::EDITABLE[$role] || $row['center'] === 'required' || ! in_array($row['nature'], [$role === 'sale' ? 'credit' : 'debit', 'both'], true)) {
            return false;
        }
        if (in_array($role, ['cash', 'bank', 'terminal'], true)) {
            return $row['groups'] === [$role] && $row['code'] !== '1104' && ($role !== 'cash' || $row['detail'] !== 'required');
        }

        return $row['detail'] !== 'required' && ! ($role === 'sale' && $row['code'] === '4002');
    }

    public function validSalesAccount(string $role, string $code): bool
    {
        AccountingAccess::check();
        $account = $this->options()->get($code);

        return $account && in_array($role, ['sale', 'cash', 'terminal'], true) && $this->allowed($role, $account);
    }

    public function workspace(string $operation): array
    {
        self::check();
        self::ensure(isset(self::OPERATIONS[$operation]), 'عملیات را انتخاب کنید.');
        $book = DB::table('accounting_books')->find(1);
        $ready = DB::table('accounting_years')->where('book_id', 1)->exists();
        $revision = $book->chart_version;
        $versions = $this->latest();
        $current = $versions->get($operation);
        $defaults = $this->defaults($book);
        $roles = array_values(array_unique(array_merge(...array_values(self::OPERATIONS[$operation][2]))));
        $accounts = $this->options();
        $choices = [];
        foreach ($roles as $role) {
            if (isset(self::EDITABLE[$role])) {
                $choices[$role] = $accounts->filter(fn ($a) => $this->allowed($role, $a))->values()->all();
            }
        }
        $history = DB::table('accounting_rule_versions as v')->join('users as u', 'u.id', '=', 'v.user_id')
            ->where('v.book_id', 1)->where('v.operation', $operation)->orderByDesc('v.revision')
            ->get(['v.*', 'u.name as author'])->each(function ($row) {
                $row->mapping = json_decode($row->accounts, true, flags: JSON_THROW_ON_ERROR);
            });

        return compact('ready', 'revision', 'versions', 'current', 'defaults', 'roles', 'accounts', 'choices', 'history');
    }

    public function preview(string $operation, int $version, int $chart, array $accounts, string $prefix, bool $restore, string $method, string $amount, string $category): array
    {
        $state = $this->workspace($operation);
        self::ensure($state['ready'], 'ابتدا سال مالی را در دفتر حسابداری تعریف کنید.');
        self::ensure(($state['current']?->revision ?? 0) === $version && $state['revision'] === $chart, 'قاعده یا کدینگ تغییر کرده است. آخرین نسخه را بارگذاری کنید.');
        self::ensure(isset(self::OPERATIONS[$operation][2][$method]), 'روش انتخابی با عملیات سازگار نیست.', 'method');
        self::ensure(mb_strlen($prefix) <= 60, 'پیشوند شرح حداکثر ۶۰ حرف است.', 'prefix');
        self::ensure(! array_diff_key($accounts, $state['choices']), 'تغییر حساب کنترلی مجاز نیست.');
        $map = [];
        foreach ($state['choices'] as $role => $choices) {
            $code = $restore ? $state['defaults'][$role] : ($accounts[$role] ?? null);
            self::ensure(is_string($code) && in_array($code, array_column($choices, 'code'), true), 'یک معین فعال و سازگار برای «'.self::TITLES[$role].'» انتخاب کنید.', "accounts.$role");
            $map[$role] = $code;
        }
        self::ensure(! $restore || ($state['current']?->enabled ?? false), 'این عملیات از قبل از پیش‌فرض دفتر استفاده می‌کند.');
        $prefix = $restore ? '' : trim($prefix);
        $codes = $map + $state['defaults'];
        $codes['category'] = $category;
        $amountText = WorkspaceAccess::digits(trim($amount));
        self::ensure((bool) preg_match('/^(?:[0-9]+|[0-9]{1,3}(?:[,٬][0-9]{3})+)$/uD', $amountText), 'مبلغ نمونه را به تومان و بدون اعشار وارد کنید.', 'amount');
        $amount = app(Ledger::class)->amount($amountText, 'amount');
        self::ensure($amount > 0, 'مبلغ نمونه باید بیشتر از صفر باشد.', 'amount');

        [$left,$right] = self::OPERATIONS[$operation][2][$method];
        $line = function (string $role) use ($state, $codes) {
            $a = $state['accounts']->get($codes[$role]);
            if ($role === 'category') {
                self::ensure($a && $a['kind'] === 'expense', 'معین نمونهٔ هزینه را انتخاب کنید.', 'category');
            } else {
                self::ensure((bool) $a, 'حساب «'.self::TITLES[$role].'» در کدینگ فعال نیست.');
                if (! isset(self::EDITABLE[$role])) {
                    self::ensure($a['code'] === self::DEFAULTS[$role] && $a['center'] !== 'required' && in_array($role === 'petty' ? 'petty' : 'party', $a['groups'], true), 'حساب کنترلی «'.self::TITLES[$role].'» را در کدینگ بررسی کنید.');
                }
            }

            return ['code' => $a['code'], 'name' => $a['name'], 'role' => self::TITLES[$role]];
        };
        $debit = $line($left);
        $credit = $line($right);
        self::ensure($debit['code'] !== $credit['code'], 'حساب بدهکار و بستانکار باید متفاوت باشند.');
        $digest = hash('sha256', json_encode([$operation, $version, $chart, $map, $prefix, $restore, $method, $amount, $debit, $credit], JSON_THROW_ON_ERROR));

        return compact('map', 'prefix', 'debit', 'credit', 'amount', 'digest');
    }

    public function publish(string $digest, array $input): void
    {
        self::check();
        DB::transaction(function () use ($digest, $input) {
            DB::table('accounting_books')->where('id', 1)->lockForUpdate()->sole();
            $plan = $this->preview(...$input);
            self::ensure(hash_equals($plan['digest'], $digest), 'ابتدا پیش‌نمایش جدید را بررسی کنید.');
            DB::table('accounting_rule_versions')->insert([
                'book_id' => 1, 'operation' => $input['operation'], 'revision' => $input['version'] + 1,
                'purchase_approved' => $input['operation'] === 'purchase' && ! $input['restore'],
                'cost_approved' => $input['operation'] === 'cost' && ! $input['restore'],
                'sale_approved' => $input['operation'] === 'sale' && ! $input['restore'],
                'enabled' => ! $input['restore'], 'accounts' => json_encode($plan['map'], JSON_THROW_ON_ERROR),
                'prefix' => $plan['prefix'] !== '' ? $plan['prefix'] : null, 'user_id' => auth()->id(), 'created_at' => now(),
            ]);
        }, 5);
    }

    // Only the owning accounting actions may post. No request can send journal rows to this resolver.
    public function resolve(string $operation): object
    {
        AccountingAccess::check();
        self::ensure(isset(self::OPERATIONS[$operation]), 'نوع عملیات معتبر نیست.');
        $book = DB::table('accounting_books')->find(1);
        $version = $this->latest($operation)->get($operation);
        $enabled = $version?->enabled && self::approved($version);
        $map = $enabled ? json_decode($version->accounts, true, flags: JSON_THROW_ON_ERROR) : [];
        if ($map) {
            $accounts = $this->options();
            foreach ($map as $role => $code) {
                self::ensure($accounts->has($code) && $this->allowed($role, $accounts[$code]), 'قاعدهٔ صدور سند با کدینگ فعلی سازگار نیست. تنظیمات مالی را بررسی کنید.');
            }
        }

        return (object) ['id' => $enabled ? $version->id : null, 'codes' => $map + $this->defaults($book), 'prefix' => $enabled && filled($version->prefix) ? $version->prefix.' · ' : ''];
    }

    public static function approved(object $version): bool
    {
        return match ($version->operation) {
            'sale' => (bool) $version->sale_approved,
            'purchase' => (bool) $version->purchase_approved,
            'cost' => (bool) $version->cost_approved,
            default => true,
        };
    }

    public function validStock(string $code): bool
    {
        $row = $this->options()->get($code);

        return $row && $this->allowed('stock', $row);
    }

    public function validCost(string $code): bool
    {
        $row = $this->options()->get($code);

        return $row && $this->allowed('cost', $row);
    }

    public function checkChart(): void
    {
        self::check();
        $versions = $this->latest()->where('enabled', true)->reject(fn ($row) => ! self::approved($row));
        if ($versions->isEmpty()) {
            return;
        }
        $accounts = $this->options();
        foreach ($versions as $row) {
            foreach (json_decode($row->accounts, true, flags: JSON_THROW_ON_ERROR) as $role => $code) {
                self::ensure($accounts->has($code) && $this->allowed($role, $accounts[$code]), 'ابتدا معین جایگزین را در قاعدهٔ «'.self::OPERATIONS[$row->operation][0].'» ذخیره کنید.', 'chart');
            }
        }
    }
}
