<?php

namespace Modules\Accounting\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Modules\Accounting\Support\AccountingAccess;
use Modules\Accounting\Support\ChartRules;
use Modules\Accounting\Support\RetailChart;
use Modules\Core\Models\Party;
use Modules\Core\Support\WorkspaceAccess;

final class ChartWorkspace
{
    private const LEVELS = ['group' => 1, 'parent' => 2, 'leaf' => 3];

    private const RULES = ['off', 'optional', 'required'];

    private const ROLES = [
        ['bank', 'بانک پیش‌فرض', 'دریافت و پرداخت', '1102', 'debit', 'bank', '11'],
        ['cash', 'صندوق پیش‌فرض', 'دریافت و پرداخت', '1101', 'debit', 'cash', '11'],
        ['customer', 'دریافتنی مشتریان', 'گردش اشخاص', '1201', 'debit', 'party', '12'],
        ['supplier', 'پرداختنی تأمین‌کنندگان', 'گردش اشخاص', '2101', 'credit', 'party', '21'],
        ['stock', 'موجودی کالا', 'انبار', '1301', 'debit', null, '13'],
        ['sale', 'درآمد فروش', 'فروش', '4001', 'credit', null, '40'],
        ['cost', 'بهای کالای فروش‌رفته', 'فروش', '5001', 'debit', null, '50'],
    ];

    private const PACKS = [
        'trade' => ['name' => 'بازرگانی', 'desc' => 'خرید، فروش و نگهداری کالا', 'items' => [
            ['13', '1303', 'کالای امانی', 'debit'], ['60', '6005', 'بسته‌بندی کالا', 'debit']]],
        'distribution' => ['name' => 'پخش و توزیع', 'desc' => 'فروش مویرگی و توزیع کالا', 'items' => [
            ['60', '6006', 'پورسانت فروش', 'debit', 'staff'], ['60', '6007', 'توزیع بین شعب', 'debit'], ['40', '4003', 'درآمد توزیع', 'credit']]],
        'service' => ['name' => 'خدماتی', 'desc' => 'پروژه‌ها و قراردادهای خدماتی', 'items' => [
            ['40', '4004', 'درآمد خدمات', 'credit'], ['60', '6008', 'هزینه اجرای پروژه', 'debit'], ['12', '1205', 'مطالبات قراردادها', 'debit', 'party']]],
    ];

    public function read(): array
    {
        AccountingAccess::check();
        $book = DB::table('accounting_books')->find(1);
        $accounts = DB::table('accounting_accounts')->where('book_id', 1)->orderBy('code')->get()->keyBy('id');
        $dimensions = ChartRules::dimensions();
        $families = collect(ChartRules::FAMILIES)->map(fn ($name, $code) => compact('code', 'name'))->values()->concat($dimensions->where('type', 'family'));
        // A book viewer may read posted lines, but only journal editors have access to the full party picker.
        $parties = auth()->user()->can('accounting.manage')
            ? Party::query()->select(['id', 'name'])->orderBy('id')->get()->map(fn ($p) => [
                'code' => $p->code, 'name' => $p->name, 'groups' => ['party'], 'party' => true, 'extra' => 'طرف‌حساب',
            ]) : collect();
        $configured = json_decode($book->account_defaults ?? '{}', true, flags: JSON_THROW_ON_ERROR);
        $defaults = [];
        foreach (self::ROLES as [$key,$title,$area,$code,$nature,$family,$parent]) {
            $code = $configured[$key] ?? $code;
            $defaults[] = compact('key', 'title', 'area', 'code', 'nature', 'family', 'parent');
        }

        return [
            'canPickParty' => auth()->user()->can('accounting.manage'), 'revision' => $book->chart_version, 'kinds' => RetailChart::KINDS, 'defaults' => $defaults, 'packs' => self::PACKS,
            'accounts' => $accounts->map(fn ($a) => ChartRules::account($a) + ['parent' => $accounts->get($a->parent_id)?->code ?? ''])->values()->all(),
            'families' => $families->values()->all(), 'details' => $dimensions->where('type', 'detail')->values()->concat($parties)->all(),
            'centers' => $dimensions->where('type', 'center')->values()->all(),
        ];
    }

