<?php

namespace Modules\Sales\Actions;

use App\Support\TabularWorkbook;
use Illuminate\Database\Eloquent\Builder;
use Morilog\Jalali\Jalalian;

final class InvoiceArchiveWorkbook
{
    public function create(Builder $query): string
    {
        return app(TabularWorkbook::class)->create('فاکتورها', ['شماره فاکتور', 'شناسه سابق', 'تاریخ تهران', 'مشتری', 'ثبت‌کننده', 'کانال', 'وضعیت', 'مبلغ کل ـ تومان', 'دریافت اولیه ـ تومان', 'ماندهٔ اولیه ـ تومان', 'مبلغ مرجوعی ـ تومان', 'فروشنده زمان صدور', 'تیم زمان صدور', 'مسئول جاری', 'اثر مرجوعی'], $this->rows($query), 'تعداد فاکتورها برای یک فایل اکسل زیاد است؛ فیلتر را محدود کنید.', [[1, 3, 23], [4, 5, 30], [6, 15, 24]]);
    }

    private function rows(Builder $query): iterable
    {
        foreach ($query->lazy(200) as $sale) {
            yield [$sale->invoice_number, (string) $sale->id,
                Jalalian::fromCarbon($sale->created_at->timezone('Asia/Tehran'))->format('Y/m/d H:i'),
                $sale->customer_name, $sale->issuer?->name ?? 'کاربر حذف‌شده', $sale->channel === 'pos' ? 'صندوق' : 'مستقیم', $sale->balance_toman > 0 ? 'قطعی ـ شرایطی' : 'قطعی ـ تسویه‌شده',
                (int) $sale->total_toman, $sale->received_toman, $sale->balance_toman, (int) ($sale->refunded_toman ?? 0), $sale->issuance_seller_name, $sale->issuance_attribution['organization_unit_name'] ?? 'ثبت نشده', $sale->assignedEmployee?->name ?? 'بدون مسئول',
                $sale->refunded_toman ? ($sale->payment_method === 'terms' ? 'کاهش بدهی' : 'بازپرداخت') : ''];
        }
    }
}
