<x-layouts.print :title="'سند '.$detail->document_number" heading="سند انتقال مسئولیت" :number="$detail->document_number" :date="\Morilog\Jalali\Jalalian::fromCarbon($detail->created_at->copy()->timezone('Asia/Tehran'))->format('Y/m/d H:i')" :back-url="route('panel.customers.transfers')" back-label="بازگشت به انتقالات">
    <section class="vp-meta vp-transfer-meta">
        <p><strong>نوع سند:</strong> {{ $detail->type === 'customers' ? 'انتقال مشتری' : 'انتقال فاکتور' }}</p>
        <p><strong>فروشنده مقصد:</strong> {{ $detail->to_employee_name }}</p>
        <p><strong>ثبت‌کننده:</strong> {{ $detail->creator?->name }}</p><p><strong>وضعیت:</strong> ثبت‌شده</p>
    </section>
    @if($detail->type === 'customers' && $detail->follow_up_policy)<p class="vp-note"><strong>تصمیم پیگیری‌های باز:</strong> {{ $detail->follow_up_policy === 'transfer' ? 'واگذاری به مسئول جدید مشتری' : 'ادامه توسط مسئول فعلی با دسترسی محدود به همان پیگیری' }} · {{ number_format($detail->follow_up_count) }} پیگیری</p>@endif
    <p class="vp-note"><strong>علت انتقال:</strong> {{ $detail->reason ?: '—' }}</p>
    <div class="vp-scroll"><table><thead><tr><th class="vp-row-number" scope="col">ردیف</th><th scope="col">شناسه</th><th scope="col">عنوان</th><th scope="col">مسئول قبلی</th><th scope="col">مسئول جدید</th></tr></thead><tbody>
        @foreach($detail->type === 'customers' ? $detail->customers : $detail->sales as $item)<tr><td class="vp-row-number">{{ $loop->iteration }}</td><td>{{ $detail->type === 'customers' ? $item->customer_id : \Modules\Sales\Models\Sale::invoiceNumberFor($item->sale_id) }}</td><td>{{ $detail->type === 'customers' ? $item->customer?->name : ($item->sale?->customer_name ?: 'فروش بدون مشتری') }}</td><td>{{ $item->from_employee_name ?? 'بدون مسئول' }}</td><td>{{ $detail->to_employee_name }}</td></tr>@endforeach
    </tbody></table></div>
    <section class="vp-transfer-files"><h3>پیوست‌های سند</h3>@forelse($detail->attachments as $attachment)<p>{{ $attachment->original_name }} ({{ number_format($attachment->size_bytes / 1024, 1) }} کیلوبایت)</p>@empty<p>پیوستی ثبت نشده است.</p>@endforelse</section>
    <x-print.signatures :labels="['ثبت‌کننده انتقال', 'مسئول جدید']" />
    <p class="vp-note">این سند تغییر مسئولیت فروش را ثبت می‌کند و سند مالی یا تغییر مبلغ فاکتور نیست.</p>
</x-layouts.print>
