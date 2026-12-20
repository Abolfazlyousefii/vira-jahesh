<?php

namespace Modules\Accounting\Actions;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Accounting\Support\CollectionAccess;
use Modules\Core\Support\WorkspaceAccess;

final class CollectionSettlement
{
    public function __construct(
        private CollectionDirectory $directory,
        private Treasury $treasury,
        private ChequeBook $cheques,
        private Ledger $ledger,
    ) {}

    private static function ensure(bool $valid, string $message): void
    {
        if (! $valid) {
            throw ValidationException::withMessages(['collection' => $message]);
        }
    }

    private static function sign(array $data): string
    {
        return hash_hmac('sha256', json_encode($data, JSON_THROW_ON_ERROR), config('app.key'));
    }

    public function available(int $party): array
    {
        return CollectionSources::available($party);
    }

    public function validateInput(array $input): array
    {
        CollectionAccess::check(true);
        $data = Validator::make($input, [
            'date' => 'required|string|max:10',
            'reference' => 'nullable|string|max:80',
            'note' => 'nullable|string|max:500',
            'allocations' => 'required|array|list|min:1|max:100',
            'allocations.*' => 'required|array:sale_id,amount',
            'allocations.*.sale_id' => 'required|integer:strict|min:1|distinct',
            'allocations.*.amount' => 'required|integer:strict|between:1,'.Ledger::MAX_AMOUNT,
            'payments' => 'required|array|list|min:1|max:20',
            'payments.*' => 'required|array:method,amount,bank,ref,issuer,bankName,branch,series,serial,due,issued,verified,source_id',
            'payments.*.method' => 'required|string|in:cash,bank,terminal,cheque,voucher,received',
            'payments.*.amount' => 'required|integer:strict|between:1,'.Ledger::MAX_AMOUNT,
            'payments.*.source_id' => 'nullable|integer:strict|min:1',
            'payments.*.bank' => 'nullable|integer|min:1',
            'payments.*.ref' => 'nullable|string|max:64',
            'payments.*.issuer' => 'nullable|string|max:150',
            'payments.*.bankName' => 'nullable|string|max:100',
            'payments.*.branch' => 'nullable|string|max:100',
            'payments.*.series' => 'nullable|string|max:16',
            'payments.*.serial' => 'nullable|string|max:20',
            'payments.*.issued' => 'nullable|string|max:10',
            'payments.*.due' => 'nullable|string|max:10',
            'payments.*.verified' => 'nullable|boolean',
        ], [], [
            'date' => 'تاریخ تخصیص', 'reference' => 'مرجع وصول', 'note' => 'یادداشت وصول',
            'allocations' => 'فاکتورهای انتخابی', 'allocations.*' => 'ردیف فاکتور', 'allocations.*.sale_id' => 'شناسهٔ فاکتور', 'allocations.*.amount' => 'مبلغ تخصیص',
            'payments' => 'دریافت‌ها', 'payments.*' => 'ردیف دریافت', 'payments.*.method' => 'روش دریافت', 'payments.*.amount' => 'مبلغ دریافت',
            'payments.*.source_id' => 'شناسهٔ دریافت قبلی', 'payments.*.bank' => 'حساب بانکی یا پایانه', 'payments.*.ref' => 'کد پیگیری یا صیاد',
            'payments.*.issuer' => 'صادرکننده', 'payments.*.bankName' => 'بانک', 'payments.*.branch' => 'شعبه', 'payments.*.series' => 'سری چک',
            'payments.*.serial' => 'شماره چک', 'payments.*.issued' => 'تاریخ صدور', 'payments.*.due' => 'تاریخ سررسید', 'payments.*.verified' => 'تأیید صیاد',
        ])->validate();
        foreach ($data['payments'] as $payment) {
            $method = $payment['method'];
            $existing = in_array($method, ['voucher', 'received'], true);
            if ($existing) {
                abort_unless(CollectionAccess::canAllocateExisting(), 403);
            }
            if (in_array($method, ['cheque', 'received'], true)) {
                ChequeBook::access(true, true);
            } else {
                Treasury::access(true);
            }
            self::ensure($existing === isset($payment['source_id']), 'دریافت قبلی را از فهرست مجاز انتخاب کنید.');
        }
        $amount = array_sum(array_column($data['allocations'], 'amount'));
        self::ensure($amount <= Ledger::MAX_AMOUNT, 'جمع وصول در هر نوبت حداکثر یک تریلیون تومان است.');
        self::ensure($amount === array_sum(array_column($data['payments'], 'amount')), 'جمع دریافت‌ها باید با جمع مبالغ تخصیص به فاکتورها برابر باشد.');

        return $data;
    }

