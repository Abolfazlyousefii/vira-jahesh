<x-layouts.print title="پیش‌فاکتور {{ $document->number }}" heading="پیش‌فاکتور فروش" :number="$document->number"
    :date="\Morilog\Jalali\Jalalian::fromCarbon($document->created_at->timezone('Asia/Tehran'))->format('Y/m/d H:i')"
    :back-url="$backUrl" back-label="بازگشت به پیش‌فاکتورها">
    <section class="vp-meta">
        <p><strong>مشتری</strong> {{ $document->customer_name }}</p>
        <p><strong>انبار</strong> {{ $document->warehouse_name }}</p>
        <p><strong>روش پرداخت پیشنهادی</strong> {{ $document->payment_label }}</p>
        <p><strong>وضعیت</strong> {{ \Modules\Sales\Models\Proforma::LABELS[$document->current_status] }}</p>
    </section>
    <div class="vp-scroll">
        <table>
            <thead><tr><th scope="col">ردیف</th><th scope="col">کالا و تنوع</th><th scope="col">مقدار</th><th scope="col">فی · تومان</th><th scope="col">جمع · تومان</th></tr></thead>
            <tbody>
                @forelse($document->lines as $line)
                    <tr><td>{{ $loop->iteration }}</td><td>{{ $line['name'] }}<small>{{ $line['variant'] }} <bdi>{{ $line['sku'] }}</bdi></small></td>
                        <td>{{ number_format($line['quantity']) }} {{ $line['unit'] }}</td><td>{{ number_format($line['unit_price_toman']) }}</td>
                        <td>{{ number_format($line['quantity'] * $line['unit_price_toman']) }}</td></tr>
                @empty
                    <tr><td colspan="5">قلمی ثبت نشده است.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="vp-meta">
        <p><strong>جمع پیش‌فاکتور</strong> {{ number_format($document->total_toman) }} تومان</p>
        @if($document->details['terms_note'] ?? null)<p><strong>شرایط پرداخت</strong> {{ $document->details['terms_note'] }}</p>@endif
        @if($document->details['note'] ?? null)<p><strong>توضیحات</strong> {{ $document->details['note'] }}</p>@endif
    </div>
</x-layouts.print>
