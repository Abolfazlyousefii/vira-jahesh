<?php

namespace Modules\Accounting\Actions;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Accounting\Support\AccountingAccess;
use Modules\Core\Support\WorkspaceAccess;
use Throwable;

final class PurchaseBook
{
    public function __construct(private Ledger $ledger, private PostingRules $rules, private PartyLedgerReport $report, private PurchaseMatching $matching, private PurchaseSettlement $settlement) {}

    public static function access(bool $write = false, bool $post = false): void
    {
        AccountingAccess::check('accounting-purchases.view');
        WorkspaceAccess::check('Inventory', 'inventory.view');
        if ($write) {
            AccountingAccess::check('accounting-purchases.manage');
            AccountingAccess::check('accounting.manage');
        }
        if ($post) {
            AccountingAccess::check('accounting-posting.manage');
        }
    }

    public static function hasDrafts(int $year): bool
    {
        return DB::table('accounting_purchases')->where('year_id', $year)->whereNull('journal_id')->whereNull('cancelled_at')->exists();
    }

    public static function number(int $id): string
    {
        return 'PI-'.str_pad((string) $id, 5, '0', STR_PAD_LEFT);
    }

    public static function ensure(bool $valid, string $message): void
    {
        if (! $valid) {
            throw ValidationException::withMessages(['purchase' => $message]);
        }
    }

    private static function signature(array $data): string
    {
        return hash_hmac('sha256', json_encode($data, JSON_THROW_ON_ERROR), config('app.key'));
    }

    public static function log(int $id, string $title, string $token, ?string $fingerprint = null): void
    {
        DB::table('accounting_purchase_events')->insert(['purchase_id' => $id, 'user_id' => auth()->id(), 'created_at' => now()] + compact('token', 'fingerprint', 'title'));
    }

    public static function journalPreview(string $title, string $date, int $party, array $amounts, ?string $varianceCode = null): array
    {
        $accounts = DB::table('accounting_accounts')->where('book_id', 1)->where('active', true)->where('level', 3)->whereIn('code', array_keys($amounts))->get()->keyBy('code');
        $rows = [];
        foreach ($amounts as $code => $amount) {
            $account = $accounts->get($code);
            $trade = in_array((string) $code, ['2101', '2102'], true);
            $kind = $trade ? 'liability' : ((string) $code === $varianceCode ? 'cost' : 'asset');
            self::ensure($account && $account->kind === $kind, 'معین فعال و سازگار برای سند خرید موجود نیست. کدینگ را بررسی کنید.');
            self::ensure((string) $code !== '1206' || $account->name === 'اعتبار مالیات بر ارزش افزوده خرید', 'معین ۱۲۰۶ برای اعتبار مالیاتی خرید تنظیم نشده است.');
            $rows[] = ['account_id' => $account->id, 'party_id' => $trade ? $party : null, $amount > 0 ? 'debit' : 'credit' => abs($amount)];
        }
        $lines = app(Ledger::class)->review($date, $title, $rows, null);
        foreach ($lines as $k => $line) {
            $account = $accounts->firstWhere('id', $line['account_id']);
            $lines[$k] += ['code' => $account->code, 'name' => $account->name];
        }

        return compact('title', 'lines', 'rows');
    }

