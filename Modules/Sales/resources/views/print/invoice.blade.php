<x-layouts.print :title="'فاکتور '.$sale->invoice_number" heading="فاکتور فروش" print-label="چاپ فاکتور" :number="$sale->invoice_number" :date="\Morilog\Jalali\Jalalian::fromCarbon($sale->created_at->copy()->timezone('Asia/Tehran'))->format('Y/m/d H:i')" :back-url="route('panel.sales.show', $sale->id)" back-label="بازگشت به فاکتور">
    <section class="vp-meta" aria-label="مشخصات فاکتور">
        <p><strong>مشتری:</strong> {{ $sale->customer_name }}</p><p><strong>ثبت‌کننده:</strong> {{ $sale->issuer?->name ?? 'کاربر حذف‌شده' }}</p>
        <p><strong>فروشنده زمان صدور:</strong> {{ $sale->issuance_seller_name }}</p><p><strong>مسئول جاری:</strong> {{ $sale->assignedEmployee?->name ?? 'بدون مسئول' }}</p>
        <p><strong>وضعیت:</strong> {{ $sale->payment_status }}</p><p><strong>روش پرداخت:</strong> {{ $sale->payment_label }}</p>
    </section>
    <div class="vp-scroll"><table><thead><tr><th scope="col" class="vp-row-number">ردیف</th><th scope="col">شرح کالا / کد</th><th scope="col">تعداد</th><th scope="col">فی ـ تومان</th><th scope="col">جمع ـ تومان</th></tr></thead><tbody>
        @foreach($sale->items as $line)<tr><td class="vp-row-number">{{ $loop->iteration }}</td><td>{{ $line->name }}<small><bdi>{{ $line->sku }}</bdi>@if($line->returned_quantity) · مرجوع‌شده: {{ $line->returned_quantity }}@endif</small></td><td>{{ $line->quantity }}</td><td><bdi class="vp-amount">{{ number_format($line->unit_price_toman) }}</bdi></td><td><bdi class="vp-amount">{{ number_format($line->unit_price_toman * $line->quantity) }}</bdi></td></tr>@endforeach
    </tbody></table></div>
    <section class="vp-totals" aria-label="جمع مبالغ به تومان">
        <p><span>مبلغ کل</span><strong><bdi>{{ number_format($sale->total_toman) }}</bdi> تومان</strong></p>
        <p><span>دریافت‌شدهٔ اولیه</span><span><bdi>{{ number_format($sale->received_toman) }}</bdi> تومان</span></p>
        <p><span>ماندهٔ زمان صدور</span><strong><bdi>{{ number_format($sale->balance_toman) }}</bdi> تومان</strong></p>
        @php
            $refunds = $sale->items->flatMap->returns->sum('refund_toman');
        @endphp
        @if($refunds)<p><span>{{ $sale->payment_method === 'terms' ? 'کاهش بدهی بابت مرجوعی' : 'بازپرداخت مرجوعی' }}</span><span><bdi>{{ number_format($refunds) }}</bdi> تومان</span></p><p><span>خالص پس از مرجوعی</span><strong><bdi>{{ number_format($sale->total_toman - $refunds) }}</bdi> تومان</strong></p>@endif
    </section>
    @if($sale->payment_terms_note)<p class="vp-note"><strong>شرایط پرداخت:</strong> {{ $sale->payment_terms_note }}</p>@endif
    @if($sale->invoice_note)<p class="vp-note"><strong>توضیحات:</strong> {{ $sale->invoice_note }}</p>@endif
    @if($sale->visit_location)<p class="vp-note"><strong>محل مراجعه:</strong> {{ $sale->visit_location['name'] ?? '' }} · {{ $sale->visit_location['address'] ?? '' }}</p>@endif
    <x-print.signatures :labels="['امضای فروشنده', 'امضای مشتری']" />
    <p class="vp-note">مبالغ به تومان است. این برگه سابقهٔ فروش ثبت‌شده است؛ سند مالیاتی الکترونیکی نیست.</p>
</x-layouts.print>
