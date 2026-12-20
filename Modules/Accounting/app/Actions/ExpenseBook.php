<?php

namespace Modules\Accounting\Actions;

use Illuminate\Database\Query\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Modules\Accounting\Support\ChartRules;
use Modules\Core\Support\WorkspaceAccess;
use stdClass;
use Throwable;

final class ExpenseBook
{
    public const KINDS = ['expense' => 'هزینه', 'load' => 'شارژ تنخواه', 'refund' => 'بازگشت وجه تنخواه'];

    public const METHODS = ['cash' => 'صندوق', 'bank' => 'حساب بانکی', 'fund' => 'تنخواه', 'due' => 'پرداخت‌نشده'];

    public const STATES = ['draft' => 'پیش‌نویس', 'pending' => 'در انتظار تأیید', 'returned' => 'نیازمند اصلاح', 'posted' => 'قطعی', 'cancelled' => 'لغو شده', 'reversed' => 'معکوس شده'];

    public const PROOF = ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf,webp', 'max:5120'];

    public function __construct(private ExpenseSetup $setup, private Ledger $ledger) {}

    public static function number(int $id): string
    {
        return 'EX-'.str_pad((string) $id, 5, '0', STR_PAD_LEFT);
    }

    public static function hasOpenExpenses(int $year): bool
    {
        return DB::table('accounting_expenses')->where('year_id', $year)->whereIn('status', ['draft', 'pending', 'returned'])->exists();
    }

    public function query(): Builder
    {
        ExpenseSetup::access();
        $links = DB::table('accounting_expense_links')->whereNull('released_at')->groupBy('expense_id')->selectRaw('expense_id,SUM(amount) AS paid');

        return DB::table('accounting_expenses as e')->join('accounting_years as y', 'e.year_id', '=', 'y.id')
            ->join('users as u', 'u.id', '=', 'e.author_id')->where('y.book_id', 1)
            ->leftJoinSub($links, 'links', 'links.expense_id', '=', 'e.id')
            ->leftJoin('accounting_journals as j', 'j.id', '=', 'e.journal_id')
            ->select('e.*', 'u.name as author', 'j.number as journal_no')
            ->selectRaw("CASE WHEN e.status='posted' AND e.method='due' THEN CAST(e.amount AS SIGNED)-COALESCE(links.paid,0) ELSE 0 END AS remaining");
    }

    public function find(int $id): object
    {
        $d = $this->query()->where('e.id', $id)->first();
        abort_unless($d, 404);
        $d->remaining = (int) $d->remaining;
        $d->payload = json_decode($d->payload, true, flags: JSON_THROW_ON_ERROR);
        $d->preview = json_decode($d->preview, true, flags: JSON_THROW_ON_ERROR);

        return $d;
    }

    public function history(int $id): Collection
    {
        $this->find($id);

        return DB::table('accounting_expense_events as ev')->join('users as u', 'u.id', '=', 'ev.user_id')->where('ev.expense_id', $id)
            ->orderByDesc('ev.id')->get(['ev.action', 'ev.note', 'ev.created_at', 'u.name']);
    }

    public static function log(int $id, string $action, ?string $note = null): void
    {
        $e = DB::table('accounting_expenses')->find($id);
        DB::table('accounting_expense_events')->insert(['expense_id' => $id, 'user_id' => auth()->id(), 'action' => $action, 'note' => $note,
            'snapshot' => json_encode([$e->version, $e->status, $e->fingerprint, $e->journal_id, $e->payload], JSON_THROW_ON_ERROR), 'created_at' => now()]);
    }