    public function change(string $operation, int $revision, array $input, string $original = ''): array
    {
        AccountingAccess::check('accounting-settings.manage');

        return DB::transaction(function () use ($operation, $revision, $input, $original) {
            $book = DB::table('accounting_books')->where('id', 1)->lockForUpdate()->sole();
            $this->ensure($book->chart_version === $revision, 'ساختار حساب‌ها تغییر کرده است. صفحه را بازخوانی کنید.');
            $this->ensure(DB::table('accounting_years')->where('book_id', 1)->exists(), 'ابتدا سال مالی را تعریف کنید.');
            $state = $this->read();
            $change = match ($operation) {
                'group','parent','leaf' => $this->account($state, $operation, $input, $original),
                'family','detail','center' => $this->dimension($state, $operation, $input, $original),
                'template' => $this->install($state, $input['key'] ?? null),
                'defaults' => $this->defaults($state, $input),
                'archive','restore' => $this->toggle($state, $input, $operation === 'restore'),
                default => throw ValidationException::withMessages(['chart' => 'درخواست تغییر نامعتبر است.']),
            };
            if (in_array($operation, ['leaf', 'archive', 'defaults'], true)) {
                app(PostingRules::class)->checkChart();
            }
            DB::table('accounting_books')->where('id', 1)->increment('chart_version');
            DB::table('accounting_chart_changes')->insert([
                'book_id' => 1, 'user_id' => auth()->id(), 'revision' => $revision + 1, 'operation' => $operation,
                'changes' => json_encode($change, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), 'created_at' => now(),
            ]);

            return $this->read();
        }, 5);
    }

    private function identity(array $input, string $original): array
    {
        $data = Validator::make($input, [
            'code' => 'required|string|max:16', 'name' => 'required|string|max:100',
            'groups' => 'sometimes|array|list|max:100', 'groups.*' => 'required|string|max:16|distinct:strict',
            'extra' => 'nullable|string|max:120', 'parent' => 'nullable|string|max:16',
        ], [], ['code' => 'کد', 'name' => 'نام', 'groups' => 'گروه‌های تفصیلی', 'groups.*' => 'گروه تفصیلی', 'parent' => 'حساب بالادست', 'extra' => 'توضیحات'])->validate();
        $code = WorkspaceAccess::digits(trim($data['code']));
        $this->ensure(preg_match('/^[0-9]{1,16}$/D', $code) === 1 && trim($code, '0') !== '' && (! $original || $original === $code), 'کد باید عددی، غیرصفر و در ویرایش ثابت باشد.');
        $this->ensure(trim($data['name']) !== '', 'نام را وارد کنید.');

        return [$code, trim($data['name']), $data['groups'] ?? []];
    }