    public function preview(array $input): array
    {
        $data = $this->validateInput($input);
        $sales = $this->directory->eligible(array_column($data['allocations'], 'sale_id'));

        return $this->plan($data, $sales)['preview'];
    }

    private function plan(array $data, array $sales): array
    {
        $day = Ledger::parseDate($data['date'], 'date');
        $date = Ledger::jalali($day);
        self::ensure($day <= now('Asia/Tehran')->toDateString(), 'تاریخ وصول نمی‌تواند در آینده باشد.');
        $year = DB::table('accounting_years')->where('book_id', 1)->whereNull('closed_at')->where('starts_on', '<=', $day)->where('ends_on', '>=', $day)->value('id');
        self::ensure((bool) $year, 'برای تاریخ وصول سال مالی باز وجود ندارد.');
        $party = null;
        $allocations = [];
        foreach ($data['allocations'] as $allocation) {
            $sale = $sales[$allocation['sale_id']] ?? null;
            self::ensure($sale !== null, 'فاکتور انتخابی قابل تسویه نیست. سند فروش، دسترسی و وضعیت فاکتور را بررسی کنید.');
            $party ??= $sale['party_id'];
            self::ensure($sale['party_id'] === $party, 'همهٔ فاکتورها باید متعلق به یک طرف‌حساب باشند.');
            self::ensure($day >= $sale['date'], 'تاریخ وصول نباید پیش از تاریخ سند فروش باشد.');
            self::ensure($allocation['amount'] <= $sale['open'], 'مبلغ تخصیص از ماندهٔ فاکتور بیشتر است. مانده‌ها را تازه کنید.');
            $allocations[] = $allocation + Arr::only($sale, ['number', 'open']) + ['remaining' => $sale['open'] - $allocation['amount']];
        }
        $amount = array_sum(array_column($allocations, 'amount'));
        $description = count($allocations) === 1 ? 'وصول فاکتور فروش '.$allocations[0]['number'] : 'وصول '.count($allocations).' فاکتور فروش';
        $sources = CollectionSources::selected($party, $data['payments'], $day);
        $checks = $documents = $existing = $cash = $identities = [];
        $voucher = null;
        $reference = WorkspaceAccess::digits(trim($data['reference'] ?? ''));
        foreach ($data['payments'] as $i => $payment) {
            $method = $payment['method'];
            if (isset($sources[$i])) {
                $existing[] = Arr::only($sources[$i], ['method', 'source_id', 'number', 'date']) + ['amount' => $payment['amount']];
            } elseif ($method === 'cheque') {
                $cheque = ['kind' => 'in', 'purpose' => 'trade', 'party' => $party, 'amount' => $payment['amount'], 'format' => 'sayad',
                    'date' => $date, 'issued' => $payment['issued'] ?? $date, 'due' => $payment['due'] ?? null,
                    'issuer' => $payment['issuer'] ?? null, 'bank' => $payment['bankName'] ?? null, 'branch' => $payment['branch'] ?? null,
                    'series' => $payment['series'] ?? null, 'serial' => $payment['serial'] ?? null, 'sayad' => $payment['ref'] ?? null,
                    'location' => 'صندوق', 'note' => $description];
                $sayad = $this->cheques->registration($cheque)['sayad'];
                self::ensure(! empty($payment['verified']), 'ثبت و تأیید چک در صیاد را مستقلاً بررسی کنید.');
                self::ensure(! isset($identities[$sayad]), 'شناسهٔ صیاد در این وصول تکراری است.');
                $this->cheques->checkNewSayad($sayad);
                $identities[$sayad] = true;
                $checks[$i] = $cheque;
                $documents[] = $this->chequePreview($date, $party, $payment['amount']);
            } else {
                $cash[] = ['method' => $method, 'amount' => $payment['amount'], 'detail' => $method === 'cash' ? null : ($payment['bank'] ?? null), 'tracking' => $method === 'cash' ? null : ($payment['ref'] ?? null)];
            }
        }
        if ($cash) {
            $input = ['kind' => 'receipt', 'party' => $party, 'date' => $date, 'description' => $description, 'reference' => $reference, 'lines' => $cash];
            $plan = $this->treasury->plan($year, $input);
            $this->treasury->checkTracking($plan);
            $voucher = ['input' => $input, 'digest' => $plan->digest];
            array_unshift($documents, ['title' => 'رسید دریافت', 'lines' => self::display($plan->preview)]);
        }
        $preview = compact('amount', 'allocations', 'date', 'documents', 'existing') + ['party_id' => $party];
        $preview['digest'] = self::sign([auth()->id(), $data, $year, $sales, $preview, $sources, $voucher]);

        return compact('day', 'year', 'party', 'amount', 'reference', 'sources', 'checks', 'voucher', 'preview');
    }