    public function plan(array $input, ?int $existing = null): stdClass
    {
        ExpenseSetup::access(true);
        $d = Validator::make($input, [
            'kind' => 'required|in:expense,load,refund', 'title' => 'required|string|max:180', 'date' => 'required|string|max:10',
            'amount' => 'required', 'category' => 'nullable|integer|min:1', 'method' => 'required|in:cash,bank,fund,due', 'detail' => 'nullable|integer|min:1',
            'tracking' => 'nullable|string|max:64', 'reference' => 'nullable|string|max:80', 'note' => 'nullable|string|max:400', 'party' => 'nullable|integer|min:1',
            'fund' => 'nullable|integer|min:1', 'center' => 'nullable|integer|min:1', 'split' => 'sometimes|array|list|max:30', 'split.*' => 'array:center,amount',
            'split.*.center' => 'required|integer|min:1|distinct', 'split.*.amount' => 'required',
        ], [], ['kind' => 'عملیات', 'title' => 'عنوان', 'date' => 'تاریخ', 'amount' => 'مبلغ', 'category' => 'دستهٔ هزینه', 'method' => 'روش پرداخت', 'detail' => 'حساب',
            'tracking' => 'پیگیری', 'reference' => 'شماره رسید', 'note' => 'توضیحات', 'party' => 'طرف‌حساب', 'fund' => 'تنخواه', 'center' => 'مرکز هزینه', 'split' => 'تسهیم', 'split.*' => 'سهم', 'split.*.center' => 'مرکز هزینه', 'split.*.amount' => 'مبلغ سهم'])->validate();
        $amount = ExpenseSetup::money($d['amount'], 'amount');
        $kind = $d['kind'];
        $cost = $kind === 'expense';
        $method = $d['method'];
        $date = Ledger::parseDate($d['date'], 'date');
        ExpenseSetup::check($date <= now('Asia/Tehran')->toDateString(), 'تاریخ برگه نمی‌تواند در آینده باشد.', 'date');
        $year = DB::table('accounting_years')->where('book_id', 1)->whereNull('closed_at')->where('starts_on', '<=', $date)->where('ends_on', '>=', $date)->value('id');
        ExpenseSetup::check((bool) $year, 'تاریخ باید در سال مالی باز باشد.', 'date');
        $category = $cost ? $this->setup->categories()->get($d['category'] ?? 0) : null;
        ExpenseSetup::check(! $cost || $category?->usable, 'یک دستهٔ هزینهٔ فعال انتخاب کنید.', 'category');
        ExpenseSetup::check($cost || in_array($method, ['bank', 'cash'], true), 'برای انتقال، صندوق یا حساب بانکی انتخاب کنید.');
        $fund = $cost && $method !== 'fund' ? null : $this->setup->funds($existing)->get($d['fund'] ?? 0);
        ExpenseSetup::check(($cost && $method !== 'fund') || ($fund && ! $fund->closed_at), 'تنخواه فعال انتخاب کنید.', 'fund');
        if ($fund) {
            $available = $fund->available;
            ExpenseSetup::check($kind === 'load' ? $fund->balance + $amount <= $fund->ceiling : $amount <= $available,
                $kind === 'load' ? 'مبلغ از سقف تنخواه بیشتر است.' : 'ماندهٔ قابل استفادهٔ تنخواه کافی نیست.', 'amount');
            $this->checkDailyBalances($fund, $date, $kind === 'load' ? $amount : -$amount, $existing);
        }
        $party = $cost && ! empty($d['party']) ? $this->setup->people('', (int) $d['party'])->first() : null;
        ExpenseSetup::check((empty($d['party']) && $method !== 'due') || $party, 'طرف‌حساب فعال انتخاب کنید.', 'party');
        $accounts = DB::table('accounting_accounts')->where(['book_id' => 1, 'level' => 3, 'active' => true])->get()->keyBy('code');
        $rule = app(PostingRules::class)->resolve($kind);
        $defaults = $rule->codes;
        $code = match ($method) {
            'bank' => $defaults['bank'] ?? '1102','cash' => $defaults['cash'] ?? '1101','due' => $defaults['supplier'] ?? '2101','fund' => '1104'
        };
        $other = $accounts->get($code);
        ExpenseSetup::check($other && ($method === 'due' ? ($code === '2101' && $other->kind === 'liability') : $other->kind === 'asset'), 'معین فعال و سازگار را در تنظیمات کدینگ بررسی کنید.');
        $detail = null;
        if (in_array($method, ['bank', 'cash'], true)) {
            $detail = ChartRules::dimensions()->where('type', 'detail')->firstWhere('id', (int) ($d['detail'] ?? 0));
            ExpenseSetup::check(in_array($method, ChartRules::account($other)['groups'], true) && (($method === 'cash' && empty($d['detail'])) || ($detail && in_array($method, $detail['groups'], true))), 'حساب معتبر برای این روش انتخاب کنید.', 'detail');
        }
        $tracking = $method === 'bank' ? WorkspaceAccess::digits(trim($d['tracking'] ?? '')) : null;
        ExpenseSetup::check($method !== 'bank' || filled($tracking), 'کد پیگیری بانکی را وارد کنید.', 'tracking');
        $ref = filled($d['reference'] ?? null) ? WorkspaceAccess::digits(trim($d['reference'])) : null;
        $title = trim($d['title']);
        $rows = [];
        if ($cost) {
            $a = $accounts[$category->code];
            $pieces = $d['split'] ?? [];
            if (! $pieces) {
                $pieces = [['center' => $d['center'] ?? null, 'amount' => $amount]];
            }
            $sum = 0;
            foreach ($pieces as $i => $piece) {
                $part = ExpenseSetup::money($piece['amount'], "split.$i.amount");
                $sum += $part;
                $rows[] = ['account_id' => $a->id, 'debit' => $part, 'center_id' => $piece['center'] ?: null, 'note' => $category->name,
                    'party_id' => in_array('party', ChartRules::account($a)['groups'], true) ? $party?->id : null];
            }
            ExpenseSetup::check($sum === $amount, 'جمع سهم مرکزها باید با مبلغ کل هزینه برابر باشد.', 'split');
        } else {
            $petty = $accounts->get('1104');
            ExpenseSetup::check($petty && $petty->kind === 'asset', 'معین تنخواه فعال نیست.');
            $rows[] = ['account_id' => $petty->id, 'detail_id' => $fund->detail_id, $kind === 'load' ? 'debit' : 'credit' => $amount];
        }
        $rows[] = ['account_id' => $other->id, 'detail_id' => $method === 'fund' ? $fund->detail_id : ($detail['id'] ?? null),
            'party_id' => $method === 'due' ? $party->id : null, $kind === 'refund' ? 'debit' : 'credit' => $amount, 'note' => $tracking ? 'پیگیری '.$tracking : null];
        $jalali = Ledger::jalali($date);
        $caption = $rule->prefix.self::KINDS[$kind].' · '.$title;
        $lines = $this->ledger->review($jalali, $caption, $rows, $ref);
        $byId = $accounts->keyBy('id');
        foreach ($lines as $index => $line) {
            $account = $byId->get($line['account_id']);
            $lines[$index]['label'] = $account->code.' · '.$account->name;
        }
        $header = ['kind' => $kind, 'year_id' => $year, 'title' => $title, 'amount' => $amount, 'party_id' => $party?->id, 'party_name' => $party?->name,
            'date' => $date, 'category_id' => $category?->id, 'category_name' => $category?->label, 'fund_id' => $fund?->id, 'method' => $method,
            'detail_id' => $detail['id'] ?? null, 'reference' => $ref, 'tracking' => $tracking];
        $digest = hash('sha256', json_encode([$rule->id, $header, $lines, $d['note'] ?? null, $fund?->available, $fund?->balance], JSON_THROW_ON_ERROR));

        return (object) compact('rule', 'header', 'rows', 'caption', 'lines', 'jalali', 'digest', 'fund', 'd');
    }

