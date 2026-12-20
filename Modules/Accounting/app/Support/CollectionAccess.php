<?php

namespace Modules\Accounting\Support;

use App\Support\ModuleAccess;
use Modules\Core\Support\SalesResponsibilityAccess;
use Modules\Core\Support\WorkspaceAccess;

final class CollectionAccess
{
    public static function visible(): bool
    {
        $modules = app(ModuleAccess::class);
        $user = auth()->user();

        return $user?->is_active && $modules->available('Accounting') && $modules->available('Sales')
            && $user->can(['panel.access', 'accounting.view', 'sales.view', 'accounting-collections.view']);
    }

    public static function canWrite(): bool
    {
        return self::visible() && auth()->user()->can(['accounting.manage', 'accounting-posting.manage', 'accounting-collections.manage']);
    }

    /** Unassigned receipts belong to the party as a whole, not a particular salesperson. */
    public static function canAllocateExisting(): bool
    {
        return self::canWrite() && app(SalesResponsibilityAccess::class)->employeeIds() === null;
    }

    public static function check(bool $write = false): void
    {
        AccountingAccess::check('accounting-collections.view');
        WorkspaceAccess::check('Sales', 'sales.view');
        abort_if($write && ! self::canWrite(), 403);
    }
}
