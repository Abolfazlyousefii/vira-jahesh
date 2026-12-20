<?php

namespace Modules\Accounting\Actions;

use Brick\Math\BigInteger;
use Brick\Math\RoundingMode;
use Illuminate\Validation\ValidationException;

/** Preserve whole tomans end-to-end, including JSON consumed by the ERP panel. */
final class ValuationMath
{
    private const LIMIT = 9_007_199_254_740_991;

    public static function bounded(int $value): int
    {
        if ($value > self::LIMIT || $value < -self::LIMIT) {
            throw ValidationException::withMessages(['valuation' => 'مبلغ از دامنهٔ دقیق گزارش ارزش‌گذاری بیشتر است. مبالغ مبنا را بررسی کنید.']);
        }

        return $value;
    }

    public static function amount(int $qty, int $unit): int
    {
        if ($qty <= 0 || $unit < 0 || $unit > intdiv(self::LIMIT, $qty)) {
            throw ValidationException::withMessages(['valuation' => 'تعداد یا مبلغ گردش انبار در دامنهٔ مجاز ارزش‌گذاری نیست.']);
        }

        return $qty * $unit;
    }

    /** Round only the allocated amount. The undistributed remainder stays in the source pool. */
    public static function share(int $value, int $total, int $part): int
    {
        if ($total <= 0 || $part < 0 || $part > $total || $value < 0) {
            throw ValidationException::withMessages(['valuation' => 'تعداد یا سهم محاسبه‌شده با ماندهٔ مبنا سازگار نیست.']);
        }
        if ($total === $part) {
            return self::bounded($value);
        }
        if ($part === 0 || $value === 0) {
            return 0;
        }

        $half = intdiv($total, 2);
        if ($part <= intdiv(PHP_INT_MAX - $half, $value)) {
            return self::bounded(intdiv($value * $part + $half, $total));
        }

        return self::bounded(BigInteger::of($value)->multipliedBy($part)->dividedBy($total, RoundingMode::HalfUp)->toInt());
    }
}