    // Include reversals on their own posting date. Fiscal carry-forwards do not move cash.
    private function checkDailyBalances(object $fund, string $date, int $delta, ?int $existing): void
    {
        $flows = DB::table('accounting_lines as l')->join('accounting_journals as j', 'l.journal_id', '=', 'j.id')
            ->where('l.detail_id', $fund->detail_id)->where('j.status', 'posted')->whereNull('j.fiscal_kind')
            ->groupBy('j.document_date')->selectRaw('j.document_date, SUM(CAST(l.debit AS SIGNED)-CAST(l.credit AS SIGNED)) AS movement')
            ->pluck('movement', 'document_date')->all();
        $held = DB::table('accounting_expenses')->where('fund_id', $fund->id)->where('status', 'pending')
            ->when($existing, fn ($q) => $q->where('id', '!=', $existing))
            ->groupBy('date')->selectRaw('date, SUM(amount) AS reserved')->pluck('reserved', 'date')->all();
        $flows[$date] = ($flows[$date] ?? 0) + $delta;
        $dates = array_keys($flows + $held);
        sort($dates);
        $balance = $reserved = 0;
        foreach ($dates as $day) {
            $balance += $flows[$day] ?? 0;
            $reserved += $held[$day] ?? 0;
            ExpenseSetup::check($balance >= $reserved && $balance <= $fund->ceiling,
                'با این تاریخ، ماندهٔ تنخواه در '.Ledger::jalali($day).' با سقف یا مبلغ رزروشده سازگار نیست.', 'date');
        }
    }

    public static function checkBank(string $date, int $detail, string $tracking): void
    {
        $key = mb_strtolower($tracking);
        $expense = DB::table('accounting_expenses')->where(['date' => $date, 'detail_id' => $detail, 'status' => 'posted', 'method' => 'bank'])->whereRaw('LOWER(tracking) = ?', [$key]);
        $voucher = DB::table('accounting_voucher_lines as l')->join('accounting_vouchers as v', 'v.id', '=', 'l.voucher_id')
            ->leftJoin('accounting_journals as r', 'r.reverses_id', '=', 'v.journal_id')->whereNull('r.id')->whereNotNull('v.journal_id')
            ->where('v.date', $date)->where('l.detail_id', $detail)->where('l.method', 'bank')->whereRaw('LOWER(l.tracking) = ?', [$key]);
        $refund = DB::table('accounting_sale_returns')->where(['document_date' => $date, 'bank_id' => $detail, 'tracking' => $key]);
        ExpenseSetup::check(! $expense->exists() && ! $voucher->exists() && ! $refund->exists(), 'کد پیگیری برای این حساب و تاریخ قبلاً ثبت شده است.', 'tracking');
    }

