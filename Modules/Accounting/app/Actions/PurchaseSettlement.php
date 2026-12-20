<?php

namespace Modules\Accounting\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class PurchaseSettlement
{
    public function __construct(private Treasury $treasury, private ChequeBook $cheques, private Ledger $ledger) {}

    public static function authorize(array $payments): void
    {
        foreach ($payments as $p) {
            if (($p['method'] ?? null) === 'cheque') {
                ChequeBook::access(true, true);
            } else {
                Treasury::access(true);
            }
        }
    }

    public function prepare(array $payments, array $purchase, string $date, int $open): array
    {
        $cash = $checks = $documents = [];
        $amount = 0;
        $treasury = null;
        if (! $payments) {
            return compact('amount', 'documents', 'checks', 'treasury');
        }
        self::authorize($payments);
        $day = Ledger::parseDate($date, 'paymentDate');
        PurchaseBook::ensure($day >= $purchase['date'] && $day <= now('Asia/Tehran')->toDateString(), 'تاریخ پرداخت باید از تاریخ فاکتور تا امروز باشد.');
        $year = DB::table('accounting_years')->where('book_id', 1)->whereNull('closed_at')->where('starts_on', '<=', $day)->where('ends_on', '>=', $day)->value('id');
        PurchaseBook::ensure((bool) $year, 'برای تاریخ پرداخت سال مالی باز وجود ندارد.');
        $party = $purchase['party_id'];
        $description = 'پرداخت فاکتور خرید '.$purchase['reference'];
        foreach ($payments as $payment) {
            $method = $payment['method'];
            $value = (int) $payment['amount'];
            $amount += $value;
            PurchaseBook::ensure($amount <= $open, 'جمع پرداخت‌ها از ماندهٔ این فاکتور بیشتر است.');
            if ($method !== 'cheque') {
                $cash[] = ['method' => $method, 'amount' => $value, 'detail' => $method === 'bank' ? $payment['bank'] ?? null : null, 'tracking' => $method === 'bank' ? $payment['ref'] ?? null : null];

                continue;
            }
            $data = ['kind' => 'out', 'purpose' => 'trade', 'party' => $party, 'amount' => $value, 'format' => 'sayad',
                'date' => $date, 'issued' => $payment['issued'] ?? $date, 'due' => $payment['due'] ?? null, 'account' => $payment['bank'] ?? null,
                'issuer' => $payment['issuer'] ?? null, 'bank' => $payment['bankName'] ?? null, 'branch' => $payment['branch'] ?? null,
                'series' => $payment['series'] ?? null, 'serial' => $payment['serial'] ?? null, 'sayad' => $payment['ref'] ?? null,
                'location' => 'تحویل به تأمین‌کننده', 'note' => $description];
            $sayad = $this->cheques->registration($data)['sayad'];
            PurchaseBook::ensure(! empty($payment['verified']), 'ثبت و تأیید چک در صیاد را مستقلاً بررسی و تأیید کنید.');
            PurchaseBook::ensure(ChequeBook::banks()->has($data['account']), 'حساب بانکی چک معتبر نیست.');
            PurchaseBook::ensure(! isset($checks[$sayad]), 'شناسهٔ صیاد در این پرداخت تکراری است.');
            $this->cheques->checkNewSayad($sayad);
            $checks[$sayad] = $data;
            $documents[] = PurchaseBook::journalPreview('تحویل چک پرداختی', $date, $party, ['2101' => $value, '2102' => -$value]);
        }
        if ($cash) {
            $input = ['kind' => 'payment', 'party' => $party, 'date' => $date, 'description' => $description, 'reference' => $purchase['reference'], 'lines' => $cash];
            $plan = $this->treasury->plan($year, $input);
            $this->treasury->checkTracking($plan);
            $treasury = compact('year', 'input') + ['rule' => $plan->rule->id, 'fingerprint' => $plan->fingerprint];
            $documents[] = ['title' => 'اعلامیه پرداخت', 'lines' => $plan->preview];
        }

        return compact('amount', 'documents', 'checks', 'treasury', 'day', 'year');
    }

    public function apply(int $id, array $plan): void
    {
        if (! $plan['amount']) {
            return;
        }
        abort_unless(DB::transactionLevel() > 0, 422);
        $link = ['purchase_id' => $id, 'date' => $plan['day']];
        if ($t = $plan['treasury']) {
            // The invoice has just credited the supplier. Refresh the Treasury balance under the same book lock.
            $next = $this->treasury->plan($t['year'], $t['input']);
            PurchaseBook::ensure(hash_equals($t['fingerprint'], $next->fingerprint), 'اطلاعات خزانه تغییر کرد. دوباره بررسی کنید.');
            $voucher = $this->treasury->save($t['year'], $t['input'], (string) Str::uuid(), 0, $next->digest);
            DB::table('accounting_purchase_payments')->insert($link + ['voucher_id' => $voucher->id, 'journal_id' => $voucher->journal_id, 'amount' => $voucher->amount]);
        }
        foreach ($plan['checks'] as $data) {
            $ch = $this->cheques->register($data, (string) Str::uuid());
            $input = ['date' => $data['date'], 'reference' => PurchaseBook::number($id), 'verified' => true, 'note' => $data['note']];
            $check = $this->cheques->plan($ch->id, $ch->version, 'approve', $input);
            $token = (string) Str::uuid();
            $this->cheques->commit($ch->id, $ch->version, 'approve', $input, $token, $check->digest);
            $journal = DB::table('accounting_cheque_events')->where('token', $token)->value('journal_id');
            DB::table('accounting_purchase_payments')->insert($link + ['cheque_id' => $ch->id, 'journal_id' => $journal, 'amount' => $ch->amount]);
        }
    }

    public static function releaseVoucher(int $journal): void
    {
        $row = DB::table('accounting_purchase_payments')->where('journal_id', $journal)->whereNotNull('voucher_id')->whereNull('released_at')->first();
        if ($row) {
            self::change($row, false, 'اصلاح پرداخت در خزانه');
        }
    }

    public static function syncCheque(object $ch): void
    {
        if ($ch->kind !== 'out') {
            return;
        }
        $row = DB::table('accounting_purchase_payments')->where('cheque_id', $ch->id)->first();
        if (! $row) {
            return;
        }
        $active = in_array($ch->state, ['issued', 'cleared'], true);
        if ($active === ($row->released_at === null)) {
            return;
        }
        self::change($row, $active, 'وضعیت چک '.ChequeBook::number($ch->id).' · '.ChequeBook::STATES[$ch->state]);
    }

    private static function change(object $row, bool $active, string $reason): void
    {
        $query = DB::table('accounting_purchases')->where('id', $row->purchase_id);
        $invoice = $query->lockForUpdate()->sole();
        $paid = $invoice->paid + ($active ? $row->amount : -$row->amount);
        PurchaseBook::ensure($paid >= 0 && (! $active || $paid <= $invoice->total - $invoice->returned), 'این عملیات باعث اضافه‌پرداخت فاکتور خرید می‌شود. تسویه را بررسی کنید.');
        $query->update(['paid' => $paid, 'version' => $invoice->version + 1, 'updated_at' => now()]);
        DB::table('accounting_purchase_payments')->where('id', $row->id)->update(['released_at' => $active ? null : now()]);
        PurchaseBook::log($invoice->id, $reason, (string) Str::uuid());
    }
}
