<x-layouts.print title="فهرست حواله‌های انبار" heading="فهرست حواله‌های انبار" :landscape="true" :back-url="route('panel.inventory.documents', $filters)" back-label="بازگشت به آرشیو">
    <p class="vp-note">{{ $documents->count() }} حواله مطابق فیلترهای انتخابی · مبالغ در این فهرست نمایش داده نمی‌شوند.</p>
    <table><thead><tr><th>شماره / تاریخ</th><th>نوع</th><th>مبدأ / تأمین‌کننده</th><th>مقصد</th><th>ثبت‌کننده</th><th>وضعیت</th><th>توضیحات</th></tr></thead><tbody>
    @forelse($documents as $d)
        <tr><td><bdi>{{ ($d->source==='new'?'WH-':'SD-').str_pad((string)$d->id,6,'0',STR_PAD_LEFT) }}</bdi><small>{{ \Morilog\Jalali\Jalalian::fromCarbon(\Carbon\Carbon::parse($d->created_at)->timezone('Asia/Tehran'))->format('Y/m/d H:i') }}</small></td><td>{{ $types[$d->kind] }}</td><td>{{ $d->kind==='purchase'?$d->supplier_name:$d->warehouse_name }}</td><td>{{ $d->kind==='purchase'?$d->warehouse_name:$d->target_warehouse_name }}</td><td>{{ $d->actor }}</td><td>{{ $d->status==='draft'?'پیش‌نویس':'ثبت نهایی' }}</td><td>{{ $d->reason }}</td></tr>
    @empty<tr><td colspan="7">حواله‌ای مطابق فیلترها پیدا نشد.</td></tr>@endforelse
    </tbody></table>
</x-layouts.print>