    public function save(array $input, string $token, int $version, string $status, ?string $digest = null, ?UploadedFile $proof = null): object
    {
        $post = $status === 'posted';
        ExpenseSetup::access(true, $post);
        ExpenseSetup::check(Str::isUuid($token) && in_array($status, ['draft', 'pending', 'posted'], true), 'درخواست برگه معتبر نیست.');
        Validator::make(['proof' => $proof], ['proof' => self::PROOF], [], ['proof' => 'مدرک هزینه'])->validate();
        $proofHash = $proof ? hash_file('sha256', $proof->getRealPath()) : null;
        $fingerprint = hash('sha256', json_encode([$input, $status, $proofHash, auth()->id()], JSON_THROW_ON_ERROR));
        $path = null;
        try {
            return DB::transaction(function () use ($input, $token, $version, $status, $digest, $post, $proof, $proofHash, $fingerprint, &$path) {
                DB::table('accounting_books')->where('id', 1)->lockForUpdate()->sole();
                $old = DB::table('accounting_expenses')->where('token', $token)->first();
                if ($old && $old->status === $status && hash_equals($old->fingerprint, $fingerprint)) {
                    return $this->find($old->id);
                }
                ExpenseSetup::check(($old?->version ?? 0) === $version, 'نسخهٔ برگه تغییر کرده است. آن را دوباره باز کنید.');
                if ($old) {
                    $pending = $old->status === 'pending';
                    ExpenseSetup::check($pending ? $post : in_array($old->status, ['draft', 'returned'], true), 'این برگه قابل تغییر نیست.');
                    if ($pending) {
                        ExpenseSetup::check(! $proof, 'ابتدا برگه را برای اصلاح برگشت دهید.');
                    } else {
                        abort_unless($old->author_id === auth()->id() || auth()->user()->hasRole('owner'), 403);
                    }
                }
                $p = $this->plan($input, $old?->id);
                $data = $p->header;
                ExpenseSetup::check(! $old || $old->kind === $data['kind'], 'نوع برگه تغییر کرده است.');
                ExpenseSetup::check($data['kind'] === 'expense' || $post, 'انتقال تنخواه باید قطعی باشد.');
                ExpenseSetup::check(! $post || ($digest && hash_equals($p->digest, $digest)), 'اطلاعات یا مانده تغییر کرده است. برگه را دوباره بررسی کنید.');
                if ($old && $old->status === 'pending') {
                    ExpenseSetup::check(json_decode($old->payload, true, flags: JSON_THROW_ON_ERROR) === $p->d, 'ابتدا برگه را برای اصلاح برگشت دهید.');
                    ExpenseSetup::check(json_decode($old->preview, true, flags: JSON_THROW_ON_ERROR) == $p->lines, 'کدینگ یا اطلاعات شخص تغییر کرده است. برگه را برای اصلاح برگشت دهید.');
                }
                if ($post && $data['method'] !== 'due') {
                    Treasury::access(true);
                }
                if ($post && $data['tracking'] !== null) {
                    self::checkBank($data['date'], $data['detail_id'], $data['tracking']);
                }
                if ($status !== 'draft' && $data['reference'] !== null) {
                    $duplicate = DB::table('accounting_expenses')->whereIn('status', ['pending', 'posted'])
                        ->where('year_id', $data['year_id'])->where('kind', $data['kind'])->where('party_id', $data['party_id'])
                        ->when($old, fn ($q) => $q->where('id', '!=', $old->id))->where('reference', $data['reference'])->exists();
                    ExpenseSetup::check(! $duplicate, 'این شمارهٔ مدرک برای همین طرف‌حساب در این سال ثبت شده است.', 'reference');
                }
                if ($proof) {
                    $path = $proof->store('expenses', Ledger::EVIDENCE_DISK);
                    ExpenseSetup::check((bool) $path, 'مدرک ذخیره نشد.');
                    $data += ['proof_path' => $path, 'proof_hash' => $proofHash];
                }
                $data += ['version' => $version + 1, 'fingerprint' => $fingerprint, 'status' => $status, 'updated_at' => now(),
                    'payload' => json_encode($p->d, JSON_THROW_ON_ERROR), 'preview' => json_encode($p->lines, JSON_THROW_ON_ERROR)];
                if ($old) {
                    $id = $old->id;
                    DB::table('accounting_expenses')->where('id', $id)->update($data);
                } else {
                    $id = DB::table('accounting_expenses')->insertGetId($data + ['token' => $token, 'author_id' => auth()->id(), 'created_at' => now()]);
                }
                if ($post) {
                    $j = $this->ledger->save(null, (string) Str::uuid(), 0, $p->jalali, $p->caption, $p->rows, self::number($id).($data['reference'] ? ' · '.$data['reference'] : ''));
                    DB::table('accounting_journals')->where('id', $j->id)->update(['treasury_kind' => $data['kind'] === 'expense' ? 'expense' : 'petty', 'rule_version_id' => $p->rule->id]);
                    $this->ledger->post($j->id, $j->version);
                    DB::table('accounting_expenses')->where('id', $id)->update(['journal_id' => $j->id]);
                }
                self::log($id, $status);
                if ($proof && $old?->proof_path) {
                    DB::afterCommit(fn () => Storage::disk(Ledger::EVIDENCE_DISK)->delete($old->proof_path));
                }

                return $this->find($id);
            });
        } catch (Throwable $e) {
            if ($path && ! DB::table('accounting_expenses')->where('proof_path', $path)->exists()) {
                Storage::disk(Ledger::EVIDENCE_DISK)->delete($path);
            }
            throw $e;
        }
    }

