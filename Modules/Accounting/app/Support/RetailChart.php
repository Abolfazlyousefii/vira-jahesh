<?php

namespace Modules\Accounting\Support;

use Illuminate\Support\Facades\DB;

final class RetailChart
{
    public const KINDS = [
        'asset' => 'دارایی',
        'liability' => 'بدهی',
        'equity' => 'حقوق مالکانه',
        'revenue' => 'درآمد',
        'cost' => 'بهای تمام‌شده',
        'expense' => 'هزینه',
    ];

    public static function install(int $book): void
    {
        $groups = [
            '1' => ['asset', [
                '11' => ['نقد و بانک', ['1101' => 'صندوق', '1102' => 'بانک', '1103' => 'وجوه در راه کارت‌خوان']],
                '12' => ['مطالبات', ['1201' => 'حساب‌های دریافتنی', '1202' => 'اسناد دریافتنی', '1203' => 'پیش‌پرداخت تأمین‌کننده', '1204' => 'اسناد در جریان وصول', '1206' => 'اعتبار مالیات بر ارزش افزوده خرید']],
                '13' => ['موجودی کالا', ['1301' => 'موجودی کالای بازرگانی']],
            ]],
            '2' => ['liability', [
                '21' => ['بدهی جاری', ['2101' => 'حساب‌های پرداختنی', '2102' => 'اسناد پرداختنی', '2103' => 'پیش‌دریافت مشتری']],
                '22' => ['مالیات و عوارض', ['2201' => 'مالیات و عوارض پرداختنی']],
            ]],
            '3' => ['equity', ['30' => ['سرمایه و سود انباشته', ['3001' => 'سرمایه', '3002' => 'سود و زیان انباشته']]]],
            '4' => ['revenue', ['40' => ['فروش', ['4001' => 'درآمد فروش کالا', '4002' => 'برگشت و تخفیفات فروش']]]],
            '5' => ['cost', ['50' => ['بهای تمام‌شده فروش', ['5001' => 'بهای تمام‌شده کالای فروش‌رفته']]]],
            '6' => ['expense', ['60' => ['هزینه‌های عملیاتی', ['6001' => 'اجاره', '6002' => 'حمل و ارسال', '6003' => 'خدمات و ملزومات', '6004' => 'کارمزد بانکی']]]],
        ];
        foreach ($groups as $code => [$kind, $parents]) {
            $group = self::insert($book, (string) $code, self::KINDS[$kind], $kind, 1, null);
            foreach ($parents as $parentCode => [$name, $accounts]) {
                $parent = self::insert($book, (string) $parentCode, $name, $kind, 2, $group);
                foreach ($accounts as $accountCode => $accountName) {
                    $requiresParty = in_array($accountCode, [1201, 1202, 1203, 1204, 2101, 2102, 2103], true);
                    self::insert($book, (string) $accountCode, $accountName, $kind, 3, $parent, $requiresParty);
                }
            }
        }
    }

    private static function insert(int $book, string $code, string $name, string $kind, int $level, ?int $parent, bool $partyRequired = false): int
    {
        return DB::table('accounting_accounts')->insertGetId([
            'book_id' => $book, 'code' => $code, 'name' => $name, 'kind' => $kind, 'level' => $level,
            'parent_id' => $parent, 'party_required' => $partyRequired,
        ]);
    }
}
