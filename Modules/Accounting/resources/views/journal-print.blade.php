@use('Modules\Accounting\Actions\Ledger')
@use('Modules\Accounting\Actions\PartyLedgerReport', 'Report')

<x-layouts.print :title="'سند حسابداری '.Report::number($document->number)" :back-url="route('panel.accounting.journal', $document->id)">
    <section class="vp-meta" aria-label="مشخصات سند">
        <p><strong>سال مالی</strong> {{ $year->name }}</p>
        <p><strong>تاریخ سند</strong> <bdi dir="ltr">{{ Ledger::jalali($document->document_date) }}</bdi></p>
        <p><strong>وضعیت</strong> قطعی</p>
        <p><strong>منشأ</strong> {{ $original ? 'معکوس سند '.Report::number($original->number) : \Modules\Accounting\Actions\FiscalClosing::label($document) }}</p>
        @if($document->reference)
            <p><strong>مرجع مدرک</strong> <bdi>{{ $document->reference }}</bdi></p>
        @endif
        <p><strong>واحد</strong> تومان</p>
    </section>
    <p><strong>شرح سند</strong> {{ $document->description }}</p>
    <table class="vp-table">
        <thead><tr>
            <th scope="col">ردیف</th><th scope="col">حساب معین</th><th scope="col">تفصیلی شخص</th>
            <th scope="col">شرح ردیف</th><th scope="col" class="vp-number">بدهکار</th><th scope="col" class="vp-number">بستانکار</th>
        </tr></thead>
        <tbody>
            @foreach($lines as $line)
                <tr>
                    <td>{{ $loop->iteration }}</td><td>{{ $line->name }} · <bdi dir="ltr">{{ $line->code }}</bdi></td>
                    <td>{{ $line->party_name ?: ($line->detail_name ?: '—') }}@if($line->center_name)<br>مرکز یا پروژه · {{ $line->center_name }}@endif</td><td>{{ $line->note ?: '—' }}</td>
                    <td class="vp-number"><bdi>{{ Ledger::formatAmount($line->debit) }}</bdi></td>
                    <td class="vp-number"><bdi>{{ Ledger::formatAmount($line->credit) }}</bdi></td>
                </tr>
            @endforeach
        </tbody>
        <tfoot><tr>
            <th colspan="4" scope="row">جمع کل سند</th>
            <td class="vp-number"><bdi>{{ Ledger::formatAmount($lines->sum('debit')) }}</bdi></td>
            <td class="vp-number"><bdi>{{ Ledger::formatAmount($lines->sum('credit')) }}</bdi></td>
        </tr></tfoot>
    </table>
</x-layouts.print>
