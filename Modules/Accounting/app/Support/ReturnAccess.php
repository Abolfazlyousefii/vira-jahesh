<?php

namespace Modules\Accounting\Support;

use App\Support\ModuleAccess;
use Modules\Accounting\Actions\PurchaseBook;

final class ReturnAccess
{
    public static function visible(string $side): bool
    {
        if ($side === 'sale') {
            return CollectionAccess::visible();
        }
        $user = auth()->user();
        $modules = app(ModuleAccess::class);

        return $side === 'purchase' && $user?->is_active && $modules->available('Accounting')
            && $modules->available('Inventory') && $user->can(['panel.access', 'inventory.view', 'accounting.view', 'accounting-purchases.view']);
    }

    public static function canWrite(string $side): bool
    {
        if ($side === 'sale') {
            return CollectionAccess::canWrite();
        }

        return self::visible($side) && ValuationAccess::visible()
            && auth()->user()->can(['accounting-purchases.manage', 'accounting.manage', 'accounting-posting.manage', 'inventory.manage']);
    }

    public static function check(string $side, bool $write = false): void
    {
        if ($side === 'sale') {
            CollectionAccess::check($write);

            return;
        }

        abort_unless($side === 'purchase', 404);
        PurchaseBook::access($write, $write);
        abort_if($write && ! self::canWrite($side), 403);
    }
}