    private static function display(array $lines): array
    {
        return array_map(fn ($line) => Arr::only($line, ['code', 'name', 'debit', 'credit']) + ['detail' => $line['party_name'] ?? $line['detail_name'] ?? null], $lines);
    }

    private function chequePreview(string $date, int $party, int $amount): array
    {
        $title = 'دریافت چک تجاری';
        $accounts = DB::table('accounting_accounts')->where('book_id', 1)->where('active', true)->where('level', 3)->where('kind', 'asset')
            ->whereIn('code', ['1201', '1202'])->get()->keyBy('code');
        self::ensure($accounts->count() === 2, 'معین‌های دریافتنی تجاری و اسناد دریافتنی را در کدینگ بررسی کنید.');
        $rows = [
            ['account_id' => $accounts['1202']->id, 'party_id' => $party, 'debit' => $amount],
            ['account_id' => $accounts['1201']->id, 'party_id' => $party, 'credit' => $amount],
        ];
        $lines = $this->ledger->review($date, $title, $rows, null);
        foreach ($lines as $k => $line) {
            $account = $accounts->firstWhere('id', $line['account_id']);
            $lines[$k] += ['code' => $account->code, 'name' => $account->name];
        }

        return ['title' => $title, 'lines' => self::display($lines)];
    }

