<x-layouts.print title="برگهٔ جمع‌آوری فاکتور {{ $order->sale->invoice_number }}" heading="برگهٔ جمع‌آوری فاکتور" :number="$order->sale->invoice_number"
    :date="\Morilog\Jalali\Jalalian::fromCarbon($order->sale->created_at->timezone('Asia/Tehran'))->format('Y/m/d H:i')"
    :back-url="route('panel.fulfillment.picking', ['order' => $order->id])" back-label="بازگشت به جمع‌آوری">
    <section class="vp-meta">
        <p><strong>انبار</strong> {{ $order->sale->warehouse->name }}</p>
        <p><strong>مشتری</strong> {{ $order->sale->customer_name }}</p>
    </section>
    <div class="vp-scroll">
        <table>
            <thead><tr><th scope="col">ردیف</th><th scope="col">کالا و تنوع</th><th scope="col">کد / بارکد</th><th scope="col">درخواستی</th><th scope="col">جمع‌شده</th></tr></thead>
            <tbody>
                @foreach($order->lines as $line)
                    <tr><td>{{ $loop->iteration }}</td><td>{{ $line->item->name }}<small>{{ $line->variant }}</small></td>
                        <td><bdi>{{ $line->item->sku }}</bdi>@if($line->barcode)<small><bdi>{{ $line->barcode }}</bdi></small>@endif</td>
                        <td>{{ number_format($line->item->quantity) }} {{ $line->unit }}</td><td>{{ number_format($line->picked) }}</td></tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <x-print.signatures :labels="['مسئول جمع‌آوری', 'تحویل‌گیرنده']" />
</x-layouts.print>
