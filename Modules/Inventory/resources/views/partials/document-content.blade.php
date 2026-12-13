@php
    $draft = $detail['status'] === 'draft';
    $effect = $draft ? 'پیش‌نویس اثری بر موجودی ندارد.' : match ($detail['kind']) {
        'receipt', 'purchase' => 'موجودی انبار مقصد افزایش یافته است.',
        'issue' => 'موجودی انبار مبدأ کاهش یافته است.',
        'transfer', 'showroom' => 'موجودی از انبار مبدأ به انبار مقصد منتقل شده است.',
        'stock-count' => 'مقدار قبل و بعد در ردیف‌های شمارش ثبت شده است.',
    };
@endphp
<div @class(['wd-stock-effect', 'wd-stock-effect-draft' => $draft])>
    <i data-lucide="{{ $draft ? 'file-pen-line' : 'clipboard-check' }}" aria-hidden="true"></i>
    <div><strong>{{ $draft ? 'پیش‌نویس' : ($detail['kind'] === 'stock-count' ? 'شمارش ثبت‌شده' : 'قطعی انبار') }}</strong><p>{{ $effect }}</p></div>
</div>
<div class="wd-detail-meta"><div><small>{{ match($detail['kind']) { 'purchase' => 'تأمین‌کننده', 'receipt' => 'انبار دریافت', default => 'مبدأ' } }}</small><b>{{ $detail['kind']==='purchase'?$detail['supplier_name']:$detail['warehouse_name'] }}</b></div>@if($detail['kind'] === 'purchase' || $detail['target_warehouse_name'])<i data-lucide="arrow-left" aria-hidden="true"></i><div><small>مقصد</small><b>{{ $detail['kind']==='purchase'?$detail['warehouse_name']:$detail['target_warehouse_name'] }}</b></div>@endif</div>
<div class="wd-detail-info"><p>نوع: <b>{{ $detail['type_label'] }}</b></p><p>ثبت‌کننده: {{ $detail['actor'] }}</p><p>تاریخ: {{ \Morilog\Jalali\Jalalian::fromCarbon(\Carbon\Carbon::parse($detail['created_at'])->timezone('Asia/Tehran'))->format('Y/m/d H:i') }}</p><p>مرجع: {{ $detail['reference'] ?? '—' }}</p></div>
@if($detail['posted_actor'] ?? null)
    <p class="wd-note">قطعی‌کننده: {{ $detail['posted_actor'] }} · {{ \Morilog\Jalali\Jalalian::fromCarbon(\Carbon\Carbon::parse($detail['posted_at'])->timezone('Asia/Tehran'))->format('Y/m/d H:i') }}</p>
@endif
<div class="wd-table-wrap"><table class="wd-table"><thead><tr><th>ردیف</th><th>کالا / تنوع</th><th>کد</th><th>مقدار</th><th>واحد</th>@if($detail['kind']==='purchase')<th>بهای واحد / تومان</th><th>جمع / تومان</th>@endif</tr></thead><tbody>@foreach($detail['lines'] as $line)<tr><td>{{ $loop->iteration }}</td><td>{{ $line['name'] }}<small>{{ $line['variant'] ?? '' }} {{ $line['note'] ?? '' }}</small></td><td><bdi>{{ $line['sku'] }}</bdi></td><td>{{ $line['quantity'] }}</td><td>{{ $line['unit'] ?: 'تثبیت نشده' }}</td>@if($detail['kind']==='purchase')<td>{{ isset($line['unit_cost_toman'])?number_format($line['unit_cost_toman']):'—' }}</td><td>{{ isset($line['unit_cost_toman'])?number_format($line['unit_cost_toman']*$line['quantity']):'—' }}</td>@endif</tr>@endforeach</tbody></table></div>
<p class="wd-note"><b>توضیحات:</b> {{ $detail['reason'] ?: 'ثبت نشده' }}</p>
@if($detail['purchase_amounts'])
    @include('inventory::partials.purchase-amounts',['amounts'=>$detail['purchase_amounts']])
@endif
@if($detail['kind'] === 'purchase')
    <div class="wd-purchase-context"><i data-lucide="info" aria-hidden="true"></i><p>پرداخت تأمین‌کننده و صدور سند حسابداری در ویرا در دسترس نیست.</p></div>
@endif