    public function post(array $input, string $token, string $digest): int
    {
        $data = $this->validateInput($input);
        self::ensure(Str::isUuid($token) && (bool) preg_match('/^[0-9a-f]{64}$/D', $digest), 'شناسهٔ درخواست یا تأیید پیش‌نمایش معتبر نیست.');
        $fingerprint = self::sign([auth()->id(), $data]);

        return DB::transaction(function () use ($data, $token, $digest, $fingerprint) {
            DB::table('accounting_books')->where('id', 1)->lockForUpdate()->sole();
            $sales = $this->directory->eligible(array_column($data['allocations'], 'sale_id'), true);
            $previous = DB::table('accounting_collections')->where('token', $token)->first();
            if ($previous) {
                self::ensure($previous->user_id === auth()->id() && hash_equals($previous->fingerprint, $fingerprint)
                    && hash_equals($previous->digest, $digest), 'این درخواست با مشخصات دیگری ثبت شده است.');
                abort_unless(count($sales) === count($data['allocations']) && array_unique(array_column($sales, 'party_id')) === [$previous->party_id], 403);

                return $previous->id;
            }
            $plan = $this->plan($data, $sales);
            self::ensure(hash_equals($plan['preview']['digest'], $digest), 'ماندهٔ فاکتورها، دریافت یا تنظیمات دفتر تغییر کرده است. پیش‌نمایش جدید بگیرید.');
            $id = DB::table('accounting_collections')->insertGetId([
                'year_id' => $plan['year'], 'party_id' => $plan['party'], 'date' => $plan['day'], 'reference' => $plan['reference'] !== '' ? $plan['reference'] : null,
                'note' => filled($data['note'] ?? null) ? trim($data['note']) : null, 'amount' => $plan['amount'], 'user_id' => auth()->id(),
                'token' => $token, 'fingerprint' => $fingerprint, 'digest' => $digest, 'created_at' => now(),
            ]);
            $links = $this->registerPayments($plan, $data['payments'], $id);
            $this->allocate($id, $links, $sales, $data['allocations']);

            return $id;
        }, 5);
    }

    private function registerPayments(array $plan, array $payments, int $id): array
    {
        $links = [];
        $voucher = null;
        if ($receipt = $plan['voucher']) {
            $voucher = $this->treasury->save($plan['year'], $receipt['input'], (string) Str::uuid(), 0, $receipt['digest']);
        }
        foreach ($payments as $i => $payment) {
            $voucherId = $chequeId = null;
            if (isset($plan['sources'][$i])) {
                $source = $plan['sources'][$i];
                $journal = $source['journal_id'];
                if ($source['method'] === 'voucher') {
                    $voucherId = $source['source_id'];
                } else {
                    $chequeId = $source['source_id'];
                }
            } elseif (isset($plan['checks'][$i])) {
                $data = $plan['checks'][$i];
                $ch = $this->cheques->register($data, (string) Str::uuid());
                $reference = $plan['reference'] !== '' ? $plan['reference'] : 'وصول فروش '.$id;
                $input = ['date' => $data['date'], 'reference' => $reference, 'verified' => true, 'note' => $data['note']];
                $approval = $this->cheques->plan($ch->id, $ch->version, 'approve', $input);
                $token = (string) Str::uuid();
                $this->cheques->commit($ch->id, $ch->version, 'approve', $input, $token, $approval->digest);
                $journal = DB::table('accounting_cheque_events')->where('token', $token)->sole()->journal_id;
                $chequeId = $ch->id;
            } else {
                $voucherId = $voucher->id;
                $journal = $voucher->journal_id;
            }
            $links[] = ['amount' => $payment['amount'], 'journal_id' => $journal, 'voucher_id' => $voucherId, 'cheque_id' => $chequeId];
        }

        return $links;
    }

    /** Preserve both submitted orders. A bounced cheque releases only the amounts it actually funded. */
    private function allocate(int $id, array $links, array $sales, array $allocations): void
    {
        $i = 0;
        $rows = [];
        foreach ($allocations as $item) {
            $sale = $sales[$item['sale_id']];
            $left = $item['amount'];
            while ($left > 0) {
                $part = min($left, $links[$i]['amount']);
                // Cash, bank and terminal lines on a single receipt share the same journal.
                $key = $sale['sale_id'].':'.$links[$i]['journal_id'];
                $rows[$key] ??= ['collection_id' => $id, 'sale_id' => $sale['sale_id'], 'invoice_total' => $sale['total'], 'amount' => 0, 'created_at' => now()] + $links[$i];
                $rows[$key]['amount'] += $part;
                $left -= $part;
                $links[$i]['amount'] -= $part;
                if ($links[$i]['amount'] === 0) {
                    $i++;
                }
            }
        }
        foreach (array_chunk($rows, 50) as $chunk) {
            DB::table('accounting_collection_allocations')->insert($chunk);
        }
    }
}
