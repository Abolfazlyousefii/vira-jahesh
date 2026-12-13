@php
    use Modules\Inventory\Actions\WarehouseDocumentDirectory;

    $purchaseList = ($filters['kind'] ?? '') === 'purchase';
    $heading = $purchaseList ? 'فهرست رسیدهای خرید' : ($documentKind !== '' ? 'فهرست '.$types[$documentKind] : 'فهرست حواله‌های انبار');
@endphp
<x-layouts.print :title="$heading" :heading="$heading" :landscape="true" :back-url="WarehouseDocumentDirectory::archiveUrl($documentKind, $filters)" back-label="بازگشت به آرشیو">
    <p class="vp-note">{{ $documents->count() }} سند مطابق فیلترهای انتخابی</p>
    <table>
        <thead><tr><th>شماره / تاریخ</th><th>نوع</th><th>مسیر / طرف سند</th><th>مقدار</th><th>ثبت‌کننده</th>@if($purchaseList)<th>مبلغ نهایی / تومان</th>@endif<th>وضعیت</th><th>توضیحات</th></tr></thead>
        <tbody>
        @forelse($documents as $d)
            <tr>
                <td><bdi>{{ WarehouseDocumentDirectory::number($d->source, $d->id) }}</bdi><small>{{ \Morilog\Jalali\Jalalian::fromCarbon(\Carbon\Carbon::parse($d->created_at, 'UTC')->timezone('Asia/Tehran'))->format('Y/m/d H:i') }}</small>@if($d->reference)<small>{{ $d->kind === 'sale-return' ? 'فاکتور' : 'مرجع' }} <bdi>{{ $d->reference }}</bdi></small>@endif</td>
                <td>{{ $types[$d->kind] }}</td>
                <td>@if(in_array($d->kind, ['purchase', 'sale-return'], true)){{ $d->supplier_name }} ← {{ $d->warehouse_name }}@else{{ $d->warehouse_name }}@if($d->target_warehouse_name) ← {{ $d->target_warehouse_name }}@endif @endif</td>
                <td>@if($d->kind === 'sale-return')<small>{{ $d->search_lines }} · <bdi>{{ $d->legacy_sku }}</bdi></small>@endif{{ WarehouseDocumentDirectory::archiveQuantityLabel($d) }}</td>
                <td>{{ $d->actor }}</td>
                @if($purchaseList)<td>{{ ($amount = \Modules\Inventory\Actions\WarehouseDocumentDirectory::archiveTotal($d)) === null ? '—' : number_format($amount) }}</td>@endif
                <td>{{ $d->status === 'draft' ? 'پیش‌نویس' : 'قطعی' }}</td>
                <td>{{ $d->reason }}</td>
            </tr>
        @empty
            <tr><td colspan="{{ $purchaseList ? 8 : 7 }}">سندی مطابق فیلترها پیدا نشد.</td></tr>
        @endforelse
        </tbody>
    </table>
</x-layouts.print>
