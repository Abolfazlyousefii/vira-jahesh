@php
    $heading = $result ? 'صورت‌جلسهٔ انبارگردانی' : ($round === 1 ? 'برگهٔ شمارش اول' : 'برگهٔ بازشماری');
    $date = \Morilog\Jalali\Jalalian::fromCarbon($session->created_at->copy()->timezone('Asia/Tehran'))->format('Y/m/d H:i');
@endphp
<x-layouts.print :title="$heading" :number="$session->number" :date="$date" :back-url="route('panel.inventory.stocktakes.show', $session)" :landscape="$result">
    <dl class="vp-meta">
        <div><dt>جلسه</dt><dd>{{ $session->title }}</dd></div>
        <div><dt>انبار</dt><dd>{{ $session->warehouse_name }}</dd></div>
        <div><dt>محدوده</dt><dd>{{ $session::SCOPES[$session->scope] }}{{ $session->selector ? ' · '.$session->selector : '' }}</dd></div>
        <div><dt>مسئول شمارش</dt><dd>{{ $round === 2 ? $session->recountCounter->name : $session->counter->name }}</dd></div>
        @if($result)<div><dt>وضعیت جلسه</dt><dd>{{ $session::STATUSES[$session->status] }}</dd></div>@endif
    </dl>
    <div class="vp-scroll"><table class="vp-table">
        <thead><tr><th>ردیف</th><th>کالا و تنوع</th><th>کد / بارکد</th><th>واحد</th>
            @if($result)<th>مبنا</th><th>شمارش اول</th><th>بازشماری</th><th>نتیجه</th><th>دلیل</th>
            @else<th>مقدار شمارش</th><th>توضیح</th>@endif
        </tr></thead>
        <tbody>
            @foreach($lines as $line)
                <tr><td>{{ $loop->iteration }}</td><td>{{ $line->name }} @if($line->variant)<small>{{ $line->variant }}</small>@endif</td>
                    <td><bdi>{{ $line->sku }}</bdi>@if($line->barcode)<br><bdi>{{ $line->barcode }}</bdi>@endif</td><td>{{ $line->unit ?: '—' }}</td>
                    @if($result)
                        <td>{{ number_format($line->expected) }}</td><td>{{ $line->first_count === null ? '—' : number_format($line->first_count) }}</td>
                        <td>{{ $line->second_count === null ? '—' : number_format($line->second_count) }}</td>
                        <td>{{ $line->resolved_count === null ? ($line->first_count === $line->expected ? number_format($line->expected) : '—') : number_format($line->resolved_count) }}</td>
                        <td>{{ $line->reason ?: '—' }}</td>
                    @else<td style="min-width:24mm"></td><td style="min-width:30mm"></td>@endif
                </tr>
            @endforeach
        </tbody>
    </table></div>
    <div class="vp-signatures"><section><strong>نام و امضای شمارشگر</strong></section><section><strong>نام و امضای سرپرست</strong></section></div>
</x-layouts.print>
