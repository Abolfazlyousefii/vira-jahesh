<x-layouts.print title="چاپ لیست فاکتورها" heading="لیست فاکتورهای فروش" :back-url="route('panel.sales')" back-label="بازگشت به آرشیو" :landscape="true">
<p class="vp-summary">{{ number_format($count) }} فاکتور · {{ $filtered ? 'نتایج فیلترشده' : 'همه نتایج مجاز' }} · مبالغ به تومان</p>
<div class="vp-scroll"><table><thead><tr><th>شماره / تاریخ</th><th>مشتری</th><th>ثبت‌کننده</th><th>وضعیت / کانال</th><th>مبلغ کل</th><th>دریافت اولیه / مانده</th><th>بازپرداخت مرجوعی</th></tr></thead><tbody>
@forelse($sales as $sale)<tr><td>{{ $sale->invoice_number }}<small>{{ \Morilog\Jalali\Jalalian::fromCarbon($sale->created_at->timezone('Asia/Tehran'))->format('Y/m/d H:i') }}</small></td><td>{{ $sale->customer_name }}</td><td>{{ $sale->issuer?->name ?? 'کاربر حذف‌شده' }}<small>فروشنده زمان صدور: {{ $sale->issuance_seller_name }}</small></td><td>{{ $sale->payment_status }}<small>{{ $sale->channel === 'pos' ? 'صندوق حضوری' : 'فروش مستقیم' }}</small></td><td>{{ number_format($sale->total_toman) }}</td><td>{{ number_format($sale->received_toman) }}<small>مانده: {{ number_format($sale->balance_toman) }}</small></td><td>{{ number_format($sale->refunded_toman ?? 0) }}</td></tr>
@empty<tr><td colspan="7">فاکتوری با این فیلترها پیدا نشد.</td></tr>@endforelse
</tbody></table></div><p class="vp-note">دریافت اولیه پیش از بازپرداخت مرجوعی است. این لیست سند مالیاتی الکترونیکی نیست.</p>
</x-layouts.print>