    private function account(array $state, string $level, array $input, string $original): array
    {
        [$code,$name,$groups] = $this->identity($input, $original);
        $accounts = collect($state['accounts']);
        $old = $accounts->firstWhere('code', '===', $code);
        $this->ensure($original ? ($old && $old['active'] && $old['level'] === $level) : ! $old, 'کد تکراری یا حساب انتخاب‌شده نامعتبر است.');
        $parent = $level === 'group' ? '' : ($input['parent'] ?? '');
        $ancestor = $accounts->firstWhere('code', '===', $parent);
        if ($level !== 'group') {
            $this->ensure($ancestor && $ancestor['active'] && self::LEVELS[$ancestor['level']] === self::LEVELS[$level] - 1
                && str_starts_with($code, $parent) && strlen($code) > strlen($parent), 'کد باید با کد حساب بالادست شروع شود و از آن بلندتر باشد.');
        }
        $this->ensure(! $old || $old['parent'] === $parent, 'تغییر مسیر حساب ثبت‌شده مجاز نیست.');
        $this->ensure(! $accounts->contains(fn ($a) => $a['code'] !== $code && $a['parent'] === $parent && $a['name'] === $name), 'این نام در همین شاخه تکراری است.');
        $kind = $old['kind'] ?? $ancestor['kind'] ?? $input['kind'] ?? '';
        $nature = $input['nature'] ?? '';
        $this->ensure(is_string($kind) && isset(RetailChart::KINDS[$kind]) && in_array($nature, ['debit', 'credit', 'both'], true), 'نوع و ماهیت حساب را انتخاب کنید.');
        $detail = $level === 'leaf' ? ($input['detail'] ?? 'off') : 'off';
        $center = $level === 'leaf' ? ($input['center'] ?? 'off') : 'off';
        $this->ensure(in_array($detail, self::RULES, true) && in_array($center, self::RULES, true), 'وضعیت تفصیلی یا مرکز هزینه معتبر نیست.');
        if ($detail === 'off') {
            $groups = [];
        } else {
            $this->validGroups($state, $groups);
        }
        $partyRequired = $detail === 'required' && $groups === ['party'];
        $this->ensure(! ($old['partyRequired'] ?? false) || $partyRequired, 'این معین به تفصیلی شخص نیاز دارد.');
        $row = compact('level', 'parent', 'code', 'name', 'kind', 'nature', 'detail', 'center', 'groups') + ['active' => true];
        if ($old) {
            foreach ($state['defaults'] as $role) {
                if ($role['code'] === $code) {
                    $this->ensure($this->compatible($role, $row), 'ابتدا حساب پیش‌فرض جایگزین انتخاب کنید.');
                }
            }
            $ids = [$old['id']];
            for ($i = self::LEVELS[$level]; $i < 3; $i++) {
                $ids = DB::table('accounting_accounts')->where('book_id', 1)->whereIn('parent_id', $ids)->pluck('id')->all();
            }
            $lines = DB::table('accounting_lines as l')->join('accounting_journals as j', 'l.journal_id', '=', 'j.id')->whereIn('l.account_id', $ids);
            if ($old['name'] !== $name || $old['nature'] !== $nature) {
                $this->ensure(! (clone $lines)->exists(), 'نام و ماهیت حساب دارای گردش قابل تغییر نیست.');
            }
            if ($old['detail'] !== $detail || $old['center'] !== $center || $old['groups'] !== $groups) {
                $this->ensure(! $lines->where('j.status', 'draft')->exists(), 'این معین در پیش‌نویس استفاده شده است. ابتدا تکلیف پیش‌نویس را مشخص کنید.');
            }
        }
        $record = [
            'book_id' => 1, 'code' => $code, 'name' => $name, 'kind' => $kind, 'level' => self::LEVELS[$level], 'parent_id' => $ancestor['id'] ?? null,
            'nature' => $nature, 'party_required' => $partyRequired, 'detail_rule' => $detail, 'center_rule' => $center, 'detail_groups' => json_encode($groups, JSON_THROW_ON_ERROR),
        ];
        if (($old['legacyParty'] ?? false) && $old['groups'] === $groups && $old['detail'] === $detail) {
            $record['detail_groups'] = null;
        }
        $table = DB::table('accounting_accounts');
        if ($old) {
            $table->where('book_id', 1)->where('id', $old['id'])->update($record);
        } else {
            $table->insert($record);
        }

        return ['before' => $old, 'after' => $row];
    }

    private function validGroups(array $state, array $groups): void
    {
        $this->ensure($groups !== [] && ! array_diff($groups, array_column($state['families'], 'code')), 'گروه تفصیلی مجاز انتخاب کنید.');
    }