    public function execute(array $input, ?UploadedFile $proof = null): array
    {
        self::access(true);
        $data = Validator::make($input + ['evidence' => $proof], [
            'year' => 'required|integer|min:1', 'action' => 'required|in:draft,preview,post,cancel', 'token' => 'required|uuid',
            'invoice' => 'required|array:id,version,vendor,ref,date,due,note,links,lines,discount,freight,tax', 'invoice.id' => 'nullable|integer|min:1', 'invoice.version' => 'required|integer|min:0',
            'digest' => 'nullable|string|size:64', 'payments' => 'present|array|list|max:20', 'payments.*' => 'array:method,amount,bank,ref,issuer,bankName,branch,series,serial,due,issued,verified',
            'payments.*.method' => 'required|in:cash,bank,cheque', 'payments.*.amount' => 'required|integer:strict|between:1,1000000000000',
            'payments.*.verified' => 'nullable|boolean', 'payments.*.ref' => 'nullable|string|max:64', 'payments.*.bank' => 'nullable|integer|min:1',
            'paymentDate' => 'nullable|string|max:10', 'evidence' => 'nullable|image|mimes:jpeg,png,webp|max:5120',
        ], [], ['invoice' => 'فاکتور', 'invoice.id' => 'شناسه فاکتور', 'invoice.version' => 'نسخه فاکتور', 'year' => 'سال مالی', 'token' => 'شناسه درخواست', 'digest' => 'تأیید پیش‌نمایش', 'action' => 'عملیات', 'payments' => 'پرداخت‌ها', 'payments.*' => 'روش پرداخت', 'payments.*.method' => 'روش پرداخت', 'payments.*.amount' => 'مبلغ پرداخت', 'payments.*.bank' => 'حساب بانکی', 'payments.*.ref' => 'شماره پیگیری', 'payments.*.verified' => 'تأیید صیاد', 'paymentDate' => 'تاریخ پرداخت', 'evidence' => 'تصویر فاکتور'])->validate();
        unset($data['evidence']);
        $action = $data['action'];
        self::access(true, $action === 'post');
        self::ensure(! $data['payments'] || in_array($action, ['preview', 'post'], true), 'پرداخت فقط همراه با تأیید مالی ثبت می‌شود.');
        PurchaseSettlement::authorize($data['payments']);
        $fingerprint = self::signature([auth()->id(), array_diff_key($data, ['action' => 1, 'digest' => 1]), $proof ? hash_file('sha256', $proof->getRealPath()) : null]);
        $stored = null;
        try {
            return DB::transaction(function () use ($data, $action, $proof, $fingerprint, &$stored) {
                $book = DB::table('accounting_books')->where('id', 1)->lockForUpdate()->sole();
                $token = $data['token'];
                if ($event = DB::table('accounting_purchase_events')->where('token', $token)->first()) {
                    self::ensure($action !== 'preview' && hash_equals((string) $event->fingerprint, self::signature([$action, $fingerprint, $data['digest'] ?? null])), 'این درخواست قبلاً با اطلاعات دیگری ثبت شده است. صفحه را تازه کنید.');

                    return ['id' => $event->purchase_id];
                }
                $year = $this->report->period((int) $data['year']);
                $f = $data['invoice'];
                $id = (int) ($f['id'] ?? 0);
                $old = $id ? DB::table('accounting_purchases')->where('year_id', $year->id)->lockForUpdate()->find($id) : null;
                self::ensure((! $id || $old) && ! $old?->cancelled_at && ($old?->version ?? 0) === (int) $f['version'], 'فاکتور تغییر کرده است. آخرین نسخه را باز کنید.');
                $later = (bool) $old?->journal_id;
                $version = (int) $f['version'] + 1;
                $eventHash = self::signature([$action, $fingerprint, $data['digest'] ?? null]);
                if ($action === 'cancel') {
                    self::ensure($old && ! $later && ! $year->closed_at, 'فقط پیش‌نویس باز را می‌توان لغو کرد.');
                    DB::table('accounting_purchases')->where('id', $id)->update(['cancelled_at' => now(), 'reference_key' => null, 'version' => $version, 'updated_at' => now()]);
                    DB::table('accounting_purchase_receipts')->where('purchase_id', $id)->delete();
                    self::log($id, 'لغو پیش‌نویس و آزادسازی رسیدها', $token, $eventHash);

                    return ['id' => $id];
                }
                if ($later) {
                    self::ensure($data['payments'] && ! $proof && count($f) === 2, 'فاکتور قطعی قابل ویرایش نیست. فقط اطلاعات تسویه را وارد کنید.');
                    $purchase = (array) $old;
                } else {
                    $purchase = $this->matching->prepare($year, $f, $action !== 'draft', $old);
                }
                $open = max(0, $purchase['total'] - ($old?->paid ?? 0) - ($old?->returned ?? 0));
                if ($action !== 'draft') {
                    $docs = [];
                    $rule = null;
                    if (! $later) {
                        $rule = $this->rules->resolve('purchase');
                        $stock = $rule->codes['stock'];
                        self::ensure($rule->codes['supplier'] === '2101' && $this->rules->validStock($stock), 'قاعدهٔ خرید با کدینگ موجودی یا گردش تأمین‌کننده سازگار نیست.');
                        $pair = [$stock => $purchase['total'] - $purchase['tax']];
                        if ($purchase['tax']) {
                            $pair['1206'] = $purchase['tax'];
                        }
                        $pair['2101'] = -$purchase['total'];
                        $docs[] = self::journalPreview($rule->prefix.'فاکتور خرید '.$purchase['reference'], Ledger::jalali($purchase['date']), $purchase['party_id'], $pair);
                    }
                    $plan = $this->settlement->prepare($data['payments'], $purchase, $data['paymentDate'] ?? Ledger::jalali($purchase['date']), $open);
                    $period = $plan['amount'] ? $this->report->period($plan['year']) : $year;
                    self::ensure($later || $period->id === $year->id, 'پرداخت هم‌زمان باید در سال خرید باشد. پرداخت سال بعد را پس از ثبت فاکتور، جداگانه ثبت کنید.');
                    $balance = -(int) $this->report->accounts($period, 'supplier')->where('party_id', $purchase['party_id'])->first()?->closing;
                    $digest = self::signature([$fingerprint, $purchase, $rule?->id, $book->chart_version, $docs, $plan, $balance]);
                    if ($action === 'preview') {
                        return ['digest' => $digest, 'documents' => array_merge($docs, $plan['documents']), 'total' => $purchase['total'], 'open' => $open - $plan['amount'], 'period' => $period->name, 'before' => $balance, 'after' => $balance + ($later ? 0 : $purchase['total']) - $plan['amount']];
                    }
                    self::ensure(hash_equals($digest, (string) ($data['digest'] ?? '')), 'فاکتور، مانده یا تنظیمات دفتر تغییر کرده است. پیش‌نمایش جدید بگیرید.');
                }
                $change = ['version' => $version, 'updated_at' => now()];
                if (! $later) {
                    $change += $purchase;
                    if ($proof) {
                        $stored ??= $proof->store('accounting/purchases', Ledger::EVIDENCE_DISK);
                        self::ensure((bool) $stored, 'ذخیرهٔ تصویر فاکتور انجام نشد.');
                        $change['proof'] = $stored;
                        if ($old?->proof && $old->proof !== $stored) {
                            DB::afterCommit(fn () => rescue(fn () => Storage::disk(Ledger::EVIDENCE_DISK)->delete($old->proof)));
                        }
                    }
                    if (! $id) {
                        $id = DB::table('accounting_purchases')->insertGetId($change + ['created_at' => now()]);
                    }
                    DB::table('accounting_purchase_receipts')->where('purchase_id', $id)->delete();
                    foreach ($f['links'] as $receipt) {
                        DB::table('accounting_purchase_receipts')->insert(['receipt_id' => $receipt, 'purchase_id' => $id]);
                    }
                }
                $title = $old ? 'ویرایش پیش‌نویس' : 'ثبت پیش‌نویس';
                if ($action === 'post') {
                    if (! $later) {
                        $draft = $this->ledger->save(null, (string) Str::uuid(), 0, Ledger::jalali($purchase['date']), $docs[0]['title'], $docs[0]['rows'], self::number($id));
                        DB::table('accounting_journals')->where('id', $draft->id)->update(['treasury_kind' => 'purchase', 'rule_version_id' => $rule->id]);
                        $change['journal_id'] = $this->ledger->post($draft->id, $draft->version)->id;
                    }
                    $this->settlement->apply($id, $plan);
                    $change['paid'] = ($old?->paid ?? 0) + $plan['amount'];
                    $title = $later ? 'تسویهٔ فاکتور' : 'تأیید مالی و صدور سند خرید';
                    if ($plan['amount']) {
                        $title .= ' · پرداخت '.Ledger::formatAmount($plan['amount']).' تومان';
                    }
                }
                DB::table('accounting_purchases')->where('id', $id)->update($change);
                self::log($id, $title, $token, $eventHash);

                return ['id' => $id];
            }, 5);
        } catch (Throwable $e) {
            if ($stored) {
                Storage::disk(Ledger::EVIDENCE_DISK)->delete($stored);
            }
            throw $e;
        }
    }
}
