<div class="vt-document">
    <div class="vt-document-header"><div><span>سند انتقال مسئولیت</span><h2><bdi>{{ $detail->document_number }}</bdi></h2></div><span class="vt-count">ثبت‌شده</span></div>
    <dl class="vt-document-meta">
        <div><dt>نوع سند</dt><dd>{{ $detail->type === 'customers' ? 'انتقال مشتری' : 'انتقال فاکتور' }}</dd></div>
        <div><dt>فروشنده مقصد</dt><dd>{{ $detail->to_employee_name }}</dd></div>
        <div><dt>ثبت‌کننده</dt><dd>{{ $detail->creator?->name }}</dd></div>
        <div><dt>تاریخ و ساعت تهران</dt><dd><bdi>{{ \Morilog\Jalali\Jalalian::fromCarbon($detail->created_at->copy()->timezone('Asia/Tehran'))->format('Y/m/d H:i') }}</bdi></dd></div>
    </dl>
    @if($detail->type === 'customers' && $detail->follow_up_policy)
        <div class="vt-reason"><strong>تصمیم پیگیری‌های باز</strong><p>{{ $detail->follow_up_policy === 'transfer' ? 'واگذاری به مسئول جدید مشتری' : 'ادامه توسط مسئول فعلی با دسترسی محدود به همان پیگیری' }} · {{ number_format($detail->follow_up_count) }} پیگیری</p></div>
    @endif
    <div class="vt-reason"><strong>علت انتقال</strong><p>{{ $detail->reason ?: '—' }}</p></div>
    <div class="vt-scroll"><table class="vt-table">
        <thead><tr><th scope="col">شناسه</th><th scope="col">عنوان</th><th scope="col">مسئول قبلی</th><th scope="col">مسئول جدید</th></tr></thead>
        <tbody>
        @foreach($detail->type === 'customers' ? $detail->customers : $detail->sales as $item)
            <tr><td>{{ $detail->type === 'customers' ? $item->customer_id : \Modules\Sales\Models\Sale::invoiceNumberFor($item->sale_id) }}</td><td>{{ $detail->type === 'customers' ? $item->customer?->name : ($item->sale?->customer_name ?: 'فروش بدون مشتری') }}</td><td>{{ $item->from_employee_name ?? 'بدون مسئول' }}</td><td>{{ $detail->to_employee_name }}</td></tr>
        @endforeach
        </tbody>
    </table></div>
    <div class="vt-attachments"><h3>پیوست‌های سند</h3>
        @forelse($detail->attachments as $attachment)
            <div class="vt-file"><i data-lucide="receipt-text"></i><span>{{ $attachment->original_name }} <small>({{ number_format($attachment->size_bytes / 1024, 1) }} کیلوبایت)</small></span>
            @unless($print)<a class="vt-link" href="{{ route('panel.transfers.attachments.download', [$detail->id, $attachment->id]) }}">دانلود</a>@endunless</div>
        @empty
            <p>پیوستی ثبت نشده است.</p>
        @endforelse
    </div>
    <p class="vt-sub">این سند تغییر مسئولیت فروش را ثبت می‌کند و سند مالی یا تغییر مبلغ فاکتور نیست.</p>
</div>