    private function dimension(array $state, string $type, array $input, string $original): array
    {
        [$code,$name,$groups] = $this->identity($input, $original);
        $items = collect($state[match ($type) {
            'family' => 'families','detail' => 'details','center' => 'centers'
        }]);
        $old = $items->firstWhere('code', '===', $code);
        $this->ensure($original ? isset($old['id']) : ! $old, 'کد تکراری یا شناسه نامعتبر است.');
        $this->ensure(! $items->contains(fn ($item) => $item['code'] !== $code && $item['name'] === $name && empty($item['party'])), 'این نام تکراری است.');
        $kind = $type === 'center' ? ($input['kind'] ?? '') : null;
        $this->ensure($type !== 'center' || in_array($kind, ['center', 'project'], true), 'نوع مرکز یا پروژه را مشخص کنید.');
        if ($type === 'detail') {
            $this->validGroups($state, $groups);
            $this->ensure(! in_array('party', $groups, true), 'هویت اشخاص از بخش اشخاص و طرف‌حساب‌ها خوانده می‌شود.');
            if ($old && $old['groups'] !== $groups) {
                $this->ensure(! DB::table('accounting_funds')->where('detail_id', $old['id'])->exists(), 'گروه تفصیلی تنخواه قابل تغییر نیست.');
                $this->ensure(! DB::table('accounting_lines as l')->join('accounting_journals as j', 'l.journal_id', '=', 'j.id')
                    ->where('l.detail_id', $old['id'])->where('j.status', 'draft')->exists(), 'این تفصیلی در پیش‌نویس استفاده شده است.');
            }
        } else {
            $groups = [];
        }
        $record = compact('type', 'code', 'name', 'kind') + ['book_id' => 1, 'extra' => $input['extra'] ?? null, 'detail_groups' => json_encode($groups, JSON_THROW_ON_ERROR)];
        $table = DB::table('accounting_dimensions');
        if ($old) {
            $table->where('book_id', 1)->where('id', $old['id'])->update($record);
        } else {
            $table->insert($record);
        }

        return ['before' => $old, 'after' => $record];
    }

    private function compatible(array $role, array $row): bool
    {
        return $row['active'] && $row['level'] === 'leaf' && $row['parent'] === $role['parent']
            && in_array($row['nature'], [$role['nature'], 'both'], true)
            && ($role['family'] ? in_array($role['family'], $row['groups'], true) : $row['detail'] !== 'required')
            && ($role['family'] !== 'party' || $row['detail'] === 'required' && $row['groups'] === ['party']);
    }

    private function defaults(array $state, array $input): array
    {
        $values = [];
        foreach ($state['defaults'] as $role) {
            $key = $role['key'];
            $row = collect($state['accounts'])->firstWhere('code', '===', $input[$key] ?? null);
            $this->ensure($row && $this->compatible($role, $row), 'برای «'.$role['title'].'» یک حساب سازگار انتخاب کنید.');
            $values[$key] = $row['code'];
        }
        DB::table('accounting_books')->where('id', 1)->update(['account_defaults' => json_encode($values, JSON_THROW_ON_ERROR)]);

        return ['before' => array_column($state['defaults'], 'code', 'key'), 'after' => $values];
    }

    private function toggle(array $state, array $input, bool $restore): array
    {
        $row = collect($state['accounts'])->firstWhere('code', '===', $input['code'] ?? null);
        $this->ensure($row && $row['level'] === 'leaf' && $row['active'] !== $restore, 'فقط وضعیت حساب معین قابل تغییر است.');
        if (! $restore) {
            $this->ensure(! in_array($row['code'], array_column($state['defaults'], 'code'), true), 'ابتدا یک حساب پیش‌فرض جایگزین انتخاب کنید.');
            $this->ensure(! DB::table('accounting_lines as l')->join('accounting_journals as j', 'l.journal_id', '=', 'j.id')
                ->where('l.account_id', $row['id'])->where('j.status', 'draft')->exists(), 'این حساب در یک سند پیش‌نویس استفاده شده است.');
        }
        DB::table('accounting_accounts')->where('book_id', 1)->where('id', $row['id'])->update(['active' => $restore]);

        return ['code' => $row['code'], 'active' => $restore];
    }

    private function install(array $state, mixed $key): array
    {
        $this->ensure(is_string($key) && isset(self::PACKS[$key]), 'الگوی انتخابی معتبر نیست.');
        $changes = [];
        foreach (self::PACKS[$key]['items'] as $spec) {
            [$parent,$code,$name,$nature] = $spec;
            if (collect($state['accounts'])->contains(fn ($a) => $a['code'] === $code || ($a['parent'] === $parent && $a['name'] === $name))) {
                continue;
            }
            $changes[] = $this->account($state, 'leaf', compact('parent', 'code', 'name', 'nature') + [
                'detail' => isset($spec[4]) ? 'required' : 'off', 'center' => 'optional', 'groups' => isset($spec[4]) ? [$spec[4]] : [],
            ], '');
        }

        return compact('key', 'changes');
    }

    private function ensure(bool $condition, string $message): void
    {
        if (! $condition) {
            throw ValidationException::withMessages(['chart' => $message]);
        }
    }
}
