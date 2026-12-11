<?php

namespace Modules\Catalog\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class Gtin implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $value = (string) $value;
        if (! preg_match('/^(?:[0-9]{8}|[0-9]{12,14})$/', $value)) {
            $fail('GTIN باید ۸، ۱۲، ۱۳ یا ۱۴ رقم باشد.');

            return;
        }
        $body = substr($value, 0, -1);
        $sum = 0;
        foreach (array_reverse(str_split($body)) as $i => $digit) {
            $sum += (int) $digit * ($i % 2 === 0 ? 3 : 1);
        }
        if ((10 - $sum % 10) % 10 !== (int) substr($value, -1)) {
            $fail('رقم کنترل GTIN معتبر نیست.');
        }
    }
}
