<?php

namespace Modules\Accounting\Support;

use Modules\Core\Support\WorkspaceAccess;

final class AccountingAccess
{
    public const SECTIONS = [
        'accounting' => 'دفتر حسابداری و پیش‌نویس',
        'accounting-posting' => 'ثبت قطعی و اصلاح سند',
        'accounting-settings' => 'سال مالی و کدینگ',
    ];

    public static function check(string $permission = 'accounting.view'): void
    {
        WorkspaceAccess::check('Accounting', 'accounting.view');
        abort_unless(auth()->user()->can($permission), 403);
    }
}
