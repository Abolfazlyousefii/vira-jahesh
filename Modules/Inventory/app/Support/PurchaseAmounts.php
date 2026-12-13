<?php

namespace Modules\Inventory\Support;

final class PurchaseAmounts
{
    public const MAX_TOTAL = 9_000_000_000_000_000;

    public const FIELDS = [
        'discount_toman' => 'تخفیف کل',
        'shipping_toman' => 'کرایه حمل',
        'tax_toman' => 'مالیات',
    ];

    public static function subtotal(array $lines): ?int
    {
        if ($lines === []) {
            return null;
        }
        $subtotal = 0;
        foreach ($lines as $line) {
            $quantity = self::integer($line['quantity'] ?? null, 1_000_000);
            $cost = self::integer($line['unit_cost_toman'] ?? null, 1_000_000_000_000);
            if (! $quantity || $cost === null || $cost > intdiv(self::MAX_TOTAL - $subtotal, $quantity)) {
                return null;
            }
            $subtotal += $quantity * $cost;
        }

        return $subtotal;
    }

    public static function breakdown(array $lines, array $amounts): array
    {
        $subtotal = self::subtotal($lines);
        $result = ['subtotal_toman' => $subtotal, 'total_toman' => null];
        foreach (array_keys(self::FIELDS) as $key) {
            $result[$key] = self::integer($amounts[$key] ?? 0, self::MAX_TOTAL);
        }
        if ($subtotal === null || $result['discount_toman'] === null || $result['shipping_toman'] === null
            || $result['tax_toman'] === null || $result['discount_toman'] > $subtotal) {
            return $result;
        }
        $total = $subtotal - $result['discount_toman'] + $result['shipping_toman'] + $result['tax_toman'];
        $result['total_toman'] = $total <= self::MAX_TOTAL ? $total : null;

        return $result;
    }

    private static function integer(mixed $value, int $max): ?int
    {
        if ((! is_int($value) && ! is_string($value)) || ! ctype_digit((string) $value)) {
            return null;
        }
        $value = (int) $value;

        return $value <= $max ? $value : null;
    }
}
