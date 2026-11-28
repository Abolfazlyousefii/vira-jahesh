<?php

namespace Modules\Core\Support;

final class IranianMobile
{
    public static function normalize(string $value): string
    {
        $digits = WorkspaceAccess::digits($value);
        $digits = preg_replace('/\D+/', '', $digits) ?? '';

        if (str_starts_with($digits, '0098')) {
            $digits = '0'.substr($digits, 4);
        } elseif (str_starts_with($digits, '98') && strlen($digits) === 12) {
            $digits = '0'.substr($digits, 2);
        } elseif (strlen($digits) === 10 && str_starts_with($digits, '9')) {
            $digits = '0'.$digits;
        }

        return $digits;
    }

    public static function isValid(string $phone): bool
    {
        return preg_match('/^09[0-9]{9}$/', $phone) === 1;
    }
}
