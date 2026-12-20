<?php

namespace Modules\Accounting\Support;

use Modules\Core\Support\WorkspaceAccess;

final class AccountingAccess
{
    public const SECTIONS = [
        'accounting' => 'دفتر حسابداری و پیش‌نویس',
        'accounting-posting' => 'ثبت قطعی و اصلاح سند',
        'accounting-treasury' => 'خزانه‌داری و دریافت و پرداخت',
        'accounting-cheques' => 'مدیریت چک‌ها',
        'accounting-collections' => 'مطالبات و تسویه فروش',
        'accounting-purchases' => 'خرید و تأمین‌کنندگان',
        'accounting-valuation' => 'ارزش‌گذاری موجودی و بهای فروش',
        'accounting-expenses' => 'هزینه‌ها و تنخواه',
        'accounting-settings' => 'سال مالی و کدینگ',
    ];

    public static function check(string $permission = 'accounting.view'): void
    {
        WorkspaceAccess::check('Accounting', 'accounting.view');
        abort_unless(auth()->user()->can($permission), 403);
    }
}
