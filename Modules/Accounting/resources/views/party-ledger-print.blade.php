@use('Modules\Accounting\Actions\Ledger')
<x-layouts.print :title="$title" :back-url="$backUrl" landscape>
    <section class="vp-meta" aria-label="مشخصات گزارش">
        <p><strong>بازهٔ گزارش</strong> <bdi>{{ $span }}</bdi></p>
        <p><strong>واحد</strong> تومان</p>
        <p>{{ $note }}</p>
    </section>
    <table class="vp-table">
        <thead><tr>@foreach($headings as $index => $heading)<th scope="col" @class(['vp-number' => in_array($index, $numeric, true)])>{{ $heading }}</th>@endforeach</tr></thead>
        <tbody>
        @forelse($rows as $row)
            <tr>@foreach($row as $index => $value)<td @class(['vp-number' => in_array($index, $numeric, true)])>@if(is_int($value))<bdi>{{ Ledger::formatAmount($value) }}</bdi>@else{{ $value }}@endif</td>@endforeach</tr>
        @empty
            <tr><td colspan="{{ count($headings) }}">{{ $emptyMessage ?? 'گردشی مطابق فیلترها ثبت نشده است.' }}</td></tr>
        @endforelse
        </tbody>
    </table>
</x-layouts.print>