    public function decide(int $id, int $version, string $action, string $reason): void
    {
        ExpenseSetup::access(true, $action === 'returned');
        DB::transaction(function () use ($id, $version, $action, $reason) {
            DB::table('accounting_books')->where('id', 1)->lockForUpdate()->sole();
            $e = $this->find($id);
            ExpenseSetup::check($e->version === $version && (($action === 'returned' && $e->status === 'pending') || ($action === 'cancelled' && in_array($e->status, ['draft', 'returned'], true))), 'وضعیت برگه تغییر کرده است.');
            if ($action === 'cancelled') {
                abort_unless($e->author_id === auth()->id() || auth()->user()->hasRole('owner'), 403);
            }
            ExpenseSetup::check(filled($reason) && mb_strlen($reason) <= 400, 'دلیل را تا ۴۰۰ نویسه بنویسید.');
            DB::table('accounting_expenses')->where('id', $id)->update(['status' => $action, 'version' => $version + 1, 'updated_at' => now()]);
            self::log($id, $action, trim($reason));
        }, 5);
    }

    public function reversed(int $journal, object $correction): void
    {
        ExpenseSetup::access(true, true);
        $e = $this->query()->where('e.journal_id', $journal)->first();
        ExpenseSetup::check(DB::transactionLevel() > 0 && $e && $e->status === 'posted' && $correction->reverses_id === $journal && $correction->document_date <= now('Asia/Tehran')->toDateString(), 'اصلاح این برگه یا تاریخ آن معتبر نیست.');
        if ($e->method !== 'due') {
            Treasury::access(true);
        }
        ExpenseSetup::check(! DB::table('accounting_expense_links')->where('expense_id', $e->id)->whereNull('released_at')->exists(), 'ابتدا ارتباط پرداخت‌های این هزینه را تعیین تکلیف کنید.');
        if ($e->fund_id) {
            $f = $this->setup->funds()->get($e->fund_id);
            $delta = $e->kind === 'load' ? -$e->amount : $e->amount;
            ExpenseSetup::check(! $f->closed_at && $f->available + $delta >= 0 && $f->balance + $delta <= $f->ceiling, 'اصلاح با مانده، سقف یا وضعیت تنخواه سازگار نیست.');
            ExpenseSetup::check(! DB::table('accounting_expenses as e')->leftJoin('accounting_journals as r', 'r.reverses_id', '=', 'e.journal_id')->where('e.fund_id', $f->id)
                ->whereNotNull('e.journal_id')->whereRaw('COALESCE(r.document_date, e.date) > ?', [$correction->document_date])->exists(), 'تاریخ معکوس نباید پیش از آخرین گردش تنخواه باشد.');
        }
        DB::table('accounting_expenses')->where('id', $e->id)->update(['status' => 'reversed', 'version' => $e->version + 1, 'updated_at' => now()]);
        self::log($e->id, 'reversed', 'سند معکوس '.$correction->number);
    }
}
