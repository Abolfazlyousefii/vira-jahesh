@use('Modules\Accounting\Actions\Ledger')
@use('Modules\Accounting\Actions\Treasury')
<x-layouts.print :title="Treasury::KINDS[$v->kind].' '.Treasury::number($v)" :back-url="route('panel.accounting.treasury',['year'=>$v->year_id,'journal'=>$v->journal_id])">
    <section class="vp-meta">
        <p><strong>طرف‌حساب</strong> {{ $v->party_name }}</p>
        <p><strong>تاریخ</strong> <bdi>{{ Ledger::jalali($v->date) }}</bdi></p>
        <p><strong>شمارهٔ سند</strong> {{ $v->number }}</p>
        <p><strong>وضعیت</strong> {{ Treasury::STATES[$v->state] }} @if($v->reversal_number) · سند معکوس {{ $v->reversal_number }} @endif</p>
        <p><strong>مرجع</strong> <bdi>{{ $v->reference ?? '—' }}</bdi></p>
        <p><strong>شرح</strong> {{ $v->description }}</p>
    </section>
    <table class="vp-table">
        <thead><tr><th>روش</th><th>حساب</th><th>کد پیگیری</th><th>مبلغ به تومان</th></tr></thead>
        <tbody>
        @foreach($v->items as $item)
            <tr><td>{{ Treasury::METHODS[$item->method] }}</td><td>{{ $item->title }}</td><td><bdi>{{ $item->tracking ?? '—' }}</bdi></td><td class="vp-number">{{ Ledger::formatAmount($item->amount) }}</td></tr>
        @endforeach
        </tbody>
        <tfoot><tr><th colspan="3">جمع به تومان</th><td class="vp-number">{{ Ledger::formatAmount($v->amount) }}</td></tr></tfoot>
    </table>
    <section class="vp-meta">
        <p>تنظیم‌کننده · {{ $people[$v->author_id] }}</p><p>تأییدکننده · {{ $people[$v->editor_id] }}</p>
        <p>امضای پرداخت‌کننده</p><p>امضای دریافت‌کننده</p>
    </section>
</x-layouts.print>
