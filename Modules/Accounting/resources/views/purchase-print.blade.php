@use('Modules\Accounting\Actions\Ledger')
@use('Modules\Accounting\Actions\PurchaseBook')
@php
    $title=$invoice ? 'فاکتور خرید '.PurchaseBook::number($invoice['id']) : 'فهرست فاکتورهای خرید';
    $money=fn($n)=>Ledger::formatAmount($n);
@endphp
<x-layouts.print :title="$title" :back-url="route('panel.accounting.purchases',['year'=>$data['year']??null,'invoice'=>$invoice['id']??null])">
    @if($invoice)
        @php
            $subtotal=collect($invoice['lines'])->sum(fn($l)=>$l['qty']*$l['price']);
            $total=$subtotal-$invoice['discount']+$invoice['freight']+$invoice['tax'];
            $paid=collect($invoice['payments'])->sum('amount');
        @endphp
        <section class="vp-meta">
            <p><strong>تأمین‌کننده</strong> {{ $invoice['supplierName'] }}</p>
            <p><strong>شماره فروشنده</strong> <bdi>{{ $invoice['ref'] }}</bdi></p>
            <p><strong>تاریخ</strong> <bdi>{{ $invoice['date'] }}</bdi></p>
            <p><strong>سررسید</strong> <bdi>{{ $invoice['due'] }}</bdi></p>
            <p><strong>سند خرید</strong> {{ $invoice['number'] ?? 'پیش‌نویس' }}</p>
            <p><strong>رسیدها</strong> @foreach($invoice['links'] as $link)<bdi>WH-{{ str_pad($link,6,'0',STR_PAD_LEFT) }}</bdi> @endforeach</p>
        </section>
        <table><thead><tr><th>کد کالا</th><th>شرح</th><th>تعداد</th><th>بهای واحد (تومان)</th><th>مبلغ (تومان)</th></tr></thead>
        <tbody>@foreach($invoice['lines'] as $l)
            <tr><td><bdi>{{ $l['sku'] }}</bdi></td><td>{{ $l['name'] }}</td><td>{{ $l['qty'] }}</td><td>{{ $money($l['price']) }}</td><td>{{ $money($l['price']*$l['qty']) }}</td></tr>
        @endforeach</tbody></table>
        <section class="vp-meta">
            @foreach(['جمع کالاها'=>$subtotal,'تخفیف'=>$invoice['discount'],'حمل'=>$invoice['freight'],'مالیات'=>$invoice['tax'],'کل فاکتور'=>$total,'برگشت از خرید'=>$invoice['returned']??0,'پرداخت‌شده'=>$paid,'مانده'=>$invoice['open']??($total-$paid),'طلب از تأمین‌کننده'=>$invoice['credit']??0] as $label=>$value)
                <p><strong>{{ $label }}</strong> {{ $money($value) }} تومان</p>
            @endforeach
        </section>
        @if($invoice['note'])<p>توضیحات خرید · {{ $invoice['note'] }}</p>@endif
        @foreach($invoice['history'] as $p)
            <p>{{ $p['state']??'اعلامیه پرداخت' }} · سند {{ $p['number'] }} · <bdi>{{ $p['date'] }}</bdi> · {{ $money($p['amount']) }} تومان {{ $p['released']?' · از تسویه خارج شد':'' }}</p>
        @endforeach
        <section class="vp-signatures"><div>تهیه‌کننده</div><div>مسئول مالی</div></section>
    @else
        <p>{{ $data['years'][$data['year']??0]??'' }} · {{ $rows->count() }} فاکتور · مبالغ به تومان</p>
        <table><thead><tr><th>شماره خرید</th><th>تأمین‌کننده</th><th>شماره فروشنده</th><th>تاریخ</th><th>سررسید</th><th>سند</th><th>اصل مبلغ</th><th>برگشت</th><th>مانده قطعی</th><th>طلب</th></tr></thead>
        <tbody>@foreach($rows as $r)
            @php($total=collect($r['lines'])->sum(fn($l)=>$l['qty']*$l['price'])-$r['discount']+$r['freight']+$r['tax'])
            <tr><td><bdi>{{ PurchaseBook::number($r['id']) }}</bdi></td><td>{{ $r['supplierName'] }}</td><td>{{ $r['ref'] }}</td><td><bdi>{{ $r['date'] }}</bdi></td><td><bdi>{{ $r['due'] }}</bdi></td><td>{{ $r['number']??'پیش‌نویس' }}</td><td>{{ $money($total) }}</td><td>{{ $money($r['returned']??0) }}</td><td>{{ $r['posted']?$money($r['open']):'—' }}</td><td>{{ $money($r['credit']??0) }}</td></tr>
        @endforeach</tbody></table>
    @endif
</x-layouts.print>
