<?php

namespace Modules\Accounting\Support;

use App\Support\ModuleAccess;
use Modules\Core\Support\SalesResponsibilityAccess;
use Modules\Core\Support\WorkspaceAccess;

final class ValuationAccess
{
    // One valuation reconciles the entire book, even when the presentation is filtered.
    public static function visible(): bool
    {
        $modules = app(ModuleAccess::class);
        $user = auth()->user();

        return $user?->is_active && $user->can('panel.access') && $user->can('accounting.view')
            && $user->can('accounting-valuation.view') && $user->can('inventory.view') && $user->can('sales.view')
            && $modules->available('Accounting') && $modules->available('Inventory') && $modules->available('Sales')
            && app(SalesResponsibilityAccess::class)->employeeIds() === null;
    }

    public static function canWrite(): bool
    {
        return self::visible() && auth()->user()->can('accounting.manage')
            && auth()->user()->can('accounting-posting.manage') && auth()->user()->can('accounting-valuation.manage');
    }

    public static function check(bool $write = false): void
    {
        AccountingAccess::check('accounting-valuation.view');
        WorkspaceAccess::check('Inventory', 'inventory.view');
        WorkspaceAccess::check('Sales', 'sales.view');
        abort_unless($write ? self::canWrite() : self::visible(), 403);
    }
}
