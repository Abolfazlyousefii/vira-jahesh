<?php

namespace Modules\Accounting\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Core\Support\WorkspaceAccess;
use stdClass;

/** Normalize statement data once for both the preview and the locked confirmation. */
final class BankStatement
{
    private static function check(bool $valid, string $message): void
    {
        if (! $valid) {
            throw ValidationException::withMessages(['statement' => $message]);
        }
    }

    private static function identity(string $text): string
    {
        return mb_strtolower(preg_replace('/[\s\x{200C}\x{200E}\x{200F}]+/u', '', strtr(WorkspaceAccess::digits($text), ['ك' => 'ک', 'ي' => 'ی'])));
    }

    public static function plan(stdClass $period, string $fund, string $name, array $data): array
    {
        Treasury::access(true);
        $items = $data['rows'] ?? null;
        self::check(is_array($items) && array_is_list($items) && count($items) >= 1 && count($items) <= 500, 'هر صورتحساب باید بین ۱ تا ۵۰۰ ردیف داشته باشد.');
        $opening = $data['opening'] ?? null;
        $closing = $data['closing'] ?? null;
        self::check(($opening === null && $closing === null) || (is_int($opening) && is_int($closing)
            && abs($opening) <= 9_007_199_254_740_991 && abs($closing) <= 9_007_199_254_740_991), 'ماندهٔ ابتدا و پایان را با هم و به تومان صحیح وارد کنید.');
        $today = now('Asia/Tehran')->toDateString();
        $incoming = $outgoing = 0;
        $rows = $records = [];
        foreach ($items as $i => $item) {
            $label = 'ردیف '.($i + 1).'؛ ';
            self::check(is_array($item) && is_string($item['date'] ?? null) && is_string($item['reference'] ?? '') && is_string($item['description'] ?? ''), $label.'ساختار ردیف معتبر نیست.');
            $amount = $item['amount'] ?? null;
            self::check(is_int($amount) && $amount !== 0 && abs($amount) <= Ledger::MAX_AMOUNT, $label.'مبلغ باید عدد صحیح غیرصفر تا یک تریلیون تومان باشد.');
            $date = Ledger::parseDate($item['date'], 'statement');
            self::check($date >= $period->starts_on && $date <= $period->ends_on && $date <= $today, $label.'تاریخ باید در سال مالی انتخابی و حداکثر امروز باشد.');
            $reference = WorkspaceAccess::digits($item['reference'] ?? '');
            $description = trim($item['description'] ?? '');
            self::check(mb_strlen($reference) <= 100 && mb_strlen($description) <= 255, $label.'حد مجاز برای پیگیری ۱۰۰ و برای شرح ۲۵۵ نویسه است.');

            // A changed description or amount must not allow the same bank trace a second time.
            $trace = self::identity($reference);
            $identity = $trace !== '' ? ['trace', $trace, $amount > 0] : ['unreferenced', $amount, self::identity($description)];
            $fingerprint = hash('sha256', json_encode([$period->id, $fund, $date, $identity], JSON_THROW_ON_ERROR));
            self::check(! isset($records[$fingerprint]), $label.'گردش در همین صورتحساب تکرار شده است.');
            $records[$fingerprint] = compact('date', 'amount', 'reference', 'description', 'fingerprint');
            $rows[] = ['date' => Ledger::jalali($date)] + compact('amount', 'reference', 'description');
            $incoming += max(0, $amount);
            $outgoing += max(0, -$amount);
        }
        $count = count($rows);
        $total = $incoming - $outgoing;
        self::check($opening === null || $opening + $total === $closing, 'ماندهٔ ابتدا به‌اضافهٔ خالص گردش با ماندهٔ پایان برابر نیست.');
        $digest = hash('sha256', json_encode([auth()->id(), $period->id, $fund, $name, $rows, $opening, $closing], JSON_THROW_ON_ERROR));
        $preview = compact('digest', 'rows', 'opening', 'closing', 'count', 'incoming', 'outgoing', 'total');

        return compact('preview', 'records');
    }

    public static function checkOverlap(array $records): void
    {
        Treasury::access(true);
        $fingerprint = DB::table('accounting_statement_rows')->where('active', true)
            ->whereIn('fingerprint', array_keys($records))->value('fingerprint');
        if ($fingerprint) {
            $line = array_search($fingerprint, array_keys($records), true) + 1;
            self::check(false, 'ردیف '.$line.' قبلاً وارد شده است. ردیف‌های تکراری را از صورتحساب حذف کنید.');
        }
    }
}
